<?php
/**
 * Licence key: save, take a seat, release.
 *
 * @package Lafu_Lantern
 */

defined( 'ABSPATH' ) || exit;

/**
 * The key is checked by the LAFU Lantern service on every call; this class only stores it and takes
 * or frees this shop's seat with the LAFU licence service.
 */
class Lafu_Lantern_License {

	const OPTION_KEY  = 'lafu_lantern_license_key';
	const PRODUCT     = 'lafu-lantern';
	const DEFAULT_URL = 'https://license.lanetti.fi';

	/**
	 * Licence service address.
	 *
	 * @return string
	 */
	public static function service() {
		if ( defined( 'LAFU_LANTERN_LICENSE_URL' ) && LAFU_LANTERN_LICENSE_URL ) {
			return untrailingslashit( (string) LAFU_LANTERN_LICENSE_URL );
		}
		return self::DEFAULT_URL;
	}

	/**
	 * Stored key.
	 *
	 * @return string
	 */
	public static function get_key() {
		return trim( (string) get_option( self::OPTION_KEY, '' ) );
	}

	/**
	 * Key with only the end visible.
	 *
	 * @return string
	 */
	public static function masked_key() {
		$key = self::get_key();
		return '' === $key ? '' : str_repeat( '•', 8 ) . substr( $key, -4 );
	}

	/**
	 * Body for the licence service.
	 *
	 * @param string $key Key.
	 * @return array
	 */
	private static function body( $key ) {
		$site = home_url( '/' );
		$host = wp_parse_url( $site, PHP_URL_HOST );
		return array(
			'licenseKey'    => $key,
			'productSlug'   => self::PRODUCT,
			'siteHost'      => is_string( $host ) ? $host : '',
			'siteUrl'       => $site,
			'instanceId'    => (string) get_current_blog_id(),
			'pluginVersion' => LAFU_LANTERN_VERSION,
		);
	}

	/**
	 * POST to the licence service.
	 *
	 * @param string $path Path on the licence service, for example activate or deactivate.
	 * @param array  $body Body; the stored key and this shop when empty.
	 * @return array ok, errorCode, data.
	 */
	public static function request( $path, array $body = array() ) {
		$response = wp_remote_post(
			self::service() . '/' . $path,
			array(
				'timeout' => 12,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( $body ? $body : self::body( self::get_key() ) ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return array(
				'ok'        => false,
				'errorCode' => 'unavailable',
				'data'      => array(),
			);
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$data = is_array( $data ) ? $data : array();
		$ok   = 200 === $code && ! empty( $data['ok'] );
		$err  = isset( $data['errorCode'] ) ? (string) $data['errorCode'] : '';
		if ( ! $ok && '' === $err ) {
			$err = $code >= 500 || 0 === $code || 429 === $code ? 'unavailable' : 'invalid';
		}
		return array(
			'ok'        => $ok,
			'errorCode' => $ok ? '' : $err,
			'data'      => $data,
		);
	}

	/**
	 * Save a key and take this shop's seat.
	 *
	 * @param string $key Key.
	 * @return array ok, message.
	 */
	public static function save( $key ) {
		$key = trim( (string) $key );
		if ( 0 !== strpos( $key, 'oma_lic_' ) ) {
			return array(
				'ok'      => false,
				'message' => __( 'That does not look like a LAFU licence key. It starts with oma_lic_.', 'lafu-lantern' ),
			);
		}
		$result = self::request( 'activate', self::body( $key ) );
		if ( ! $result['ok'] && 'unavailable' !== $result['errorCode'] ) {
			return array(
				'ok'      => false,
				'message' => self::message( $result['errorCode'] ),
			);
		}
		update_option( self::OPTION_KEY, $key, false );
		delete_transient( 'lafu_lantern_usage' );
		return array(
			'ok'      => true,
			'message' => __( 'Licence saved.', 'lafu-lantern' ),
		);
	}

	/**
	 * Free this shop's seat and forget the key.
	 */
	public static function remove() {
		$key = self::get_key();
		if ( '' !== $key ) {
			self::request( 'deactivate', self::body( $key ) );
		}
		delete_option( self::OPTION_KEY );
		delete_transient( 'lafu_lantern_usage' );
	}

	/**
	 * Message for a licence error code.
	 *
	 * @param string $code Code.
	 * @return string
	 */
	public static function message( $code ) {
		$messages = array(
			'key_unknown'      => __( 'This licence key was not found.', 'lafu-lantern' ),
			'key_suspended'    => __( 'This licence is suspended.', 'lafu-lantern' ),
			'key_expired'      => __( 'This licence has expired.', 'lafu-lantern' ),
			'product_mismatch' => __( 'This key is for another LAFU product.', 'lafu-lantern' ),
			'seat_exhausted'   => __( 'All shops of this licence are in use. Free one in your LAFU account or upgrade.', 'lafu-lantern' ),
			'site_mismatch'    => __( 'This licence belongs to another shop.', 'lafu-lantern' ),
		);
		return isset( $messages[ $code ] ) ? $messages[ $code ] : __( 'The licence could not be checked.', 'lafu-lantern' );
	}
}
