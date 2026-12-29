<?php
/**
 * The Tools > 404 Rescue screen.
 *
 * @package Rescue404
 */

namespace Rescue404;

final class Admin {

	const PAGE = 'rescue-404';
	const CAP  = 'manage_options';

	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
	}

	public static function menu(): void {
		$hook = add_management_page( '404 Rescue', '404 Rescue', self::CAP, self::PAGE, array( __CLASS__, 'page' ) );
		add_action( 'load-' . $hook, array( __CLASS__, 'handle' ) );
	}

	public static function url( array $args = array() ): string {
		return add_query_arg( $args, admin_url( 'tools.php?page=' . self::PAGE ) );
	}

	private static function tab(): string {
		// phpcs:ignore WordPress.Security.NonceVerification -- Only chooses which tab to show.
		return isset( $_GET['tab'] ) && 'redirects' === $_GET['tab'] ? 'redirects' : 'links';
	}

	private static function table(): \WP_List_Table {
		require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
		require_once __DIR__ . '/class-links-table.php';
		require_once __DIR__ . '/class-redirects-table.php';
		return 'redirects' === self::tab() ? new Redirects_Table() : new Links_Table();
	}

	/** Address of a post as stored in a redirect: a path, so it survives a change of domain. */
	public static function post_target( int $post_id ): string {
		$link = (string) get_permalink( $post_id );
		return 0 === strpos( $link, home_url( '/' ) ) ? '/' . substr( $link, strlen( home_url( '/' ) ) ) : $link;
	}

	public static function handle(): void {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}

		if ( isset( $_POST['rescue_add'] ) ) {
			check_admin_referer( 'rescue_404_add' );
			$from   = isset( $_POST['from'] ) ? sanitize_url( wp_unslash( $_POST['from'] ) ) : '';
			$target = isset( $_POST['target'] ) ? sanitize_text_field( wp_unslash( $_POST['target'] ) ) : '';
			$result = Store::add_redirect( $from, $target );
			if ( is_wp_error( $result ) ) {
				add_settings_error( self::PAGE, 'error', $result->get_error_message() );
				return;
			}
			self::done( 'redirects', 'added', 1 );
		}

		$table  = self::table();
		$action = $table->current_action();
		if ( ! $action || empty( $_REQUEST['item'] ) ) {
			return;
		}
		check_admin_referer( 'bulk-' . $table->nonce_name() );
		$ids   = array_filter( array_map( 'absint', (array) $_REQUEST['item'] ) );
		$count = 0;
		foreach ( $ids as $id ) {
			if ( 'redirects' === self::tab() && 'delete' === $action ) {
				Store::delete_redirect( $id );
				++$count;
			} elseif ( 'links' === self::tab() && 'dismiss' === $action ) {
				Store::delete_link( $id );
				++$count;
			} elseif ( 'links' === self::tab() && 'accept' === $action ) {
				$link = Store::link( $id );
				$post = $link ? Store::suggest( $link->path ) : 0;
				if ( $post && true === Store::add_redirect( $link->path, self::post_target( $post ) ) ) {
					++$count;
				}
			}
		}
		self::done( self::tab(), 'accept' === $action ? 'added' : 'deleted', $count );
	}

	private static function done( string $tab, string $message, int $count ): void {
		wp_safe_redirect(
			self::url(
				array(
					'tab'   => $tab,
					'done'  => $message,
					'count' => $count,
				)
			)
		);
		exit;
	}

	public static function page(): void {
		$table  = self::table();
		$totals = Store::totals();
		$tab    = self::tab();
		$table->prepare_items();

		// phpcs:disable WordPress.Security.NonceVerification -- Only text to show.
		$count = isset( $_GET['count'] ) ? absint( $_GET['count'] ) : 0;
		$done  = isset( $_GET['done'] ) ? sanitize_key( $_GET['done'] ) : '';
		// phpcs:enable
		$messages = array(
			/* translators: %d: number of redirects. */
			'added'   => _n( '%d redirect added.', '%d redirects added.', $count, 'rescue-404' ),
			/* translators: %d: number of items. */
			'deleted' => _n( '%d item removed.', '%d items removed.', $count, 'rescue-404' ),
		);
		?>
		<div class="wrap">
			<h1>404 Rescue</h1>
			<?php settings_errors( self::PAGE ); ?>
			<?php if ( isset( $messages[ $done ] ) ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php echo esc_html( sprintf( $messages[ $done ], $count ) ); ?></p></div>
			<?php endif; ?>
			<p style="font-size:15px">
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: number of visits, 2: number of visits. */
						__( 'Visits that hit a dead end: %1$s. Visits rescued by your redirects: %2$s.', 'rescue-404' ),
						number_format_i18n( $totals->missed ),
						number_format_i18n( $totals->rescued )
					)
				);
				?>
			</p>
			<nav class="nav-tab-wrapper" style="margin-bottom:12px">
				<a class="nav-tab <?php echo 'links' === $tab ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url( self::url() ); ?>"><?php echo esc_html( sprintf( '%s (%s)', __( 'Broken links', 'rescue-404' ), number_format_i18n( $totals->links ) ) ); ?></a>
				<a class="nav-tab <?php echo 'redirects' === $tab ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url( self::url( array( 'tab' => 'redirects' ) ) ); ?>"><?php echo esc_html( sprintf( '%s (%s)', __( 'Redirects', 'rescue-404' ), number_format_i18n( $totals->redirects ) ) ); ?></a>
			</nav>
			<?php
			if ( 'redirects' === $tab ) {
				self::add_form();
			}
			?>
			<form method="post" action="<?php echo esc_url( self::url( array( 'tab' => $tab ) ) ); ?>">
				<?php $table->display(); ?>
			</form>
		</div>
		<?php
	}

	private static function add_form(): void {
		// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- Fills in the form again; escaped below.
		$from   = isset( $_REQUEST['from'] ) && is_string( $_REQUEST['from'] ) ? wp_unslash( $_REQUEST['from'] ) : '';
		$target = isset( $_POST['target'] ) && is_string( $_POST['target'] ) ? wp_unslash( $_POST['target'] ) : '';
		// phpcs:enable
		?>
		<form method="post" action="<?php echo esc_url( self::url( array( 'tab' => 'redirects' ) ) ); ?>">
			<?php wp_nonce_field( 'rescue_404_add' ); ?>
			<p>
				<label><?php esc_html_e( 'Broken address', 'rescue-404' ); ?> <input name="from" type="text" required placeholder="/old-page" class="regular-text" value="<?php echo esc_attr( $from ); ?>"></label>
				<label><?php esc_html_e( 'Send people to', 'rescue-404' ); ?> <input name="target" type="text" required placeholder="/new-page" class="regular-text" value="<?php echo esc_attr( $target ); ?>"></label>
				<button class="button button-primary" name="rescue_add" value="1"><?php esc_html_e( 'Add redirect', 'rescue-404' ); ?></button>
			</p>
		</form>
		<?php
	}
}
