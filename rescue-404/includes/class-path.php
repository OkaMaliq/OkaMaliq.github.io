<?php
/**
 * Puts addresses into one standard form, so that equal links compare as equal.
 *
 * @package Rescue404
 */

namespace Rescue404;

final class Path {

	const MAX_LENGTH = 700;

	/**
	 * Turns "/Old-Page/?utm=x" into "/old-page".
	 *
	 * @param string $url  A full address or a path.
	 * @param string $base Folder that WordPress lives in, such as "/blog".
	 * @return string The path, or '' when there is nothing usable.
	 */
	public static function normalize( string $url, string $base = '' ): string {
		// "//page" would otherwise be read as a host name.
		$url  = preg_match( '#^https?://#i', $url ) ? $url : '/' . ltrim( $url, '/' );
		$path = parse_url( $url, PHP_URL_PATH ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Also runs without WordPress, in tests.
		if ( ! is_string( $path ) ) {
			return '';
		}
		$path = rawurldecode( $path );
		if ( ! mb_check_encoding( $path, 'UTF-8' ) ) {
			return '';
		}
		$path = mb_strtolower( preg_replace( '/[\x00-\x1f\x7f]/', '', $path ), 'UTF-8' );
		$path = '/' . trim( preg_replace( '#/+#', '/', $path ), '/' );
		$base = '/' . trim( mb_strtolower( $base, 'UTF-8' ), '/' );

		if ( '/' !== $base && 0 === strpos( $path . '/', $base . '/' ) ) {
			$path = '/' . ltrim( substr( $path, strlen( $base ) ), '/' );
		}
		return '/' === $path || strlen( $path ) > self::MAX_LENGTH ? '' : $path;
	}

	/** Whether a path is a hacking bot looking for weak spots, not a visitor. */
	public static function is_noise( string $path ): bool {
		return (bool) preg_match(
			'#/\.|/(wp-admin|wp-includes|wp-content|wp-json|cgi-bin|vendor|phpmyadmin|pma)(/|$)'
			. '|/(wp-[a-z-]+|xmlrpc|shell|adminer|phpinfo|eval-stdin)\.php$'
			. '|\.(env|sql|bak|ini|log|ya?ml|sh|map)$#',
			$path
		);
	}
}
