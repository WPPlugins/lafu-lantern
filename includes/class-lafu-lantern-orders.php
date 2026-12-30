<?php
/**
 * Paid WooCommerce orders -> AliExpress orders.
 *
 * @package Lafu_Lantern
 */

defined( 'ABSPATH' ) || exit;

/**
 * An order goes to AliExpress when the merchant presses "Order on AliExpress" (order screen, the
 * Lantern Orders view or the bulk action), or by itself when it is paid and auto-ordering is on.
 * The customer's address goes with it; the merchant pays the AliExpress order in their own
 * AliExpress account. The AliExpress order number is stored on each item (`_lantern_ae_order_id`);
 * Lafu_Lantern_Tracking follows it from there.
 */
class Lafu_Lantern_Orders {

	const AUTO_HOOK  = 'lafu_lantern_auto_order';
	const ERROR_META = '_lantern_order_error';
	const PAY_URL    = 'https://www.aliexpress.com/p/order/index.html';
	const BULK       = 'lafu_lantern_order';
	const LOCK       = 'lafu_lantern_lock_';
	const UNKNOWN    = '_lantern_order_unknown';
	const TAX_META   = '_lantern_tax_id';
	const TRIES      = '_lantern_order_tries';

	/**
	 * Waits before the automatic order tries again after AliExpress said "busy" (rate limit).
	 * After the last one the order stops and the shop is told: never an endless loop.
	 */
	const RETRY_DELAYS = array( 600, 1800, 7200 );

