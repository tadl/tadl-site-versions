<?php

namespace {
	define( 'ABSPATH', __DIR__ );
	define( 'HOUR_IN_SECONDS', 3600 );
	define( 'MINUTE_IN_SECONDS', 60 );

	final class Fixture_Redirect extends RuntimeException {}
	final class Fixture_Denied extends RuntimeException {}

	function add_action( $hook, $callback, $priority = 10 ): void {
		if ( is_string( $callback ) ) {
			$GLOBALS['fixture_hooks'][ $hook ][ $callback ] = $priority;
		}
	}
	function has_action( string $hook, string $callback ) { return $GLOBALS['fixture_hooks'][ $hook ][ $callback ] ?? false; }
	function remove_action( string $hook, string $callback, int $priority = 10 ): void {
		if ( $priority === has_action( $hook, $callback ) ) {
			unset( $GLOBALS['fixture_hooks'][ $hook ][ $callback ] );
		}
	}
	function wp_get_scheduled_event( string $hook ) { return $GLOBALS['fixture_cron'][ $hook ] ?? false; }
	function __( string $text, string $domain ): string { return $text; }
	function esc_html( string $text ): string { return htmlspecialchars( $text, ENT_QUOTES ); }
	function esc_attr( string $text ): string { return esc_html( $text ); }
	function esc_url( string $url ): string { return esc_attr( $url ); }
	function esc_html__( string $text, string $domain ): string { return esc_html( $text ); }
	function esc_html_e( string $text, string $domain ): void { echo esc_html( $text ); }
	function wp_unslash( string $text ): string { return stripslashes( $text ); }
	function is_multisite(): bool { return $GLOBALS['fixture_multisite']; }
	function is_main_site(): bool { return $GLOBALS['fixture_main_site']; }
	function wp_date( $format, $stamp ): string { return '2026-01-02 13:00'; }
	function get_option( $name ): string { return 'Y-m-d'; }
	function is_blog_admin(): bool { return $GLOBALS['fixture_blog_admin']; }
	function current_user_can( string $capability ): bool { return $capability === $GLOBALS['fixture_capability']; }
	function admin_url( string $path ): string { return 'https://library.example.org/wp-admin/' . $path; }
	function get_current_user_id(): int { return 1; }
	function submit_button( string $label, ...$args ): void { echo esc_html( $label ); }
	function wp_nonce_field( string $action, string $name ): void {}
	function get_transient( string $key ) { return $GLOBALS['fixture_notices'][ $key ] ?? false; }
	function delete_transient( string $key ): void { unset( $GLOBALS['fixture_notices'][ $key ] ); }
	function set_transient( string $key, string $value, int $expires ): void { $GLOBALS['fixture_notices'][ $key ] = $value; }
	function check_admin_referer( string $action, string $name ): void {
		if ( 'fixture-nonce' !== ( $_POST[ $name ] ?? '' ) ) {
			throw new Fixture_Denied( 'Invalid nonce.', 403 );
		}
	}
	function wp_die( string $message, string $title, array $args ): void {
		throw new Fixture_Denied( $message, $args['response'] );
	}
	function wp_safe_redirect( string $url, int $status ): void {
		throw new Fixture_Redirect( $url, $status );
	}
}

namespace TADL\SiteVersions\Plugin {
	function site_hostname(): string { return 'library.example.org'; }
	function get_enrollment(): array { return $GLOBALS['fixture_enrollment']; }
	function using_legacy_connector(): bool { return $GLOBALS['fixture_legacy']; }
	function record_result( $result, array $duplicates ): void {}
	function check_in_status(): array {
		return array( 'success' => 1, 'failure' => 'retries_exhausted', 'duplicates' => array( 'example-plugin' ) );
	}
	function valid_key( string $key ): bool { return 1 === preg_match( '/\Awpsv_[A-Za-z0-9_-]{43}\z/', $key ); }
	function check_in( ?array $enrollment = null ) {
		++$GLOBALS['fixture_check_ins'];
		return $GLOBALS['fixture_accepts_check_in'];
	}
	function save_enrollment( array $enrollment ): bool {
		$GLOBALS['fixture_enrollment'] = $enrollment;
		return true;
	}
	function clear_enrollment(): bool {
		$GLOBALS['fixture_enrollment'] = array();
		return true;
	}
}

namespace {
	use function TADL\SiteVersions\Plugin\defer_dashboard_update_checks;
	use function TADL\SiteVersions\Plugin\handle_enrollment_action;
	use function TADL\SiteVersions\Plugin\notice_key;
	use function TADL\SiteVersions\Plugin\redirect_legacy_settings;
	use function TADL\SiteVersions\Plugin\render_settings;
	use function TADL\SiteVersions\Plugin\settings_url;

