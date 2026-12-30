<?php
/**
 * Import, order, tracking and storefront settings.
 *
 * @package Lafu_Lantern
 */

defined( 'ABSPATH' ) || exit;

/**
 * One option holds everything that is not pricing or sync. Every automatic action that changes an
 * order or the storefront starts off; the merchant turns it on.
 */
class Lafu_Lantern_Settings {

	const OPTION = 'lafu_lantern_settings';

	/**
	 * Defaults.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			// Import.
			'import_status'      => 'draft',
			'import_category'    => 0,
			'import_images'      => 8,
			'import_description' => true,
			'import_specs'       => true,
			'import_variants'    => true,
			'tukes'              => false,
			'import_existing'    => 'skip',
			'import_trashed'     => 'skip',
			// Orders.
			'auto_order'         => false,
			'shipping_pick'      => 'cheapest_tracked',
			'order_memo'         => '',
			'default_phone'      => '',
			'phone_override'     => false,
			'notify_admin'       => true,
			// Tracking.
			'tracking_customer'  => true,
			'tracking_email'     => true,
			'tracking_link'      => '17track',
			'tracking_carrier'   => true,
			'tracking_neutral'   => true,
			'st_sync'            => true,
			'complete_on'        => 'never',
			// Storefront.
			'delivery_estimate'  => false,
		);
	}

	/**
	 * Settings with defaults.
	 *
	 * @return array
	 */
	public static function all() {
		$saved = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
	}

	/**
	 * One setting.
	 *
	 * @param string $key Key.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Allowed values for the choice settings.
	 *
	 * @return array
	 */
	public static function choices() {
		return array(
			'import_status'   => array( 'draft', 'publish' ),
			'import_existing' => array( 'skip', 'update' ),
			'import_trashed'  => array( 'skip', 'again' ),
			'shipping_pick'   => array( 'cheapest_tracked', 'cheapest', 'fastest', 'product' ),
			'tracking_link'   => array( '17track', 'parcelsapp', 'aliexpress' ),
			'complete_on'     => array( 'never', 'shipped', 'delivered' ),
		);
	}

	/**
	 * Save the keys of one settings section; other keys keep their value.
	 *
	 * @param array $input Raw input (already unslashed).
	 * @param array $keys  Keys shown in that section.
	 */
	public static function save( array $input, array $keys ) {
		$current  = self::all();
		$defaults = self::defaults();
		$choices  = self::choices();
		foreach ( $keys as $key ) {
			if ( ! array_key_exists( $key, $defaults ) ) {
				continue;
			}
			$default = $defaults[ $key ];
			if ( is_bool( $default ) ) {
				$current[ $key ] = ! empty( $input[ $key ] );
			} elseif ( isset( $choices[ $key ] ) ) {
				$value           = isset( $input[ $key ] ) ? sanitize_key( (string) $input[ $key ] ) : $default;
				$current[ $key ] = in_array( $value, $choices[ $key ], true ) ? $value : $default;
			} elseif ( 'import_images' === $key ) {
				$current[ $key ] = min( 20, max( 1, isset( $input[ $key ] ) ? (int) $input[ $key ] : $default ) );
			} elseif ( 'import_category' === $key ) {
				$term            = isset( $input[ $key ] ) ? get_term( (int) $input[ $key ], 'product_cat' ) : null;
				$current[ $key ] = $term && ! is_wp_error( $term ) ? (int) $term->term_id : 0;
			} elseif ( 'default_phone' === $key ) {
				$current[ $key ] = isset( $input[ $key ] ) ? substr( preg_replace( '/[^0-9+ ]/', '', (string) $input[ $key ] ), 0, 20 ) : '';
			} elseif ( 'order_memo' === $key ) {
				$current[ $key ] = isset( $input[ $key ] ) ? substr( sanitize_text_field( (string) $input[ $key ] ), 0, 200 ) : '';
			}
		}
		update_option( self::OPTION, $current, false );
	}

	/**
	 * Public tracking page for a number: the local carrier's page when Lantern knows the carrier,
	 * else the shop's chosen tracking site.
	 *
	 * @param string $number  Tracking number.
	 * @param string $courier Courier name from AliExpress.
	 * @param bool   $raw     The AliExpress (Cainiao) page, for the shop's own eyes.
	 * @return string
	 */
	public static function tracking_url( $number, $courier = '', $raw = false ) {
		if ( ! $raw && self::get( 'tracking_carrier' ) ) {
			$known = Lafu_Lantern_Carriers::detect( (string) $number, (string) $courier );
			if ( $known ) {
				return $known['url'];
			}
		}
		$number = rawurlencode( (string) $number );
		switch ( $raw ? 'aliexpress' : self::get( 'tracking_link' ) ) {
			case '17track':
				return 'https://t.17track.net/en#nums=' . $number;
			case 'parcelsapp':
				return 'https://parcelsapp.com/en/tracking/' . $number;
			default:
				return 'https://global.cainiao.com/newDetail.htm?mailNoList=' . $number;
		}
	}
}
