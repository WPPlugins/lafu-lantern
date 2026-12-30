<?php
/**
 * The shop's own AliExpress dropshipping account connection.
 *
 * @package Lafu_Lantern
 */

defined( 'ABSPATH' ) || exit;

/**
 * Orders are placed with the merchant's own AliExpress buyer account, so each shop connects its own
 * account. The token is kept in a non-autoloaded option and renewed by itself a week before it runs
 * out, for as long as AliExpress accepts the refresh token. The admin only hears about it when that
 * renewal is not possible: a small notice with one button, and an email.
 */
class Lafu_Lantern_Account {

	const OPTION        = 'lafu_lantern_ae_token';
	const REFRESH_HOOK  = 'lafu_lantern_refresh_token';
	const REJECTED_FLAG = 'lafu_lantern_ae_rejected';
	const WARNED_FLAG   = 'lafu_lantern_ae_warned';
	const SNOOZE_META   = 'lafu_lantern_renew_snooze';

	/**
	 * Days before the end that the connection renews by itself.
	 */
	const RENEW_DAYS = 7;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( self::REFRESH_HOOK, array( __CLASS__, 'maybe_refresh' ) );
		add_action( self::REFRESH_HOOK, array( __CLASS__, 'maybe_warn_by_email' ), 20 );
		if ( ! wp_next_scheduled( self::REFRESH_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'twicedaily', self::REFRESH_HOOK );
		}
		add_action( 'admin_init', array( __CLASS__, 'handle_oauth_return' ) );
		add_action( 'admin_notices', array( __CLASS__, 'expiry_notice' ) );
		add_action( 'admin_post_lafu_lantern_renew_snooze', array( __CLASS__, 'snooze_notice' ) );
	}

	/**
	 * Whether the connection can renew by itself: a refresh token AliExpress still accepts and a licence key.
	 *
	 * @return bool
	 */
	public static function can_renew() {
		$token = self::token();
		return ! empty( $token['refreshToken'] ) && '' !== Lafu_Lantern_License::get_key()
			&& ( empty( $token['refreshExpiresAt'] ) || (int) $token['refreshExpiresAt'] / 1000 > time() );
	}

	/**
	 * Stored token data.
	 *
	 * @return array accessToken, refreshToken, expiresAt, refreshExpiresAt (ms), account.
	 */
	public static function token() {
		$token = get_option( self::OPTION, array() );
		return is_array( $token ) ? $token : array();
	}

	/**
	 * Access token, or '' when missing or expired.
	 *
	 * @return string
	 */
	public static function access_token() {
		$token = self::token();
		if ( empty( $token['accessToken'] ) ) {
			return '';
		}
		if ( ! empty( $token['expiresAt'] ) && (int) $token['expiresAt'] / 1000 < time() ) {
			self::maybe_refresh();
			$token = self::token();
			if ( ! empty( $token['expiresAt'] ) && (int) $token['expiresAt'] / 1000 < time() ) {
				return '';
			}
		}
		return (string) $token['accessToken'];
	}

	/**
	 * Save a token (from OAuth, a paste or a migration).
	 *
	 * @param array $token Token fields.
	 */
	public static function save( array $token ) {
		$clean = array(
			'accessToken'      => isset( $token['accessToken'] ) ? sanitize_text_field( (string) $token['accessToken'] ) : '',
			'refreshToken'     => isset( $token['refreshToken'] ) ? sanitize_text_field( (string) $token['refreshToken'] ) : '',
			'expiresAt'        => isset( $token['expiresAt'] ) ? (int) $token['expiresAt'] : 0,
			'refreshExpiresAt' => isset( $token['refreshExpiresAt'] ) ? (int) $token['refreshExpiresAt'] : 0,
			'account'          => isset( $token['account'] ) ? sanitize_text_field( (string) $token['account'] ) : '',
		);
		update_option( self::OPTION, $clean, false );
		delete_transient( self::REJECTED_FLAG );
	}

	/**
	 * Forget the connection.
	 */
	public static function disconnect() {
		delete_option( self::OPTION );
		delete_transient( self::REJECTED_FLAG );
	}

	/**
	 * Remember that AliExpress refused the token.
	 */
	public static function mark_rejected() {
		set_transient( self::REJECTED_FLAG, 1, DAY_IN_SECONDS );
	}

	/**
	 * Renew the token when it runs out within a week and a refresh token is still valid. Runs twice a
	 * day, so a failed try is repeated well before the end.
	 *
	 * @return bool Renewed.
	 */
	public static function maybe_refresh() {
		if ( ! self::can_renew() ) {
			return false;
		}
		$token   = self::token();
		$expires = (int) ( isset( $token['expiresAt'] ) ? $token['expiresAt'] : 0 ) / 1000;
		if ( $expires > time() + self::RENEW_DAYS * DAY_IN_SECONDS ) {
			return false;
		}
		$answer = Lafu_Lantern_Api::call( 'token-refresh', array( 'refreshToken' => (string) $token['refreshToken'] ), false );
		if ( empty( $answer['ok'] ) || empty( $answer['token']['accessToken'] ) ) {
			return false;
		}
		self::save( $answer['token'] );
		return true;
	}

	/**
	 * Email the shop admin once a day when the connection needs them (see needs_attention()), so
	 * syncing, orders and tracking never stop unnoticed.
	 */
	public static function maybe_warn_by_email() {
		$token = self::token();
		if ( empty( $token['accessToken'] ) || get_transient( self::WARNED_FLAG ) ) {
			return;
		}
		if ( ! self::needs_attention() ) {
			return;
		}
		$days     = self::days_left();
		$rejected = (bool) get_transient( self::REJECTED_FLAG );
		// Daily while there is still time, weekly once the connection is gone.
		set_transient( self::WARNED_FLAG, 1, ( $rejected || $days < 0 ) ? WEEK_IN_SECONDS : DAY_IN_SECONDS );
		if ( $rejected || $days < 0 ) {
			$text = __( 'AliExpress no longer accepts the LAFU Lantern connection of your shop. Syncing, ordering and tracking are paused until you connect AliExpress again.', 'lafu-lantern' );
		} else {
			/* translators: %d: days left */
			$text = sprintf( _n( 'The AliExpress connection of LAFU Lantern runs out in %d day and could not be renewed by itself. Connect AliExpress again so syncing, ordering and tracking keep working.', 'The AliExpress connection of LAFU Lantern runs out in %d days and could not be renewed by itself. Connect AliExpress again so syncing, ordering and tracking keep working.', $days, 'lafu-lantern' ), $days );
		}
		wp_mail(
			get_option( 'admin_email' ),
			/* translators: %s: site name */
			sprintf( __( '[%s] Connect AliExpress again in LAFU Lantern', 'lafu-lantern' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ),
			$text . "\n\n" . self::return_url()
		);
	}

	/**
	 * Address AliExpress sends the merchant back to after signing in.
	 *
	 * @return string
	 */
	public static function return_url() {
		return admin_url( 'admin.php?page=lafu-lantern&view=settings&section=connection' );
	}

	/**
	 * Start the one-click AliExpress sign-in.
	 *
	 * @return array ok, url or message.
	 */
	public static function start_oauth() {
		// The way back carries a WordPress nonce, checked before the sign-in is claimed.
		$back   = add_query_arg( 'lafu_lantern_state', wp_create_nonce( 'lafu_lantern_oauth' ), self::return_url() );
		$answer = Lafu_Lantern_Api::call( 'oauth-start', array( 'returnUrl' => $back ), false );
		if ( empty( $answer['ok'] ) || empty( $answer['url'] ) ) {
			return array(
				'ok'      => false,
				'message' => isset( $answer['message'] ) ? $answer['message'] : __( 'The AliExpress sign-in could not be started.', 'lafu-lantern' ),
			);
		}
		return array(
			'ok'  => true,
			'url' => (string) $answer['url'],
		);
	}

	/**
	 * Back from AliExpress: claim the token with the one-time code.
	 */
	public static function handle_oauth_return() {
		if ( ! isset( $_GET['lantern_oauth'], $_GET['page'] ) || 'lafu-lantern' !== $_GET['page'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only decides whether this is a return from AliExpress; the nonce is checked below.
			return;
		}
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$state = isset( $_GET['lafu_lantern_state'] ) ? sanitize_text_field( wp_unslash( $_GET['lafu_lantern_state'] ) ) : '';
		if ( ! wp_verify_nonce( $state, 'lafu_lantern_oauth' ) ) {
			wp_safe_redirect( add_query_arg( 'lantern_connect', 'failed', self::return_url() ) );
			exit;
		}
		$code   = sanitize_text_field( wp_unslash( $_GET['lantern_oauth'] ) );
		$answer = Lafu_Lantern_Api::call( 'oauth-claim', array( 'nonce' => $code ), false );
		$status = 'connected';
		if ( ! empty( $answer['ok'] ) && ! empty( $answer['token']['accessToken'] ) ) {
			self::save( $answer['token'] );
		} else {
			$status = 'failed';
		}
		wp_safe_redirect( add_query_arg( 'lantern_connect', $status, self::return_url() ) );
		exit;
	}

	/**
	 * Days until the connection runs out, or null when there is none.
	 *
	 * @return int|null
	 */
	public static function days_left() {
		$token = self::token();
		if ( empty( $token['accessToken'] ) || empty( $token['expiresAt'] ) ) {
			return null;
		}
		return (int) floor( ( (int) $token['expiresAt'] / 1000 - time() ) / DAY_IN_SECONDS );
	}

	/**
	 * Whether the admin has to act: AliExpress refused the connection, it has run out, it runs out
	 * within a week and cannot renew by itself, or renewal kept failing until 3 days were left.
	 *
	 * @return bool
	 */
	public static function needs_attention() {
		if ( get_transient( self::REJECTED_FLAG ) ) {
			return true;
		}
		$days = self::days_left();
		if ( null === $days ) {
			return false;
		}
		return $days < ( self::can_renew() ? 3 : self::RENEW_DAYS );
	}

	/**
	 * A small notice with one button that goes straight to the AliExpress sign-in. "Later" hides it
	 * for this user for a day.
	 */
	public static function expiry_notice() {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! self::needs_attention() ) {
			return;
		}
		$snoozed = (int) get_user_meta( get_current_user_id(), self::SNOOZE_META, true );
		if ( $snoozed > time() ) {
			return;
		}
		$days = self::days_left();
		if ( get_transient( self::REJECTED_FLAG ) || ( null !== $days && $days < 0 ) ) {
			$text = __( 'LAFU Lantern: the AliExpress connection has stopped. Syncing and orders are paused.', 'lafu-lantern' );
		} else {
			/* translators: %d: days left */
			$text = sprintf( _n( 'LAFU Lantern: the AliExpress connection runs out in %d day.', 'LAFU Lantern: the AliExpress connection runs out in %d days.', (int) $days, 'lafu-lantern' ), (int) $days );
		}
		$later = wp_nonce_url( admin_url( 'admin-post.php?action=lafu_lantern_renew_snooze' ), 'lafu_lantern_renew_snooze' );
		?>
		<div class="notice notice-warning is-dismissible">
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:flex;flex-wrap:wrap;align-items:center;gap:8px 12px;margin:8px 0">
				<input type="hidden" name="action" value="lafu_lantern_ae_connect">
				<?php wp_nonce_field( 'lafu_lantern_ae_connect' ); ?>
				<span><?php echo esc_html( $text ); ?></span>
				<button type="submit" class="button button-primary button-small"><?php esc_html_e( 'Renew connection', 'lafu-lantern' ); ?></button>
				<a href="<?php echo esc_url( $later ); ?>"><?php esc_html_e( 'Later', 'lafu-lantern' ); ?></a>
			</form>
		</div>
		<?php
	}

	/**
	 * "Later" on the notice: hide it for this user for a day.
	 */
	public static function snooze_notice() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'lafu-lantern' ), 403 );
		}
		check_admin_referer( 'lafu_lantern_renew_snooze' );
		update_user_meta( get_current_user_id(), self::SNOOZE_META, time() + DAY_IN_SECONDS );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}
}
