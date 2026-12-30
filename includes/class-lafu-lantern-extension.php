<?php
/**
 * Endpoints for the LAFU Lantern Chrome extension.
 *
 * @package Lafu_Lantern
 */

defined( 'ABSPATH' ) || exit;

/**
 * The extension talks to the shop under lafu-lantern/v1/ext/* with the header X-Lantern-Ext-Key.
 * The shop keeps only a SHA-256 hash of that key and the user who created it; requests run as that
 * user, so imports follow their rights. The key is shown once, inside a "connection code" (the shop
 * address and key, base64url JSON) that the merchant pastes into the extension. A new code replaces
 * the old one. Wrong keys are rate limited per address.
 */
class Lafu_Lantern_Extension {

	const OPTION      = 'lafu_lantern_ext';
	const HEADER      = 'x_lantern_ext_key';
	const SHOW_PREFIX = 'lafu_lantern_ext_code_';
	const FAIL_PREFIX = 'lafu_lantern_ext_fail_';
	const MAX_FAILS   = 20;
	const MAX_IDS     = 60;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		// Authenticate inside the REST API only (like application passwords), before lockdown plugins,
		// and only for the extension routes.
		add_filter( 'rest_authentication_errors', array( __CLASS__, 'authenticate' ), 0 );
		// A key-authenticated request may only run the extension's own handlers.
		add_filter( 'rest_request_before_callbacks', array( __CLASS__, 'guard_handler' ), 1, 3 );
	}

	/**
	 * Whether this request authenticated with the extension key.
	 *
	 * @var bool
	 */
	private static $by_key = false;

	/**
	 * Route prefix of the extension.
	 *
	 * @return string
	 */
	private static function route_prefix() {
		return '/' . Lafu_Lantern_Rest::NS . '/ext/';
	}

	/**
	 * The raw key header (compared only, through its hash).
	 *
	 * @return string
	 */
	private static function header_key() {
		return isset( $_SERVER['HTTP_X_LANTERN_EXT_KEY'] ) ? trim( sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_LANTERN_EXT_KEY'] ) ) ) : '';
	}

	/**
	 * Whether a key matches the stored hash.
	 *
	 * @param string $key Key.
	 * @return bool
	 */
	private static function key_ok( $key ) {
		$state = self::state();
		return '' !== $key && ! empty( $state['hash'] ) && hash_equals( (string) $state['hash'], hash( 'sha256', $key ) );
	}

	/**
	 * REST authentication: a valid key on an extension route signs in the key's user.
	 *
	 * @param WP_Error|null|true $result Earlier result.
	 * @return WP_Error|null|true
	 */
	public static function authenticate( $result ) {
		if ( null !== $result || '' === self::header_key() ) {
			return $result;
		}
		$route = isset( $GLOBALS['wp']->query_vars['rest_route'] ) ? (string) $GLOBALS['wp']->query_vars['rest_route'] : '';
		if ( 0 !== strpos( '/' . ltrim( $route, '/' ), self::route_prefix() ) ) {
			return $result;
		}
		$state = self::state();
		$user  = ! empty( $state['user'] ) ? get_user_by( 'id', (int) $state['user'] ) : false;
		if ( ! $user || ! user_can( $user, 'manage_woocommerce' ) || ! self::key_ok( self::header_key() ) ) {
			return $result; // can() answers with the right error and counts wrong keys.
		}
		wp_set_current_user( $user->ID );
		self::$by_key = true;
		return true;
	}

	/**
	 * Only the extension's own handlers run for a key-authenticated request.
	 *
	 * @param mixed           $response Response so far.
	 * @param array           $handler  Route handler.
	 * @param WP_REST_Request $request  Request.
	 * @return mixed
	 */
	public static function guard_handler( $response, $handler, $request ) {
		unset( $request );
		$cb = isset( $handler['permission_callback'] ) ? $handler['permission_callback'] : null;
		if ( self::$by_key && ! ( is_array( $cb ) && __CLASS__ === $cb[0] && 'can' === $cb[1] ) ) {
			return new WP_Error( 'ext_route', __( 'This connection code is only for the LAFU Lantern extension.', 'lafu-lantern' ), array( 'status' => 401 ) );
		}
		return $response;
	}

	/**
	 * Stored state: hash, user, created, last use.
	 *
	 * @return array
	 */
	public static function state() {
		$s = get_option( self::OPTION, array() );
		return is_array( $s ) ? $s : array();
	}

	/**
	 * Whether a key exists.
	 *
	 * @return bool
	 */
	public static function enabled() {
		$s = self::state();
		return ! empty( $s['hash'] );
	}

	/**
	 * New key for the current user; returns the connection code (shown once).
	 *
	 * @return string
	 */
	public static function create_code() {
		$key = wp_generate_password( 48, false, false );
		update_option(
			self::OPTION,
			array(
				'hash'    => hash( 'sha256', $key ),
				'user'    => get_current_user_id(),
				'created' => time(),
				'last'    => 0,
			),
			false
		);
		$code = rtrim(
			strtr(
				base64_encode( // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- the connection code is base64url JSON by design, not obfuscation.
					(string) wp_json_encode(
						array(
							'u' => home_url( '/' ),
							'k' => $key,
						)
					)
				),
				'+/',
				'-_'
			),
			'='
		);
		set_transient( self::SHOW_PREFIX . get_current_user_id(), $code, 2 * MINUTE_IN_SECONDS );
		return $code;
	}

	/**
	 * Turn the extension off for this shop.
	 */
	public static function disable() {
		delete_option( self::OPTION );
	}

	/**
	 * The code created in the last minutes by this user (shown once in the settings dialog).
	 *
	 * @return string
	 */
	public static function take_shown_code() {
		$key  = self::SHOW_PREFIX . get_current_user_id();
		$code = (string) get_transient( $key );
		delete_transient( $key );
		return $code;
	}

	/**
	 * Routes.
	 */
	public static function routes() {
		foreach ( array( 'hello', 'check', 'estimate', 'preview', 'categories', 'import', 'store' ) as $route ) {
			register_rest_route(
				Lafu_Lantern_Rest::NS,
				'/ext/' . $route,
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'route_' . $route ),
					'permission_callback' => array( __CLASS__, 'can' ),
				)
			);
		}
	}

	/**
	 * Key check: constant-time against the stored hash; the request then runs as the key's user.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public static function can( WP_REST_Request $request ) {
		$key   = (string) $request->get_header( self::HEADER );
		$state = self::state();
		$user  = isset( $state['user'] ) ? get_user_by( 'id', (int) $state['user'] ) : false;
		if ( self::key_ok( $key ) && $user && user_can( $user, 'manage_woocommerce' ) ) {
			wp_set_current_user( $user->ID );
			if ( empty( $state['last'] ) || (int) $state['last'] < time() - HOUR_IN_SECONDS ) {
				$state['last'] = time();
				update_option( self::OPTION, $state, false );
			}
			return true;
		}
		// Only wrong keys count towards the lockout, so a valid key always gets through.
		$ip   = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$fail = self::FAIL_PREFIX . md5( $ip );
		$n    = (int) get_transient( $fail );
		set_transient( $fail, $n + 1, 10 * MINUTE_IN_SECONDS );
		if ( $n >= self::MAX_FAILS ) {
			return new WP_Error( 'ext_locked', __( 'Too many wrong keys. Try again in 10 minutes.', 'lafu-lantern' ), array( 'status' => 429 ) );
		}
		return new WP_Error( 'ext_key', __( 'This connection code is not valid any more. Create a new one in LAFU Lantern > Settings > Connection.', 'lafu-lantern' ), array( 'status' => 401 ) );
	}

	/**
	 * Answer with HTTP 200.
	 *
	 * @param array $data Data.
	 * @return WP_REST_Response
	 */
	private static function out( array $data ) {
		return new WP_REST_Response( $data, 200 );
	}

	/**
	 * Clean AliExpress product ids from a request list.
	 *
	 * @param mixed $raw List.
	 * @return string[]
	 */
	private static function ids( $raw ) {
		$out = array();
		foreach ( array_slice( (array) $raw, 0, self::MAX_IDS ) as $id ) {
			$id = preg_replace( '/\D/', '', (string) ( is_array( $id ) && isset( $id['id'] ) ? $id['id'] : $id ) );
			if ( strlen( $id ) >= 6 && strlen( $id ) <= 20 ) {
				$out[] = $id;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Shop, plan and connection.
	 *
	 * @return WP_REST_Response
	 */
	public static function route_hello() {
		$usage = '' !== Lafu_Lantern_License::get_key() ? Lafu_Lantern_Api::usage() : array();
		return self::out(
			array(
				'ok'         => true,
				'version'    => LAFU_LANTERN_VERSION,
				'shop'       => array(
					'name'     => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
					'url'      => home_url( '/' ),
					'currency' => get_woocommerce_currency(),
					'locale'   => get_locale(),
					'admin'    => Lafu_Lantern_Admin::url(),
				),
				'plan'       => ! empty( $usage['ok'] ) ? array(
					'tier'           => (string) $usage['plan']['tier'],
					'requestsPerDay' => (int) $usage['plan']['requestsPerDay'],
					'usedToday'      => (int) $usage['usedToday'],
				) : null,
				'aliexpress' => array( 'connected' => '' !== Lafu_Lantern_Account::access_token() ),
			)
		);
	}

	/**
	 * Which AliExpress products are already in the shop (one query, no AliExpress request).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function route_check( WP_REST_Request $request ) {
		$ids   = self::ids( $request->get_param( 'ids' ) );
		$items = array_fill_keys(
			$ids,
			array(
				'imported' => false,
				'edit'     => null,
			)
		);
		if ( $ids ) {
			$posts = get_posts(
				array(
					'post_type'      => 'product',
					'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
					'posts_per_page' => self::MAX_IDS,
					'fields'         => 'ids',
					'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- one IN lookup for up to 60 ids.
						array(
							'key'     => '_lantern_ae_id',
							'value'   => $ids,
							'compare' => 'IN',
						),
					),
				)
			);
			foreach ( $posts as $post_id ) {
				$ae = (string) get_post_meta( (int) $post_id, '_lantern_ae_id', true );
				if ( isset( $items[ $ae ] ) ) {
					$items[ $ae ] = array(
						'imported' => true,
						'edit'     => get_edit_post_link( (int) $post_id, 'raw' ),
					);
				}
			}
		}
		return self::out(
			array(
				'ok'    => true,
				'items' => (object) $items,
			)
		);
	}

	/**
	 * Shop prices for AliExpress prices seen on the page (price rules only, no shipping, no AliExpress request).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function route_estimate( WP_REST_Request $request ) {
		$currency = get_woocommerce_currency();
		$s        = Lafu_Lantern_Pricing::settings();
		$out      = array();
		foreach ( array_slice( (array) $request->get_param( 'items' ), 0, self::MAX_IDS ) as $item ) {
			if ( ! is_array( $item ) || empty( $item['id'] ) ) {
				continue;
			}
			$id    = preg_replace( '/\D/', '', (string) $item['id'] );
			$price = isset( $item['price'] ) ? (float) $item['price'] : 0;
			$cur   = isset( $item['currency'] ) ? strtoupper( sanitize_key( (string) $item['currency'] ) ) : '';
			if ( '' === $id ) {
				continue;
			}
			$out[ $id ] = $price > 0 && $cur === $currency ? Lafu_Lantern_Pricing::price( Lafu_Lantern_Pricing::landed_cost( $price, -1, 'CN', $s ), $s ) : null;
		}
		return self::out(
			array(
				'ok'       => true,
				'currency' => $currency,
				'items'    => (object) $out,
			)
		);
	}

	/**
	 * The plugin's import preview.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function route_preview( WP_REST_Request $request ) {
		return Lafu_Lantern_Rest::preview( $request );
	}

	/**
	 * The plugin's import.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function route_import( WP_REST_Request $request ) {
		return Lafu_Lantern_Rest::import( $request );
	}

	/**
	 * A store's product ids collected in the browser: kept for 30 minutes, the Stores tab opens with them.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function route_store( WP_REST_Request $request ) {
		return rest_ensure_response( Lafu_Lantern_Bulk::stash_store( (array) $request->get_json_params() ) );
	}

	/**
	 * Product categories for the import dialog.
	 *
	 * @return WP_REST_Response
	 */
	public static function route_categories() {
		$terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
				'number'     => 500,
				'orderby'    => 'name',
			)
		);
		$out   = array();
		foreach ( is_wp_error( $terms ) ? array() : $terms as $term ) {
			$out[] = array(
				'id'     => (int) $term->term_id,
				'name'   => wp_specialchars_decode( $term->name, ENT_QUOTES ),
				'parent' => (int) $term->parent,
			);
		}
		return self::out(
			array(
				'ok'         => true,
				'categories' => $out,
			)
		);
	}
}
