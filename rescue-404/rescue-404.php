<?php
/**
 * Plugin Name:       404 Rescue
 * Description:       Records the broken links your visitors hit, suggests the right page for each, and redirects people there.
 * Version:           1.0.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            OkaMaliq
 * Author URI:        https://github.com/OkaMaliq
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       rescue-404
 *
 * @package Rescue404
 */

namespace Rescue404;

defined( 'ABSPATH' ) || exit;

require __DIR__ . '/includes/class-path.php';
require __DIR__ . '/includes/class-matcher.php';
require __DIR__ . '/includes/class-store.php';
require __DIR__ . '/includes/class-front.php';

register_activation_hook( __FILE__, array( Store::class, 'install' ) );
register_deactivation_hook(
	__FILE__,
	static function () {
		wp_clear_scheduled_hook( 'rescue_404_prune' );
	}
);

add_action( 'rescue_404_prune', array( Store::class, 'prune' ) );
Front::init();

if ( is_admin() ) {
	require __DIR__ . '/includes/class-admin.php';
	Admin::init();
}
