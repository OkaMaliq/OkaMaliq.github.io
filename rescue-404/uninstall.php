<?php
/**
 * Runs when the plugin is deleted from the Plugins screen.
 *
 * @package Rescue404
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;
// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Removes the plugin's own tables.
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}rescue404_links" );
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}rescue404_redirects" );
// phpcs:enable
delete_option( 'rescue_404_db' );
wp_clear_scheduled_hook( 'rescue_404_prune' );
