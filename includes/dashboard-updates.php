<?php

namespace TADL\SiteVersions\Plugin;

defined( 'ABSPATH' ) || exit;

function defer_dashboard_update_checks(): void {
	global $pagenow, $plugin_page;

	if ( 'index.php' !== $pagenow || isset( $plugin_page ) || ! is_blog_admin() ||
		( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) ||
		( defined( 'ALTERNATE_WP_CRON' ) && ALTERNATE_WP_CRON ) ||
		false === has_action( 'init', 'wp_cron' ) ) {
		return;
	}

	// Keep update notices from the existing transients. Native recurring checks
	// refresh them without making Dashboard Home wait on individual manifests.
	foreach ( array( 'plugins', 'themes' ) as $type ) {
		$hook = 'wp_update_' . $type;
		$event = wp_get_scheduled_event( $hook );
		// Fall back to the admin check if cron is more than a full cycle overdue.
		if ( false !== has_action( $hook, $hook ) && $event && 'twicedaily' === $event->schedule &&
			$event->timestamp >= time() - 12 * HOUR_IN_SECONDS ) {
			remove_action( 'admin_init', '_maybe_update_' . $type );
		}
	}
}

add_action( 'admin_init', __NAMESPACE__ . '\\defer_dashboard_update_checks', 0 );
