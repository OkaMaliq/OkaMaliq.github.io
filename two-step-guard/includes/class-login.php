<?php
/**
 * The second step on the login screen.
 *
 * @package TwoStepGuard
 */

namespace TwoStepGuard;

use WP_Error;
use WP_User;

final class Login {

	const ACTION  = 'two_step_guard';
	const TIMEOUT = 10 * MINUTE_IN_SECONDS;

	/** @var bool Whether this request signed in with an application password. */
	private static $app_password = false;

	public static function init(): void {
		add_action(
			'application_password_did_authenticate',
			static function () {
				self::$app_password = true;
			}
		);
		add_filter( 'authenticate', array( __CLASS__, 'after_password' ), 1000, 3 );
		add_action( 'login_form_' . self::ACTION, array( __CLASS__, 'second_step' ) );
	}

	/**
	 * Stops the login after a correct password, before any login cookie is set.
	 *
	 * @param WP_User|WP_Error|null $user     Result so far.
	 * @param string                $username Submitted name.
	 * @param string                $password Submitted password.
	 */
	public static function after_password( $user, $username, $password ) {
		// With no name and password, WordPress is reading an existing login cookie.
		$has_credentials = ! empty( $username ) || ! empty( $password );
		if ( ! $user instanceof WP_User || ! $has_credentials || self::$app_password || ! Account::is_enabled( $user->ID ) ) {
			return $user;
		}

		$is_api = ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST );
		if ( $is_api || wp_doing_ajax() || headers_sent() ) {
			return new WP_Error( 'two_step_required', __( 'This account uses two-step login. Log in on the normal login page, or use an application password for apps.', 'two-step-guard' ) );
		}

		// phpcs:disable WordPress.Security.NonceVerification -- The login form has no nonce; the password was just checked.
		$token = bin2hex( random_bytes( 32 ) );
		set_transient(
			self::transient( $token ),
			array(
				'user'     => $user->ID,
				'password' => wp_hash( $user->user_pass ),
				'remember' => ! empty( $_POST['rememberme'] ),
				'redirect' => isset( $_REQUEST['redirect_to'] ) ? sanitize_url( wp_unslash( $_REQUEST['redirect_to'] ) ) : '',
				'interim'  => isset( $_REQUEST['interim-login'] ),
			),
			self::TIMEOUT
		);
		// phpcs:enable
		self::cookie( $token );
		nocache_headers();
		wp_safe_redirect( self::url() );
		exit;
	}

	public static function second_step(): void {
		nocache_headers();
		$token = isset( $_COOKIE[ self::cookie_name() ] ) ? sanitize_key( $_COOKIE[ self::cookie_name() ] ) : '';
		$login = '' === $token ? false : get_transient( self::transient( $token ) );
		$user  = is_array( $login ) ? get_userdata( $login['user'] ) : false;

		if ( ! $user || ! hash_equals( $login['password'], wp_hash( $user->user_pass ) ) ) {
			self::forget( $token );
			wp_safe_redirect( wp_login_url() );
			exit;
		}

		$error = null;
		// phpcs:disable WordPress.Security.NonceVerification -- The secret cookie ties this form to the login.
		if ( isset( $_POST['two_step_code'] ) ) {
			$result = Account::verify( $user->ID, sanitize_text_field( wp_unslash( $_POST['two_step_code'] ) ) );
			if ( true === $result ) {
				self::forget( $token );
				self::finish( $user, $login );
			}
			$error = $result;
		}
		self::form( $error, isset( $_GET['recovery'] ), $login['interim'] );
		// phpcs:enable
		exit;
	}

	private static function finish( WP_User $user, array $login ): void {
		wp_set_auth_cookie( $user->ID, $login['remember'] );
		wp_set_current_user( $user->ID );
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Core hook, so that other plugins see the login.
		do_action( 'wp_login', $user->user_login, $user );

		if ( $login['interim'] ) {
			// Shown in the "session expired" pop-up, which closes when it sees this body class.
			$GLOBALS['interim_login'] = 'success'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
			login_header( '', '<p class="message">' . esc_html__( 'You have logged in successfully.', 'two-step-guard' ) . '</p>' );
			echo '</div></body></html>';
			exit;
		}

		$target = '' === $login['redirect'] ? admin_url() : $login['redirect'];
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Core hook.
		$target = apply_filters( 'login_redirect', $target, $login['redirect'], $user );
		wp_safe_redirect( $target );
		exit;
	}

	private static function form( ?WP_Error $error, bool $recovery, bool $interim ): void {
		if ( $interim ) {
			$GLOBALS['interim_login'] = true; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
		}
		$help  = $recovery
			? __( 'Enter one of the recovery codes you saved.', 'two-step-guard' )
			: __( 'Enter the 6-digit code from your authenticator app.', 'two-step-guard' );
		$label = $recovery ? __( 'Recovery code', 'two-step-guard' ) : __( 'Code', 'two-step-guard' );
		$url   = self::url();

		login_header( __( 'Two-step login', 'two-step-guard' ), '<p class="message">' . esc_html( $help ) . '</p>', $error );
		?>
		<form method="post" action="<?php echo esc_url( $recovery ? add_query_arg( 'recovery', 1, $url ) : $url ); ?>">
			<p>
				<label for="two_step_code"><?php echo esc_html( $label ); ?></label>
				<input id="two_step_code" name="two_step_code" class="input" type="text" required autofocus autocapitalize="characters" spellcheck="false"
					<?php echo $recovery ? 'autocomplete="off" maxlength="24" style="font-size:18px"' : 'autocomplete="one-time-code" inputmode="numeric" maxlength="7"'; ?>>
			</p>
			<p class="submit"><input type="submit" class="button button-primary button-large" value="<?php esc_attr_e( 'Log in', 'two-step-guard' ); ?>"></p>
		</form>
		<p id="nav">
			<?php if ( $recovery ) : ?>
				<a href="<?php echo esc_url( $url ); ?>"><?php esc_html_e( 'Use my authenticator app', 'two-step-guard' ); ?></a>
			<?php else : ?>
				<a href="<?php echo esc_url( add_query_arg( 'recovery', 1, $url ) ); ?>"><?php esc_html_e( 'Lost your phone? Use a recovery code', 'two-step-guard' ); ?></a>
			<?php endif; ?>
		</p>
		<?php
		login_footer( 'two_step_code' );
	}

	private static function url(): string {
		return add_query_arg( 'action', self::ACTION, site_url( 'wp-login.php', 'login' ) );
	}

	private static function transient( string $token ): string {
		return 'tsg_' . hash( 'sha256', $token );
	}

	private static function cookie_name(): string {
		return 'two_step_guard_' . COOKIEHASH;
	}

	private static function forget( string $token ): void {
		if ( '' !== $token ) {
			delete_transient( self::transient( $token ) );
			self::cookie( '' );
		}
	}

	private static function cookie( string $value ): void {
		setcookie(
			self::cookie_name(),
			$value,
			array(
				'expires'  => '' === $value ? 1 : 0,
				'path'     => SITECOOKIEPATH ? SITECOOKIEPATH : '/',
				'domain'   => (string) COOKIE_DOMAIN,
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
	}
}
