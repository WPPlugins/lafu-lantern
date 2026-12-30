<?php
/**
 * Move products from AliNext (Ali2Woo) to LAFU Lantern.
 *
 * @package Lafu_Lantern
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads the data AliNext stores in WordPress:
 *   product meta   _a2w_external_id, _a2w_original_product_url / _a2w_product_url, _a2w_disable_sync,
 *                  _a2w_seller_id / _a2w_seller_name / _a2w_seller_url
 *   item meta      _a2w_ali_sku_id, _aliexpress_sku_props, _aliexpress_price (variations, or the product
 *                  itself when simple)
 *   order item     _a2w_external_order_item_id, _a2w_tracking_data
 *   option         a2w_settings: formula_list, default_formula, add_shipping_to_price, aliexpress_region,
 *                  aliexpress_access_tokens
 * and writes LAFU Lantern's meta next to it. AliNext's own data is left untouched.
 */
class Lafu_Lantern_Migrator_AliNext implements Lafu_Lantern_Migrator {

	const EXTRAS      = 'lafu_lantern_mig_alinext'; // Order history progress.
	const EXTRAS_PAGE = 200; // Order items per call.

	/**
	 * Id.
	 *
	 * @return string
	 */
	public function id() {
		return 'alinext';
	}

	/**
	 * Label.
	 *
	 * @return string
	 */
	public function label() {
		return __( 'AliNext (Ali2Woo)', 'lafu-lantern' );
	}

	/**
	 * Products with AliNext data.
	 *
	 * @return bool
	 */
	public function detect() {
		return $this->count_products() > 0;
	}

	/**
	 * Plugin file.
	 *
	 * @return string
	 */
	public function plugin_file() {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		foreach ( array( 'ali2woo/ali2woo.php', 'ali2woo-lite/alinext-lite.php', 'ali2woo-lite/ali2woo-lite.php' ) as $file ) {
			if ( is_plugin_active( $file ) ) {
				return $file;
			}
		}
		return '';
	}

