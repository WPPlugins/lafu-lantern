<?php
/**
 * "Lantern" tab in the WooCommerce product data box: the AliExpress source, sync switches for this
 * product, shipping, every variant with cost and margin, and swapping the supplier.
 *
 * @package Lafu_Lantern
 */

defined( 'ABSPATH' ) || exit;

/**
 * Product edit screen.
 */
class Lafu_Lantern_Product_Tab {

	const KEEP_STOCK = '_lantern_keep_stock';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'woocommerce_product_data_tabs', array( __CLASS__, 'tab' ) );
		add_action( 'woocommerce_product_data_panels', array( __CLASS__, 'panel' ) );
		add_action( 'woocommerce_process_product_meta', array( __CLASS__, 'save' ), 20 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/**
	 * Add the tab.
	 *
	 * @param array $tabs Tabs.
	 * @return array
	 */
	public static function tab( $tabs ) {
		$tabs['lafu_lantern'] = array(
			'label'    => __( 'Lantern', 'lafu-lantern' ),
			'target'   => 'lafu_lantern_product_data',
			'class'    => array(),
			'priority' => 75,
		);
		return $tabs;
	}

	/**
	 * Styles and script on the product edit screen only.
	 *
	 * @param string $hook Screen hook.
	 */
	public static function assets( $hook ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'product' !== $screen->id || ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		wp_enqueue_style( 'lafu-lantern-product', plugins_url( 'assets/product.css', LAFU_LANTERN_FILE ), array(), LAFU_LANTERN_VERSION );
		wp_enqueue_script( 'lafu-lantern-product', plugins_url( 'assets/product.js', LAFU_LANTERN_FILE ), array( 'wp-i18n' ), LAFU_LANTERN_VERSION, true );
		wp_set_script_translations( 'lafu-lantern-product', 'lafu-lantern', plugin_dir_path( LAFU_LANTERN_FILE ) . 'languages' );
		wp_localize_script(
			'lafu-lantern-product',
			'lafuLanternProduct',
			array(
				'rest'     => esc_url_raw( rest_url( 'lafu-lantern/v1' ) ),
				'nonce'    => wp_create_nonce( 'wp_rest' ),
				'currency' => get_woocommerce_currency(),
				'locale'   => str_replace( '_', '-', get_user_locale() ),
			)
		);
	}

	/**
	 * Days ago / date text.
	 *
	 * @param int $time Unix time.
	 * @return string
	 */
	private static function when( $time ) {
		if ( $time <= 0 ) {
			return __( 'never', 'lafu-lantern' );
		}
		/* translators: %s: time, e.g. "2 hours" */
		return sprintf( __( '%s ago', 'lafu-lantern' ), human_time_diff( $time ) );
	}

	/**
	 * The panel.
	 */
	public static function panel() {
		global $post;
		$id      = $post ? (int) $post->ID : 0;
		$product = $id ? wc_get_product( $id ) : null;
		$ae_id   = (string) get_post_meta( $id, '_lantern_ae_id', true );
		echo '<div id="lafu_lantern_product_data" class="panel woocommerce_options_panel hidden lafu-ln-pt" data-product="' . (int) $id . '">';
		wp_nonce_field( 'lafu_lantern_product_tab', 'lafu_lantern_product_tab_nonce' );
		if ( '' === $ae_id || ! $product ) {
			echo '<div class="lafu-ln-pt__sec"><p class="lafu-ln-pt__lead">' . esc_html__( 'This product is not linked to AliExpress.', 'lafu-lantern' ) . '</p>';
			self::relink_form( __( 'Link to an AliExpress product', 'lafu-lantern' ), __( 'Link it', 'lafu-lantern' ) );
			echo '</div></div>';
			return;
		}
		$url       = (string) get_post_meta( $id, '_lantern_ae_url', true );
		$url       = '' !== $url ? $url : 'https://www.aliexpress.com/item/' . $ae_id . '.html';
		$store     = (array) get_post_meta( $id, '_lantern_store', true );
		$last      = (int) get_post_meta( $id, '_lantern_last_sync', true );
		$sync      = '0' !== (string) get_post_meta( $id, '_lantern_sync', true );
		$keep      = 'yes' === get_post_meta( $id, self::KEEP_STOCK, true );
		$items     = $product->is_type( 'variable' ) ? array_map( 'wc_get_product', $product->get_children() ) : array( $product );
		$items     = array_values( array_filter( $items ) );
		$locked    = array_filter(
			$items,
			static function ( $item ) {
				return 'yes' === get_post_meta( $item->get_id(), '_lantern_lock_price', true );
			}
		);
		$all_lock  = $items && count( $locked ) === count( $items );
		$ship_code = (string) get_post_meta( $id, '_lantern_ship_code', true );
		$ship_fee  = get_post_meta( $id, '_lantern_ship_cost', true );
		$ship_days = (array) get_post_meta( $id, '_lantern_ship_days', true );
		$global    = Lafu_Lantern_Sync::settings();
		$source    = (string) get_post_meta( $id, '_lantern_source', true );

		// Source.
		echo '<div class="lafu-ln-pt__sec lafu-ln-pt__source">';
		echo '<dl class="lafu-ln-pt__facts">';
		echo '<div><dt>' . esc_html__( 'AliExpress product', 'lafu-lantern' ) . '</dt><dd><a href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $ae_id ) . ' ↗</a></dd></div>';
		if ( ! empty( $store['name'] ) ) {
			$store_link = ! empty( $store['url'] ) ? '<a href="' . esc_url( (string) $store['url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( (string) $store['name'] ) . ' ↗</a>' : esc_html( (string) $store['name'] );
			echo '<div><dt>' . esc_html__( 'Seller', 'lafu-lantern' ) . '</dt><dd>' . wp_kses_post( $store_link ) . '</dd></div>';
		}
		echo '<div><dt>' . esc_html__( 'Last sync', 'lafu-lantern' ) . '</dt><dd data-lafu-ln-pt-last>' . esc_html( self::when( $last ) ) . '</dd></div>';
		if ( in_array( $source, array( 'alinext', 'alidropship' ), true ) ) {
			echo '<div><dt>' . esc_html__( 'Moved from', 'lafu-lantern' ) . '</dt><dd>' . esc_html( 'alinext' === $source ? 'AliNext' : 'AliDropship' ) . '</dd></div>';
		}
		echo '</dl>';
		echo '<p class="lafu-ln-pt__actions"><button type="button" class="button" data-lafu-ln-pt-sync>' . esc_html__( 'Sync now', 'lafu-lantern' ) . '</button> <span class="lafu-ln-pt__status" role="status" aria-live="polite"></span></p>';
		echo '</div>';

		// This product.
		echo '<div class="lafu-ln-pt__sec"><h4>' . esc_html__( 'This product', 'lafu-lantern' ) . '</h4>';
		self::check( 'lafu_ln_sync', $sync, __( 'Sync with AliExpress', 'lafu-lantern' ), __( 'Off: Lantern leaves this product alone.', 'lafu-lantern' ) );
		self::check( 'lafu_ln_keep_price', $all_lock, __( 'Keep my prices', 'lafu-lantern' ), __( 'Prices never change from sync. Single variants can be locked below.', 'lafu-lantern' ) );
		self::check( 'lafu_ln_keep_stock', $keep, __( 'Keep my stock', 'lafu-lantern' ), __( 'Stock never changes from sync, e.g. while you sell your own units.', 'lafu-lantern' ) );
		$off = array();
		if ( empty( $global['sync_stock'] ) ) {
			$off[] = __( 'Stock sync is off in the settings.', 'lafu-lantern' );
		}
		if ( empty( $global['update_price'] ) ) {
			$off[] = __( 'Price sync is off in the settings.', 'lafu-lantern' );
		}
		if ( $off ) {
			echo '<p class="lafu-ln-pt__note">' . esc_html( implode( ' ', $off ) ) . '</p>';
		}
		echo '</div>';

		// Shipping.
		echo '<div class="lafu-ln-pt__sec"><h4>' . esc_html__( 'Shipping from AliExpress', 'lafu-lantern' ) . '</h4>';
		echo '<input type="hidden" name="lafu_ln_ship" value="" data-lafu-ln-pt-ship-input>';
		if ( '' !== $ship_code ) {
			$days = ! empty( $ship_days['max'] ) ? sprintf( /* translators: 1: fewest days, 2: most days */ __( '%1$d–%2$d days', 'lafu-lantern' ), (int) $ship_days['min'], (int) $ship_days['max'] ) : '';
			echo '<p data-lafu-ln-pt-ship-now>' . wp_kses_post( implode( ' · ', array_filter( array( esc_html( $ship_code ), '' !== (string) $ship_fee ? wc_price( (float) $ship_fee ) : '', esc_html( $days ) ) ) ) ) . '</p>';
		} else {
			echo '<p data-lafu-ln-pt-ship-now>' . esc_html__( 'The rule from your order settings picks it.', 'lafu-lantern' ) . '</p>';
		}
		echo '<p><button type="button" class="button" data-lafu-ln-pt-ship>' . esc_html__( 'See shipping options', 'lafu-lantern' ) . '</button></p><div data-lafu-ln-pt-ship-list></div>';
		echo '</div>';

		// Variants.
		echo '<div class="lafu-ln-pt__sec"><h4>' . esc_html( $product->is_type( 'variable' ) ? __( 'Variants', 'lafu-lantern' ) : __( 'Price and stock', 'lafu-lantern' ) ) . '</h4>';
		echo '<div class="lafu-ln-pt__scroll"><table class="widefat striped lafu-ln-pt__table"><thead><tr>';
		foreach ( array( __( 'Variant', 'lafu-lantern' ), __( 'Your price', 'lafu-lantern' ), __( 'Cost', 'lafu-lantern' ), __( 'Margin', 'lafu-lantern' ), __( 'Stock', 'lafu-lantern' ), __( 'Lock price', 'lafu-lantern' ) ) as $h ) {
			echo '<th scope="col">' . esc_html( $h ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $items as $item ) {
			$iid    = $item->get_id();
			$price  = (float) $item->get_price( 'edit' );
			$cost   = (float) get_post_meta( $iid, '_lantern_cost', true );
			$cost   = $cost > 0 ? Lafu_Lantern_Pricing::landed_cost( $cost, '' === (string) $ship_fee ? -1 : (float) $ship_fee, (string) get_post_meta( $iid, '_lantern_ships_from', true ) ) : 0;
			$margin = $cost > 0 ? Lafu_Lantern_Pricing::margin( $price, $cost ) : null;
			$held   = get_post_meta( $iid, '_lantern_price_held', true );
			$name   = $item->is_type( 'variation' ) ? wc_get_formatted_variation( $item, true, false, false ) : __( 'Standard', 'lafu-lantern' );
			$sku    = (string) get_post_meta( $iid, '_lantern_sku_id', true );
			echo '<tr><td>' . esc_html( $name );
			echo '<small class="lafu-ln-pt__sku">' . esc_html( '' !== $sku ? sprintf( /* translators: %s: AliExpress variant id */ __( 'AliExpress variant %s', 'lafu-lantern' ), $sku ) : __( 'No AliExpress variant yet, matched on the next sync', 'lafu-lantern' ) ) . '</small>';
			if ( is_array( $held ) && ! empty( $held['new'] ) && ! empty( $held['kind'] ) ) {
				/* translators: 1: price now, 2: new price */
				echo '<small class="lafu-ln-pt__held">' . esc_html( sprintf( __( 'Price held: would change %1$s → %2$s. Sync now takes the new price.', 'lafu-lantern' ), wc_format_decimal( $held['old'], 2 ), wc_format_decimal( $held['new'], 2 ) ) ) . '</small>';
			} elseif ( is_array( $held ) && ! empty( $held['new'] ) ) {
				/* translators: 1: old cost, 2: new cost */
				echo '<small class="lafu-ln-pt__held">' . esc_html( sprintf( __( 'Price held: AliExpress cost %1$s → %2$s. Sync now takes the new price.', 'lafu-lantern' ), wc_format_decimal( $held['old'], 2 ), wc_format_decimal( $held['new'], 2 ) ) ) . '</small>';
			}
			echo '</td><td>' . wp_kses_post( wc_price( $price ) ) . '</td><td>' . ( $cost > 0 ? wp_kses_post( wc_price( $cost ) ) : '–' ) . '</td>';
			echo '<td class="' . ( null !== $margin && $margin < 15 ? 'lafu-ln-pt__low' : '' ) . '">' . esc_html( null !== $margin ? $margin . ' %' : '–' ) . '</td>';
			echo '<td>' . esc_html( null !== $item->get_stock_quantity() ? (string) $item->get_stock_quantity() : ( 'instock' === $item->get_stock_status() ? '✓' : '0' ) ) . '</td>';
			echo '<td><input type="checkbox" name="lafu_ln_lock[' . (int) $iid . ']" value="1" ' . checked( 'yes' === get_post_meta( $iid, '_lantern_lock_price', true ), true, false ) . ' aria-label="' . esc_attr__( 'Lock price', 'lafu-lantern' ) . '"></td></tr>';
		}
		echo '</tbody></table></div>';
		echo '<p class="lafu-ln-pt__note">' . esc_html__( 'Cost is what AliExpress charges you: the price at the last sync with shipping, VAT and duty as set in Pricing. Margin is what is left of your price after your own VAT and that cost.', 'lafu-lantern' ) . '</p>';
		echo '</div>';

		// Swap supplier.
		echo '<div class="lafu-ln-pt__sec"><h4>' . esc_html__( 'Change supplier', 'lafu-lantern' ) . '</h4>';
		echo '<p class="lafu-ln-pt__note">' . esc_html__( 'Seller gone or too expensive? Link this product to another AliExpress product. Title, description, images, reviews and sales stay. Every variant must match, or nothing changes. Open orders get a note and order from the new seller.', 'lafu-lantern' ) . '</p>';
		self::relink_form( __( 'New AliExpress product link', 'lafu-lantern' ), __( 'Change supplier', 'lafu-lantern' ) );
		echo '</div>';
		echo '</div>';
	}

	/**
	 * Switch row.
	 *
	 * @param string $name    Field.
	 * @param bool   $checked On.
	 * @param string $label   Label.
	 * @param string $hint    Hint.
	 */
	private static function check( $name, $checked, $label, $hint ) {
		echo '<label class="lafu-ln-pt__check"><input type="checkbox" name="' . esc_attr( $name ) . '" value="1" ' . checked( $checked, true, false ) . '><span><strong>' . esc_html( $label ) . '</strong><small>' . esc_html( $hint ) . '</small></span></label>';
	}

	/**
	 * Link / relink field.
	 *
	 * @param string $label  Field label.
	 * @param string $button Button text.
	 */
	private static function relink_form( $label, $button ) {
		echo '<div class="lafu-ln-pt__relink"><label><span>' . esc_html( $label ) . '</span><input type="url" placeholder="https://www.aliexpress.com/item/…" data-lafu-ln-pt-url></label> <button type="button" class="button" data-lafu-ln-pt-relink>' . esc_html( $button ) . '</button></div><p class="lafu-ln-pt__status" data-lafu-ln-pt-relink-status role="status" aria-live="polite"></p>';
	}

	/**
	 * Save the switches, locks and the chosen shipping.
	 *
	 * @param int $id Product id.
	 */
	public static function save( $id ) {
		if ( ! isset( $_POST['lafu_lantern_product_tab_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['lafu_lantern_product_tab_nonce'] ) ), 'lafu_lantern_product_tab' ) ) {
			return;
		}
		if ( '' === (string) get_post_meta( $id, '_lantern_ae_id', true ) || ! current_user_can( 'edit_post', $id ) ) {
			return;
		}
		update_post_meta( $id, '_lantern_sync', empty( $_POST['lafu_ln_sync'] ) ? '0' : '1' );
		if ( empty( $_POST['lafu_ln_keep_stock'] ) ) {
			delete_post_meta( $id, self::KEEP_STOCK );
		} else {
			update_post_meta( $id, self::KEEP_STOCK, 'yes' );
		}
		$product = wc_get_product( $id );
		$items   = $product ? ( $product->is_type( 'variable' ) ? $product->get_children() : array( $id ) ) : array();
		$locks   = isset( $_POST['lafu_ln_lock'] ) && is_array( $_POST['lafu_ln_lock'] ) ? array_map( 'absint', array_keys( map_deep( wp_unslash( $_POST['lafu_ln_lock'] ), 'sanitize_text_field' ) ) ) : array();
		$all     = ! empty( $_POST['lafu_ln_keep_price'] );
		foreach ( $items as $item_id ) {
			if ( $all || in_array( (int) $item_id, $locks, true ) ) {
				update_post_meta( (int) $item_id, '_lantern_lock_price', 'yes' );
			} else {
				delete_post_meta( (int) $item_id, '_lantern_lock_price' );
			}
		}
		if ( ! empty( $_POST['lafu_ln_ship'] ) ) {
			$ship = json_decode( sanitize_text_field( wp_unslash( $_POST['lafu_ln_ship'] ) ), true );
			if ( is_array( $ship ) && ! empty( $ship['code'] ) ) {
				update_post_meta( $id, '_lantern_ship_code', sanitize_text_field( (string) $ship['code'] ) );
				update_post_meta( $id, '_lantern_ship_cost', (float) ( isset( $ship['fee'] ) ? $ship['fee'] : 0 ) );
				update_post_meta( $id, '_lantern_ship_checked', time() );
				update_post_meta(
					$id,
					'_lantern_ship_days',
					array(
						'min' => (int) ( isset( $ship['minDays'] ) ? $ship['minDays'] : 0 ),
						'max' => (int) ( isset( $ship['maxDays'] ) ? $ship['maxDays'] : 0 ),
					)
				);
			}
		}
	}

	/**
	 * Link a product to another AliExpress product, keeping everything the shop made.
	 *
	 * @param int    $id  Product id.
	 * @param string $raw AliExpress link or id.
	 * @return array ok + message, or an error.
	 */
	public static function relink( $id, $raw ) {
		$product = wc_get_product( $id );
		$ae_id   = Lafu_Lantern_Rest::ae_id( $raw );
		if ( ! $product || '' === $ae_id ) {
			return Lafu_Lantern_Api::error( 'bad_request', __( 'Paste an AliExpress product link.', 'lafu-lantern' ) );
		}
		$other = Lafu_Lantern_Importer::find( $ae_id );
		if ( $other && (int) $other !== (int) $id ) {
			/* translators: %d: product id */
			return Lafu_Lantern_Api::error( 'duplicate', sprintf( __( 'That AliExpress product is already linked to product #%d.', 'lafu-lantern' ), $other ) );
		}
		$s      = Lafu_Lantern_Pricing::settings();
		$answer = Lafu_Lantern_Api::call(
			'product',
			array(
				'id'      => $ae_id,
				'country' => $s['ship_to'],
				'lang'    => Lafu_Lantern_Importer::lang(),
			)
		);
		if ( empty( $answer['ok'] ) ) {
			return $answer;
		}
		$p     = (array) $answer['product'];
		$items = $product->is_type( 'variable' ) ? array_map( 'wc_get_product', $product->get_children() ) : array( $product );
		$plan  = array();
		$miss  = array();
		foreach ( array_filter( $items ) as $item ) {
			$v = self::match( $item, (array) $p['variants'], count( $items ) );
			if ( $v ) {
				$plan[ $item->get_id() ] = $v;
			} else {
				$miss[] = $item->is_type( 'variation' ) ? wc_get_formatted_variation( $item, true, false, false ) : $item->get_name();
			}
		}
		if ( $miss ) {
			/* translators: %s: variant names */
			return Lafu_Lantern_Api::error( 'no_match', sprintf( __( 'Nothing was changed: the new product has no match for %s. Pick a product that has every variant.', 'lafu-lantern' ), implode( ', ', $miss ) ) );
		}
		$old_store = (array) get_post_meta( $id, '_lantern_store', true );
		$old_id    = (string) get_post_meta( $id, '_lantern_ae_id', true );
		update_post_meta( $id, '_lantern_ae_id', $ae_id );
		update_post_meta( $id, '_lantern_ae_url', esc_url_raw( (string) $p['url'] ) );
		update_post_meta( $id, '_lantern_store', isset( $p['store'] ) ? (array) $p['store'] : array() );
		if ( '' === (string) get_post_meta( $id, '_lantern_sync', true ) ) {
			update_post_meta( $id, '_lantern_sync', '1' );
		}
		if ( '' === (string) get_post_meta( $id, '_lantern_source', true ) ) {
			update_post_meta( $id, '_lantern_source', 'linked' );
		}
		delete_post_meta( $id, '_lantern_ship_code' );
		foreach ( $plan as $item_id => $v ) {
			Lafu_Lantern_Importer::item_meta( (int) $item_id, $v );
			delete_post_meta( (int) $item_id, '_lantern_price_held' );
		}
		$store = isset( $p['store']['name'] ) ? (string) $p['store']['name'] : $ae_id;
		if ( '' !== $old_id ) {
			self::note_orders( $id, $store, $ae_id );
		}
		/* translators: 1: old seller, 2: new seller */
		Lafu_Lantern_Sync::log( $id, sprintf( __( 'Supplier changed from %1$s to %2$s.', 'lafu-lantern' ), ! empty( $old_store['name'] ) ? (string) $old_store['name'] : $old_id, $store ) );
		Lafu_Lantern_Sync::sync_product( $id ); // Stock and prices from the new seller, with the usual price-jump guard.
		return array(
			'ok'      => true,
			/* translators: 1: seller, 2: number of variants */
			'message' => sprintf( _n( 'Now sold from %1$s: %2$d variant matched. Reloading…', 'Now sold from %1$s: all %2$d variants matched. Reloading…', count( $plan ), 'lafu-lantern' ), $store, count( $plan ) ),
		);
	}

	/**
	 * The new product's variant for one of ours: same options, ignoring "1pc", case, dashes and spaces.
	 *
	 * @param WC_Product $item     Product or variation.
	 * @param array      $variants New AliExpress variants.
	 * @param int        $count    How many items the product has.
	 * @return array|null
	 */
	private static function match( $item, array $variants, $count ) {
		$sku = Lafu_Lantern_Sync::match_variant( $item, $variants, $count );
		foreach ( $variants as $v ) {
			if ( '' !== $sku && (string) $v['skuId'] === $sku ) {
				return $v;
			}
		}
		if ( ! $item->is_type( 'variation' ) ) {
			return null;
		}
		$key  = static function ( array $values ) {
			$out = array();
			foreach ( $values as $value ) {
				$value = strtolower( (string) $value );
				$value = preg_replace( '/^\s*\d+\s*(pcs?|pieces?|kpl|st)\b/', '', $value );
				$out[] = preg_replace( '/[^a-z0-9]+/', '', $value );
			}
			sort( $out );
			return implode( '|', $out );
		};
		$mine = $key( array_values( array_filter( (array) $item->get_attributes() ) ) );
		$hits = array();
		foreach ( $variants as $v ) {
			if ( $key( array_values( (array) $v['options'] ) ) === $mine ) {
				$hits[] = $v;
			}
		}
		return 1 === count( $hits ) ? $hits[0] : null;
	}

	/**
	 * Note the change on open orders that still have this product to order.
	 *
	 * @param int    $id    Product id.
	 * @param string $store New seller.
	 * @param string $ae_id New AliExpress product.
	 */
	private static function note_orders( $id, $store, $ae_id ) {
		$orders = wc_get_orders(
			array(
				'type'         => 'shop_order',
				'status'       => array( 'processing', 'on-hold' ),
				'limit'        => 200,
				'date_created' => '>' . ( time() - 60 * DAY_IN_SECONDS ),
			)
		);
		foreach ( $orders as $order ) {
			foreach ( Lafu_Lantern_Orders::pending_items( $order ) as $i ) {
				if ( (int) $i['productId'] === (int) $id ) {
					/* translators: 1: item, 2: seller, 3: AliExpress product id */
					$order->add_order_note( sprintf( __( 'Lantern: supplier changed for "%1$s" to %2$s (AliExpress %3$s). It will be ordered from the new supplier.', 'lafu-lantern' ), $i['name'], $store, $ae_id ) );
				}
			}
		}
	}
}
