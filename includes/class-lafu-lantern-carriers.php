<?php
/**
 * Local carriers: which carrier has a parcel (from the courier name AliExpress gives, else the number),
 * the carrier's own tracking page, and customer-facing texts without AliExpress, Cainiao or China.
 * Numbers no rule recognises keep the shop's chosen tracking site.
 *
 * @package Lafu_Lantern
 */

defined( 'ABSPATH' ) || exit;

/**
 * Carrier detection and neutral wording.
 */
class Lafu_Lantern_Carriers {

	/**
	 * Carriers: name, words in AliExpress' courier name, number patterns, tracking page (%s = number).
	 *
	 * @return array
	 */
	public static function all() {
		$fi = 0 === strpos( determine_locale(), 'fi' );
		$sv = 0 === strpos( determine_locale(), 'sv' );
		return (array) apply_filters(
			'lafu_lantern_carriers',
			array(
				'posti'       => array(
					'name'  => 'Posti',
					'words' => array( 'posti', 'itella', 'finland post' ),
					'match' => array( '/^JJFI\d+$/i', '/^[A-Z]{2}\d{9}FI$/i' ),
					'url'   => $fi ? 'https://www.posti.fi/fi/seuranta#/lahetys/%s' : ( $sv ? 'https://www.posti.fi/sv/uppfoljning#/lahetys/%s' : 'https://www.posti.fi/en/tracking#/lahetys/%s' ),
				),
				'matkahuolto' => array(
					'name'  => 'Matkahuolto',
					'words' => array( 'matkahuolto' ),
					'match' => array( '/^MH\d{6,}$/i' ),
					'url'   => 'https://www.matkahuolto.fi/seuranta?parcelNumber=%s',
				),
				'postnord'    => array(
					'name'  => 'PostNord',
					'words' => array( 'postnord' ),
					'match' => array( '/^[A-Z]{2}\d{9}(SE|DK)$/i' ),
					'url'   => 'https://tracking.postnord.com/en/?id=%s',
				),
				'bring'       => array(
					'name'  => 'Bring',
					'words' => array( 'bring', 'posten norge' ),
					'match' => array( '/^[A-Z]{2}\d{9}NO$/i' ),
					'url'   => 'https://tracking.bring.com/tracking/%s',
				),
				'dhl'         => array(
					'name'  => 'DHL',
					'words' => array( 'dhl' ),
					'match' => array( '/^JJD\d+$/i', '/^[A-Z]{2}\d{9}DE$/i' ),
					'url'   => 'https://www.dhl.com/global-en/home/tracking.html?tracking-id=%s',
				),
				'ups'         => array(
					'name'  => 'UPS',
					'words' => array( 'ups' ),
					'match' => array( '/^1Z[0-9A-Z]{16}$/i' ),
					'url'   => 'https://www.ups.com/track?tracknum=%s',
				),
				'gls'         => array(
					'name'  => 'GLS',
					'words' => array( 'gls' ),
					'match' => array(),
					'url'   => 'https://gls-group.com/track/%s',
				),
				'dpd'         => array(
					'name'  => 'DPD',
					'words' => array( 'dpd' ),
					'match' => array(),
					'url'   => 'https://tracking.dpd.de/status/en_US/parcel/%s',
				),
			)
		);
	}

	/**
	 * The carrier of a parcel, or null when unknown.
	 *
	 * @param string $number  Tracking number.
	 * @param string $courier Courier name from AliExpress ('' when unknown).
	 * @return array|null name, url.
	 */
	public static function detect( $number, $courier = '' ) {
		$number  = strtoupper( preg_replace( '/\s+/', '', (string) $number ) );
		$courier = strtolower( (string) $courier );
		$all     = self::all();
		if ( '' !== $courier ) {
			foreach ( $all as $c ) {
				foreach ( (array) $c['words'] as $word ) {
					if ( preg_match( '/\b' . preg_quote( $word, '/' ) . '\b/', $courier ) ) {
						return array(
							'name' => (string) $c['name'],
							'url'  => sprintf( (string) $c['url'], rawurlencode( $number ) ),
						);
					}
				}
			}
		}
		foreach ( $all as $c ) {
			foreach ( (array) $c['match'] as $re ) {
				if ( '' !== $number && preg_match( $re, $number ) ) {
					return array(
						'name' => (string) $c['name'],
						'url'  => sprintf( (string) $c['url'], rawurlencode( $number ) ),
					);
				}
			}
		}
		return null;
	}

	/**
	 * Is this courier name the AliExpress/Chinese logistics side (not worth showing to customers)?
	 *
	 * @param string $courier Courier name.
	 * @return bool
	 */
	public static function is_source( $courier ) {
		return (bool) preg_match( '/cainiao|aliexpress|ali\s*express|yanwen|yunexpress|4px|sunyou|china|\bselection\b/i', (string) $courier );
	}

	/**
	 * Courier name for customers: the local carrier when known, nothing for the source side.
	 *
	 * @param array $p Parcel.
	 * @return string
	 */
	public static function label( array $p ) {
		$number  = isset( $p['number'] ) ? (string) $p['number'] : '';
		$courier = ! empty( $p['courier'] ) ? (string) $p['courier'] : ( isset( $p['carrier'] ) ? (string) $p['carrier'] : '' );
		$known   = self::detect( $number, $courier );
		if ( $known ) {
			return $known['name'];
		}
		return Lafu_Lantern_Settings::get( 'tracking_neutral' ) && self::is_source( $courier ) ? '' : $courier;
	}

	/**
	 * A tracking event text for customers: no AliExpress, Cainiao or China, no Chinese characters.
	 *
	 * @param string $text Event text.
	 * @return string
	 */
	public static function clean( $text ) {
		$text = (string) $text;
		if ( ! Lafu_Lantern_Settings::get( 'tracking_neutral' ) ) {
			return $text;
		}
		$text = preg_replace( '/[\x{3000}-\x{303F}\x{3400}-\x{4DBF}\x{4E00}-\x{9FFF}\x{FF00}-\x{FFEF}]+/u', '', $text );
		$text = preg_replace( '/\b(cainiao|aliexpress|ali\s*express)(\s+(selection|standard|premium|saver|shipping|logistics|network))*\b/i', '', $text );
		// AliExpress writes its events in English: an English word keeps the sentence in one language.
		$origin = preg_match( '/[^\x00-\x7F]/', $text ) ? __( 'the origin country', 'lafu-lantern' ) : 'the origin country';
		$text   = preg_replace( '/\s*\b(in|at)?\s*(shenzhen|guangzhou|dongguan|yiwu|hangzhou|shanghai|beijing|hong\s*kong|jinhua|foshan|xiamen|ningbo|quanzhou|suzhou|tianjin)\b/i', '', $text );
		$text   = preg_replace( '/\b(mainland\s+)?china\b|\bchinese\b|\bP\.?\s?R\.?\s?C\.?\b/i', $origin, $text );
		$text   = preg_replace( '/\b(kiina\w*|kina|kinas?|chine|chinas?)\b/iu', __( 'the origin country', 'lafu-lantern' ), $text );
		$text   = preg_replace( '/\s{2,}/', ' ', $text );
		$text   = preg_replace( '/\s+([,.;:)])/', '$1', $text );
		return trim( (string) $text, " \t\n\r\0\x0B,;:-" );
	}
}
