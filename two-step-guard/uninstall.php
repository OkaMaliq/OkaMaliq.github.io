<?php
/**
 * Runs when the plugin is deleted from the Plugins screen.
 *
 * @package TwoStepGuard
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_metadata( 'user', 0, '_two_step_guard', '', true );
delete_metadata( 'user', 0, '_two_step_guard_pending', '', true );
delete_option( 'two_step_guard_required_roles' );
