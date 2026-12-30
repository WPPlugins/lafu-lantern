<?php
/**
 * Product safety rule for imports.
 *
 * @package Lafu_Lantern
 */

defined( 'ABSPATH' ) || exit;

/**
 * Generic, unbranded mains (AC) chargers and adapters are skipped on import: EU product-safety
 * authorities (Tukes in Finland among them) treat them as an electrical safety risk. Branded devices
 * are fine, even when they run on mains. The LAFU Lantern service gives its verdict with every
 * product; the shop can turn the rule off under Settings > Import, and code can change it with the
 * lafu_lantern_import_block_reason filter.
 */
class Lafu_Lantern_Tukes {

	/**
	 * Reason the product must not be imported, or '' when it may be.
	 *
	 * @param array $product Product from the service.
	 * @return string
	 */
	public static function block_reason( array $product ) {
		$reason = isset( $product['tukes'] ) && is_string( $product['tukes'] ) && Lafu_Lantern_Settings::get( 'tukes' ) ? $product['tukes'] : '';
		/**
		 * Filter the import safety verdict.
		 *
		 * @param string $reason  '' to allow.
		 * @param array  $product Product.
		 */
		return (string) apply_filters( 'lafu_lantern_import_block_reason', $reason, $product );
	}
}
