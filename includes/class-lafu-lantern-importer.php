<?php
/**
 * AliExpress product -> WooCommerce draft product.
 *
 * @package Lafu_Lantern
 */

defined( 'ABSPATH' ) || exit;

/**
 * Imports land as drafts unless the shop chose to publish them (Settings > Import, or per import in the
 * preview). Meta written here is what syncing and ordering read:
 *   product:   _lantern_ae_id, _lantern_ae_url, _lantern_store, _lantern_sync, _lantern_ship_cost,
 *              _lantern_ship_code, _lantern_ship_days, _lantern_last_sync, _lantern_source
 *   item:      _lantern_sku_id, _lantern_sku_attr, _lantern_cost, _lantern_ships_from
 *              (on each variation, or on the product itself when it is simple)
 */
class Lafu_Lantern_Importer {

	/**
	 * The shop product made from an AliExpress product, wherever it came from: Lantern, AliNext or
	 * AliDropship (not migrated yet), live products before ones in the bin.
	 *
	 * @param string $ae_id AliExpress product id.
	 * @return array|null id, status (post status), source (lantern, alinext, alidropship).
	 */
	public static function lookup( $ae_id ) {
		global $wpdb;
		$ae_id = preg_replace( '/\D/', '', (string) $ae_id );
		if ( '' === $ae_id ) {
			return null;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one indexed lookup per product, must see the bin too.
		$rows = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.ID AS id, p.post_status AS status, pm.meta_key AS mk FROM {$wpdb->postmeta} pm JOIN {$wpdb->posts} p ON p.ID = pm.post_id AND p.post_type = 'product' AND p.post_status <> 'auto-draft' WHERE pm.meta_key IN ( '_lantern_ae_id', '_a2w_external_id' ) AND pm.meta_value = %s LIMIT 20",
				$ae_id
			)
		);
		$ald  = self::alidropship_table();
		if ( 'adsw' === $ald ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- AliDropship's own table, one indexed lookup.
			$rows = array_merge( $rows, (array) $wpdb->get_results( $wpdb->prepare( "SELECT p.ID AS id, p.post_status AS status, 'ald' AS mk FROM {$wpdb->prefix}adsw_ali_meta m JOIN {$wpdb->posts} p ON p.ID = m.post_id AND p.post_type = 'product' AND p.post_status <> 'auto-draft' WHERE m.product_id = %s LIMIT 20", $ae_id ) ) );
		} elseif ( 'ads' === $ald ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- older AliDropship table, one indexed lookup.
			$rows = array_merge( $rows, (array) $wpdb->get_results( $wpdb->prepare( "SELECT p.ID AS id, p.post_status AS status, 'ald' AS mk FROM {$wpdb->prefix}ads_ali_meta m JOIN {$wpdb->posts} p ON p.ID = m.post_id AND p.post_type = 'product' AND p.post_status <> 'auto-draft' WHERE m.product_id = %s LIMIT 20", $ae_id ) ) );
		}
		if ( ! $rows ) {
			return null;
		}
		$rank = static function ( $r ) {
			$source = '_lantern_ae_id' === $r->mk ? 0 : 1;
			return ( 'trash' === $r->status ? 10 : 0 ) + $source;
		};
		usort(
			$rows,
			static function ( $a, $b ) use ( $rank ) {
				return array( $rank( $a ), (int) $a->id ) <=> array( $rank( $b ), (int) $b->id );
			}
		);
		$best   = $rows[0];
		$source = array(
			'_lantern_ae_id'   => 'lantern',
			'_a2w_external_id' => 'alinext',
			'ald'              => 'alidropship',
		);
		// A product AliNext made and Lantern already took over counts as Lantern's.
		$is_lantern = '' !== (string) get_post_meta( (int) $best->id, '_lantern_ae_id', true );
		return array(
			'id'     => (int) $best->id,
			'status' => (string) $best->status,
			'source' => $is_lantern ? 'lantern' : $source[ $best->mk ],
		);
	}

	/**
	 * Which AliDropship product table this site has: adsw (current), ads (older) or none.
	 *
	 * @return string
	 */
	private static function alidropship_table() {
		static $table = null;
		if ( null === $table ) {
			global $wpdb;
			$table = '';
			foreach ( array( 'adsw', 'ads' ) as $name ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- checked once per request.
				if ( $wpdb->prefix . $name . '_ali_meta' === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->prefix . $name . '_ali_meta' ) ) ) {
					$table = $name;
					break;
				}
			}
		}
		return $table;
	}

	/**
	 * The shop product that stops a new import of this AliExpress product, or 0. A product in the
	 * bin stops it too, unless the shop chose to import those again.
	 *
	 * @param string $ae_id AliExpress product id.
	 * @return int
	 */
	public static function find( $ae_id ) {
		$have = self::lookup( $ae_id );
		if ( ! $have ) {
			return 0;
		}
		if ( 'trash' === $have['status'] && 'again' === Lafu_Lantern_Settings::get( 'import_trashed' ) ) {
			return 0;
		}
		return $have['id'];
	}

	/**
	 * What to do with a product that is already in the shop: nothing, or refresh its price and
	 * stock when the shop chose that (Lantern products, not in the bin).
	 *
	 * @param string $ae_id AliExpress product id.
	 * @return array|null null when the product is new; else productId, existing, updated, inBin.
	 */
	public static function existing( $ae_id ) {
		$have = self::lookup( $ae_id );
		if ( ! $have ) {
			return null;
		}
		$in_bin = 'trash' === $have['status'];
		if ( $in_bin && 'again' === Lafu_Lantern_Settings::get( 'import_trashed' ) ) {
			return null;
		}
		$id      = $have['id'];
		$updated = false;
		if ( ! $in_bin && 'lantern' === $have['source'] && 'update' === Lafu_Lantern_Settings::get( 'import_existing' ) ) {
			$updated = in_array( Lafu_Lantern_Sync::sync_product( $id ), array( 'changed', 'same' ), true );
		}
		return array(
			'ok'        => true,
			'productId' => $id,
			'existing'  => true,
			'updated'   => $updated,
			'inBin'     => $in_bin,
		);
	}

	/**
	 * Cheapest shipping option to the shop's country for one variant.
	 *
	 * @param string $ae_id  Product id.
	 * @param string $sku_id Variant sku id.
	 * @return array fee, code, name, shipsFrom, minDays, maxDays (empty when none).
	 */
	public static function cheapest_shipping( $ae_id, $sku_id = '' ) {
		return self::shipping_for( $ae_id, $sku_id );
	}

	/**
	 * The shipping orders will use for a product: the method chosen for it when AliExpress still offers
	 * it, else the shop's rule (cheapest tracked by default). Free shipping has fee 0.
	 *
	 * @param string $ae_id     AliExpress product id.
	 * @param string $sku_id    A variant id (shipping is per product in practice).
	 * @param string $preferred Shipping code chosen before ('' = by the rule).
	 * @return array Option (code, fee, minDays, maxDays, tracking) or empty when AliExpress gives none.
	 */
	public static function shipping_for( $ae_id, $sku_id = '', $preferred = '' ) {
		$s      = Lafu_Lantern_Pricing::settings();
		$answer = Lafu_Lantern_Api::call(
			'freight',
			array(
				'id'      => (string) $ae_id,
				'skuId'   => (string) $sku_id,
				'country' => $s['ship_to'],
			)
		);
		if ( empty( $answer['ok'] ) || empty( $answer['options'] ) ) {
			return array();
		}
		$options = array_values( (array) $answer['options'] );
		$code    = Lafu_Lantern_Orders::pick_shipping( $options, (string) $preferred, '' !== (string) $preferred ? 'product' : (string) Lafu_Lantern_Settings::get( 'shipping_pick' ) );
		foreach ( $options as $o ) {
			if ( (string) $o['code'] === $code ) {
				$o['fee'] = ! empty( $o['free'] ) ? 0.0 : (float) $o['fee'];
				return (array) $o;
			}
		}
		return (array) $options[0];
	}

	/**
	 * Remember a product's shipping (cost, method, days) and when it was checked.
	 *
	 * @param int   $product_id Product.
	 * @param array $o          Option from shipping_for().
	 */
	public static function store_shipping( $product_id, array $o ) {
		update_post_meta( $product_id, '_lantern_ship_cost', (float) $o['fee'] );
		update_post_meta( $product_id, '_lantern_ship_code', sanitize_text_field( (string) $o['code'] ) );
		update_post_meta(
			$product_id,
			'_lantern_ship_days',
			array(
				'min' => isset( $o['minDays'] ) ? (int) $o['minDays'] : 0,
				'max' => isset( $o['maxDays'] ) ? (int) $o['maxDays'] : 0,
			)
		);
		update_post_meta( $product_id, '_lantern_ship_checked', time() );
	}

	/**
	 * Import one AliExpress product.
	 *
	 * @param string $ae_id AliExpress product id.
	 * @param array  $opts  Optional: title, status (draft|publish), categories (term ids), skus (sku ids to keep),
	 *                      images (AliExpress image urls to keep, first = main), specs (name/value list),
	 *                      prices (sku id => shop price, locked against sync), rename (option name => old value => new).
	 *                      Variants that ship from outside the EU and China are left out for EU shops.
	 * @return array ok, productId or message.
	 */
	public static function import( $ae_id, array $opts = array() ) {
		$ae_id = preg_replace( '/\D/', '', (string) $ae_id );
		if ( '' === $ae_id ) {
			return Lafu_Lantern_Api::error( 'bad_request', __( 'Missing AliExpress product id.', 'lafu-lantern' ) );
		}
		$existing = self::existing( $ae_id );
		if ( $existing ) {
			return $existing;
		}
		$s      = Lafu_Lantern_Pricing::settings();
		$answer = Lafu_Lantern_Api::call(
			'product',
			array(
				'id'      => $ae_id,
				'country' => $s['ship_to'],
				'lang'    => self::lang(),
			)
		);
		if ( empty( $answer['ok'] ) ) {
			return $answer;
		}
		$p      = (array) $answer['product'];
		$reason = Lafu_Lantern_Tukes::block_reason( $p );
		if ( '' !== $reason ) {
			return Lafu_Lantern_Api::error( 'tukes', $reason );
		}
		$cfg      = Lafu_Lantern_Settings::all();
		$variants = self::one_per_option( isset( $p['variants'] ) ? (array) $p['variants'] : array() );
		if ( ! empty( $opts['skus'] ) ) {
			$keep     = array_map( 'strval', (array) $opts['skus'] );
			$variants = array_values(
				array_filter(
					$variants,
					static function ( $v ) use ( $keep ) {
						return in_array( (string) $v['skuId'], $keep, true );
					}
				)
			);
		}
		$variants = array_values( array_filter( $variants, array( __CLASS__, 'ships_ok' ) ) );
		if ( ! empty( $opts['rename'] ) && is_array( $opts['rename'] ) ) {
			list( $p, $variants ) = self::rename_options( $p, $variants, $opts['rename'] );
		}
		if ( empty( $cfg['import_variants'] ) && $variants ) {
			$variants = array( self::best_variant( $variants ) );
		}
		if ( ! $variants ) {
			return Lafu_Lantern_Api::error( 'empty', __( 'AliExpress lists no buyable variants for this product.', 'lafu-lantern' ) );
		}
		$first    = self::best_variant( $variants );
		$shipping = self::cheapest_shipping( $ae_id, (string) $first['skuId'] );

		$variable = count( $variants ) > 1 && ! empty( $p['attributes'] );
		$product  = $variable ? new WC_Product_Variable() : new WC_Product_Simple();
		$title    = isset( $opts['title'] ) && '' !== trim( (string) $opts['title'] ) ? (string) $opts['title'] : (string) $p['title'];
		$status   = isset( $opts['status'] ) ? (string) $opts['status'] : (string) $cfg['import_status'];
		$product->set_name( wp_strip_all_tags( $title ) );
		$product->set_status( 'publish' === $status && current_user_can( 'publish_products' ) ? 'publish' : 'draft' );
		// The description is saved only after its images are copied into the media library.
		$description = ! empty( $cfg['import_description'] ) ? self::clean_description( (string) $p['description'] ) : '';
		if ( isset( $opts['specs'] ) && is_array( $opts['specs'] ) ) {
			$product->set_short_description( self::specs_list( $opts['specs'], 30 ) );
		} elseif ( ! empty( $cfg['import_specs'] ) ) {
			$product->set_short_description( self::specs_list( isset( $p['specs'] ) ? (array) $p['specs'] : array() ) );
		}
		$cats = isset( $opts['categories'] ) ? array_filter( array_map( 'absint', (array) $opts['categories'] ) ) : array();
		if ( ! $cats && ! empty( $cfg['import_category'] ) ) {
			$cats = array( (int) $cfg['import_category'] );
		}
		if ( $cats ) {
			$product->set_category_ids( $cats );
		}
		$pkg = isset( $p['package'] ) ? (array) $p['package'] : array();
		// AliExpress sends kg and cm; store them in the shop's own WooCommerce units.
		if ( ! empty( $pkg['weightKg'] ) ) {
			$product->set_weight( wc_format_decimal( wc_get_weight( (float) $pkg['weightKg'], get_option( 'woocommerce_weight_unit', 'kg' ), 'kg' ) ) );
		}
		foreach ( array(
			'lengthCm' => 'set_length',
			'widthCm'  => 'set_width',
			'heightCm' => 'set_height',
		) as $field => $setter ) {
			if ( ! empty( $pkg[ $field ] ) ) {
				$product->$setter( wc_format_decimal( wc_get_dimension( (float) $pkg[ $field ], get_option( 'woocommerce_dimension_unit', 'cm' ), 'cm' ) ) );
			}
		}

		Lafu_Lantern_Attributes::record( isset( $p['attributes'] ) ? (array) $p['attributes'] : array() );
		$plan = array(); // AliExpress attribute name => how the attribute map treats it.
		if ( $variable ) {
			$used = array();
			foreach ( (array) $p['attributes'] as $a ) {
				$values = self::used_values( (string) $a['name'], (array) $a['values'], $variants );
				if ( $values ) {
					$used[] = array(
						'name'   => (string) $a['name'],
						'values' => $values,
					);
				}
			}
			$attributes = array();
			foreach ( Lafu_Lantern_Attributes::resolve( $used, $variants ) as $i => $row ) {
				$plan[ $row['name'] ] = $row;
				$attribute            = new WC_Product_Attribute();
				if ( 'tax' === $row['mode'] ) {
					$ids = array();
					foreach ( $row['terms'] as $term ) {
						$ids[] = (int) $term->term_id;
					}
					$attribute->set_id( wc_attribute_taxonomy_id_by_name( $row['tax'] ) );
					$attribute->set_name( $row['tax'] );
					$attribute->set_options( array_values( array_unique( $ids ) ) );
				} else {
					$attribute->set_name( $row['name'] );
					foreach ( $used as $u ) {
						if ( $u['name'] === $row['name'] ) {
							$attribute->set_options( $u['values'] );
						}
					}
				}
				$attribute->set_position( (int) $i );
				$attribute->set_visible( true );
				$attribute->set_variation( true );
				$attributes[] = $attribute;
			}
			$product->set_attributes( $attributes );
		} else {
			self::apply_item( $product, $first, $shipping, $s );
		}

		$product_id = $product->save();
		if ( ! $product_id ) {
			return Lafu_Lantern_Api::error( 'save', __( 'WooCommerce could not save the product.', 'lafu-lantern' ) );
		}

		update_post_meta( $product_id, '_lantern_ae_id', $ae_id );
		update_post_meta( $product_id, '_lantern_ae_url', esc_url_raw( (string) $p['url'] ) );
		update_post_meta( $product_id, '_lantern_store', isset( $p['store'] ) ? (array) $p['store'] : array() );
		update_post_meta( $product_id, '_lantern_sync', '1' );
		update_post_meta( $product_id, '_lantern_source', 'lantern' );
		update_post_meta( $product_id, '_lantern_last_sync', time() );
		if ( $shipping ) {
			self::store_shipping( $product_id, $shipping );
		}
		if ( ! empty( $p['brand'] ) ) {
			update_post_meta( $product_id, '_lantern_brand', sanitize_text_field( (string) $p['brand'] ) );
		}

		$pick   = isset( $opts['images'] ) && is_array( $opts['images'] ) ? array_values( array_intersect( array_map( 'strval', $opts['images'] ), array_map( 'strval', (array) $p['images'] ) ) ) : array();
		$images = self::sideload_images( $pick ? $pick : array_slice( (array) $p['images'], 0, max( 1, (int) $cfg['import_images'] ) ), $product_id );
		if ( $images ) {
			set_post_thumbnail( $product_id, $images[0] );
			$fresh = wc_get_product( $product_id );
			$fresh->set_gallery_image_ids( array_slice( $images, 1 ) );
			$fresh->save();
		}
		if ( '' !== $description ) {
			self::localize_description( $product_id, $description );
		}

		if ( $variable ) {
			$by_url = array();
			foreach ( $variants as $v ) {
				$variation = new WC_Product_Variation();
				$variation->set_parent_id( $product_id );
				$attrs = array();
				foreach ( (array) $v['options'] as $name => $value ) {
					$row = isset( $plan[ (string) $name ] ) ? $plan[ (string) $name ] : null;
					if ( ! $row ) {
						continue; // Left out by the attribute map.
					}
					if ( 'tax' === $row['mode'] && isset( $row['terms'][ (string) $value ] ) ) {
						$attrs[ $row['tax'] ] = $row['terms'][ (string) $value ]->slug;
					} else {
						$attrs[ sanitize_title( (string) $name ) ] = (string) $value;
					}
				}
				$variation->set_attributes( $attrs );
				self::apply_item( $variation, $v, $shipping, $s );
				if ( ! empty( $v['image'] ) ) {
					if ( ! isset( $by_url[ $v['image'] ] ) ) {
						$ids                   = self::sideload_images( array( (string) $v['image'] ), $product_id );
						$by_url[ $v['image'] ] = $ids ? $ids[0] : 0;
					}
					if ( $by_url[ $v['image'] ] ) {
						$variation->set_image_id( $by_url[ $v['image'] ] );
					}
				}
				$variation_id = $variation->save();
				self::item_meta( $variation_id, $v );
				self::own_price( $variation_id, $v, $opts );
			}
			WC_Product_Variable::sync( $product_id );
		} else {
			self::item_meta( $product_id, $first );
			self::own_price( $product_id, $first, $opts );
		}
		wc_delete_product_transients( $product_id );
		$published = 'publish' === get_post_status( $product_id );
		Lafu_Lantern_Sync::log( $product_id, $published ? __( 'Imported from AliExpress and published.', 'lafu-lantern' ) : __( 'Imported from AliExpress as a draft.', 'lafu-lantern' ) );

		return array(
			'ok'        => true,
			'productId' => $product_id,
			'existing'  => false,
		);
	}

	/**
	 * Values of one attribute that the kept variants use, in AliExpress order.
	 *
	 * @param string $name     Attribute name.
	 * @param array  $values   All values.
	 * @param array  $variants Kept variants.
	 * @return string[]
	 */
	public static function used_values( $name, array $values, array $variants ) {
		$used = array();
		foreach ( $variants as $v ) {
			if ( isset( $v['options'][ $name ] ) ) {
				$used[ (string) $v['options'][ $name ] ] = true;
			}
		}
		$out = array();
		foreach ( $values as $value ) {
			if ( isset( $used[ (string) $value ] ) ) {
				$out[] = (string) $value;
			}
		}
		return $out;
	}

	/**
	 * One variant per option combination. AliExpress lists the same option once per warehouse
	 * ("Ships From"), which is not a shop attribute: keep the one in stock, then one shipping from
	 * the EU (faster, no customs duty), then the cheapest.
	 *
	 * @param array $variants Variants from the service.
	 * @return array
	 */
	public static function one_per_option( array $variants ) {
		$best = array();
		foreach ( $variants as $v ) {
			$options = isset( $v['options'] ) ? (array) $v['options'] : array();
			ksort( $options );
			$key = wp_json_encode( $options );
			if ( ! isset( $best[ $key ] ) || self::better( $v, $best[ $key ] ) ) {
				$best[ $key ] = $v;
			}
		}
		return array_values( $best );
	}

	/**
	 * Whether variant $a is a better pick than $b for the same options.
	 *
	 * @param array $a Variant.
	 * @param array $b Variant.
	 * @return bool
	 */
	private static function better( array $a, array $b ) {
		$a_stock = (int) $a['stock'] > 0;
		$b_stock = (int) $b['stock'] > 0;
		if ( $a_stock !== $b_stock ) {
			return $a_stock;
		}
		$a_eu = in_array( isset( $a['shipsFrom'] ) ? (string) $a['shipsFrom'] : 'CN', Lafu_Lantern_Pricing::EU, true );
		$b_eu = in_array( isset( $b['shipsFrom'] ) ? (string) $b['shipsFrom'] : 'CN', Lafu_Lantern_Pricing::EU, true );
		if ( $a_eu !== $b_eu ) {
			return $a_eu;
		}
		return (float) $a['price'] < (float) $b['price'];
	}

	/**
	 * Price, stock and identity of one item (simple product or variation).
	 *
	 * @param WC_Product $item     Product or variation.
	 * @param array      $v        Variant from the service.
	 * @param array      $shipping Cheapest shipping.
	 * @param array      $s        Pricing settings.
	 */
	public static function apply_item( $item, array $v, array $shipping, array $s ) {
		self::set_price( $item, self::target_price( $v, $shipping, $s ), $s );
		$item->set_manage_stock( true );
		$item->set_stock_quantity( max( 0, (int) $v['stock'] ) );
		$item->set_stock_status( (int) $v['stock'] > 0 ? 'instock' : 'outofstock' );
	}

	/**
	 * Shop price of a variant by the pricing rules.
	 *
	 * @param array $v        Variant (price, shipsFrom).
	 * @param array $shipping fee (below 0 = not known), shipsFrom.
	 * @param array $s        Pricing settings.
	 * @return float
	 */
	public static function target_price( array $v, array $shipping, array $s ) {
		$ships_from = ! empty( $v['shipsFrom'] ) ? (string) $v['shipsFrom'] : ( isset( $shipping['shipsFrom'] ) ? (string) $shipping['shipsFrom'] : 'CN' );
		$landed     = Lafu_Lantern_Pricing::landed_cost( (float) $v['price'], isset( $shipping['fee'] ) ? (float) $shipping['fee'] : 0, $ships_from, $s );
		return Lafu_Lantern_Pricing::price( $landed, $s );
	}

	/**
	 * Put a shop price on an item (with the compare-at price when used). Not saved.
	 *
	 * @param WC_Product $item  Product or variation.
	 * @param float      $price Shop price.
	 * @param array      $s     Pricing settings.
	 */
	public static function set_price( $item, $price, array $s ) {
		$compare = Lafu_Lantern_Pricing::compare_price( $price, $s );
		if ( $compare > $price ) {
			$item->set_regular_price( wc_format_decimal( $compare ) );
			$item->set_sale_price( wc_format_decimal( $price ) );
		} else {
			$item->set_regular_price( wc_format_decimal( $price ) );
			$item->set_sale_price( '' );
		}
	}

	/**
	 * Identity meta of one item.
	 *
	 * @param int   $item_id Post id.
	 * @param array $v       Variant.
	 */
	public static function item_meta( $item_id, array $v ) {
		update_post_meta( $item_id, '_lantern_sku_id', sanitize_text_field( (string) $v['skuId'] ) );
		update_post_meta( $item_id, '_lantern_sku_attr', sanitize_text_field( (string) $v['skuAttr'] ) );
		update_post_meta( $item_id, '_lantern_cost', (float) $v['price'] );
		update_post_meta( $item_id, '_lantern_ships_from', sanitize_text_field( (string) ( isset( $v['shipsFrom'] ) ? $v['shipsFrom'] : 'CN' ) ) );
	}

	/**
	 * The in-stock variant with the lowest price (or the first).
	 *
	 * @param array $variants Variants.
	 * @return array
	 */
	public static function best_variant( array $variants ) {
		$best = null;
		foreach ( $variants as $v ) {
			if ( (int) $v['stock'] > 0 && ( null === $best || (float) $v['price'] < (float) $best['price'] ) ) {
				$best = $v;
			}
		}
		return $best ? $best : (array) $variants[0];
	}

	/**
	 * Most description images copied into the media library per product.
	 */
	const DESCRIPTION_IMAGES = 20;

	/**
	 * Description images served from this shop, never from AliExpress: each image is copied into the
	 * media library and the copy is shown. Images that cannot be copied, tiny (tracking) images and
	 * any other element that loads from another site are removed, so a product page never makes a
	 * visitor's browser contact a third party.
	 *
	 * @param int    $product_id Product.
	 * @param string $html       Cleaned description from AliExpress.
	 */
	public static function localize_description( $product_id, $html ) {
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return;
		}
		$product->set_description( self::local_media_only( (string) $html, $product_id ) );
		$product->save();
	}

	/**
	 * Copy description images into the media library and drop everything else that loads remotely.
	 *
	 * @param string $html       Description HTML.
	 * @param int    $product_id Parent post for copied images.
	 * @return string
	 */
	public static function local_media_only( $html, $product_id ) {
		$copied = 0;
		$html   = preg_replace_callback(
			'#<img\b[^>]*>#i',
			static function ( $m ) use ( $product_id, &$copied ) {
				if ( ! preg_match( '#\ssrc\s*=\s*["\']([^"\']+)["\']#i', $m[0], $src ) ) {
					return '';
				}
				$url = (string) $src[1];
				if ( 0 === strpos( $url, '//' ) ) {
					$url = 'https:' . $url;
				}
				if ( self::is_local_url( $url ) ) {
					return $m[0];
				}
				foreach ( array( 'width', 'height' ) as $dim ) {
					if ( preg_match( '#\s' . $dim . '\s*=\s*["\']?(\d+)#i', $m[0], $size ) && (int) $size[1] <= 2 ) {
						return '';
					}
				}
				if ( $copied >= self::DESCRIPTION_IMAGES || ! wp_http_validate_url( $url ) ) {
					return '';
				}
				$id = self::attachment_for( $url );
				if ( ! $id ) {
					$ids = self::sideload_images( array( $url ), $product_id );
					$id  = $ids ? $ids[0] : 0;
				}
				if ( ! $id ) {
					return '';
				}
				++$copied;
				return (string) wp_get_attachment_image( $id, 'large', false, array( 'loading' => 'lazy' ) );
			},
			(string) $html
		);
		// Nothing else may load from another site: media, embeds and srcset candidates.
		$html = preg_replace( '#<(video|audio|picture|object|iframe)\b[^>]*>.*?</\1>#is', '', (string) $html );
		$html = preg_replace( '#<(source|track|embed|link)\b[^>]*>#i', '', (string) $html );
		return (string) $html;
	}

	/**
	 * Whether a URL is served by this site.
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	private static function is_local_url( $url ) {
		$host = wp_parse_url( $url, PHP_URL_HOST );
		return null === $host || false === $host || strtolower( (string) $host ) === strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	}

	/**
	 * An attachment already copied from this URL.
	 *
	 * @param string $url Source URL.
	 * @return int
	 */
	private static function attachment_for( $url ) {
		$ids = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_key'       => '_lantern_source_url', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'     => esc_url_raw( $url ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
		return $ids ? (int) $ids[0] : 0;
	}

	/**
	 * Description without scripts, styles or AliExpress tracking markup. Images stay until
	 * localize_description() copies them into the media library.
	 *
	 * @param string $html HTML from AliExpress.
	 * @return string
	 */
	public static function clean_description( $html ) {
		$html = preg_replace( '#<(script|style|iframe)[^>]*>.*?</\1>#is', '', $html );
		$html = preg_replace( '#\s(class|style|id|srcset|sizes|background|data-[a-z0-9-]+)="[^"]*"#i', '', (string) $html );
		$html = str_replace( 'src="//', 'src="https://', (string) $html );
		return wp_kses_post( (string) $html );
	}

	/**
	 * Whether a variant may be sold by this shop: an EU shop sells what ships from the EU or China
	 * (Lantern's rule: no other origins, their customs and delivery are unreliable).
	 *
	 * @param array $v Variant.
	 * @return bool
	 */
	public static function ships_ok( array $v ) {
		$to   = (string) Lafu_Lantern_Pricing::settings()['ship_to'];
		$from = strtoupper( isset( $v['shipsFrom'] ) ? (string) $v['shipsFrom'] : 'CN' );
		if ( ! in_array( $to, Lafu_Lantern_Pricing::EU, true ) ) {
			return true;
		}
		return 'CN' === $from || '' === $from || in_array( $from, Lafu_Lantern_Pricing::EU, true );
	}

	/**
	 * Rename option values chosen in the preview (e.g. "Large Mouse Pad Set" -> "With mouse pad").
	 *
	 * @param array $p        Product.
	 * @param array $variants Variants.
	 * @param array $rename   Option name => old value => new value.
	 * @return array Product and variants.
	 */
	public static function rename_options( array $p, array $variants, array $rename ) {
		$map = array();
		foreach ( $rename as $name => $values ) {
			foreach ( (array) $values as $old => $new ) {
				$new = trim( wp_strip_all_tags( (string) $new ) );
				if ( '' !== $new && (string) $old !== $new ) {
					$map[ (string) $name ][ (string) $old ] = mb_substr( $new, 0, 80 );
				}
			}
		}
		if ( ! $map ) {
			return array( $p, $variants );
		}
		foreach ( $variants as &$v ) {
			foreach ( (array) $v['options'] as $name => $value ) {
				if ( isset( $map[ $name ][ (string) $value ] ) ) {
					$v['options'][ $name ] = $map[ $name ][ (string) $value ];
				}
			}
		}
		unset( $v );
		foreach ( (array) $p['attributes'] as $i => $a ) {
			$name = (string) $a['name'];
			if ( isset( $map[ $name ] ) ) {
				$p['attributes'][ $i ]['values'] = array_map(
					static function ( $value ) use ( $map, $name ) {
						return isset( $map[ $name ][ (string) $value ] ) ? $map[ $name ][ (string) $value ] : $value;
					},
					(array) $a['values']
				);
			}
		}
		return array( $p, $variants );
	}

	/**
	 * A price typed in the preview: set it and lock it, so sync never overwrites it.
	 *
	 * @param int   $item_id Product or variation.
	 * @param array $v       Variant.
	 * @param array $opts    Import options.
	 */
	private static function own_price( $item_id, array $v, array $opts ) {
		$sku = (string) $v['skuId'];
		if ( empty( $opts['prices'][ $sku ] ) || (float) $opts['prices'][ $sku ] <= 0 ) {
			return;
		}
		$item = wc_get_product( $item_id );
		if ( ! $item ) {
			return;
		}
		$item->set_regular_price( wc_format_decimal( (float) $opts['prices'][ $sku ], wc_get_price_decimals() ) );
		$item->set_sale_price( '' );
		$item->save();
		update_post_meta( $item_id, '_lantern_lock_price', 'yes' );
	}

	/**
	 * Specifications as a short bullet list.
	 *
	 * @param array $specs name/value pairs.
	 * @param int   $max   Most rows to list.
	 * @return string
	 */
	public static function specs_list( array $specs, $max = 8 ) {
		$rows = array();
		foreach ( array_slice( $specs, 0, $max ) as $spec ) {
			if ( empty( $spec['name'] ) || empty( $spec['value'] ) ) {
				continue;
			}
			$rows[] = '<li>' . esc_html( $spec['name'] ) . ': ' . esc_html( $spec['value'] ) . '</li>';
		}
		return $rows ? '<ul>' . implode( '', $rows ) . '</ul>' : '';
	}

	/**
	 * Download images into the media library.
	 *
	 * @param array $urls       Image URLs.
	 * @param int   $product_id Parent post.
	 * @return int[] Attachment ids.
	 */
	public static function sideload_images( array $urls, $product_id ) {
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$ids = array();
		foreach ( $urls as $url ) {
			$url = esc_url_raw( (string) $url );
			if ( '' === $url ) {
				continue;
			}
			$id = media_sideload_image( $url, $product_id, null, 'id' );
			if ( ! is_wp_error( $id ) ) {
				update_post_meta( (int) $id, '_lantern_source_url', $url );
				$ids[] = (int) $id;
			}
		}
		return $ids;
	}

	/**
	 * Language for AliExpress texts (the shop's, when AliExpress has it).
	 *
	 * @return string
	 */
	public static function lang() {
		$lang = substr( (string) get_locale(), 0, 2 );
		return in_array( $lang, array( 'en', 'fr', 'de', 'es', 'it', 'pl', 'pt', 'nl', 'ru', 'tr', 'ko', 'ja', 'ar' ), true ) ? $lang : 'en';
	}
}
