<?php
/**
 * Client for the LAFU Lantern service on OMA.
 *
 * @package Lafu_Lantern
 */

defined( 'ABSPATH' ) || exit;

/**
 * Every AliExpress call goes through the LAFU Lantern service: it checks the licence, counts the
 * plan's daily requests and signs the AliExpress request. The shop's own AliExpress connection
 * travels with each call; the AliExpress app secret never reaches the shop.
 */
class Lafu_Lantern_Api {

	/**
	 * Service address without a trailing slash. A staging site can point elsewhere with the
	 * LAFU_LANTERN_API_URL constant.
	 *
	 * @return string
	 */
	public static function base() {
		if ( defined( 'LAFU_LANTERN_API_URL' ) && LAFU_LANTERN_API_URL ) {
			return untrailingslashit( (string) LAFU_LANTERN_API_URL );
		}
		return 'https://oma.lanetti.fi/api/lantern/v1';
	}

	/**
	 * Call one action.
	 *
	 * @param string $action  usage, search, feeds, feed, categories, product, freight, order, order-status, tracking, benefits,
	 *                        token-refresh, oauth-start, oauth-claim.
	 * @param array  $body    JSON body.
	 * @param bool   $with_ae Send the shop's AliExpress token.
	 * @return array Decoded answer; on failure `ok` false with `error` and `message`.
	 */
	public static function call( $action, array $body = array(), $with_ae = true ) {
		$key = Lafu_Lantern_License::get_key();
		if ( '' === $key ) {
			return self::error( 'licence', __( 'Enter your LAFU Lantern licence key first.', 'lafu-lantern' ) );
		}
		$headers = array(
			'Content-Type'      => 'application/json',
			'Accept'            => 'application/json',
			'X-Lantern-Key'     => $key,
			'X-Lantern-Site'    => home_url( '/' ),
			'X-Lantern-Version' => LAFU_LANTERN_VERSION,
		);
		if ( $with_ae ) {
			$token = Lafu_Lantern_Account::access_token();
			if ( '' === $token ) {
				return self::error( 'ae_token', __( 'Connect your AliExpress account first.', 'lafu-lantern' ) );
			}
			$headers['X-AE-Token'] = $token;
		}
		if ( $with_ae && function_exists( 'get_woocommerce_currency' ) && ! isset( $body['currency'] ) ) {
			$body['currency'] = get_woocommerce_currency(); // Prices come back in the shop's currency.
		}
		$response = wp_remote_post(
			self::base() . '/' . rawurlencode( $action ),
			array(
				'timeout' => 'order' === $action ? 45 : 25,
				'headers' => $headers,
				'body'    => wp_json_encode( (object) $body ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return self::error( 'unavailable', __( 'LAFU Lantern could not be reached. Try again in a moment.', 'lafu-lantern' ) );
		}
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) ) {
			return self::error( 'unavailable', __( 'LAFU Lantern answered with something unexpected. Try again in a moment.', 'lafu-lantern' ) );
		}
		if ( empty( $data['ok'] ) ) {
			$error = isset( $data['error'] ) ? (string) $data['error'] : 'error';
			if ( 'ae_token' === $error ) {
				Lafu_Lantern_Account::mark_rejected();
			}
			if ( 'quota' === $error ) {
				set_transient( 'lafu_lantern_quota_hit', 1, HOUR_IN_SECONDS );
			}
			return self::error( $error, isset( $data['message'] ) ? (string) $data['message'] : __( 'Something went wrong.', 'lafu-lantern' ) );
		}
		return $data;
	}

	/**
	 * Error answer in the same shape as the service's.
	 *
	 * @param string $code    Error code.
	 * @param string $message Message for the merchant.
	 * @return array
	 */
	public static function error( $code, $message ) {
		return array(
			'ok'      => false,
			'error'   => $code,
			'message' => $message,
		);
	}

	/**
	 * Plan, quota and today's usage, cached for five minutes.
	 *
	 * @param bool $fresh Skip the cache.
	 * @return array
	 */
	public static function usage( $fresh = false ) {
		$cached = $fresh ? false : get_transient( 'lafu_lantern_usage' );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$usage = self::call( 'usage', array(), false );
		if ( ! empty( $usage['ok'] ) ) {
			set_transient( 'lafu_lantern_usage', $usage, 5 * MINUTE_IN_SECONDS );
		}
		return $usage;
	}
}
