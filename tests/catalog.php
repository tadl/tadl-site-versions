<?php

use function TADL\SiteVersions\Catalog\catalog_tabs;
use function TADL\SiteVersions\Catalog\mark_catalog_link;
use function TADL\SiteVersions\Catalog\plugin_api;

define( 'ABSPATH', __DIR__ . '/' );

final class WP_Error {
	public $code;

	public function __construct( string $code, string $message ) {
		$this->code = $code;
	}
}

function add_action( ...$args ): void {}
function add_filter( ...$args ): void {}
function doing_action( string $action ): bool { return ( $GLOBALS['fixture_action'] ?? '' ) === $action; }
function __( string $text, string $domain ): string { return $text; }
function _x( string $text, string $context, string $domain ): string { return $text; }
function wp_unslash( string $text ): string { return stripslashes( $text ); }
function sanitize_key( string $text ): string { return preg_replace( '/[^a-z0-9_-]/', '', strtolower( $text ) ); }
function get_site_transient( string $key ): array { return array(); }
function is_wp_error( $value ): bool { return $value instanceof WP_Error; }

function expect_catalog( bool $condition, string $description ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $description );
	}
}

require dirname( __DIR__ ) . '/includes/plugin-catalog.php';

$native_tabs = array( 'featured' => 'Featured', 'popular' => 'Popular', 'search' => 'Search Results' );
expect_catalog( $native_tabs + array( 'tadl-catalog' => 'TADL' ) === catalog_tabs( $native_tabs ), 'Append TADL without changing native tabs or their order.' );

$path = 'plugin-install.php?tab=plugin-information&amp;plugin=fixture-plugin&amp;TB_iframe=true&amp;width=600';
$url  = 'https://library.example.org/wp-admin/' . $path;
$GLOBALS['fixture_action'] = 'install_plugins_search';
expect_catalog( $url === mark_catalog_link( $url, $path ), 'Leave a WordPress.org More Details URL intact.' );
$GLOBALS['fixture_action'] = 'install_plugins_tadl-catalog';
$marked = html_entity_decode( mark_catalog_link( $url, $path ) );
// Thickbox passes the part of the URL before TB_iframe to the iframe.
$iframe = explode( 'TB_iframe', $marked, 2 )[0];
parse_str( (string) parse_url( $iframe, PHP_URL_QUERY ), $query );
expect_catalog( 'fixture-plugin' === ( $query['plugin'] ?? null ) && '1' === ( $query['tadl_catalog'] ?? null ), 'Keep both the slug and TADL marker in the URL Thickbox loads.' );

$fallback = (object) array( 'source' => 'wordpress.org' );
$args     = (object) array( 'slug' => 'fixture-plugin' );
$GLOBALS['fixture_action'] = 'install_plugins_pre_plugin-information';
$_GET = $_REQUEST = array( 'tab' => 'plugin-information', 'plugin' => 'fixture-plugin' );
expect_catalog( $fallback === plugin_api( $fallback, 'plugin_information', $args ), 'Unmarked Details requests retain the WordPress.org result.' );
$_GET['tadl_catalog'] = '1';
$result = plugin_api( $fallback, 'plugin_information', $args );
expect_catalog( $result instanceof WP_Error && 'tadl_catalog_plugin_missing' === $result->code, 'Marked Details requests use the TADL catalog without a WordPress.org fallback.' );

$GLOBALS['fixture_action'] = 'wp_ajax_install-plugin';
$_POST = array( 'slug' => 'fixture-plugin' );
expect_catalog( $fallback === plugin_api( $fallback, 'plugin_information', $args ), 'Unmarked AJAX installs retain the WordPress.org result.' );
$_POST['tadl_catalog'] = '1';
$result = plugin_api( $fallback, 'plugin_information', $args );
expect_catalog( $result instanceof WP_Error && 'tadl_catalog_plugin_missing' === $result->code, 'Marked AJAX installs use the TADL catalog.' );
$_POST['pagenow'] = 'import';
expect_catalog( $fallback === plugin_api( $fallback, 'plugin_information', $args ), 'The Import screen retains native plugin resolution.' );

$GLOBALS['pagenow'] = 'update.php';
$GLOBALS['fixture_action'] = '';
$_GET = $_REQUEST = array( 'action' => 'install-plugin', 'plugin' => 'fixture-plugin', 'from' => 'tadl-catalog' );
$result = plugin_api( $fallback, 'plugin_information', $args );
expect_catalog( $result instanceof WP_Error && 'tadl_catalog_plugin_missing' === $result->code, 'The native install form can preserve the TADL source through the from parameter alone.' );

echo "Site Versions catalog checks passed.\n";
