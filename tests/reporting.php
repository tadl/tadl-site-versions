<?php

use const TADL\SiteVersions\Plugin\CHECK_IN_HOOK;
use const TADL\SiteVersions\Plugin\CHECK_IN_STATUS;
use const TADL\SiteVersions\Plugin\DAILY_HOOK;
use const TADL\SiteVersions\Plugin\ENROLLMENT_OPTION;
use function TADL\SiteVersions\Plugin\check_in;
use function TADL\SiteVersions\Plugin\check_in_status;
use function TADL\SiteVersions\Plugin\clear_enrollment;
use function TADL\SiteVersions\Plugin\get_enrollment;
use function TADL\SiteVersions\Plugin\save_enrollment;

define( 'ABSPATH', __DIR__ . '/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'DAY_IN_SECONDS', 86400 );

$wp = (object) array(
	'actions'        => array(),
	'events'         => array(),
	'options'        => array(),
	'autoload'       => array(),
	'home'           => 'https://www.example.org/wordpress/',
	'multisite'      => true,
	'main_site'      => true,
	'plugins'        => array(),
	'cached_plugins' => null,
	'site_active'    => array(),
	'network_active' => array(),
	'legacy_host'    => '',
	'requests'       => array(),
	'response'       => 204,
);

class WP_Error {
	private $code;
	private $message;

	public function __construct( string $code, string $message ) {
		$this->code    = $code;
		$this->message = $message;
	}

	public function get_error_code(): string {
		return $this->code;
	}

	public function get_error_message(): string {
		return $this->message;
	}
}

function is_wp_error( $value ): bool { return $value instanceof WP_Error; }
function __( $message, $domain ): string { return $message; }
function is_admin(): bool { return false; }
function is_multisite(): bool { return $GLOBALS['wp']->multisite; }
function is_main_site(): bool { return $GLOBALS['wp']->main_site; }
function get_main_site_id(): int { return 1; }
function switch_to_blog( $site ): void { $GLOBALS['wp']->main_site = 1 === $site; }
function restore_current_blog(): void { $GLOBALS['wp']->main_site = false; }
function home_url(): string { return $GLOBALS['wp']->home; }
function wp_parse_url( $url, $component ) { return parse_url( $url, $component ); }
function wp_json_encode( $value ): string { return json_encode( $value, JSON_THROW_ON_ERROR ); }
function plugin_basename( $file ): string { return basename( $file ); }
function add_filter( ...$args ): void {}

function get_option( $name, $default = false ) {
	return $GLOBALS['wp']->options[ $name ] ?? $default;
}

function update_option( $name, $value, $autoload ): bool {
	$GLOBALS['wp']->options[ $name ]  = $value;
	$GLOBALS['wp']->autoload[ $name ] = $autoload;
	return true;
}

function delete_option( $name ): void {
	unset( $GLOBALS['wp']->options[ $name ], $GLOBALS['wp']->autoload[ $name ] );
}

function add_action( $name, $callback, $priority = 10, $accepted_args = 1 ): void {
	$GLOBALS['wp']->actions[ $name ] = array( $callback, $accepted_args );
}

function register_deactivation_hook( $file, $callback ): void {
	add_action( 'deactivate_' . plugin_basename( $file ), $callback );
}

function event_key( $name, $args ): string { return $name . ':' . json_encode( $args ); }

function wp_next_scheduled( $name, $args = array() ) {
	return $GLOBALS['wp']->events[ event_key( $name, $args ) ]['time'] ?? false;
}

function wp_schedule_event( $time, $interval, $name ): void {
	$GLOBALS['wp']->events[ event_key( $name, array() ) ] = array( 'time' => $time, 'interval' => $interval );
}

function wp_schedule_single_event( $time, $name, $args ): void {
	$GLOBALS['wp']->events[ event_key( $name, $args ) ] = array( 'time' => $time );
}

function wp_unschedule_hook( $name ): void {
	foreach ( array_keys( $GLOBALS['wp']->events ) as $key ) {
		if ( 0 === strpos( $key, $name . ':' ) ) {
			unset( $GLOBALS['wp']->events[ $key ] );
		}
	}
}

function run_hook( $name, ...$args ): void {
	list( $callback, $accepted_args ) = $GLOBALS['wp']->actions[ $name ];
	$callback( ...array_slice( $args, 0, $accepted_args ) );
}

function run_single_check_in( $attempt ): void {
	check( (bool) wp_next_scheduled( CHECK_IN_HOOK, array( $attempt ) ), 'Expected a queued check-in.' );
	unset( $GLOBALS['wp']->events[ event_key( CHECK_IN_HOOK, array( $attempt ) ) ] );
	run_hook( CHECK_IN_HOOK, $attempt );
}

function wp_clean_plugins_cache( $clear_update_cache ): void {
	check( false === $clear_update_cache, 'Inventory must leave update availability cached.' );
	$GLOBALS['wp']->cached_plugins = null;
}

function get_plugins(): array { return $GLOBALS['wp']->cached_plugins ??= $GLOBALS['wp']->plugins; }

function is_plugin_active( $file ): bool {
	return in_array( $file, $GLOBALS['wp']->site_active, true ) ||
		( is_multisite() && in_array( $file, $GLOBALS['wp']->network_active, true ) );
}

function wp_safe_remote_post( $url, $args ) {
	$wp = $GLOBALS['wp'];
	$wp->requests[] = array( $url, $args );
	return $wp->response;
}

function wp_remote_retrieve_response_code( $response ): int { return $response; }

function check( $condition, $message ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}

function plugin_headers( string $slug, string $version ): array {
	return array( 'UpdateURI' => 'https://wordpress.tools.tadl.org/plugins/' . $slug, 'Version' => $version );
}

function last_payload(): array {
	$request = end( $GLOBALS['wp']->requests );
	return json_decode( $request[1]['body'], true, 8, JSON_THROW_ON_ERROR );
}

require dirname( __DIR__ ) . '/tadl-site-versions.php';
require __DIR__ . '/fixtures/legacy-connector.php';

run_hook( 'init' );
run_hook( 'upgrader_process_complete', null, array( 'type' => 'plugin', 'action' => 'update' ) );
check( array() === $wp->events && array() === $wp->requests, 'Inactive enrollment should neither schedule nor report.' );

$wp->plugins = array(
	'example-one/main.php'   => plugin_headers( 'wp-example-one', '1.10.0' ),
	'example-two/main.php'   => plugin_headers( 'wp-example-two', '0.2.0' ),
	'example-three/main.php' => plugin_headers( 'wp-example-three', '2.0.0' ),
	'duplicate/main.php'     => plugin_headers( 'wp-example-one', '1.2.0' ),
	'foreign/main.php'       => array( 'UpdateURI' => 'https://wordpress.tools.tadl.org.example.org/plugins/wp-example-one', 'Version' => '0.0.1' ),
	'bad-uri/main.php'       => plugin_headers( 'wp-invalid?extra=data', '1.0.0' ),
	'bad-version/main.php'   => plugin_headers( 'wp-invalid', '1.02.0' ),
	'legacy/main.php'        => array( 'Version' => '1.0.0' ),
);
$wp->site_active    = array( 'example-one/main.php' );
$wp->network_active = array( 'example-two/main.php' );
$_SERVER['HTTP_HOST'] = 'WWW.EXAMPLE.ORG:443';

$candidate = array( 'host' => 'www.example.org', 'key' => 'wpsv_' . str_repeat( 'x', 43 ) );
$wp->legacy_host = $candidate['host'];
check( true === check_in( $candidate ) && array() === get_enrollment(), 'Test a candidate before persisting it, including while the legacy connector runs.' );
check( save_enrollment( $candidate ) && false === $wp->autoload[ ENROLLMENT_OPTION ], 'The credential should be persisted without autoloading.' );
check( save_enrollment( $candidate ) && $candidate === get_enrollment(), 'Saving the same enrollment should succeed.' );
run_hook( 'init' );
run_hook( DAILY_HOOK );
check( array() === $wp->events && 1 === count( $wp->requests ), 'Legacy enrollment should suppress scheduled reporting.' );
$wp->legacy_host = '';

run_hook( 'init' );
run_hook( 'init' );
check( 1 === count( $wp->events ), 'Enrollment should schedule one daily event.' );
check( $wp->events[ event_key( DAILY_HOOK, array() ) ]['interval'] === 'daily', 'The first event should recur daily.' );
check( wp_next_scheduled( DAILY_HOOK ) <= time(), 'The first check-in should be due immediately.' );
check( 1 === count( $wp->requests ), 'Initialization should not perform HTTP requests.' );

list( $url, $request ) = $wp->requests[0];
check( 'https://wordpress.tools.tadl.org/site-versions/v1/check-ins' === $url, 'Check-ins should target the catalog.' );
check( 0 === $request['redirection'], 'The connector must not follow redirects.' );
check( 'Bearer ' . $candidate['key'] === $request['headers']['Authorization'], 'Use the configured bearer credential.' );
check( 'application/json' === $request['headers']['Content-Type'], 'Check-ins should use JSON.' );
check( 'TADL-WordPress-Site-Versions/1' === $request['user-agent'], 'Use a user agent without the public site URL.' );
check(
	array(
		'site_host' => 'www.example.org',
		'plugins'   => array(
			array( 'slug' => 'wp-example-one', 'version' => '1.10.0', 'active' => true ),
			array( 'slug' => 'wp-example-two', 'version' => '0.2.0', 'active' => true ),
			array( 'slug' => 'wp-example-three', 'version' => '2.0.0', 'active' => false ),
		),
	) === last_payload(),
	'The snapshot should contain only exact catalog matches, preserving main-site and network activation.'
);

run_hook( 'upgrader_process_complete', null, array( 'type' => 'theme', 'action' => 'update' ) );
check( 1 === count( $wp->events ), 'Theme upgrades should not schedule a plugin check-in.' );
run_hook( 'activated_plugin', 'foreign/main.php' );
run_hook( 'delete_plugin', 'example-one/main.php' );
run_hook( 'deleted_plugin', 'example-one/main.php', false );
check( 1 === count( $wp->events ), 'Ignore foreign plugin changes and failed deletions.' );
foreach ( array( 'activated_plugin', 'deactivated_plugin' ) as $change ) {
	run_hook( $change, 'example-one/main.php' );
	check( 2 === count( $wp->events ), 'Managed activation changes queue a report.' );
	wp_unschedule_hook( CHECK_IN_HOOK );
}
run_hook( 'delete_plugin', 'example-three/main.php' );
run_hook( 'deleted_plugin', 'example-three/main.php', true );
check( 2 === count( $wp->events ), 'Managed deletion queues a report.' );
run_hook( 'deactivated_plugin', 'example-two/main.php' );
run_hook( 'upgrader_process_complete', null, array( 'type' => 'plugin', 'action' => 'update' ) );
run_hook( 'upgrader_process_complete', null, array( 'type' => 'plugin', 'action' => 'install' ) );
check( 2 === count( $wp->events ) && 1 === count( $wp->requests ), 'Plugin upgrades should queue one deferred check-in.' );
check( time() < wp_next_scheduled( CHECK_IN_HOOK, array( 0 ) ), 'Post-update inventory should run in a later request.' );

$wp->plugins['example-one/main.php']['Version'] = '1.11.0';
run_single_check_in( 0 );
check( '1.11.0' === last_payload()['plugins'][0]['version'], 'Re-read the version on disk after the update.' );
$wp->plugins['example-one/main.php']['Version'] = '1.9.0';
check( true === check_in() && '1.9.0' === last_payload()['plugins'][0]['version'], 'Check-now reports the installed version after a rollback.' );
$status = check_in_status();
check( $status['success'] > 0 && '' === $status['failure'] && array( 'wp-example-one' ) === $status['duplicates'], 'Report the duplicate slug alongside a successful check-in.' );
check( false === $wp->autoload[ CHECK_IN_STATUS ] && false === strpos( json_encode( $status ), 'main.php' ), 'Keep paths and local status out of autoload.' );

$wp->home = 'https://staging.example.org/';
check( 'tadl_site_versions_not_enrolled' === check_in()->get_error_code(), 'A different WordPress address must prevent enrollment.' );
$wp->home = 'https://www.example.org/';
$_SERVER['HTTP_HOST'] = 'staging.example.org';
check( 'tadl_site_versions_not_enrolled' === check_in()->get_error_code(), 'A staging request must not use a cloned production enrollment.' );
unset( $_SERVER['HTTP_HOST'] );
$wp->main_site = false;
run_hook( 'init' );
check( 'tadl_site_versions_not_enrolled' === check_in()->get_error_code(), 'Only the main site of a network should report installed versions.' );
check( 1 === count( $wp->events ) && 3 === count( $wp->requests ), 'Clone and subsite requests should not contact the catalog.' );
$wp->main_site = true;

$wp->response = new WP_Error( 'http_request_failed', 'Synthetic transport failure' );
run_hook( DAILY_HOOK );
check( wp_next_scheduled( CHECK_IN_HOOK, array( 1 ) ) >= time() + ( 15 * MINUTE_IN_SECONDS ) - 1, 'Transport failures should schedule a retry.' );
$wp->response = 429;
run_single_check_in( 1 );
check( wp_next_scheduled( CHECK_IN_HOOK, array( 2 ) ) >= time() + ( 30 * MINUTE_IN_SECONDS ) - 1, 'A transient rejection should back off.' );
$wp->response = 503;
run_single_check_in( 2 );
check( 1 === count( $wp->events ), 'Retries should stop after two attempts and leave the daily event in place.' );
check( $status['success'] === check_in_status()['success'] && 'retries_exhausted' === check_in_status()['failure'], 'Record exhausted retries without losing the last success.' );
$wp->response = 401;
run_hook( DAILY_HOOK );
check( 1 === count( $wp->events ), 'Invalid credentials should wait for the next daily check-in.' );
check( 'tadl_site_versions_rejected' === check_in()->get_error_code(), 'Check-now should explain a rejected check-in.' );
check( 'tadl_site_versions_rejected' === check_in_status()['failure'], 'Report rejected enrollment without saving a raw response.' );

$wp->response = 204;
$wp->plugins = array();
check( true === check_in() && array() === last_payload()['plugins'], 'A site with no catalog plugins should explicitly report an empty inventory.' );
check( '' === check_in_status()['failure'] && ! check_in_status()['duplicates'], 'A successful empty inventory clears stale warnings.' );

for ( $i = 0; $i < 101; ++$i ) {
	$wp->plugins[ 'example-' . $i . '/main.php' ] = plugin_headers( 'wp-example-' . $i, '1.0.0' );
}
$requests = count( $wp->requests );
check( 'tadl_site_versions_inventory_too_large' === check_in()->get_error_code(), 'An oversized inventory should report a local error.' );
check( $requests === count( $wp->requests ), 'An oversized inventory must not send a partial snapshot.' );

run_hook( 'upgrader_process_complete', null, array( 'type' => 'plugin' ) );
check( 2 === count( $wp->events ), 'Expect recurring and one-off events before deactivation.' );
$wp->main_site = false;
run_hook( 'deactivate_tadl-site-versions.php', true );
check( array() === $wp->events && $candidate === get_enrollment() && ! $wp->main_site, 'Network deactivation clears events, preserves the enrollment, and restores the current site.' );
$wp->main_site = true;
run_hook( 'init' );
check( 1 === count( $wp->events ) && clear_enrollment(), 'A reactivated plugin schedules reporting and can disconnect.' );
check( array() === $wp->events && array() === get_enrollment(), 'Disconnect clears both the local credential and scheduled reports.' );
check( false === get_option( CHECK_IN_STATUS ), 'Disconnect removes saved status.' );
check( save_enrollment( $candidate ), 'Re-enrollment should succeed after disconnect.' );
check( wp_next_scheduled( DAILY_HOOK ) >= time() + DAY_IN_SECONDS - 1, 'New enrollment already checked in and recurs tomorrow.' );

$wp->main_site = false;
define( 'WP_UNINSTALL_PLUGIN', 'tadl-site-versions/tadl-site-versions.php' );
require dirname( __DIR__ ) . '/uninstall.php';
check( array() === $wp->events && array() === get_enrollment() && ! $wp->main_site, 'Uninstall clears the enrollment and events from the main site.' );

echo "Site versions reporting checks passed.\n";
