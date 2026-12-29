<?php
/**
 * Set-up page, user list column and admin tools.
 *
 * @package TwoStepGuard
 */

namespace TwoStepGuard;

use WP_Error;
use WP_User;

final class Admin {

	const PAGE   = 'two-step-guard';
	const OPTION = 'two_step_guard_required_roles';

	/** @var string */
	private static $file;
	/** @var WP_Error|null */
	private static $error;
	/** @var string */
	private static $message = '';
	/** @var string[] Recovery codes to show once. */
	private static $codes = array();

	public static function init( string $file ): void {
		self::$file = $file;
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'require_setup' ) );
		add_action( 'edit_user_profile', array( __CLASS__, 'other_user' ) );
		add_action( 'admin_post_two_step_guard_reset', array( __CLASS__, 'reset_user' ) );
		add_filter( 'manage_users_columns', array( __CLASS__, 'column' ) );
		add_filter( 'manage_users_custom_column', array( __CLASS__, 'column_value' ), 10, 3 );
	}

	public static function menu(): void {
		$title = __( 'Two-step login', 'two-step-guard' );
		$hook  = add_users_page( $title, $title, 'read', self::PAGE, array( __CLASS__, 'page' ) );
		add_action( 'load-' . $hook, array( __CLASS__, 'handle' ) );
	}

	/** Sends people whose role must use two-step login to the set-up page. */
	public static function require_setup(): void {
		global $pagenow;
		$required = array_intersect( wp_get_current_user()->roles, (array) get_option( self::OPTION, array() ) );
		// phpcs:ignore WordPress.Security.NonceVerification -- Only reads which page is open.
		$on_page = isset( $_GET['page'] ) && self::PAGE === $_GET['page'];
		if ( ! $required || $on_page || wp_doing_ajax() || 'admin-post.php' === $pagenow || Account::is_enabled( get_current_user_id() ) ) {
			return;
		}
		wp_safe_redirect( menu_page_url( self::PAGE, false ) );
		exit;
	}

	public static function handle(): void {
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		if ( ! isset( $_POST['tsg_action'] ) ) {
			return;
		}
		check_admin_referer( self::PAGE );
		$user_id = get_current_user_id();
		$action  = sanitize_key( $_POST['tsg_action'] );
		$code    = isset( $_POST['tsg_code'] ) ? sanitize_text_field( wp_unslash( $_POST['tsg_code'] ) ) : '';

		if ( 'roles' === $action && current_user_can( 'manage_options' ) ) {
			$roles = isset( $_POST['tsg_roles'] ) ? array_map( 'sanitize_key', (array) $_POST['tsg_roles'] ) : array();
			update_option( self::OPTION, array_values( array_intersect( $roles, array_keys( wp_roles()->roles ) ) ) );
			self::$message = __( 'Settings saved.', 'two-step-guard' );
			return;
		}

		if ( 'enable' === $action ) {
			$result = Account::enable( $user_id, $code );
			if ( is_wp_error( $result ) ) {
				self::$error = $result;
				return;
			}
			wp_destroy_other_sessions();
			self::$codes   = $result;
			self::$message = __( 'Two-step login is on. Your other devices have been logged out.', 'two-step-guard' );
			return;
		}

		if ( 'disable' === $action || 'codes' === $action ) {
			$result = Account::verify( $user_id, $code );
			if ( is_wp_error( $result ) ) {
				self::$error = $result;
			} elseif ( 'codes' === $action ) {
				self::$codes   = Account::replace_codes( $user_id );
				self::$message = __( 'You have new recovery codes. The old ones no longer work.', 'two-step-guard' );
			} else {
				Account::disable( $user_id );
				self::$message = __( 'Two-step login is off.', 'two-step-guard' );
			}
		}
	}

	public static function assets(): void {
		wp_enqueue_style( 'two-step-guard', plugins_url( 'assets/admin.css', self::$file ), array(), VERSION );
		wp_enqueue_script( 'two-step-guard-qr', plugins_url( 'assets/vendor/qrcode.js', self::$file ), array(), '2.0.4', true );
		wp_enqueue_script( 'two-step-guard', plugins_url( 'assets/admin.js', self::$file ), array( 'two-step-guard-qr' ), VERSION, true );
	}

	public static function page(): void {
		$user = wp_get_current_user();
		echo '<div class="wrap tsg"><h1>' . esc_html__( 'Two-step login', 'two-step-guard' ) . '</h1>';
		if ( self::$error ) {
			echo '<div class="notice notice-error" role="alert"><p>' . esc_html( self::$error->get_error_message() ) . '</p></div>';
		}
		if ( self::$message ) {
			echo '<div class="notice notice-success" role="status"><p>' . esc_html( self::$message ) . '</p></div>';
		}
		if ( self::$codes ) {
			self::show_codes();
		}
		if ( Account::is_enabled( $user->ID ) ) {
			self::show_enabled( $user );
		} else {
			self::show_setup( $user );
		}
		if ( current_user_can( 'manage_options' ) ) {
			self::show_roles();
		}
		echo '</div>';
	}

	private static function show_codes(): void {
		?>
		<div class="card tsg-codes">
			<h2><?php esc_html_e( 'Save your recovery codes', 'two-step-guard' ); ?></h2>
			<p><?php esc_html_e( 'If you lose your phone, each code logs you in once. They are not shown again, so keep them somewhere safe.', 'two-step-guard' ); ?></p>
			<pre id="tsg-codes"><?php echo esc_html( implode( "\n", self::$codes ) ); ?></pre>
			<button type="button" class="button" id="tsg-download"><?php esc_html_e( 'Download codes', 'two-step-guard' ); ?></button>
		</div>
		<?php
	}

	private static function show_setup( WP_User $user ): void {
		$secret = Totp::base32( Account::pending_secret( $user->ID ) );
		$issuer = rawurlencode( str_replace( ':', ' ', wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ) );
		$uri    = 'otpauth://totp/' . $issuer . ':' . rawurlencode( $user->user_login ) . '?secret=' . $secret . '&issuer=' . $issuer;
		?>
		<div class="card">
			<h2><?php esc_html_e( 'Turn on two-step login', 'two-step-guard' ); ?></h2>
			<p><?php esc_html_e( 'After your password, you will also enter a code from your phone. Someone who steals your password still cannot log in.', 'two-step-guard' ); ?></p>
			<ol>
				<li><?php esc_html_e( 'Install an authenticator app, such as Google Authenticator, Microsoft Authenticator or 1Password.', 'two-step-guard' ); ?></li>
				<li>
					<?php esc_html_e( 'Scan this picture with the app.', 'two-step-guard' ); ?>
					<div id="tsg-qr" data-uri="<?php echo esc_attr( $uri ); ?>" role="img" aria-label="<?php esc_attr_e( 'QR code for your authenticator app', 'two-step-guard' ); ?>"></div>
					<details>
						<summary><?php esc_html_e( 'I cannot scan it', 'two-step-guard' ); ?></summary>
						<p><?php esc_html_e( 'On this phone:', 'two-step-guard' ); ?> <a href="<?php echo esc_url( $uri, array( 'otpauth' ) ); ?>"><?php esc_html_e( 'open the app', 'two-step-guard' ); ?></a></p>
						<p><?php esc_html_e( 'Or type this key into the app:', 'two-step-guard' ); ?><br><code id="tsg-secret"><?php echo esc_html( implode( ' ', str_split( $secret, 4 ) ) ); ?></code></p>
					</details>
				</li>
				<li><?php esc_html_e( 'Enter the 6-digit code that the app shows.', 'two-step-guard' ); ?></li>
			</ol>
			<?php self::code_form( array( 'enable' => __( 'Turn on', 'two-step-guard' ) ) ); ?>
		</div>
		<?php
	}

	private static function show_enabled( WP_User $user ): void {
		$left = Account::codes_left( $user->ID );
		?>
		<div class="card">
			<h2><?php esc_html_e( 'Two-step login is on', 'two-step-guard' ); ?></h2>
			<p>
				<?php
				/* translators: %d: number of codes. */
				echo esc_html( sprintf( _n( 'You have %d recovery code left.', 'You have %d recovery codes left.', $left, 'two-step-guard' ), $left ) );
				?>
			</p>
			<p><?php esc_html_e( 'To make a change, enter a new code from your app or a recovery code.', 'two-step-guard' ); ?></p>
			<?php
			self::code_form(
				array(
					'codes'   => __( 'Get new recovery codes', 'two-step-guard' ),
					'disable' => __( 'Turn off', 'two-step-guard' ),
				)
			);
			?>
		</div>
		<?php
	}

	/** @param array<string,string> $buttons Action => label. */
	private static function code_form( array $buttons ): void {
		echo '<form method="post">';
		wp_nonce_field( self::PAGE );
		echo '<p><label for="tsg-code">' . esc_html__( 'Code', 'two-step-guard' ) . '</label><br><input id="tsg-code" name="tsg_code" type="text" required maxlength="24" autocomplete="one-time-code" class="regular-text"></p><p>';
		foreach ( $buttons as $action => $label ) {
			printf(
				'<button class="button %s" name="tsg_action" value="%s">%s</button> ',
				'enable' === $action ? 'button-primary' : '',
				esc_attr( $action ),
				esc_html( $label )
			);
		}
		echo '</p></form>';
	}

	private static function show_roles(): void {
		$required = (array) get_option( self::OPTION, array() );
		?>
		<div class="card">
			<h2><?php esc_html_e( 'Who must use it', 'two-step-guard' ); ?></h2>
			<p><?php esc_html_e( 'People with these roles must set it up before they can use the dashboard.', 'two-step-guard' ); ?></p>
			<form method="post">
				<?php wp_nonce_field( self::PAGE ); ?>
				<fieldset>
					<legend class="screen-reader-text"><?php esc_html_e( 'Roles', 'two-step-guard' ); ?></legend>
					<?php foreach ( wp_roles()->role_names as $role => $name ) : ?>
						<label><input type="checkbox" name="tsg_roles[]" value="<?php echo esc_attr( $role ); ?>" <?php checked( in_array( $role, $required, true ) ); ?>> <?php echo esc_html( translate_user_role( $name ) ); ?></label><br>
					<?php endforeach; ?>
				</fieldset>
				<p><button class="button" name="tsg_action" value="roles"><?php esc_html_e( 'Save', 'two-step-guard' ); ?></button></p>
			</form>
		</div>
		<?php
	}

	/* ---------- Helping other users ---------- */

	public static function other_user( WP_User $user ): void {
		if ( ! Account::is_enabled( $user->ID ) || ! current_user_can( 'edit_user', $user->ID ) ) {
			return;
		}
		$url = wp_nonce_url( admin_url( 'admin-post.php?action=two_step_guard_reset&user=' . $user->ID ), 'tsg_reset_' . $user->ID );
		?>
		<h2><?php esc_html_e( 'Two-step login', 'two-step-guard' ); ?></h2>
		<p><?php esc_html_e( 'On for this user. Only turn it off if they lost both their phone and their recovery codes, and you are sure it is really them asking.', 'two-step-guard' ); ?></p>
		<p><a class="button" href="<?php echo esc_url( $url ); ?>"><?php esc_html_e( 'Turn off for this user', 'two-step-guard' ); ?></a></p>
		<?php
	}

	public static function reset_user(): void {
		$user_id = isset( $_GET['user'] ) ? absint( $_GET['user'] ) : 0;
		check_admin_referer( 'tsg_reset_' . $user_id );
		// Your own account needs a code, so a stolen session cannot switch it off here.
		if ( get_current_user_id() === $user_id || ! current_user_can( 'edit_user', $user_id ) ) {
			wp_die( esc_html__( 'You cannot do that.', 'two-step-guard' ), 403 );
		}
		Account::disable( $user_id );
		wp_safe_redirect( get_edit_user_link( $user_id ) );
		exit;
	}

	public static function column( array $columns ): array {
		$columns['two_step_guard'] = __( 'Two-step login', 'two-step-guard' );
		return $columns;
	}

	public static function column_value( $value, string $column, int $user_id ) {
		if ( 'two_step_guard' !== $column ) {
			return $value;
		}
		return Account::is_enabled( $user_id ) ? esc_html__( 'On', 'two-step-guard' ) : esc_html__( 'Off', 'two-step-guard' );
	}
}
