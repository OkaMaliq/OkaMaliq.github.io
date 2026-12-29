<?php
/**
 * Plugin Name:       Two-Step Guard
 * Description:       Protects WordPress logins with a 6-digit code from an authenticator app, plus recovery codes.
 * Version:           1.0.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            OkaMaliq
 * Author URI:        https://github.com/OkaMaliq
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       two-step-guard
 *
 * @package TwoStepGuard
 */

namespace TwoStepGuard;

defined( 'ABSPATH' ) || exit;

const VERSION = '1.0.0';

require __DIR__ . '/includes/class-totp.php';
require __DIR__ . '/includes/class-account.php';
require __DIR__ . '/includes/class-login.php';
require __DIR__ . '/includes/class-admin.php';

Login::init();
Admin::init( __FILE__ );
