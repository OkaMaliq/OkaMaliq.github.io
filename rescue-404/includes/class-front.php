<?php
/**
 * What happens when a visitor hits a missing page.
 *
 * @package Rescue404
 */

namespace Rescue404;

final class Front {

	public static function init(): void {
		// Before core's own guess at the address (priority 10), so your redirects win.
		add_action( 'template_redirect', array( __CLASS__, 'redirect' ), 1 );
		// After it, so only real dead ends are recorded.
		add_action( 'template_redirect', array( __CLASS__, 'record' ), 99 );
	}

	/** Folder that the site lives in: '' or, for example, '/blog'. */
	public static function base(): string {
		return untrailingslashit( (string) wp_parse_url( home_url(), PHP_URL_PATH ) );
	}

	private static function current_path(): string {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- normalize() cleans it. Core's sanitizers would remove encoded letters.
		return Path::normalize( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '', self::base() );
	}

	public static function redirect(): void {
		// Only on missing pages, so a redirect can never hide a page that works.
		$path = is_404() ? self::current_path() : '';
		$rule = '' === $path ? null : Store::redirect( $path );
		if ( ! $rule ) {
			return;
		}
		Store::count_redirect( (int) $rule->id );

		$target = $rule->target;
		if ( '/' === $target[0] ) {
			$target = home_url( $target );
			// Keep campaign tags and the like.
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- wp_redirect() cleans the address.
			$query = isset( $_SERVER['QUERY_STRING'] ) ? wp_unslash( $_SERVER['QUERY_STRING'] ) : '';
			if ( '' !== $query && false === strpos( $target, '?' ) && false === strpos( $target, '#' ) ) {
				$target .= '?' . $query;
			}
		}
		// phpcs:ignore WordPress.Security.SafeRedirect -- An administrator chose this address, which may be on another site.
		wp_redirect( $target, 301, '404 Rescue' );
		exit;
	}

	public static function record(): void {
		if ( ! is_404() ) {
			return;
		}
		$path = self::current_path();
		/**
		 * Filters whether to leave a missing address off the list.
		 *
		 * @param bool   $ignore Whether to ignore it.
		 * @param string $path   Requested path.
		 */
		if ( '' === $path || apply_filters( 'rescue_404_ignore', Path::is_noise( $path ), $path ) ) {
			return;
		}
		Store::record( $path, self::referrer() );
	}

	/** The page holding the broken link. Its query string is dropped, because it can hold personal data. */
	private static function referrer(): string {
		$parts = wp_parse_url( isset( $_SERVER['HTTP_REFERER'] ) ? sanitize_url( wp_unslash( $_SERVER['HTTP_REFERER'] ), array( 'http', 'https' ) ) : '' );
		if ( empty( $parts['host'] ) ) {
			return '';
		}
		$port = isset( $parts['port'] ) ? ':' . $parts['port'] : '';
		return substr( $parts['scheme'] . '://' . $parts['host'] . $port . ( $parts['path'] ?? '/' ), 0, 1000 );
	}

	public static function is_internal( string $target ): bool {
		return '/' === substr( $target, 0, 1 ) || wp_parse_url( $target, PHP_URL_HOST ) === wp_parse_url( home_url(), PHP_URL_HOST );
	}

	/** @return string A safe path or http(s) address, or '' if it is not one. */
	public static function clean_target( string $target ): string {
		$target = trim( $target );
		if ( preg_match( '#^/(?![/\\\\])#', $target ) ) {
			return sanitize_url( $target );
		}
		$url = sanitize_url( $target, array( 'http', 'https' ) );
		return preg_match( '#^https?://#i', $target ) && wp_parse_url( $url, PHP_URL_HOST ) ? $url : '';
	}
}
