<?php

namespace TADL\SiteVersions\Plugin;

defined( 'ABSPATH' ) || exit;

const CATALOG_URL       = 'https://wordpress.tools.tadl.org';
const ENROLLMENT_OPTION = 'wp_site_versions_enrollment';
const DAILY_HOOK        = 'wp_site_versions_daily_check_in';
const CHECK_IN_HOOK     = 'wp_site_versions_check_in';

function site_hostname(): string {
	if ( is_multisite() && ! is_main_site() ) {
		return '';
	}

	$host  = rtrim( strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ), '.' );
	$label = '[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?';
	return preg_match( '/\A(?=.{1,253}\z)' . $label . '(?:\.' . $label . ')*\z/', $host ) ? $host : '';
}

function valid_key( string $key ): bool {
	return 1 === preg_match( '/\Awpsv_[A-Za-z0-9_-]{43}\z/', $key );
}

function get_enrollment(): array {
	$enrollment = get_option( ENROLLMENT_OPTION, array() );
	if ( ! is_array( $enrollment ) || ! is_string( $enrollment['host'] ?? null ) ||
		! is_string( $enrollment['key'] ?? null ) || ! valid_key( $enrollment['key'] ) ) {
		return array();
	}

	return $enrollment;
}

function using_legacy_connector(): bool {
	return function_exists( '\TADL\SiteVersions\enrolled_host' ) && '' !== \TADL\SiteVersions\enrolled_host();
}

function enrolled_host( array $enrollment ): string {
	$host = site_hostname();
	$key  = $enrollment['key'] ?? '';
	if ( '' === $host || $host !== ( $enrollment['host'] ?? '' ) || ! is_string( $key ) || ! valid_key( $key ) ) {
		return '';
	}

	// A copied database or WP_HOME can preserve the production home URL on a clone.
	$request_host = $_SERVER['HTTP_HOST'] ?? '';
	if ( '' !== $request_host && ( ! is_string( $request_host ) ||
		! preg_match( '/\A' . preg_quote( $host, '/' ) . '\.?(?::[0-9]{1,5})?\z/i', $request_host ) ) ) {
		return '';
	}

	return $host;
}

function save_enrollment( array $enrollment ): bool {
	$host = enrolled_host( $enrollment );
	if ( '' === $host ) {
		return false;
	}

	$record = array( 'host' => $host, 'key' => $enrollment['key'] );
	if ( $record === get_enrollment() ) {
		return true;
	}
	if ( ! update_option( ENROLLMENT_OPTION, $record, false ) ) {
		return false;
	}

	// Enrollment has already checked in successfully, so start the recurrence tomorrow.
	clear_scheduled_check_ins();
	schedule_daily_check_in( DAY_IN_SECONDS );
	return true;
}

function clear_enrollment(): bool {
	delete_option( ENROLLMENT_OPTION );
	clear_scheduled_check_ins();
	return false === get_option( ENROLLMENT_OPTION );
}