	/**
	 * Number of products AliNext imported.
	 *
	 * @return int
	 */
	private function count_products() {
		global $wpdb;
		return (int) $wpdb->get_var( "SELECT COUNT(DISTINCT pm.post_id) FROM {$wpdb->postmeta} pm JOIN {$wpdb->posts} p ON p.ID = pm.post_id AND p.post_type = 'product' WHERE pm.meta_key = '_a2w_external_id' AND pm.meta_value <> ''" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one-off migration count.
	}

	/**
	 * AliNext settings.
	 *
	 * @return array
	 */
	private function settings() {
		$s = get_option( 'a2w_settings', array() );
		return is_array( $s ) ? $s : array();
	}

	/**
	 * Report without writing.
	 *
	 * @return array
	 */
	public function dry_run() {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- one-off migration report.
		$products   = $this->count_products();
		$already    = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} a JOIN {$wpdb->postmeta} b ON b.post_id = a.post_id AND b.meta_key = '_lantern_ae_id' WHERE a.meta_key = '_a2w_external_id'" );
		$variations = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} pm JOIN {$wpdb->posts} p ON p.ID = pm.post_id AND p.post_type = 'product_variation' WHERE pm.meta_key = '_a2w_ali_sku_id'" );
		$no_sku     = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} v JOIN {$wpdb->postmeta} e ON e.post_id = v.post_parent AND e.meta_key = '_a2w_external_id' LEFT JOIN {$wpdb->postmeta} s ON s.post_id = v.ID AND s.meta_key = '_aliexpress_sku_props' WHERE v.post_type = 'product_variation' AND s.meta_id IS NULL" );
		$disabled   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = '_a2w_disable_sync' AND meta_value = '1'" );
		$order_rows = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}woocommerce_order_itemmeta WHERE meta_key = '_a2w_external_order_item_id' AND meta_value <> ''" );
		// phpcs:enable

		$settings = $this->settings();
		$lines    = array();
		$rules    = $this->pricing_from_settings( $settings );
		/* translators: %d: number of rules */
		$lines[] = sprintf( _n( '%d price rule moves to LAFU Lantern pricing.', '%d price rules move to LAFU Lantern pricing.', count( $rules['rules'] ), 'lafu-lantern' ), count( $rules['rules'] ) );
		$token   = $this->token_from_settings( $settings );
		$lines[] = $token ? __( 'Your AliExpress connection moves over (no new sign-in needed).', 'lafu-lantern' ) : __( 'No AliExpress connection found in AliNext. Connect AliExpress in LAFU Lantern after the migration.', 'lafu-lantern' );

		$warnings = array();
		if ( $no_sku > 0 ) {
			/* translators: %d: variations */
			$warnings[] = sprintf( _n( '%d variation has no AliExpress variant id. It keeps its price but cannot be ordered until the product is re-imported.', '%d variations have no AliExpress variant id. They keep their prices but cannot be ordered until the products are re-imported.', $no_sku, 'lafu-lantern' ), $no_sku );
		}
		if ( $disabled > 0 ) {
			/* translators: %d: products */
			$warnings[] = sprintf( _n( '%d product had syncing turned off in AliNext and stays off.', '%d products had syncing turned off in AliNext and stay off.', $disabled, 'lafu-lantern' ), $disabled );
		}

		return array(
			'products'        => $products,
			'variations'      => $variations,
			'alreadyMigrated' => $already,
			'orderItems'      => $order_rows,
			'settings'        => $lines,
			'warnings'        => $warnings,
		);
	}

	/**
	 * Migrate a batch.
	 *
	 * @param int $offset Offset.
	 * @param int $limit  Batch size.
	 * @return array
	 */
	public function apply_batch( $offset, $limit ) {
		global $wpdb;
		$total    = $this->count_products();
		$ids      = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- migration batch.
			$wpdb->prepare(
				"SELECT DISTINCT pm.post_id FROM {$wpdb->postmeta} pm JOIN {$wpdb->posts} p ON p.ID = pm.post_id AND p.post_type = 'product' WHERE pm.meta_key = '_a2w_external_id' AND pm.meta_value <> '' ORDER BY pm.post_id LIMIT %d OFFSET %d",
				$limit,
				$offset
			)
		);
		$migrated = 0;
		$skipped  = 0;
		foreach ( array_map( 'intval', $ids ) as $product_id ) {
			if ( '' !== (string) get_post_meta( $product_id, '_lantern_ae_id', true ) ) {
				++$skipped;
				continue;
			}
			$this->migrate_product( $product_id );
			++$migrated;
		}
		$next = $offset + count( $ids );
		return array(
			'migrated' => $migrated,
			'skipped'  => $skipped,
			'total'    => $total,
			'next'     => count( $ids ) < $limit ? null : $next,
		);
	}

	/**
	 * Write LAFU Lantern meta for one product and its items.
	 *
	 * @param int $product_id Product.
	 */
	private function migrate_product( $product_id ) {
		$ae_id = preg_replace( '/\D/', '', (string) get_post_meta( $product_id, '_a2w_external_id', true ) );
		$url   = (string) get_post_meta( $product_id, '_a2w_original_product_url', true );
		$url   = '' !== $url ? $url : (string) get_post_meta( $product_id, '_a2w_product_url', true );
		update_post_meta( $product_id, '_lantern_ae_id', $ae_id );
		update_post_meta( $product_id, '_lantern_ae_url', esc_url_raw( '' !== $url ? $url : 'https://www.aliexpress.com/item/' . $ae_id . '.html' ) );
		$sync_off = '1' === (string) get_post_meta( $product_id, '_a2w_disable_sync', true );
		update_post_meta( $product_id, '_lantern_sync', $sync_off ? '0' : '1' );
		update_post_meta( $product_id, '_lantern_source', 'alinext' );
		update_post_meta( $product_id, '_lantern_last_sync', 0 );
		$store_id = (string) get_post_meta( $product_id, '_a2w_store_id', true );
		update_post_meta(
			$product_id,
			'_lantern_store',
			array(
				'id'   => '' !== $store_id ? $store_id : (string) get_post_meta( $product_id, '_a2w_seller_id', true ),
				'name' => (string) get_post_meta( $product_id, '_a2w_seller_name', true ),
				'url'  => (string) get_post_meta( $product_id, '_a2w_seller_url', true ),
			)
		);
		$product = wc_get_product( $product_id );
		$items   = $product && $product->is_type( 'variable' ) ? $product->get_children() : array( $product_id );
		foreach ( $items as $item_id ) {
			$sku_id = (string) get_post_meta( $item_id, '_a2w_ali_sku_id', true );
			$attr   = (string) get_post_meta( $item_id, '_aliexpress_sku_props', true );
			if ( '' === $sku_id && $item_id === $product_id ) {
				// AliNext often keeps a simple product's variant on a leftover variation row under it.
				$child = self::single_child_variant( $product_id );
				if ( $child ) {
					$sku_id = (string) get_post_meta( $child, '_a2w_ali_sku_id', true );
					$attr   = '' !== $attr ? $attr : (string) get_post_meta( $child, '_aliexpress_sku_props', true );
				}
			}
			if ( '' !== $sku_id ) {
				update_post_meta( $item_id, '_lantern_sku_id', $sku_id );
			}
			if ( '' !== $attr ) {
				update_post_meta( $item_id, '_lantern_sku_attr', preg_replace( '/#[^;]*/', '', $attr ) );
			}
			$cost = get_post_meta( $item_id, '_aliexpress_price', true );
			if ( '' !== (string) $cost ) {
				update_post_meta( $item_id, '_lantern_cost', (float) $cost );
			}
			$country = (string) get_post_meta( $item_id, '_a2w_country_code', true );
			update_post_meta( $item_id, '_lantern_ships_from', '' !== $country ? strtoupper( $country ) : 'CN' );
		}
	}

	/**
	 * Order history, pricing rules and the AliExpress connection.
	 *
	 * @return array
	 */
	public function apply_extras() {
		global $wpdb;
		$lines = array();
		// Order history moves one page of order items per call; the admin screen calls again until it is done.
		$state = get_option( self::EXTRAS, array() );
		$after = is_array( $state ) && isset( $state['after'] ) ? (int) $state['after'] : 0;
		$done  = is_array( $state ) && isset( $state['done'] ) ? (int) $state['done'] : 0;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- one-off migration, one page at a time.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT order_item_id, meta_value FROM {$wpdb->prefix}woocommerce_order_itemmeta WHERE meta_key = '_a2w_external_order_item_id' AND meta_value <> '' AND order_item_id > %d ORDER BY order_item_id LIMIT %d", $after, self::EXTRAS_PAGE ) );
		foreach ( $rows as $row ) {
			$after  = max( $after, (int) $row->order_item_id );
			$exists = $wpdb->get_var( $wpdb->prepare( "SELECT meta_id FROM {$wpdb->prefix}woocommerce_order_itemmeta WHERE order_item_id = %d AND meta_key = '_lantern_ae_order_id'", $row->order_item_id ) );
			if ( $exists ) {
				continue;
			}
			$ae_order = self::order_number( (string) $row->meta_value );
			if ( '' === $ae_order ) {
				continue;
			}
			wc_add_order_item_meta( (int) $row->order_item_id, '_lantern_ae_order_id', $ae_order );
			$tracking = maybe_unserialize( (string) $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->prefix}woocommerce_order_itemmeta WHERE order_item_id = %d AND meta_key = '_a2w_tracking_data'", $row->order_item_id ) ) );
			$numbers  = array();
			if ( is_array( $tracking ) && ! empty( $tracking['tracking_codes'] ) ) {
				foreach ( (array) $tracking['tracking_codes'] as $code ) {
					$numbers[] = array(
						'number'  => is_array( $code ) ? (string) reset( $code ) : (string) $code,
						'carrier' => is_array( $tracking ) && isset( $tracking['carrier_name'] ) ? (string) $tracking['carrier_name'] : '',
					);
				}
			}
			if ( $numbers ) {
				wc_add_order_item_meta( (int) $row->order_item_id, '_lantern_tracking', $numbers );
			}
			++$done;
		}
		// phpcs:enable
		if ( count( $rows ) === self::EXTRAS_PAGE ) {
			update_option(
				self::EXTRAS,
				array(
					'after' => $after,
					'done'  => $done,
				),
				false
			);
			return array( 'more' => true );
		}
		delete_option( self::EXTRAS );
		/* translators: %d: order items */
		$lines[] = sprintf( _n( '%d ordered item keeps its AliExpress order number.', '%d ordered items keep their AliExpress order numbers.', $done, 'lafu-lantern' ), $done );

		$settings = $this->settings();
		$pricing  = $this->pricing_from_settings( $settings );
		update_option( Lafu_Lantern_Pricing::OPTION, array_merge( Lafu_Lantern_Pricing::settings(), $pricing ), false );
		$lines[] = __( 'Price rules moved. Prices stay as they were; turn on the EU duty and rounding in Pricing when you are ready.', 'lafu-lantern' );

		$token = $this->token_from_settings( $settings );
		if ( $token && '' === Lafu_Lantern_Account::access_token() ) {
			Lafu_Lantern_Account::save( $token );
			$lines[] = __( 'AliExpress connection moved.', 'lafu-lantern' );
		}
		return $lines;
	}

	/**
	 * The one variation row with an AliExpress variant id under a simple product, or 0.
	 *
	 * @param int $product_id Product.
	 * @return int
	 */
	private static function single_child_variant( $product_id ) {
		$children = get_posts(
			array(
				'post_parent'    => $product_id,
				'post_type'      => 'product_variation',
				'post_status'    => 'any',
				'fields'         => 'ids',
				'posts_per_page' => 2,
				'meta_key'       => '_a2w_ali_sku_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one-off migration, one product.
			)
		);
		return 1 === count( $children ) ? (int) $children[0] : 0;
	}

	/**
	 * The AliExpress order number from AliNext's order item meta. AliNext stores a serialized list,
	 * with the number as a string or an integer (a:1:{i:0;s:16:"3077936319674740";}); older rows hold
	 * the plain number. Taking only the digits of the serialized text would glue the lengths and
	 * indexes onto it, so the list is read first. An item with several orders keeps the first.
	 *
	 * @param string $value Meta value.
	 * @return string Digits, or '' when there is no order number.
	 */
	public static function order_number( $value ) {
		$data = maybe_unserialize( $value );
		if ( is_array( $data ) ) {
			foreach ( $data as $one ) {
				$digits = is_scalar( $one ) ? preg_replace( '/\D/', '', (string) $one ) : '';
				if ( '' !== $digits ) {
					return $digits;
				}
			}
			return '';
		}
		return is_scalar( $data ) ? preg_replace( '/\D/', '', (string) $data ) : '';
	}

	/**
	 * AliNext formulas -> LAFU Lantern pricing (kept so prices do not jump: no duty, no rounding).
	 *
	 * @param array $settings a2w_settings.
	 * @return array
	 */
	public function pricing_from_settings( array $settings ) {
		$types = array(
			'*' => 'multiply',
			'+' => 'add',
			'=' => 'fixed',
		);
		$rules = array();
		foreach ( (array) ( isset( $settings['formula_list'] ) ? $settings['formula_list'] : array() ) as $f ) {
			$sign = isset( $f['sign'] ) ? (string) $f['sign'] : '*';
			if ( ! isset( $types[ $sign ] ) || empty( $f['value'] ) ) {
				continue;
			}
			$rules[] = array(
				'from'  => (float) ( isset( $f['min_price'] ) ? $f['min_price'] : 0 ),
				'to'    => (float) ( isset( $f['max_price'] ) ? $f['max_price'] : 0 ),
				'type'  => $types[ $sign ],
				'value' => (float) $f['value'],
			);
		}
		$default = isset( $settings['default_formula'] ) ? (array) $settings['default_formula'] : array();
		$d_sign  = isset( $default['sign'] ) ? (string) $default['sign'] : '*';
		$region  = isset( $settings['aliexpress_region'] ) ? strtoupper( (string) $settings['aliexpress_region'] ) : 'FI';
		return array(
			'rules'            => $rules,
			'default_type'     => '+' === $d_sign ? 'add' : 'multiply',
			'default_value'    => ! empty( $default['value'] ) ? (float) $default['value'] : 2.0,
			'rounding'         => 'none',
			'include_shipping' => ! empty( $settings['add_shipping_to_price'] ),
			'duty'             => false,
			'ship_to'          => preg_match( '/^[A-Z]{2}$/', $region ) ? $region : 'FI',
		);
	}

	/**
	 * AliNext's default AliExpress token in LAFU Lantern's form, or null.
	 *
	 * @param array $settings a2w_settings.
	 * @return array|null
	 */
	private function token_from_settings( array $settings ) {
		$tokens = isset( $settings['aliexpress_access_tokens'] ) ? (array) $settings['aliexpress_access_tokens'] : array();
		$pick   = null;
		foreach ( $tokens as $t ) {
			if ( is_array( $t ) && ! empty( $t['access_token'] ) && ( null === $pick || ! empty( $t['default'] ) ) ) {
				$pick = $t;
			}
		}
		if ( ! $pick ) {
			return null;
		}
		return array(
			'accessToken'      => (string) $pick['access_token'],
			'refreshToken'     => isset( $pick['refresh_token'] ) ? (string) $pick['refresh_token'] : '',
			'expiresAt'        => isset( $pick['expire_time'] ) ? (int) $pick['expire_time'] : 0,
			'refreshExpiresAt' => isset( $pick['refresh_token_valid_time'] ) ? (int) $pick['refresh_token_valid_time'] : 0,
			'account'          => isset( $pick['account'] ) ? (string) $pick['account'] : '',
		);
	}
}
