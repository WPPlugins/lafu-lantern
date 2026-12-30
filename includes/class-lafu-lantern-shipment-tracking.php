<?php
/**
 * Works next to WooCommerce Shipment Tracking and Advanced Shipment Tracking (both keep the numbers in
 * the order meta `_wc_shipment_tracking_items`). When "Add tracking numbers to …" is on, every AliExpress
 * tracking number Lantern finds is added to the order's list there (a second parcel after the first),
 * so the orders list, partial-shipment plugins and anything else reading it see it. Customers get each
 * number once: WooCommerce Shipment Tracking's own customer block is hidden on orders where it holds
 * nothing but Lantern's numbers (numbers a merchant adds by hand still show).
 *
 * @package Lafu_Lantern
 */

defined( 'ABSPATH' ) || exit;

/**
 * Shipment tracking plugins bridge.
 */
class Lafu_Lantern_Shipment_Tracking {

	const META = '_wc_shipment_tracking_items';

	/**
	 * Hooks (after the tracking plugin registered its own).
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'take_over_display' ), 20 );
	}

	/**
	 * Which tracking plugin runs: 'wcst', 'ast' or ''.
	 *
	 * @return string
	 */
	public static function which() {
		if ( function_exists( 'wc_st_add_tracking_number' ) && class_exists( 'WC_Shipment_Tracking_Actions' ) ) {
			return 'wcst';
		}
		if ( function_exists( 'ast_insert_tracking_number' ) ) {
			return 'ast';
		}
		return '';
	}

	/**
	 * Name of the running tracking plugin, '' when none.
	 *
	 * @return string
	 */
	public static function plugin_name() {
		$names = array(
			'wcst' => 'WooCommerce Shipment Tracking',
			'ast'  => 'Advanced Shipment Tracking',
		);
		$which = self::which();
		return isset( $names[ $which ] ) ? $names[ $which ] : '';
	}

	/**
	 * Is a tracking plugin running and the switch on?
	 *
	 * @return bool
	 */
	public static function active() {
		return '' !== self::which() && (bool) Lafu_Lantern_Settings::get( 'st_sync' );
	}

	/**
	 * Add tracking numbers to the order's list in the tracking plugin, skipping ones already there.
	 *
	 * @param WC_Order $order   Order.
	 * @param array    $parcels Lantern parcels (number, carrier, courier).
	 */
	public static function mirror( $order, array $parcels ) {
		if ( ! self::active() || ! $order instanceof WC_Order ) {
			return;
		}
		$have  = self::numbers( $order );
		$which = self::which();
		foreach ( $parcels as $p ) {
			$number = isset( $p['number'] ) ? (string) $p['number'] : '';
			if ( '' === $number || in_array( $number, $have, true ) ) {
				continue;
			}
			$raw      = ! empty( $p['courier'] ) ? (string) $p['courier'] : ( isset( $p['carrier'] ) ? (string) $p['carrier'] : '' );
			$provider = Lafu_Lantern_Carriers::label( $p );
			$provider = '' !== $provider ? $provider : __( 'Tracking', 'lafu-lantern' );
			if ( 'wcst' === $which ) {
				wc_st_add_tracking_number( $order->get_id(), $number, $provider, time(), Lafu_Lantern_Settings::tracking_url( $number, $raw ) );
			} else {
				ast_insert_tracking_number( $order->get_id(), $number, $provider, time(), 0 );
			}
			$have[] = $number;
		}
	}

	/**
	 * Tracking numbers the tracking plugin holds for an order.
	 *
	 * @param WC_Order|int $order Order or id.
	 * @return string[]
	 */
	public static function numbers( $order ) {
		$order = $order instanceof WC_Order ? $order : wc_get_order( (int) $order );
		if ( ! $order || '' === self::which() ) {
			return array();
		}
		$order = wc_get_order( $order->get_id() ); // Fresh: the plugin may have just written.
		$items = (array) $order->get_meta( self::META );
		return array_values( array_filter( array_map( 'strval', wp_list_pluck( $items, 'tracking_number' ) ) ) );
	}

	/**
	 * Does the tracking plugin hold only numbers Lantern shows anyway?
	 *
	 * @param WC_Order $order Order.
	 * @return bool
	 */
	private static function only_ours( $order ) {
		$theirs = self::numbers( $order );
		if ( ! $theirs ) {
			return true;
		}
		$ours = wp_list_pluck( Lafu_Lantern_Tracking::customer_parcels( $order ), 'number' );
		return $ours && ! array_diff( $theirs, array_map( 'strval', $ours ) );
	}

	/**
	 * Replace WooCommerce Shipment Tracking's customer view and email block with ones that step aside
	 * for Lantern's (which shows the same numbers with the parcel's progress).
	 */
	public static function take_over_display() {
		if ( 'wcst' !== self::which() || ! Lafu_Lantern_Settings::get( 'tracking_customer' ) ) {
			return;
		}
		$st = WC_Shipment_Tracking_Actions::get_instance();
		if ( remove_action( 'woocommerce_view_order', array( $st, 'display_tracking_info' ) ) ) {
			add_action(
				'woocommerce_view_order',
				static function ( $order_id ) use ( $st ) {
					$order = wc_get_order( $order_id );
					if ( ! $order || ! self::only_ours( $order ) ) {
						$st->display_tracking_info( $order_id );
					}
				}
			);
		}
		if ( remove_action( 'woocommerce_email_before_order_table', array( $st, 'email_display' ), 0 ) ) {
			add_action(
				'woocommerce_email_before_order_table',
				static function ( $order, $sent_to_admin, $plain_text = null, $email = null ) use ( $st ) {
					if ( ! $order instanceof WC_Order || ! self::only_ours( $order ) ) {
						$st->email_display( $order, $sent_to_admin, $plain_text, $email );
					}
				},
				0,
				4
			);
		}
	}
}