	/**
	 * Shipping that costs this much more than when the product was checked stops a retry.
	 */
	const SHIP_RISE = 0.5;
	/**
	 * Countries where AliExpress needs the customer's tax ID to ship (Brazil CPF/CNPJ, Chile RUT).
	 */
	const TAX_REQUIRED = array( 'BR', 'CL' );
	/**
	 * Countries where a tax or customs ID helps customs (Mexico RFC/CURP, South Korea personal customs code).
	 */
	const TAX_OPTIONAL = array( 'MX', 'KR' );

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'meta_box' ), 20, 2 );
		add_action( 'woocommerce_order_status_processing', array( __CLASS__, 'maybe_auto_order' ) );
		add_action( self::AUTO_HOOK, array( __CLASS__, 'auto_order' ) );
		foreach ( array( 'woocommerce_page_wc-orders', 'edit-shop_order' ) as $screen ) {
			add_filter( 'bulk_actions-' . $screen, array( __CLASS__, 'bulk_actions' ) );
			add_filter( 'handle_bulk_actions-' . $screen, array( __CLASS__, 'handle_bulk' ), 10, 3 );
		}
		add_filter( 'manage_woocommerce_page_wc-orders_columns', array( __CLASS__, 'columns' ), 20 );
		add_action( 'manage_woocommerce_page_wc-orders_custom_column', array( __CLASS__, 'column' ), 10, 2 );
		add_filter( 'manage_edit-shop_order_columns', array( __CLASS__, 'columns' ), 20 );
		add_action( 'manage_shop_order_posts_custom_column', array( __CLASS__, 'column' ), 10, 2 );
		add_action( 'admin_notices', array( __CLASS__, 'bulk_notice' ) );
	}

	/**
	 * Lantern items of an order: item id => product data needed for ordering.
	 *
	 * @param WC_Order $order Order.
	 * @return array
	 */
	public static function lantern_items( $order ) {
		$items = array();
		foreach ( $order->get_items() as $item_id => $item ) {
			if ( ! $item instanceof WC_Order_Item_Product ) {
				continue;
			}
			$product_id = $item->get_product_id();
			$ae_id      = (string) get_post_meta( $product_id, '_lantern_ae_id', true );
			if ( '' === $ae_id ) {
				continue;
			}
			$source            = $item->get_variation_id() ? $item->get_variation_id() : $product_id;
			$items[ $item_id ] = array(
				'name'      => $item->get_name(),
				'quantity'  => (int) $item->get_quantity(),
				'productId' => $product_id,
				'aeId'      => $ae_id,
				'skuId'     => (string) get_post_meta( $source, '_lantern_sku_id', true ),
				'skuAttr'   => (string) get_post_meta( $source, '_lantern_sku_attr', true ),
				'shipCode'  => (string) get_post_meta( $product_id, '_lantern_ship_code', true ),
				'shipCost'  => (string) get_post_meta( $product_id, '_lantern_ship_cost', true ),
				'aeOrderId' => (string) $item->get_meta( '_lantern_ae_order_id' ),
				'variation' => (bool) $item->get_variation_id(),
				'tracking'  => (array) $item->get_meta( '_lantern_tracking' ),
			);
		}
		return $items;
	}

	/**
	 * Items not sent to AliExpress yet.
	 *
	 * @param WC_Order $order Order.
	 * @return array
	 */
	public static function pending_items( $order ) {
		return array_filter(
			self::lantern_items( $order ),
			static function ( $i ) {
				return '' === $i['aeOrderId'];
			}
		);
	}

	/**
	 * Show the box on orders that contain AliExpress products.
	 *
	 * @param string $screen        Screen id.
	 * @param mixed  $post_or_order Post or order.
	 */
	public static function meta_box( $screen, $post_or_order = null ) {
		$order = $post_or_order instanceof WC_Order ? $post_or_order : ( $post_or_order instanceof WP_Post ? wc_get_order( $post_or_order->ID ) : null );
		if ( ! $order || ! self::lantern_items( $order ) ) {
			return;
		}
		$screen_id = function_exists( 'wc_get_page_screen_id' ) ? wc_get_page_screen_id( 'shop-order' ) : 'shop_order';
		add_meta_box( 'lafu-lantern-order', __( 'AliExpress (LAFU Lantern)', 'lafu-lantern' ), array( __CLASS__, 'render_box' ), $screen_id, 'side', 'high' );
	}

	/**
	 * Box content: pending items with a shipping choice and the order button, then every AliExpress
	 * order with its stage, payment link and parcels.
	 *
	 * @param mixed $post_or_order Post or order.
	 */
	public static function render_box( $post_or_order ) {
		$order = $post_or_order instanceof WC_Order ? $post_or_order : wc_get_order( $post_or_order->ID );
		if ( ! $order ) {
			return;
		}
		$pending = self::pending_items( $order );
		$error   = (string) $order->get_meta( self::ERROR_META );
		echo '<div class="lafu-ln-orderbox" data-order="' . esc_attr( (string) $order->get_id() ) . '">';
		if ( '' !== $error && $pending ) {
			echo '<p class="lafu-ln-orderbox__error" role="alert">' . esc_html( $error ) . '</p>';
		}
		if ( '' !== (string) $order->get_meta( self::UNKNOWN ) && $pending ) {
			echo '<p><a class="button" href="' . esc_url( self::PAY_URL ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Check your AliExpress orders', 'lafu-lantern' ) . '</a> ';
			echo '<button type="button" class="button lafu-ln-unknown-clear">' . esc_html__( 'Not ordered, try again', 'lafu-lantern' ) . '</button></p>';
		}
		if ( $pending ) {
			$address = self::address( $order );
			if ( in_array( $address['country'], array_merge( self::TAX_REQUIRED, self::TAX_OPTIONAL ), true ) ) {
				$required = in_array( $address['country'], self::TAX_REQUIRED, true );
				echo '<p class="lafu-ln-orderbox__tax"><label for="lafu-ln-tax">' . esc_html( $required ? __( 'Customer tax ID (required in this country)', 'lafu-lantern' ) : __( 'Customer tax or customs ID (helps customs)', 'lafu-lantern' ) ) . '</label>';
				echo '<input type="text" id="lafu-ln-tax" class="lafu-ln-tax widefat" maxlength="40" autocomplete="off" value="' . esc_attr( $address['taxNumber'] ) . '"></p>';
			}
			$problems = self::address_problems( $address );
			if ( $problems ) {
				echo '<ul class="lafu-ln-orderbox__problems" role="alert">';
				foreach ( $problems as $problem ) {
					echo '<li>' . esc_html( $problem ) . '</li>';
				}
				echo '</ul>';
			}
			echo '<ul class="lafu-ln-orderbox__items">';
			foreach ( $pending as $item_id => $i ) {
				echo '<li data-item="' . esc_attr( (string) $item_id ) . '" data-ae="' . esc_attr( $i['aeId'] ) . '" data-sku="' . esc_attr( $i['skuId'] ) . '" data-qty="' . esc_attr( (string) $i['quantity'] ) . '">';
				echo '<strong>' . esc_html( $i['quantity'] . ' × ' . $i['name'] ) . '</strong>';
				if ( '' === $i['skuAttr'] && $i['variation'] ) {
					echo '<span class="lafu-ln-orderbox__warn">' . esc_html__( 'This item has no AliExpress variant. Re-import the product.', 'lafu-lantern' ) . '</span>';
				} else {
					echo '<label class="screen-reader-text" for="lafu-ln-ship-' . esc_attr( (string) $item_id ) . '">' . esc_html__( 'Shipping method', 'lafu-lantern' ) . '</label>';
					echo '<select class="lafu-ln-ship" id="lafu-ln-ship-' . esc_attr( (string) $item_id ) . '" data-default="' . esc_attr( $i['shipCode'] ) . '"><option value="">' . esc_html__( 'Loading shipping methods…', 'lafu-lantern' ) . '</option></select>';
				}
				echo '</li>';
			}
			echo '</ul>';
			if ( $order->is_paid() && '' === (string) $order->get_meta( self::UNKNOWN ) ) {
				echo '<button type="button" class="button button-primary lafu-ln-place">' . esc_html__( 'Order on AliExpress', 'lafu-lantern' ) . '</button>';
				echo '<p class="description">' . esc_html__( 'Places the order with your AliExpress account and the customer\'s address. You pay AliExpress as usual.', 'lafu-lantern' ) . '</p>';
			} else {
				echo '<p class="description">' . esc_html__( 'You can order on AliExpress once this order is paid.', 'lafu-lantern' ) . '</p>';
			}
		}
		$records = Lafu_Lantern_Tracking::records( $order );
		if ( $records ) {
			self::render_records( $records );
			echo '<button type="button" class="button lafu-ln-refresh">' . esc_html__( 'Check status now', 'lafu-lantern' ) . '</button>';
		}
		echo '<p class="lafu-ln-orderbox__status" role="status" aria-live="polite"></p>';
		echo '</div>';
	}

	/**
	 * AliExpress orders with stage, payment and parcels (order box and Orders view).
	 *
	 * @param array $records AliExpress order number => record.
	 */
	public static function render_records( array $records ) {
		$stages = self::stage_labels();
		$states = Lafu_Lantern_Tracking::state_labels();
		echo '<ul class="lafu-ln-aeorders">';
		foreach ( $records as $ae => $r ) {
			$stage = isset( $stages[ $r['stage'] ] ) ? $r['stage'] : '';
			echo '<li class="lafu-ln-aeorder">';
			echo '<span class="lafu-ln-pill lafu-ln-pill--' . esc_attr( '' !== $stage ? $stage : 'unknown' ) . '">' . esc_html( '' !== $stage ? $stages[ $stage ] : __( 'Not checked yet', 'lafu-lantern' ) ) . '</span> ';
			/* translators: %s: AliExpress order number */
			echo '<span class="lafu-ln-aeorder__no">' . esc_html( sprintf( __( 'AliExpress %s', 'lafu-lantern' ), (string) $ae ) ) . '</span>';
			if ( 'awaiting_payment' === $stage ) {
				$left = (int) $r['placedAt'] + (int) $r['payTimeout'] - time();
				echo '<br><a class="lafu-ln-aeorder__pay" href="' . esc_url( self::pay_url( (string) $ae ) ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Pay on AliExpress', 'lafu-lantern' ) . '</a>';
				if ( (int) $r['payTimeout'] > 0 && $left > 0 ) {
					/* translators: %s: time left, e.g. "2 hours" */
					echo ' <span class="lafu-ln-muted">' . esc_html( sprintf( __( 'closes in %s', 'lafu-lantern' ), human_time_diff( time(), time() + $left ) ) ) . '</span>';
				}
			}
			foreach ( (array) $r['parcels'] as $p ) {
				if ( '' === $p['number'] ) {
					continue;
				}
				$state = isset( $states[ $p['state'] ] ) ? $states[ $p['state'] ] : '';
				$by    = ! empty( $p['courier'] ) ? (string) $p['courier'] : ( isset( $p['carrier'] ) ? (string) $p['carrier'] : '' );
				echo '<br><a href="' . esc_url( Lafu_Lantern_Settings::tracking_url( (string) $p['number'], $by ) ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( (string) $p['number'] ) . '</a>';
				echo ' <a class="lafu-ln-muted" href="' . esc_url( Lafu_Lantern_Settings::tracking_url( (string) $p['number'], '', true ) ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'AliExpress view', 'lafu-lantern' ) . '</a>';
				echo ' <span class="lafu-ln-muted">' . esc_html( trim( ( '' !== $p['courier'] ? $p['courier'] : $p['carrier'] ) . ' · ' . $state, ' ·' ) ) . '</span>';
			}
			echo '</li>';
		}
		echo '</ul>';
	}

	/**
	 * The AliExpress page where one order is paid.
	 *
	 * @param string $ae AliExpress order number.
	 * @return string
	 */
	public static function pay_url( $ae ) {
		return 'https://www.aliexpress.com/p/order/detail.html?orderId=' . rawurlencode( $ae );
	}

	/**
	 * Labels of the AliExpress order stages.
	 *
	 * @return array
	 */
	public static function stage_labels() {
		return array(
			'awaiting_payment' => __( 'Waiting for your payment', 'lafu-lantern' ),
			'processing'       => __( 'Seller is preparing', 'lafu-lantern' ),
			'partly_shipped'   => __( 'Partly shipped', 'lafu-lantern' ),
			'shipped'          => __( 'Shipped', 'lafu-lantern' ),
			'completed'        => __( 'Completed', 'lafu-lantern' ),
			'closed'           => __( 'Closed', 'lafu-lantern' ),
			'cancelling'       => __( 'Being cancelled', 'lafu-lantern' ),
			'issue'            => __( 'Needs attention', 'lafu-lantern' ),
		);
	}

	/**
	 * Pick a shipping method from the AliExpress options by the shop's rule.
	 *
	 * @param array  $options   Options from the service (cheapest first).
	 * @param string $preferred The product's saved method.
	 * @param string $rule      cheapest_tracked, cheapest, fastest or product.
	 * @return string Method code or ''.
	 */
	public static function pick_shipping( array $options, $preferred, $rule ) {
		if ( ! $options ) {
			return '';
		}
		if ( 'product' === $rule && '' !== $preferred ) {
			foreach ( $options as $o ) {
				if ( $o['code'] === $preferred ) {
					return (string) $o['code'];
				}
			}
			$rule = 'cheapest_tracked';
		}
		if ( 'fastest' === $rule ) {
			usort(
				$options,
				static function ( $a, $b ) {
					$a_days = (int) $a['maxDays'] > 0 ? (int) $a['maxDays'] : 999;
					$b_days = (int) $b['maxDays'] > 0 ? (int) $b['maxDays'] : 999;
					return array( $a_days, (float) $a['fee'] ) <=> array( $b_days, (float) $b['fee'] );
				}
			);
			return (string) $options[0]['code'];
		}
		if ( 'cheapest_tracked' === $rule ) {
			foreach ( $options as $o ) {
				if ( ! empty( $o['tracking'] ) ) {
					return (string) $o['code'];
				}
			}
		}
		return (string) $options[0]['code'];
	}

	/**
	 * Shipping options of one item for the order's country.
	 *
	 * @param WC_Order $order Order.
	 * @param array    $i     Lantern item.
	 * @return array Service answer.
	 */
	public static function freight( $order, array $i ) {
		$country = $order->get_shipping_country() ? $order->get_shipping_country() : $order->get_billing_country();
		return Lafu_Lantern_Api::call(
			'freight',
			array(
				'id'       => $i['aeId'],
				'skuId'    => $i['skuId'],
				'quantity' => max( 1, (int) $i['quantity'] ),
				'country'  => '' !== $country ? $country : Lafu_Lantern_Pricing::settings()['ship_to'],
			)
		);
	}

	/**
	 * Place the AliExpress order for the pending Lantern items.
	 *
	 * @param WC_Order $order    Order.
	 * @param array    $shipping item id => shipping code; missing items get one by the shop's rule.
	 * @param string   $tax_id   Customer tax ID typed in the order box ('' = keep what the order has).
	 * @param int[]    $only     Order only these item ids (empty = every pending item). The rest stay "To order".
	 * @param bool     $retry    Automatic retry after "busy": stop instead of ordering when shipping changed.
	 * @return array ok, orderIds or message.
	 */
	public static function place( $order, array $shipping = array(), $tax_id = '', array $only = array(), $retry = false ) {
		$tax_id = substr( preg_replace( '/[^0-9A-Za-z.\-\/]/', '', (string) $tax_id ), 0, 40 );
		if ( '' !== $tax_id && (string) $order->get_meta( self::TAX_META ) !== $tax_id ) {
			$order->update_meta_data( self::TAX_META, $tax_id );
			$order->save();
		}
		if ( ! $order->is_paid() ) {
			return Lafu_Lantern_Api::error( 'unpaid', __( 'The order is not paid yet.', 'lafu-lantern' ) );
		}
		if ( '' !== (string) $order->get_meta( self::UNKNOWN ) ) {
			return Lafu_Lantern_Api::error( 'unknown', __( 'The last attempt may have reached AliExpress. Check your AliExpress orders, then press "Not ordered, try again" on the order.', 'lafu-lantern' ) );
		}
		$lock = self::LOCK . $order->get_id();
		if ( ! self::lock( $lock ) ) {
			return Lafu_Lantern_Api::error( 'busy', __( 'This order is being sent to AliExpress right now.', 'lafu-lantern' ) );
		}
		try {
			return self::place_locked( wc_get_order( $order->get_id() ), $shipping, array_map( 'intval', $only ), (bool) $retry );
		} finally {
			self::unlock( $lock );
		}
	}

	/**
	 * Take a lock row atomically (INSERT IGNORE: only one request gets a new row). A lock older than
	 * five minutes is from a crashed attempt and is cleared first; the unknown-result flag still
	 * guards an order that may have reached AliExpress.
	 *
	 * @param string $name Option name.
	 * @return bool
	 */
	private static function lock( $name ) {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- an atomic lock must bypass the options API and its cache.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value < %d", $name, time() - 5 * MINUTE_IN_SECONDS ) );
		$taken = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $name, (string) time() ) );
		// phpcs:enable
		return 1 === (int) $taken;
	}

	/**
	 * Release a lock row.
	 *
	 * @param string $name Option name.
	 */
	private static function unlock( $name ) {
		global $wpdb;
		$wpdb->delete( $wpdb->options, array( 'option_name' => $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- pairs with lock().
	}

	/**
	 * Place the order; the caller holds the lock.
	 *
	 * @param WC_Order $order    Order (fresh from the database).
	 * @param array    $shipping item id => shipping code.
	 * @param int[]    $only     Item ids to order (empty = all pending).
	 * @param bool     $retry    Automatic retry: stop when the shipping changed.
	 * @return array
	 */
	private static function place_locked( $order, array $shipping, array $only = array(), $retry = false ) {
		if ( ! $order || '' !== (string) $order->get_meta( self::UNKNOWN ) ) {
			return Lafu_Lantern_Api::error( 'unknown', __( 'The last attempt may have reached AliExpress. Check your AliExpress orders, then press "Not ordered, try again" on the order.', 'lafu-lantern' ) );
		}
		$address  = self::address( $order );
		$problems = self::address_problems( $address );
		if ( $problems ) {
			return self::fail( $order, Lafu_Lantern_Api::error( 'address', implode( ' ', $problems ) ) );
		}
		$rule   = (string) Lafu_Lantern_Settings::get( 'shipping_pick' );
		$memo   = (string) Lafu_Lantern_Settings::get( 'order_memo' );
		$lines  = array();
		$ids    = array();
		$codes  = array();
		$bought = array();
		foreach ( self::pending_items( $order ) as $item_id => $i ) {
			if ( $only && ! in_array( (int) $item_id, $only, true ) ) {
				continue;
			}
			if ( '' === $i['skuAttr'] && $i['variation'] ) {
				return self::fail( $order, Lafu_Lantern_Api::error( 'variant', __( 'An item has no AliExpress variant. Sync or re-import the product.', 'lafu-lantern' ) ) );
			}
			$code = isset( $shipping[ $item_id ] ) ? sanitize_text_field( (string) $shipping[ $item_id ] ) : '';
			if ( '' === $code ) {
				$freight = self::freight( $order, $i );
				if ( empty( $freight['ok'] ) ) {
					if ( self::is_busy( $freight ) ) {
						/* translators: %s: product name */
						return self::fail( $order, Lafu_Lantern_Api::error( 'ae_busy', sprintf( __( '%s: AliExpress is busy for this product (asked too often). This passes in a few minutes; try again then.', 'lafu-lantern' ), $i['name'] ) ) );
					}
					$freight['message'] = self::plain_error( isset( $freight['message'] ) ? (string) $freight['message'] : '', $order, $i['name'] );
					return self::fail( $order, $freight );
				}
				$code = self::pick_shipping( (array) $freight['options'], $i['shipCode'], $rule );
				if ( $retry ) {
					$changed = self::shipping_changed( (array) $freight['options'], $code, $i );
					if ( '' !== $changed ) {
						return self::fail( $order, Lafu_Lantern_Api::error( 'shipping_changed', $changed ) );
					}
				}
			}
			if ( '' === $code ) {
				return self::fail( $order, Lafu_Lantern_Api::error( 'shipping', __( 'AliExpress offers no shipping for an item to this address.', 'lafu-lantern' ) ) );
			}
			$line = array(
				'productId'    => $i['aeId'],
				'skuAttr'      => $i['skuAttr'],
				'quantity'     => $i['quantity'],
				'shippingCode' => $code,
			);
			if ( '' !== $memo ) {
				$line['memo'] = $memo;
			}
			$lines[]            = $line;
			$ids[]              = $item_id;
			$codes[ $item_id ]  = $code;
			$bought[ $item_id ] = (string) $i['aeId'];
		}
		if ( ! $lines ) {
			return Lafu_Lantern_Api::error( 'nothing', __( 'Every AliExpress item of this order is already ordered.', 'lafu-lantern' ) );
		}
		// AliExpress treats a repeated out_order_id as the same order and hands back the old one, so every
		// AliExpress order of a shop order gets its own reference: 1234, 1234-2, 1234-3. A retry of the same
		// batch (after a timeout) gets the same reference, which keeps AliExpress' duplicate guard working.
		$placed = array();
		foreach ( self::lantern_items( $order ) as $i ) {
			if ( '' !== $i['aeOrderId'] ) {
				$placed[ $i['aeOrderId'] ] = true;
			}
		}
		$out_id = (string) $order->get_order_number() . ( $placed ? '-' . ( count( $placed ) + 1 ) : '' );
		$answer = Lafu_Lantern_Api::call(
			'order',
			array(
				'outOrderId' => $out_id,
				'items'      => $lines,
				'address'    => $address,
			)
		);
		if ( empty( $answer['ok'] ) ) {
			$answer['message'] = self::plain_error( isset( $answer['message'] ) ? (string) $answer['message'] : '', $order, '' );
			if ( isset( $answer['error'] ) && 'unavailable' === $answer['error'] ) {
				// No answer: AliExpress may have the order. Never retry blindly.
				$order->update_meta_data( self::UNKNOWN, (string) time() );
				$answer['message'] = __( 'AliExpress did not answer in time, so the order may or may not be placed. Check your AliExpress orders before you try again.', 'lafu-lantern' );
			}
			return self::fail( $order, $answer );
		}
		$ae_orders = array_map( 'strval', (array) $answer['orderIds'] );
		if ( array_intersect( $ae_orders, array_keys( $placed ) ) ) {
			// AliExpress returned an order this shop order already has: nothing new was placed.
			return self::fail( $order, Lafu_Lantern_Api::error( 'duplicate', __( 'AliExpress returned an order that is already linked to this order, so nothing new was placed. Try again; if it repeats, order the item on AliExpress by hand.', 'lafu-lantern' ) ) );
		}
		foreach ( $order->get_items() as $item_id => $item ) {
			if ( in_array( $item_id, $ids, true ) ) {
				$item->update_meta_data( '_lantern_ae_order_id', $ae_orders[0] );
				$item->update_meta_data( '_lantern_ae_order_ids', $ae_orders );
				$item->update_meta_data( '_lantern_shipping_code', $codes[ $item_id ] );
				$item->update_meta_data( '_lantern_ae_product', $bought[ $item_id ] ); // Stays right after a supplier change.
				$item->save();
			}
		}
		$order->delete_meta_data( self::ERROR_META );
		$order->delete_meta_data( self::UNKNOWN );
		$order->delete_meta_data( self::TRIES );
		$records = Lafu_Lantern_Tracking::records( $order );
		foreach ( $ae_orders as $ae ) {
			$records[ $ae ] = array_merge(
				isset( $records[ $ae ] ) ? $records[ $ae ] : array(),
				array(
					'stage'      => 'awaiting_payment',
					'status'     => 'PLACE_ORDER_SUCCESS',
					'paid'       => false,
					'payTimeout' => isset( $records[ $ae ]['payTimeout'] ) ? (int) $records[ $ae ]['payTimeout'] : 0,
					'placedAt'   => time(),
					'checkedAt'  => 0,
					'total'      => array(),
					'store'      => array(),
					'items'      => array(),
					'parcels'    => isset( $records[ $ae ]['parcels'] ) ? $records[ $ae ]['parcels'] : array(),
					'notified'   => isset( $records[ $ae ]['notified'] ) ? $records[ $ae ]['notified'] : array(),
				)
			);
		}
		/* translators: %s: AliExpress order numbers */
		$order->add_order_note( sprintf( __( 'Ordered on AliExpress: %s. Pay it in your AliExpress account.', 'lafu-lantern' ), implode( ', ', $ae_orders ) ) );
		Lafu_Lantern_Tracking::save_records( $order, $records );
		return $answer;
	}

	/**
	 * AliExpress codes in plain words (DELIVERY_NOT_AVAILABLE_TO_YOUR_ADDRESS and friends).
	 *
	 * @param string   $message Message from the service.
	 * @param WC_Order $order   Order.
	 * @param string   $item    Item name, or '' for the whole order.
	 * @return string
	 */
	public static function plain_error( $message, $order, $item ) {
		$countries = function_exists( 'WC' ) && WC()->countries ? WC()->countries->get_countries() : array();
		$code      = $order->get_shipping_country() ? $order->get_shipping_country() : $order->get_billing_country();
		$country   = isset( $countries[ $code ] ) ? $countries[ $code ] : $code;
		$prefix    = '' !== $item ? $item . ': ' : '';
		if ( false !== stripos( $message, 'DELIVERY_NOT_AVAILABLE' ) ) {
			/* translators: %s: country name */
			return $prefix . sprintf( __( 'AliExpress cannot deliver this to %s right now: the variant is sold out or the seller does not ship there. Leave it out and order the rest, or find it from another seller.', 'lafu-lantern' ), $country );
		}
		if ( false !== stripos( $message, 'ALL_SKU_UNSALEABLE' ) || false !== stripos( $message, 'All SKU Unsaleable' ) ) {
			return $prefix . __( 'AliExpress no longer sells this product.', 'lafu-lantern' );
		}
		if ( false !== stripos( $message, 'STOCK' ) ) {
			return $prefix . __( 'Sold out on AliExpress.', 'lafu-lantern' );
		}
		return '' !== $message ? $prefix . $message : $message;
	}

	/**
	 * Before ordering: every pending item with its AliExpress stock, shipping options to the
	 * customer and the option the shop's rule picks; what cannot be ordered says why.
	 *
	 * @param WC_Order $order Order.
	 * @return array ok, address, items.
	 */
	public static function check( $order ) {
		$rule     = (string) Lafu_Lantern_Settings::get( 'shipping_pick' );
		$products = array();
		$items    = array();
		foreach ( self::pending_items( $order ) as $item_id => $i ) {
			$row = array(
				'id'       => (int) $item_id,
				'name'     => (string) $i['name'],
				'quantity' => (int) $i['quantity'],
				'stock'    => null,
				'options'  => array(),
				'pick'     => '',
				'problem'  => '',
			);
			if ( '' === $i['skuAttr'] && $i['variation'] ) {
				$row['problem'] = __( 'No AliExpress variant linked. Sync or re-import the product.', 'lafu-lantern' );
				$items[]        = $row;
				continue;
			}
			if ( ! isset( $products[ $i['aeId'] ] ) ) {
				$products[ $i['aeId'] ] = Lafu_Lantern_Api::call(
					'product',
					array(
						'id'      => $i['aeId'],
						'country' => $order->get_shipping_country() ? $order->get_shipping_country() : Lafu_Lantern_Pricing::settings()['ship_to'],
						'lang'    => Lafu_Lantern_Importer::lang(),
					)
				);
			}
			$p = $products[ $i['aeId'] ];
			if ( empty( $p['ok'] ) ) {
				$row['problem'] = self::plain_error( isset( $p['message'] ) ? (string) $p['message'] : '', $order, '' );
				$items[]        = $row;
				continue;
			}
			foreach ( (array) $p['product']['variants'] as $v ) {
				if ( (string) $v['skuId'] === (string) $i['skuId'] || ( '' !== $i['skuAttr'] && (string) $v['skuAttr'] === (string) $i['skuAttr'] ) ) {
					$row['stock'] = (int) $v['stock'];
				}
			}
			if ( 0 === $row['stock'] ) {
				$row['problem'] = __( 'Sold out on AliExpress. Leave it out and order the rest, or find it from another seller.', 'lafu-lantern' );
				$items[]        = $row;
				continue;
			}
			$f = self::freight( $order, $i );
			if ( empty( $f['ok'] ) || empty( $f['options'] ) ) {
				$row['problem'] = self::plain_error( isset( $f['message'] ) ? (string) $f['message'] : 'DELIVERY_NOT_AVAILABLE', $order, '' );
				$items[]        = $row;
				continue;
			}
			$row['options'] = array_values( (array) $f['options'] );
			$row['pick']    = self::pick_shipping( $row['options'], $i['shipCode'], $rule );
			$items[]        = $row;
		}
		$a = self::address( $order );
		return array(
			'ok'       => true,
			'items'    => $items,
			'address'  => array(
				'name'  => trim( ( isset( $a['name'] ) ? $a['name'] : '' ) ),
				'lines' => array_values( array_filter( array( isset( $a['address'] ) ? $a['address'] : '', isset( $a['address2'] ) ? $a['address2'] : '', trim( ( isset( $a['zip'] ) ? $a['zip'] : '' ) . ' ' . ( isset( $a['city'] ) ? $a['city'] : '' ) ), isset( $a['country'] ) ? $a['country'] : '' ) ) ),
				'phone' => isset( $a['phone'] ) ? (string) $a['phone'] : '',
			),
			'problems' => self::address_problems( $a ),
			'rule'     => $rule,
		);
	}

	/**
	 * Freight answer: AliExpress refused only because the product was asked about too often (passes
	 * by itself). Older Lantern API answers carried it as no_delivery with the AliExpress code in the message.
	 *
	 * @param array $answer Error answer.
	 * @return bool
	 */
	public static function is_busy( array $answer ) {
		$error = isset( $answer['error'] ) ? (string) $answer['error'] : '';
		return 'busy' === $error || false !== stripos( isset( $answer['message'] ) ? (string) $answer['message'] : '', 'RATE_LIMIT' );
	}

	/**
	 * What changed in the shipping since the product was checked, '' when nothing that matters did.
	 *
	 * @param array  $options Shipping options now.
	 * @param string $code    Option the shop's rule picked.
	 * @param array  $i       Lantern item.
	 * @return string
	 */
	private static function shipping_changed( array $options, $code, array $i ) {
		$picked = null;
		$usual  = '' === $i['shipCode'];
		foreach ( $options as $o ) {
			$usual = $usual || $o['code'] === $i['shipCode'];
			if ( $o['code'] === $code ) {
				$picked = $o;
			}
		}
		if ( ! $usual ) {
			/* translators: 1: product name, 2: shipping method code, 3: method picked now */
			return sprintf( __( '%1$s: the usual shipping (%2$s) is no longer offered; AliExpress now offers %3$s. Check the shipping and order by hand.', 'lafu-lantern' ), $i['name'], $i['shipCode'], $picked ? (string) $picked['name'] : $code );
		}
		if ( $picked && '' !== $i['shipCost'] && (float) $picked['fee'] > (float) $i['shipCost'] + self::SHIP_RISE ) {
			/* translators: 1: product name, 2: shipping fee now, 3: shipping fee before */
			return sprintf( __( '%1$s: shipping now costs %2$s instead of %3$s. Check the price and order by hand.', 'lafu-lantern' ), $i['name'], self::plain_price( (float) $picked['fee'] ), self::plain_price( (float) $i['shipCost'] ) );
		}
		return '';
	}

	/**
	 * Price as plain text (order notes and plain-text emails): "3,99 €".
	 *
	 * @param float $amount Amount.
	 * @return string
	 */
	private static function plain_price( $amount ) {
		return trim( html_entity_decode( wp_strip_all_tags( wc_price( $amount ) ), ENT_QUOTES, 'UTF-8' ) );
	}

	/**
	 * Remember a failed attempt on the order and pass the answer on.
	 *
	 * @param WC_Order $order  Order.
	 * @param array    $answer Error answer.
	 * @return array
	 */
	private static function fail( $order, array $answer ) {
		$message = isset( $answer['message'] ) ? (string) $answer['message'] : __( 'The order failed.', 'lafu-lantern' );
		$order->update_meta_data( self::ERROR_META, $message );
		/* translators: %s: reason */
		$order->add_order_note( sprintf( __( 'AliExpress order failed: %s', 'lafu-lantern' ), $message ) );
		$order->save();
		return $answer;
	}

	/**
	 * Shipping address for AliExpress, falling back to the billing address field by field.
	 *
	 * @param WC_Order $order Order.
	 * @return array
	 */
	public static function address( $order ) {
		$use_ship = '' !== (string) $order->get_shipping_address_1();
		$get      = static function ( $field ) use ( $order, $use_ship ) {
			$ship = 'get_shipping_' . $field;
			$bill = 'get_billing_' . $field;
			$v    = $use_ship && method_exists( $order, $ship ) ? (string) $order->$ship() : '';
			return '' !== $v ? $v : (string) $order->$bill();
		};
		$country  = $get( 'country' );
		$calling  = function_exists( 'WC' ) && WC()->countries ? WC()->countries->get_country_calling_code( $country ) : '';
		$calling  = is_array( $calling ) ? (string) reset( $calling ) : (string) $calling;
		$latin    = static function ( $text ) {
			return trim( remove_accents( self::plain_punctuation( (string) $text ) ) );
		};
		$phone    = self::clean_phone( $get( 'phone' ) );
		$shop_ph  = self::clean_phone( (string) Lafu_Lantern_Settings::get( 'default_phone' ) );
		if ( Lafu_Lantern_Settings::get( 'phone_override' ) && strlen( preg_replace( '/\D/', '', $shop_ph ) ) >= 6 ) {
			$phone = ''; // "Use my phone on every order": carrier texts come to the shop, not the customer.
		}
		if ( strlen( preg_replace( '/\D/', '', $phone ) ) < 6 ) {
			$phone = self::clean_phone( (string) Lafu_Lantern_Settings::get( 'default_phone' ) );
			if ( '' !== $phone && 0 !== strpos( $phone, '+' ) && function_exists( 'WC' ) && WC()->countries ) {
				// The shop's own phone without +code: it is a number of the shop's country.
				$base = WC()->countries->get_country_calling_code( WC()->countries->get_base_country() );
				$base = preg_replace( '/\D/', '', is_array( $base ) ? (string) reset( $base ) : (string) $base );
				if ( '' !== $base ) {
					$phone = '+' . $base . ltrim( $phone, '0' );
				}
			}
		}
		// The calling code goes in its own field: drop it from the number (as AliNext does, which AliExpress accepts).
		// A number with another country's code (a foreign mobile, the shop's own phone) keeps that code.
		$code = preg_replace( '/\D/', '', $calling );
		if ( 0 === strpos( $phone, '+' ) ) {
			$own = '' !== $code && 0 === strpos( $phone, '+' . $code ) ? $code : self::calling_code_of( $phone );
			if ( '' !== $own ) {
				$phone   = substr( $phone, strlen( $own ) + 1 );
				$calling = '+' . $own;
			}
		}
		$phone = ltrim( $phone, '+' );
		$state = $get( 'state' );
		if ( '' !== $state && function_exists( 'WC' ) && WC()->countries ) {
			$states = WC()->countries->get_states( $country );
			if ( is_array( $states ) && isset( $states[ $state ] ) ) {
				// AliExpress wants the region name, not WooCommerce's code; names in a non-Latin site
				// language would be refused, so then the code goes.
				$name = trim( remove_accents( (string) $states[ $state ] ) );
				if ( ! preg_match( '/^[\x20-\x7E]+$/', $name ) ) {
					$name = self::english_state( $country, $state );
				}
				$state = '' !== $name ? $name : $state;
			}
		}
		$tax_countries = array_merge( self::TAX_REQUIRED, self::TAX_OPTIONAL );
		return array(
			'name'         => $latin( $get( 'first_name' ) . ' ' . $get( 'last_name' ) ),
			'phone'        => $phone,
			'phoneCountry' => $calling,
			'address'      => $latin( $get( 'address_1' ) ),
			'address2'     => $latin( $get( 'address_2' ) ),
			'city'         => $latin( $get( 'city' ) ),
			'province'     => $latin( $state ),
			'zip'          => trim( $get( 'postcode' ) ),
			'country'      => $country,
			'taxNumber'    => in_array( $country, $tax_countries, true ) ? self::tax_id( $order ) : '',
		);
	}

	/**
	 * English (untranslated) region name from WooCommerce's own list, or '' when unknown or not Latin.
	 *
	 * @param string $country Country code.
	 * @param string $state   WooCommerce state code.
	 * @return string
	 */
	public static function english_state( $country, $state ) {
		static $all = null;
		if ( null === $all ) {
			$file = function_exists( 'WC' ) ? WC()->plugin_path() . '/i18n/states.php' : '';
			$all  = '' !== $file && is_readable( $file ) ? (array) include $file : array();
		}
		$name = isset( $all[ $country ][ $state ] ) ? trim( remove_accents( (string) $all[ $country ][ $state ] ) ) : '';
		return preg_match( '/^[\x20-\x7E]+$/', $name ) ? $name : '';
	}

	/**
	 * Typographic punctuation to plain ASCII (smart quotes, dashes, no-break space, middle dot), so a
	 * valid address is not mistaken for a non-Latin one.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function plain_punctuation( $text ) {
		return strtr(
			(string) $text,
			array(
				"\u{2018}" => "'",
				"\u{2019}" => "'",
				"\u{00B4}" => "'",
				"\u{201C}" => '"',
				"\u{201D}" => '"',
				"\u{2013}" => '-',
				"\u{2014}" => '-',
				"\u{00A0}" => ' ',
				"\u{202F}" => ' ',
				"\u{00B7}" => '.',
				"\u{2116}" => 'No ',
			)
		);
	}

	/**
	 * Phone digits with one leading + ("00" international prefix becomes +).
	 *
	 * @param string $raw Phone as typed.
	 * @return string
	 */
	public static function clean_phone( $raw ) {
		$phone = preg_replace( '/[^0-9+]/', '', (string) $raw );
		$phone = preg_replace( '/^\+?00/', '+', $phone );
		return ( 0 === strpos( $phone, '+' ) ? '+' : '' ) . str_replace( '+', '', $phone );
	}

	/**
	 * Calling code (digits) a +number starts with, longest match from WooCommerce's list, or ''.
	 *
	 * @param string $phone Phone starting with +.
	 * @return string
	 */
	public static function calling_code_of( $phone ) {
		if ( ! function_exists( 'WC' ) || ! WC()->countries ) {
			return '';
		}
		$digits = substr( (string) $phone, 1 );
		$best   = '';
		foreach ( array_keys( WC()->countries->get_countries() ) as $cc ) {
			$codes = WC()->countries->get_country_calling_code( $cc );
			foreach ( (array) $codes as $c ) {
				$c = preg_replace( '/\D/', '', (string) $c );
				if ( '' !== $c && 0 === strpos( $digits, $c ) && strlen( $c ) > strlen( $best ) ) {
					$best = $c;
				}
			}
		}
		return $best;
	}

	/**
	 * Customer tax ID: typed in the order box, or a field a checkout plugin saved on the order.
	 *
	 * @param WC_Order $order Order.
	 * @return string
	 */
	public static function tax_id( $order ) {
		/**
		 * Order meta keys checked for the customer's tax ID, in order.
		 *
		 * @param string[] $keys Meta keys.
		 */
		$keys = (array) apply_filters( 'lafu_lantern_tax_id_meta_keys', array( self::TAX_META, '_billing_cpf', '_billing_cnpj', 'billing_cpf', '_billing_rut', '_billing_rfc', '_billing_curp', '_billing_tax_id', '_shipping_tax_id', '_billing_personal_customs_code' ) );
		foreach ( $keys as $key ) {
			$value = trim( (string) $order->get_meta( (string) $key ) );
			if ( '' !== $value ) {
				return substr( preg_replace( '/[^0-9A-Za-z.\-\/]/', '', $value ), 0, 40 );
			}
		}
		return '';
	}

	/**
	 * What AliExpress would refuse in an address, as messages for the merchant ([] = fine).
	 *
	 * @param array $a Address from address().
	 * @return string[]
	 */
	public static function address_problems( array $a ) {
		$out        = array();
		$missing    = array();
		$labels     = array(
			'name'    => __( 'name', 'lafu-lantern' ),
			'address' => __( 'street address', 'lafu-lantern' ),
			'city'    => __( 'city', 'lafu-lantern' ),
			'zip'     => __( 'postcode', 'lafu-lantern' ),
			'country' => __( 'country', 'lafu-lantern' ),
			'phone'   => __( 'phone', 'lafu-lantern' ),
		);
		$zip_needed = true;
		if ( function_exists( 'WC' ) && WC()->countries && '' !== $a['country'] ) {
			$locale = WC()->countries->get_country_locale();
			if ( isset( $locale[ $a['country'] ]['postcode'] ) ) {
				$pc         = (array) $locale[ $a['country'] ]['postcode'];
				$zip_needed = ! ( ( isset( $pc['required'] ) && false === $pc['required'] ) || ! empty( $pc['hidden'] ) );
			}
		}
		foreach ( $labels as $field => $label ) {
			if ( 'zip' === $field && ! $zip_needed ) {
				continue;
			}
			if ( '' === trim( (string) $a[ $field ] ) ) {
				$missing[] = $label;
			}
		}
		if ( $missing ) {
			/* translators: %s: missing fields, e.g. "city, phone" */
			$out[] = sprintf( __( 'The shipping address has no %s.', 'lafu-lantern' ), implode( ', ', $missing ) );
			if ( in_array( $labels['phone'], $missing, true ) ) {
				$out[] = __( 'Add the phone to the order, or set a phone to use under Settings > Orders.', 'lafu-lantern' );
			}
		}
		foreach ( array( 'name', 'address', 'address2', 'city', 'province' ) as $field ) {
			if ( preg_match( '/[\p{Cyrillic}\p{Greek}\p{Han}\p{Arabic}\p{Hebrew}\p{Hiragana}\p{Katakana}\p{Hangul}\p{Thai}\p{Devanagari}\p{Georgian}\p{Armenian}]/u', (string) $a[ $field ] ) ) {
				$out[] = __( 'AliExpress accepts Latin letters only. Write the shipping address of this order in Latin letters (e.g. Cyrillic or Chinese characters are not accepted).', 'lafu-lantern' );
				break;
			}
		}
		if ( in_array( $a['country'], self::TAX_REQUIRED, true ) && '' === $a['taxNumber'] ) {
			$out[] = __( 'AliExpress needs the customer\'s tax ID for this country (Brazil: CPF or CNPJ, Chile: RUT). Type it in the box above.', 'lafu-lantern' );
		}
		return $out;
	}

	/**
	 * Paid order: queue the automatic AliExpress order when that is on.
	 *
	 * @param int $order_id Order id.
	 */
	public static function maybe_auto_order( $order_id ) {
		if ( ! Lafu_Lantern_Settings::get( 'auto_order' ) ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( ! $order || ! self::pending_items( $order ) ) {
			return;
		}
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( self::AUTO_HOOK, array( (int) $order_id ), 'lafu-lantern' );
		} else {
			wp_schedule_single_event( time() + 30, self::AUTO_HOOK, array( (int) $order_id ) );
		}
	}

	/**
	 * Automatic order (background). A failure leaves a note and, when on, emails the shop admin.
	 *
	 * @param int $order_id Order id.
	 */
	public static function auto_order( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order || ! self::pending_items( $order ) ) {
			return;
		}
		$tries  = (int) $order->get_meta( self::TRIES );
		$answer = self::place( $order, array(), '', array(), $tries > 0 );
		$busy   = empty( $answer['ok'] ) && isset( $answer['error'] ) && 'ae_busy' === $answer['error'];
		if ( $busy && $tries < count( self::RETRY_DELAYS ) ) {
			$when = time() + self::RETRY_DELAYS[ $tries ];
			$order->update_meta_data( self::TRIES, $tries + 1 );
			$order->add_order_note(
				sprintf(
					/* translators: 1: time, 2: try number, 3: number of tries */
					__( 'LAFU Lantern tries the AliExpress order again at %1$s (retry %2$d of %3$d). If the shipping has changed by then, it stops and tells you.', 'lafu-lantern' ),
					wp_date( get_option( 'time_format' ), $when ),
					$tries + 1,
					count( self::RETRY_DELAYS )
				)
			);
			$order->save();
			if ( function_exists( 'as_schedule_single_action' ) ) {
				as_schedule_single_action( $when, self::AUTO_HOOK, array( (int) $order_id ), 'lafu-lantern' );
			} else {
				wp_schedule_single_event( $when, self::AUTO_HOOK, array( (int) $order_id ) );
			}
			return;
		}
		if ( $busy ) {
			$answer['message'] = sprintf(
				/* translators: 1: reason, 2: number of tries */
				__( '%1$s Stopped after %2$d automatic retries; order it by hand.', 'lafu-lantern' ),
				isset( $answer['message'] ) ? (string) $answer['message'] : '',
				count( self::RETRY_DELAYS )
			);
			$order->update_meta_data( self::ERROR_META, $answer['message'] );
			$order->add_order_note( $answer['message'] );
			$order->save();
		}
		if ( empty( $answer['ok'] ) && Lafu_Lantern_Settings::get( 'notify_admin' ) ) {
			wp_mail(
				get_option( 'admin_email' ),
				/* translators: %s: order number */
				sprintf( __( 'Order %s could not be sent to AliExpress', 'lafu-lantern' ), $order->get_order_number() ),
				sprintf(
					/* translators: 1: reason, 2: link to the order */
					__( "LAFU Lantern could not order this on AliExpress:\n\n%1\$s\n\nOpen the order: %2\$s", 'lafu-lantern' ),
					isset( $answer['message'] ) ? $answer['message'] : '',
					$order->get_edit_order_url()
				)
			);
		}
	}

	/**
	 * Bulk action on the orders list.
	 *
	 * @param array $actions Actions.
	 * @return array
	 */
	public static function bulk_actions( $actions ) {
		$actions[ self::BULK ] = __( 'Order on AliExpress (LAFU Lantern)', 'lafu-lantern' );
		return $actions;
	}

	/**
	 * Run the bulk action: every paid order with pending AliExpress items, shipping by the shop's rule.
	 *
	 * @param string $redirect Redirect URL.
	 * @param string $action   Action.
	 * @param array  $ids      Order ids.
	 * @return string
	 */
	public static function handle_bulk( $redirect, $action, $ids ) {
		if ( self::BULK !== $action || ! current_user_can( 'manage_woocommerce' ) ) {
			return $redirect;
		}
		$done   = 0;
		$failed = 0;
		foreach ( array_slice( array_map( 'intval', (array) $ids ), 0, 50 ) as $id ) {
			$order = wc_get_order( $id );
			if ( ! $order || ! $order->is_paid() || ! self::pending_items( $order ) ) {
				continue;
			}
			$answer = self::place( $order );
			if ( ! empty( $answer['ok'] ) ) {
				++$done;
			} else {
				++$failed;
				if ( ! empty( $answer['error'] ) && 'quota' === $answer['error'] ) {
					break;
				}
			}
		}
		return add_query_arg(
			array(
				'lafu_lantern_ordered' => $done,
				'lafu_lantern_failed'  => $failed,
			),
			$redirect
		);
	}

	/**
	 * Result of the bulk action.
	 */
	public static function bulk_notice() {
		if ( ! isset( $_GET['lafu_lantern_ordered'] ) || ! current_user_can( 'manage_woocommerce' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
			return;
		}
		$done   = absint( $_GET['lafu_lantern_ordered'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$failed = isset( $_GET['lafu_lantern_failed'] ) ? absint( $_GET['lafu_lantern_failed'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		/* translators: 1: orders sent, 2: orders that failed */
		$text = sprintf( __( 'LAFU Lantern: %1$d orders sent to AliExpress, %2$d failed (see the order notes).', 'lafu-lantern' ), $done, $failed );
		printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $failed ? 'warning' : 'success' ), esc_html( $text ) );
	}

	/**
	 * "AliExpress" column on the orders list.
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public static function columns( $columns ) {
		$out = array();
		foreach ( $columns as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'order_status' === $key ) {
				$out['lafu_lantern'] = __( 'AliExpress', 'lafu-lantern' );
			}
		}
		if ( ! isset( $out['lafu_lantern'] ) ) {
			$out['lafu_lantern'] = __( 'AliExpress', 'lafu-lantern' );
		}
		return $out;
	}

	/**
	 * Column value: what the order needs next.
	 *
	 * @param string $column        Column.
	 * @param mixed  $post_or_order Order or post id.
	 */
	public static function column( $column, $post_or_order ) {
		if ( 'lafu_lantern' !== $column ) {
			return;
		}
		$order = $post_or_order instanceof WC_Order ? $post_or_order : wc_get_order( (int) $post_or_order );
		if ( ! $order ) {
			return;
		}
		$state = self::queue_state( $order );
		if ( '' === $state ) {
			return;
		}
		$labels = self::queue_labels();
		echo '<span class="lafu-ln-pill lafu-ln-pill--' . esc_attr( $state ) . '">' . esc_html( $labels[ $state ] ) . '</span>';
	}

	/**
	 * Where an order is in the AliExpress flow ('' when it has no Lantern items).
	 *
	 * @param WC_Order $order Order.
	 * @return string to_order, failed, waiting, unpaid_ae, in_progress, shipped, delivered, closed.
	 */
	public static function queue_state( $order ) {
		if ( ! $order instanceof WC_Order ) {
			return ''; // Refunds and other order types have no AliExpress state.
		}
		$items = self::lantern_items( $order );
		if ( ! $items ) {
			return '';
		}
		$pending = array_filter(
			$items,
			static function ( $i ) {
				return '' === $i['aeOrderId'];
			}
		);
		if ( $pending ) {
			if ( ! $order->is_paid() ) {
				return 'waiting';
			}
			return '' !== (string) $order->get_meta( self::ERROR_META ) || '' !== (string) $order->get_meta( self::UNKNOWN ) ? 'failed' : 'to_order';
		}
		$records   = Lafu_Lantern_Tracking::records( $order );
		$stages    = wp_list_pluck( $records, 'stage' );
		$delivered = true;
		$numbered  = false;
		foreach ( $records as $r ) {
			foreach ( (array) $r['parcels'] as $p ) {
				if ( '' !== $p['number'] ) {
					$numbered  = true;
					$delivered = $delivered && 'delivered' === $p['state'];
				}
			}
		}
		if ( array_intersect( $stages, array( 'awaiting_payment' ) ) ) {
			return 'unpaid_ae';
		}
		if ( array_intersect( $stages, array( 'issue', 'cancelling' ) ) ) {
			return 'failed';
		}
		if ( $numbered ) {
			return $delivered ? 'delivered' : 'shipped';
		}
		if ( $stages && ! array_diff( $stages, array( 'closed' ) ) ) {
			return 'closed';
		}
		return 'in_progress';
	}

	/**
	 * Labels of the queue states.
	 *
	 * @return array
	 */
	public static function queue_labels() {
		return array(
			'to_order'    => __( 'To order', 'lafu-lantern' ),
			'failed'      => __( 'Needs attention', 'lafu-lantern' ),
			'waiting'     => __( 'Waiting for customer payment', 'lafu-lantern' ),
			'unpaid_ae'   => __( 'Pay on AliExpress', 'lafu-lantern' ),
			'in_progress' => __( 'Seller is preparing', 'lafu-lantern' ),
			'shipped'     => __( 'Shipped', 'lafu-lantern' ),
			'delivered'   => __( 'Delivered', 'lafu-lantern' ),
			'closed'      => __( 'Closed', 'lafu-lantern' ),
		);
	}
}