	require dirname( __DIR__ ) . '/includes/settings.php';
	require dirname( __DIR__ ) . '/includes/dashboard-updates.php';

	function expect_test( bool $test, string $description ): void {
		if ( ! $test ) {
			throw new RuntimeException( $description );
		}
	}

	function submit_test( string $operation, string $key = '', bool $nonce = true, string $method = 'POST' ): string {
		$_SERVER['REQUEST_METHOD'] = $method;
		$_POST = array( 'operation' => $operation, 'enrollment_key' => $key );
		if ( $nonce ) {
			$_POST[ 'save' === $operation ? 'wp_site_versions_save_nonce' : 'wp_site_versions_manage_nonce' ] = 'fixture-nonce';
		}
		try {
			handle_enrollment_action();
		} catch ( Fixture_Redirect $redirect ) {
			expect_test( $redirect->getMessage() === settings_url() && 303 === $redirect->getCode(), 'Redirects back to settings using 303.' );
			return get_transient( notice_key() );
		} catch ( Fixture_Denied $denied ) {
			return (string) $denied->getCode();
		}
		throw new RuntimeException( 'Settings action did not complete.' );
	}

	function legacy_settings_test( string $screen, string $method ): ?int {
		$GLOBALS['pagenow'] = $screen;
		$_SERVER['REQUEST_METHOD'] = $method;
		$_GET = array( 'page' => 'wp-site-versions', 'redirect_to' => 'https://different.example.org/' );
		try {
			redirect_legacy_settings();
		} catch ( Fixture_Redirect $redirect ) {
			expect_test( $redirect->getMessage() === settings_url(), 'Legacy settings redirect to the canonical URL.' );
			return $redirect->getCode();
		} catch ( Fixture_Denied $denied ) {
			return $denied->getCode();
		}
		return null;
	}

	$GLOBALS['fixture_multisite'] = false;
	$GLOBALS['fixture_main_site'] = true;
	$GLOBALS['fixture_legacy'] = false;
	$GLOBALS['fixture_capability'] = 'manage_options';
	$GLOBALS['fixture_enrollment'] = array();
	$GLOBALS['fixture_notices'] = array();
	$GLOBALS['fixture_check_ins'] = 0;
	$GLOBALS['fixture_accepts_check_in'] = true;

	expect_test( 'https://library.example.org/wp-admin/options-general.php?page=tadl-site-versions' === settings_url(), 'Uses the canonical settings slug.' );
	expect_test( 302 === legacy_settings_test( 'options-general.php', 'GET' ), 'Redirects the old settings bookmark.' );
	expect_test( null === legacy_settings_test( 'index.php', 'GET' ), 'Leaves unrelated admin screens alone.' );
	expect_test( null === legacy_settings_test( 'options-general.php', 'POST' ), 'Does not redirect a POST.' );

	$key = 'wpsv_' . str_repeat( 'a', 43 );
	expect_test( '405' === submit_test( 'save', $key, true, 'GET' ), 'Requires POST.' );
	expect_test( '403' === submit_test( 'save', $key, false ), 'Rejects a missing nonce.' );
	$GLOBALS['fixture_capability'] = 'read';
	expect_test( '403' === submit_test( 'save', $key ), 'Rejects non-admin users.' );
	expect_test( 403 === legacy_settings_test( 'options-general.php', 'GET' ), 'Legacy settings deny non-admin users.' );
	$GLOBALS['fixture_capability'] = 'manage_options';
	expect_test( 'invalid_key' === submit_test( 'save', 'invalid' ), 'Rejects malformed credentials.' );
	expect_test( 0 === $GLOBALS['fixture_check_ins'], 'Denials never make network requests.' );

	expect_test( 'saved' === submit_test( 'save', $key ), 'Stores a checked credential.' );
	expect_test( array( 'host' => 'library.example.org', 'key' => $key ) === $GLOBALS['fixture_enrollment'], 'Binds the credential to the canonical hostname.' );
	$GLOBALS['fixture_accepts_check_in'] = false;
	$replacement = 'wpsv_' . str_repeat( 'b', 43 );
	expect_test( 'check_in_failed' === submit_test( 'save', $replacement ), 'Reports a rejected credential.' );
	expect_test( $key === $GLOBALS['fixture_enrollment']['key'], 'Keeps the previous credential after a failed check-in.' );

