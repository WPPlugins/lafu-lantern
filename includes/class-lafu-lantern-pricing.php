<?php
/**
 * Shop prices from AliExpress costs.
 *
 * @package Lafu_Lantern
 */

defined( 'ABSPATH' ) || exit;

/**
 * Price = rule applied to the landed cost, rounded up to the chosen ending.
 * Landed cost = what AliExpress charges: (AliExpress price + shipping) plus the VAT AliExpress collects
 * for EU addresses, plus the EU low-value duty (3 € per item from outside the EU, from 1 July 2026).
 * Shipping that is not known yet (products moved from another plugin) counts as the default shipping fee. Rules are cost ranges with a multiplier,
 * a fixed margin or a fixed price; the default rule covers everything else.
 */
class Lafu_Lantern_Pricing {

	const OPTION = 'lafu_lantern_pricing';

	/**
	 * EU member states (no customs duty when the item ships from inside the EU).
	 */
	const EU = array( 'AT', 'BE', 'BG', 'HR', 'CY', 'CZ', 'DK', 'EE', 'FI', 'FR', 'DE', 'GR', 'HU', 'IE', 'IT', 'LV', 'LT', 'LU', 'MT', 'NL', 'PL', 'PT', 'RO', 'SK', 'SI', 'ES', 'SE' );