function installed_plugins(): array {
	if ( ! function_exists( 'get_plugins' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	// Read current headers even after a filesystem update or rollback outside the WordPress upgrader.
	wp_clean_plugins_cache( false );

	$plugins = array();
	$pattern = '/\A' . preg_quote( CATALOG_URL, '/' ) . '\/plugins\/([a-z0-9]+(?:-[a-z0-9]+)*)\z/';
	foreach ( get_plugins() as $file => $headers ) {
		$update_uri = $headers['UpdateURI'] ?? '';
		$version    = $headers['Version'] ?? '';
		if ( ! preg_match( $pattern, $update_uri, $match ) || strlen( $match[1] ) > 100 ||
			strlen( $version ) > 64 || ! preg_match( '/\A(?:0|[1-9][0-9]*)(?:\.(?:0|[1-9][0-9]*))*\z/', $version ) ) {
			continue;
		}

		$slug    = $match[1];
		$active  = is_plugin_active( $file );
		$current = $plugins[ $slug ] ?? null;
		// Prefer active copies, then the oldest version among otherwise equivalent copies.
		if ( $current && ( ( $current['active'] && ! $active ) ||
			( $current['active'] === $active && version_compare( $current['version'], $version, '<=' ) ) ) ) {
			continue;
		}

		$plugins[ $slug ] = array( 'slug' => $slug, 'version' => $version, 'active' => $active );
	}

	return array_values( $plugins );
}

/** @return true|\WP_Error */
function check_in( ?array $enrollment = null ) {
	$enrollment = $enrollment ?? get_enrollment();
	$host       = enrolled_host( $enrollment );
	if ( '' === $host ) {
		return new \WP_Error( 'tadl_site_versions_not_enrolled', __( 'This WordPress hostname does not have a valid enrollment key.', 'wp-site-versions' ) );
	}

	$plugins = installed_plugins();
	if ( count( $plugins ) > 100 ) {
		return new \WP_Error( 'tadl_site_versions_inventory_too_large', __( 'The catalog accepts up to 100 plugins in a check-in.', 'wp-site-versions' ) );
	}

	$response = wp_safe_remote_post(
		CATALOG_URL . '/site-versions/v1/check-ins',
		array(
			'timeout'             => 5,
			'redirection'         => 0,
			'limit_response_size' => 1024,
			'user-agent'          => 'TADL-WordPress-Site-Versions/1',
			'headers'             => array(
				'Authorization' => 'Bearer ' . $enrollment['key'],
				'Content-Type'  => 'application/json',
			),
			'body'                => wp_json_encode( array( 'site_host' => $host, 'plugins' => $plugins ) ),
		)
	);

	if ( is_wp_error( $response ) ) {
		return new \WP_Error( 'tadl_site_versions_retry', __( 'Could not reach the TADL WordPress catalog.', 'wp-site-versions' ) );
	}
	$status = (int) wp_remote_retrieve_response_code( $response );
	if ( 204 === $status ) {
		return true;
	}
	if ( 401 === $status ) {
		return new \WP_Error( 'tadl_site_versions_rejected', __( 'The catalog did not accept this key for this hostname.', 'wp-site-versions' ) );
	}

	$code = ( 408 === $status || 429 === $status || $status >= 500 ) ? 'tadl_site_versions_retry' : 'tadl_site_versions_rejected';
	/* translators: %d: HTTP response status. */
	$message = sprintf( __( 'The TADL WordPress catalog declined the check-in (HTTP %d).', 'wp-site-versions' ), $status );
	return new \WP_Error( $code, $message );
}

function can_schedule_check_in(): bool {
	return '' !== enrolled_host( get_enrollment() ) && ! using_legacy_connector();
}

function schedule_daily_check_in( int $delay = 0 ): void {
	if ( can_schedule_check_in() && ! wp_next_scheduled( DAILY_HOOK ) ) {
		wp_schedule_event( time() + $delay, 'daily', DAILY_HOOK );
	}
}

function schedule_check_in( int $delay, int $attempt = 0 ): void {
	$args = array( $attempt );
	if ( ! wp_next_scheduled( CHECK_IN_HOOK, $args ) ) {
		wp_schedule_single_event( time() + $delay, CHECK_IN_HOOK, $args );
	}
}

function schedule_post_upgrade_check_in( $upgrader, array $options ): void {
	if ( 'plugin' === ( $options['type'] ?? '' ) && can_schedule_check_in() ) {
		// The updater may still roll back on shutdown. Let the next cron run read the final state.
		schedule_check_in( MINUTE_IN_SECONDS );
	}
}

function run_scheduled_check_in( int $attempt = 0 ): void {
	if ( using_legacy_connector() ) {
		return;
	}

	$result = check_in();
	if ( is_wp_error( $result ) && 'tadl_site_versions_retry' === $result->get_error_code() && $attempt < 2 ) {
		schedule_check_in( 15 * MINUTE_IN_SECONDS * ( $attempt + 1 ), $attempt + 1 );
	}
}

function clear_scheduled_check_ins(): void {
	wp_unschedule_hook( DAILY_HOOK );
	wp_unschedule_hook( CHECK_IN_HOOK );
}

function on_main_site( callable $callback ): void {
	$switched = is_multisite() && ! is_main_site();
	if ( $switched ) {
		switch_to_blog( get_main_site_id() );
	}

	try {
		$callback();
	} finally {
		if ( $switched ) {
			restore_current_blog();
		}
	}
}

function deactivate( bool $network_deactivating ): void {
	if ( $network_deactivating || ! is_multisite() || is_main_site() ) {
		on_main_site( __NAMESPACE__ . '\\clear_scheduled_check_ins' );
	}
}