	$GLOBALS['fixture_legacy'] = true;
	ob_start();
	render_settings();
	$html = ob_get_clean();
	expect_test( false === strpos( $html, $key ) && false === strpos( $html, $replacement ), 'Does not reveal credential values.' );
	expect_test( false !== strpos( $html, 'type="password"' ) && false !== strpos( $html, 'library.example.org' ), 'Shows a password input and the canonical hostname.' );
	expect_test( false !== strpos( $html, 'earlier must-use connector' ), 'Explains the transition from the previous connector.' );
	expect_test( false !== strpos( $html, '2026-01-02 13:00' ) && false !== strpos( $html, 'Automatic retries failed' ) && false !== strpos( $html, 'Multiple copies found for example-plugin' ), 'Show sanitized check-in status and duplicate warnings.' );
	expect_test( false !== strpos( $html, 'The check-in failed.' ) && false === get_transient( notice_key() ), 'Displays an opaque notice once.' );

	$GLOBALS['fixture_accepts_check_in'] = true;
	expect_test( 'checked_in' === submit_test( 'check-in' ), 'Allows a manual check-in.' );
	$check_ins = $GLOBALS['fixture_check_ins'];
	expect_test( 'disconnected' === submit_test( 'disconnect' ), 'Allows a local disconnect.' );
	expect_test( array() === $GLOBALS['fixture_enrollment'] && $check_ins === $GLOBALS['fixture_check_ins'], 'Clears the local credential without contacting the catalog.' );

	$GLOBALS['fixture_multisite'] = true;
	expect_test( '403' === submit_test( 'save', $key ), 'Multisite requires a network admin.' );
	$GLOBALS['fixture_capability'] = 'manage_network_options';
	$GLOBALS['fixture_main_site'] = false;
	expect_test( '403' === submit_test( 'save', $key ), 'Multisite enrollment is limited to the main site.' );
	expect_test( 403 === legacy_settings_test( 'options-general.php', 'GET' ), 'Legacy settings are limited to the main site.' );
	$GLOBALS['fixture_main_site'] = true;
	expect_test( 'saved' === submit_test( 'save', $key ), 'Network admins can enroll the main site.' );

	// A dashboard can use cached update notices if the native recurring jobs can run.
	$GLOBALS['fixture_blog_admin'] = true;
	$recurring_event = (object) array( 'schedule' => 'twicedaily', 'timestamp' => time() );
	$GLOBALS['fixture_cron'] = array( 'wp_update_plugins' => $recurring_event, 'wp_update_themes' => clone $recurring_event );
	$GLOBALS['pagenow'] = 'index.php';
	$GLOBALS['plugin_page'] = 'tadl-site-stats';
	add_action( 'init', 'wp_cron' );
	add_action( 'wp_update_plugins', 'wp_update_plugins' );
	add_action( 'wp_update_themes', 'wp_update_themes' );
	add_action( 'admin_init', '_maybe_update_plugins' );
	add_action( 'admin_init', '_maybe_update_themes' );
	add_action( 'admin_init', '_maybe_update_core' );
	expect_test( 0 === has_action( 'admin_init', 'TADL\\SiteVersions\\Plugin\\defer_dashboard_update_checks' ), 'Defers checks before the native callbacks run.' );
	defer_dashboard_update_checks();
	expect_test( 10 === has_action( 'admin_init', '_maybe_update_plugins' ), 'Leaves dashboard subpages alone.' );
	unset( $GLOBALS['plugin_page'] );
	$GLOBALS['fixture_blog_admin'] = false;
	defer_dashboard_update_checks();
	expect_test( 10 === has_action( 'admin_init', '_maybe_update_plugins' ), 'Leaves other dashboards alone.' );
	$GLOBALS['fixture_blog_admin'] = true;
	$GLOBALS['pagenow'] = 'update-core.php';
	defer_dashboard_update_checks();
	expect_test( 10 === has_action( 'admin_init', '_maybe_update_plugins' ), 'Preserves explicit update checks.' );
	$GLOBALS['pagenow'] = 'index.php';
	$GLOBALS['fixture_cron']['wp_update_themes']->timestamp -= 13 * HOUR_IN_SECONDS;
	defer_dashboard_update_checks();
	expect_test( 10 === has_action( 'admin_init', '_maybe_update_themes' ), 'Retains the theme check when its recurring event is more than a cycle overdue.' );
	$GLOBALS['fixture_cron']['wp_update_themes'] = false;
	defer_dashboard_update_checks();
	expect_test( false === has_action( 'admin_init', '_maybe_update_plugins' ), 'Defers the plugin check to its native recurring event.' );
	expect_test( 10 === has_action( 'admin_init', '_maybe_update_themes' ), 'Retains the theme check without a recurring event.' );
	expect_test( 10 === has_action( 'admin_init', '_maybe_update_core' ), 'Preserves WordPress core version checks.' );

	echo "Site Versions settings checks passed.\n";
}
