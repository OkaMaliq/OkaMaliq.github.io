<?php
/**
 * Plugin Name:       Publish Check
 * Description:       Finds accessibility, link and writing problems in the block editor before a post goes live, with one-click fixes.
 * Version:           1.0.0
 * Requires at least: 6.6
 * Requires PHP:      7.4
 * Author:            OkaMaliq
 * Author URI:        https://github.com/OkaMaliq
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       publish-check
 *
 * @package PublishCheck
 */

namespace PublishCheck;

defined( 'ABSPATH' ) || exit;

const VERSION   = '1.0.0';
const MAX_LINKS = 20;

add_action( 'enqueue_block_editor_assets', __NAMESPACE__ . '\enqueue' );
add_action( 'rest_api_init', __NAMESPACE__ . '\register_routes' );

function enqueue(): void {
	// The site and widget editors load this hook too, but have no post to check.
	if ( 'post' !== get_current_screen()->base ) {
		return;
	}
	wp_enqueue_script( 'publish-check-rules', plugins_url( 'assets/rules.js', __FILE__ ), array( 'wp-i18n' ), VERSION, true );
	wp_enqueue_script(
		'publish-check',
		plugins_url( 'assets/editor.js', __FILE__ ),
		array( 'publish-check-rules', 'wp-api-fetch', 'wp-block-editor', 'wp-components', 'wp-core-data', 'wp-data', 'wp-editor', 'wp-element', 'wp-i18n', 'wp-plugins', 'wp-primitives' ),
		VERSION,
		true
	);
	wp_enqueue_style( 'publish-check', plugins_url( 'assets/editor.css', __FILE__ ), array( 'wp-components' ), VERSION );
	wp_set_script_translations( 'publish-check-rules', 'publish-check' );
	wp_set_script_translations( 'publish-check', 'publish-check' );
	wp_add_inline_script( 'publish-check', 'window.publishCheckHome = ' . wp_json_encode( home_url( '/' ) ) . ';', 'before' );
}

function register_routes(): void {
	register_rest_route(
		'publish-check/v1',
		'/links',
		array(
			'methods'             => 'POST',
			'callback'            => __NAMESPACE__ . '\check_links',
			'permission_callback' => static function () {
				return current_user_can( 'edit_posts' );
			},
			'args'                => array(
				'urls' => array(
					'type'     => 'array',
					'required' => true,
					'maxItems' => MAX_LINKS,
					'items'    => array(
						'type'      => 'string',
						'maxLength' => 2000,
					),
				),
			),
		)
	);
}

/** Returns the links on this site that lead to a missing page. */
function check_links( \WP_REST_Request $request ): array {
	$broken   = array();
	$deadline = microtime( true ) + 15;
	foreach ( array_unique( $request['urls'] ) as $url ) {
		$local = local_url( $url );
		if ( null === $local || microtime( true ) > $deadline ) {
			continue;
		}
		// No cookies are sent, so this sees what a visitor sees: a link to a draft counts as broken.
		$response = wp_remote_head(
			$local,
			array(
				'timeout'     => 4,
				'redirection' => 0,
				/** This filter is documented in wp-includes/class-wp-http-streams.php */
				'sslverify'   => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Core filter.
			)
		);
		if ( in_array( wp_remote_retrieve_response_code( $response ), array( 404, 410 ), true ) ) {
			$broken[] = $url;
		}
	}
	return array( 'broken' => $broken );
}

/**
 * Rebuilds an address on this site, or returns null for any other address.
 *
 * Only this site is ever contacted. Otherwise, writers could make the server
 * send requests to private machines on its network.
 */
function local_url( string $url ): ?string {
	$home  = wp_parse_url( home_url() );
	$parts = wp_parse_url( $url );
	if ( ! is_array( $parts ) || empty( $parts['host'] ) || ! in_array( $parts['scheme'] ?? '', array( 'http', 'https' ), true ) ) {
		return null;
	}
	if ( strtolower( $parts['host'] ) !== strtolower( $home['host'] ) || ( $parts['port'] ?? null ) !== ( $home['port'] ?? null ) ) {
		return null;
	}
	$port  = isset( $home['port'] ) ? ':' . $home['port'] : '';
	$query = isset( $parts['query'] ) ? '?' . $parts['query'] : '';
	return $home['scheme'] . '://' . $home['host'] . $port . ( $parts['path'] ?? '/' ) . $query;
}
