<?php
/**
 * Optional delivery estimate on product pages.
 *
 * @package Lafu_Lantern
 */

defined( 'ABSPATH' ) || exit;

/**
 * Off by default. When on, an imported product shows "Delivery in 7–12 business days" under the
 * price, from the AliExpress shipping method saved at import (meta `_lantern_ship_days`).
 */
class Lafu_Lantern_Storefront {

	/**
	 * Hooks.
	 */
	public static function init() {
		if ( ! Lafu_Lantern_Settings::get( 'delivery_estimate' ) ) {
			return;
		}
		add_action( 'woocommerce_single_product_summary', array( __CLASS__, 'estimate' ), 25 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/**
	 * Styles on product pages.
	 */
	public static function assets() {
		if ( is_product() ) {
			wp_enqueue_style( 'lafu-lantern-front', plugins_url( 'assets/front.css', LAFU_LANTERN_FILE ), array(), LAFU_LANTERN_VERSION );
		}
	}

	/**
	 * Delivery days text for a product, or ''.
	 *
	 * @param int $product_id Product.
	 * @return string
	 */
	public static function text( $product_id ) {
		$days = get_post_meta( (int) $product_id, '_lantern_ship_days', true );
		if ( ! is_array( $days ) || empty( $days['max'] ) ) {
			return '';
		}
		$min = max( 1, (int) $days['min'] );
		$max = max( $min, (int) $days['max'] );
		/**
		 * Filter the delivery days shown (e.g. to add handling time).
		 *
		 * @param array $range      min, max.
		 * @param int   $product_id Product.
		 */
		$range = (array) apply_filters( 'lafu_lantern_delivery_days', array( $min, $max ), (int) $product_id );
		$min   = (int) $range[0];
		$max   = (int) $range[1];
		if ( $min === $max ) {
			/* translators: %d: days */
			return sprintf( _n( 'Delivery in about %d day', 'Delivery in about %d days', $max, 'lafu-lantern' ), $max );
		}
		/* translators: 1: fewest days, 2: most days */
		return sprintf( __( 'Delivery in %1$d–%2$d days', 'lafu-lantern' ), $min, $max );
	}

	/**
	 * Print the estimate on the product page.
	 */
	public static function estimate() {
		global $product;
		if ( ! $product instanceof WC_Product || '' === (string) get_post_meta( $product->get_id(), '_lantern_ae_id', true ) ) {
			return;
		}
		$text = self::text( $product->get_id() );
		if ( '' !== $text ) {
			echo '<p class="lafu-lantern-eta">' . esc_html( $text ) . '</p>';
		}
	}
}
