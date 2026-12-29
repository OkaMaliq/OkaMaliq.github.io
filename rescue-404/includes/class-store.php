<?php
/**
 * Database access: broken links and redirects.
 *
 * @package Rescue404
 */

namespace Rescue404;

use WP_Error;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own tables; the only interpolated values are table names and fixed column names.
final class Store {

	const DB_VERSION = '1';
	/** Bots can request endless made-up addresses, so the list has a limit. */
	const MAX_LINKS = 2000;
	const KEEP_DAYS = 90;

	public static function links_table(): string {
		return $GLOBALS['wpdb']->prefix . 'rescue404_links';
	}

	public static function redirects_table(): string {
		return $GLOBALS['wpdb']->prefix . 'rescue404_redirects';
	}

	/** Paths can be longer than MySQL can index, so each row is found by its hash. */
	private static function hash( string $path ): string {
		return hash( 'sha256', $path );
	}

	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset   = $wpdb->get_charset_collate();
		$links     = self::links_table();
		$redirects = self::redirects_table();
		dbDelta(
			"CREATE TABLE $links (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			hash char(64) NOT NULL,
			path text NOT NULL,
			referrer text NOT NULL,
			hits bigint(20) unsigned NOT NULL DEFAULT 1,
			last_seen datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY hash (hash),
			KEY hits (hits),
			KEY last_seen (last_seen)
			) $charset;"
		);
		dbDelta(
			"CREATE TABLE $redirects (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			hash char(64) NOT NULL,
			path text NOT NULL,
			target text NOT NULL,
			hits bigint(20) unsigned NOT NULL DEFAULT 0,
			created datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY hash (hash)
			) $charset;"
		);
		update_option( 'rescue_404_db', self::DB_VERSION );
		if ( ! wp_next_scheduled( 'rescue_404_prune' ) ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', 'rescue_404_prune' );
		}
	}

	/* ---------- Broken links ---------- */

	public static function record( string $path, string $referrer ): void {
		global $wpdb;
		$table = self::links_table();
		$now   = current_time( 'mysql', true );
		$known = $wpdb->query(
			$wpdb->prepare(
				"UPDATE $table SET hits = hits + 1, last_seen = %s, referrer = IF( %s = '', referrer, %s ) WHERE hash = %s",
				$now,
				$referrer,
				$referrer,
				self::hash( $path )
			)
		);
		if ( $known || (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table" ) >= self::MAX_LINKS ) {
			return;
		}
		// Two visitors can hit a new broken link at once; the second adds to the first.
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO $table (hash, path, referrer, last_seen) VALUES (%s, %s, %s, %s) ON DUPLICATE KEY UPDATE hits = hits + 1",
				self::hash( $path ),
				$path,
				$referrer,
				$now
			)
		);
	}

	public static function links( string $orderby, string $order, int $limit, int $offset ): array {
		global $wpdb;
		$table   = self::links_table();
		$orderby = in_array( $orderby, array( 'hits', 'last_seen' ), true ) ? $orderby : 'hits';
		$order   = 'asc' === strtolower( $order ) ? 'ASC' : 'DESC';
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table ORDER BY $orderby $order, id DESC LIMIT %d OFFSET %d", $limit, $offset ) );
	}

	public static function link( int $id ): ?object {
		global $wpdb;
		$table = self::links_table();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE id = %d", $id ) );
	}

	public static function delete_link( int $id ): void {
		$GLOBALS['wpdb']->delete( self::links_table(), array( 'id' => $id ), array( '%d' ) );
	}

	/** Forgets links that nobody has hit for a while. */
	public static function prune(): void {
		global $wpdb;
		$table = self::links_table();
		$wpdb->query( $wpdb->prepare( "DELETE FROM $table WHERE last_seen < %s", gmdate( 'Y-m-d H:i:s', time() - self::KEEP_DAYS * DAY_IN_SECONDS ) ) );
	}

	/* ---------- Redirects ---------- */

	public static function redirect( string $path ): ?object {
		global $wpdb;
		$table = self::redirects_table();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE hash = %s", self::hash( $path ) ) );
	}

	public static function redirects( int $limit, int $offset ): array {
		global $wpdb;
		$table = self::redirects_table();
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table ORDER BY id DESC LIMIT %d OFFSET %d", $limit, $offset ) );
	}

	public static function count_redirect( int $id ): void {
		global $wpdb;
		$table = self::redirects_table();
		$wpdb->query( $wpdb->prepare( "UPDATE $table SET hits = hits + 1 WHERE id = %d", $id ) );
	}

	public static function delete_redirect( int $id ): void {
		$GLOBALS['wpdb']->delete( self::redirects_table(), array( 'id' => $id ), array( '%d' ) );
	}

	/**
	 * Saves a redirect, replacing any that the path already has.
	 *
	 * @param string $from   Broken address.
	 * @param string $target Path on this site, or a full address.
	 * @return true|WP_Error
	 */
	public static function add_redirect( string $from, string $target ) {
		global $wpdb;
		$path   = Path::normalize( $from, Front::base() );
		$target = Front::clean_target( $target );
		if ( '' === $path ) {
			return new WP_Error( 'bad_path', __( 'Enter the broken address, such as /old-page.', 'rescue-404' ) );
		}
		if ( '' === $target ) {
			return new WP_Error( 'bad_target', __( 'Enter where to send people: a path such as /new-page, or a full http or https address.', 'rescue-404' ) );
		}
		if ( self::makes_loop( $path, $target ) ) {
			return new WP_Error( 'loop', __( 'That would send visitors round in a circle.', 'rescue-404' ) );
		}

		$table = self::redirects_table();
		$saved = $wpdb->query(
			$wpdb->prepare(
				"INSERT INTO $table (hash, path, target, created) VALUES (%s, %s, %s, %s) ON DUPLICATE KEY UPDATE target = VALUES(target)",
				self::hash( $path ),
				$path,
				$target,
				current_time( 'mysql', true )
			)
		);
		if ( false === $saved ) {
			return new WP_Error( 'database', __( 'The redirect could not be saved.', 'rescue-404' ) );
		}
		$wpdb->delete( self::links_table(), array( 'hash' => self::hash( $path ) ), array( '%s' ) );
		return true;
	}

	/** Follows existing redirects from the target to see whether they lead back. */
	private static function makes_loop( string $path, string $target ): bool {
		$seen = array( $path => true );
		while ( Front::is_internal( $target ) ) {
			$next = Path::normalize( $target, Front::base() );
			if ( isset( $seen[ $next ] ) ) {
				return true;
			}
			$seen[ $next ] = true;
			$redirect      = '' === $next ? null : self::redirect( $next );
			if ( ! $redirect ) {
				return false;
			}
			$target = $redirect->target;
		}
		return false;
	}

	/** @return object Rows and visits in each table. */
	public static function totals(): object {
		global $wpdb;
		$links     = self::links_table();
		$redirects = self::redirects_table();
		return $wpdb->get_row(
			"SELECT (SELECT COUNT(*) FROM $links) AS links, (SELECT COALESCE(SUM(hits), 0) FROM $links) AS missed,
			(SELECT COUNT(*) FROM $redirects) AS redirects, (SELECT COALESCE(SUM(hits), 0) FROM $redirects) AS rescued"
		);
	}

	/* ---------- Suggestions ---------- */

	/** @return int ID of the published post that a broken path most likely meant, or 0. */
	public static function suggest( string $path ): int {
		global $wpdb;
		$slug  = sanitize_title( basename( $path ) );
		$words = Matcher::words( $slug );
		usort(
			$words,
			static function ( $a, $b ) {
				return strlen( $b ) <=> strlen( $a );
			}
		);
		$words = array_slice( $words, 0, 4 );
		$types = array_diff( get_post_types( array( 'public' => true ) ), array( 'attachment' ) );
		if ( ! $words || ! $types ) {
			return 0;
		}

		// Search by the start of each word, so that a typo later in the word still matches.
		$like = array();
		foreach ( $words as $word ) {
			$like[] = '%' . $wpdb->esc_like( substr( $word, 0, 4 ) ) . '%';
		}
		$where = implode( ' OR ', array_fill( 0, count( $like ), 'post_name LIKE %s' ) );
		$in    = implode( ', ', array_fill( 0, count( $types ), '%s' ) );
		$posts = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ID, post_name FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ($in) AND ($where) ORDER BY post_date DESC LIMIT 200", // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders -- $in and $where hold only placeholders.
				array_merge( array_values( $types ), $like )
			)
		);

		$best_id    = 0;
		$best_score = Matcher::THRESHOLD;
		foreach ( $posts as $post ) {
			$score = Matcher::score( $slug, $post->post_name );
			if ( $score > $best_score ) {
				$best_id    = (int) $post->ID;
				$best_score = $score;
			}
		}
		return $best_id;
	}
}