	/**
	 * Settings with defaults.
	 *
	 * @return array
	 */
	public static function settings() {
		$saved = get_option( self::OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();
		if ( $saved && ! array_key_exists( 'vat', $saved ) ) {
			// Pricing saved before the VAT switch existed: prices stay as they are until the shop turns it on.
			$saved['vat'] = false;
		}
		return array_merge(
			array(
				'rules'            => array(),
				'default_type'     => 'multiply',
				'default_value'    => 2.0,
				'rounding'         => '90',
				'include_shipping' => true,
				'default_shipping' => 0.0,
				'vat'              => true,
				'duty'             => true,
				'compare_factor'   => 0.0,
				'ship_to'          => 'FI',
			),
			$saved
		);
	}

	/**
	 * Save settings from the form.
	 *
	 * @param array $input Raw input.
	 */
	public static function save( array $input ) {
		update_option( self::OPTION, self::sanitize( $input ), false );
	}

	/**
	 * Settings from form input, cleaned (not saved).
	 *
	 * @param array $input Raw input.
	 * @return array
	 */
	public static function sanitize( array $input ) {
		$rules = array();
		$from  = isset( $input['rule_from'] ) ? (array) $input['rule_from'] : array();
		foreach ( $from as $i => $value ) {
			$type = isset( $input['rule_type'][ $i ] ) ? sanitize_key( $input['rule_type'][ $i ] ) : 'multiply';
			$amt  = isset( $input['rule_value'][ $i ] ) ? (float) str_replace( ',', '.', (string) $input['rule_value'][ $i ] ) : 0;
			if ( '' === trim( (string) $value ) && ( ! isset( $input['rule_to'][ $i ] ) || '' === trim( (string) $input['rule_to'][ $i ] ) ) ) {
				continue;
			}
			if ( $amt <= 0 || ! in_array( $type, array( 'multiply', 'add', 'fixed' ), true ) ) {
				continue;
			}
			$rules[] = array(
				'from'  => (float) str_replace( ',', '.', (string) $value ),
				'to'    => isset( $input['rule_to'][ $i ] ) && '' !== trim( (string) $input['rule_to'][ $i ] ) ? (float) str_replace( ',', '.', (string) $input['rule_to'][ $i ] ) : 0,
				'type'  => $type,
				'value' => $amt,
			);
		}
		usort(
			$rules,
			static function ( $a, $b ) {
				return $a['from'] <=> $b['from'];
			}
		);
		$default_type = isset( $input['default_type'] ) ? sanitize_key( $input['default_type'] ) : 'multiply';
		$rounding     = isset( $input['rounding'] ) ? sanitize_key( $input['rounding'] ) : '90';
		$ship_to      = isset( $input['ship_to'] ) ? strtoupper( sanitize_key( $input['ship_to'] ) ) : 'FI';
		return array(
			'rules'            => $rules,
			'default_type'     => in_array( $default_type, array( 'multiply', 'add' ), true ) ? $default_type : 'multiply',
			'default_value'    => max( 0.01, (float) str_replace( ',', '.', (string) ( isset( $input['default_value'] ) ? $input['default_value'] : 2 ) ) ),
			'rounding'         => in_array( $rounding, array( 'none', '90', '95', '99', '00' ), true ) ? $rounding : '90',
			'include_shipping' => ! empty( $input['include_shipping'] ),
			'default_shipping' => max( 0, min( 100, (float) str_replace( ',', '.', (string) ( isset( $input['default_shipping'] ) ? $input['default_shipping'] : 0 ) ) ) ),
			'vat'              => ! empty( $input['vat'] ),
			'duty'             => ! empty( $input['duty'] ),
			'compare_factor'   => max( 0, (float) str_replace( ',', '.', (string) ( isset( $input['compare_factor'] ) ? $input['compare_factor'] : 0 ) ) ),
			'ship_to'          => preg_match( '/^[A-Z]{2}$/', $ship_to ) ? $ship_to : 'FI',
		);
	}

	/**
	 * Landed cost of one item.
	 *
	 * @param float  $cost      AliExpress price.
	 * @param float  $shipping  Shipping fee (0 = free, below 0 = not known: the default shipping fee).
	 * @param string $ship_from ISO country the item ships from.
	 * @param array  $s         Settings (defaults when empty).
	 * @return float
	 */
	public static function landed_cost( $cost, $shipping, $ship_from, array $s = array() ) {
		$s      = $s ? $s : self::settings();
		$landed = (float) $cost;
		if ( ! empty( $s['include_shipping'] ) ) {
			$landed += (float) $shipping < 0 ? (float) $s['default_shipping'] : (float) $shipping;
		}
		if ( ! empty( $s['vat'] ) ) {
			$landed *= 1 + self::vat_rate( (string) $s['ship_to'] ) / 100;
		}
		if ( ! empty( $s['duty'] ) && ! in_array( strtoupper( (string) $ship_from ), self::EU, true ) ) {
			$landed += 3.0;
		}
		return round( $landed, 2 );
	}

	/**
	 * Standard VAT rate AliExpress charges for an EU address (0 outside the EU): the shop's own
	 * WooCommerce rate for that country when it has one, else the country's standard rate.
	 *
	 * @param string $country ISO country.
	 * @return float Percent.
	 */
	public static function vat_rate( $country ) {
		$country = strtoupper( (string) $country );
		if ( ! in_array( $country, self::EU, true ) ) {
			return 0.0;
		}
		if ( class_exists( 'WC_Tax' ) ) {
			$rates = WC_Tax::find_rates(
				array(
					'country'   => $country,
					'tax_class' => '',
				)
			);
			foreach ( (array) $rates as $rate ) {
				if ( isset( $rate['rate'] ) && (float) $rate['rate'] > 0 ) {
					return (float) $rate['rate'];
				}
			}
		}
		$standard = array(
			'AT' => 20,
			'BE' => 21,
			'BG' => 20,
			'HR' => 25,
			'CY' => 19,
			'CZ' => 21,
			'DK' => 25,
			'EE' => 24,
			'FI' => 25.5,
			'FR' => 20,
			'DE' => 19,
			'GR' => 24,
			'HU' => 27,
			'IE' => 23,
			'IT' => 22,
			'LV' => 21,
			'LT' => 21,
			'LU' => 17,
			'MT' => 18,
			'NL' => 21,
			'PL' => 23,
			'PT' => 23,
			'RO' => 21,
			'SK' => 23,
			'SI' => 22,
			'ES' => 21,
			'SE' => 25,
		);
		return isset( $standard[ $country ] ) ? (float) $standard[ $country ] : 0.0;
	}

	/**
	 * Share of a shop price that is profit: the price without the shop's own VAT, minus the landed cost.
	 *
	 * @param float $price  Shop price.
	 * @param float $landed Landed cost.
	 * @return float|null Percent, or null when unknown.
	 */
	public static function margin( $price, $landed ) {
		$net = (float) $price;
		if ( $net <= 0 || $landed <= 0 ) {
			return null;
		}
		if ( wc_prices_include_tax() ) {
			$net = $net / ( 1 + self::vat_rate( (string) self::settings()['ship_to'] ) / 100 );
		}
		return round( ( $net - $landed ) / $net * 100 );
	}

	/**
	 * Shop price for a landed cost.
	 *
	 * @param float $landed Landed cost.
	 * @param array $s      Settings (defaults when empty).
	 * @return float
	 */
	public static function price( $landed, array $s = array() ) {
		$s    = $s ? $s : self::settings();
		$rule = null;
		foreach ( (array) $s['rules'] as $r ) {
			$to = (float) $r['to'];
			if ( $landed >= (float) $r['from'] && ( $to <= 0 || $landed <= $to ) ) {
				$rule = $r;
				break;
			}
		}
		$type  = $rule ? $rule['type'] : $s['default_type'];
		$value = (float) ( $rule ? $rule['value'] : $s['default_value'] );
		if ( 'fixed' === $type ) {
			$price = $value;
		} elseif ( 'add' === $type ) {
			$price = $landed + $value;
		} else {
			$price = $landed * $value;
		}
		return self::round_up( $price, (string) $s['rounding'] );
	}

	/**
	 * Compare-at (regular) price, or 0 when not used.
	 *
	 * @param float $price Shop price.
	 * @param array $s     Settings.
	 * @return float
	 */
	public static function compare_price( $price, array $s = array() ) {
		$s      = $s ? $s : self::settings();
		$factor = (float) $s['compare_factor'];
		return $factor > 1 ? self::round_up( $price * $factor, (string) $s['rounding'] ) : 0.0;
	}

	/**
	 * Round up to the next ending (.90, .95, .99 or whole euros).
	 *
	 * @param float  $price  Price.
	 * @param string $ending none, 90, 95, 99 or 00.
	 * @return float
	 */
	public static function round_up( $price, $ending ) {
		$price = max( 0.0, (float) $price );
		if ( 'none' === $ending ) {
			return round( $price, 2 );
		}
		if ( '00' === $ending ) {
			return (float) ceil( round( $price, 2 ) );
		}
		$cents = (int) $ending / 100;
		$whole = floor( $price );
		$cand  = $whole + $cents;
		if ( $cand + 1e-9 < $price ) {
			++$cand;
		}
		return round( $cand, 2 );
	}
}
