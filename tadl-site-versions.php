<?php
/**
 * Plugin Name:       TADL Site Versions
 * Description:       Browse the TADL catalog and report installed TADL plugin versions to TADL WordPress Tools.
 * Version:           0.2.1
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            Traverse Area District Library
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       wp-site-versions
 * Update URI:        https://wordpress.tools.tadl.org/plugins/tadl-site-versions
 */

namespace TADL\SiteVersions\Plugin;

defined( 'ABSPATH' ) || exit;

( require __DIR__ . '/includes/tadl-plugin-updates.php' )( __FILE__ );

require_once __DIR__ . '/includes/reporting.php';

add_action( 'init', __NAMESPACE__ . '\\schedule_daily_check_in', 10, 0 );
add_action( DAILY_HOOK, __NAMESPACE__ . '\\run_scheduled_check_in' );
add_action( CHECK_IN_HOOK, __NAMESPACE__ . '\\run_scheduled_check_in' );
add_action( 'upgrader_process_complete', __NAMESPACE__ . '\\schedule_post_upgrade_check_in', 10, 2 );
add_action( 'activated_plugin', __NAMESPACE__ . '\\schedule_activation_check_in' );
add_action( 'deactivated_plugin', __NAMESPACE__ . '\\schedule_activation_check_in' );
add_action( 'delete_plugin', __NAMESPACE__ . '\\schedule_deletion_check_in' );
add_action( 'deleted_plugin', __NAMESPACE__ . '\\schedule_deletion_check_in', 10, 2 );
register_deactivation_hook( __FILE__, __NAMESPACE__ . '\\deactivate' );

if ( is_admin() ) {
	require_once __DIR__ . '/includes/dashboard-updates.php';
	require_once __DIR__ . '/includes/plugin-catalog.php';
	require_once __DIR__ . '/includes/settings.php';
}
