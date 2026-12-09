<?php
/**
 * Published TADL plugins in the native Add Plugins screen.
 */

namespace TADL\SiteVersions\Catalog;

defined( 'ABSPATH' ) || exit;

const ORIGIN = 'https://wordpress.tools.tadl.org';
const AUTHOR = 'Traverse Area District Library';
const BROWSE_TAB = 'tadl-catalog';
const REQUEST_KEY = 'tadl_catalog';
const SEARCH_KEY = 'tadl_search';
const CACHE_KEY = 'tadl_site_versions_catalog_v1';

add_filter( 'install_plugins_tabs', __NAMESPACE__ . '\\catalog_tabs' );
add_filter( 'install_plugins_table_api_args_' . BROWSE_TAB, __NAMESPACE__ . '\\browse_query' );
add_action( 'install_plugins_' . BROWSE_TAB, __NAMESPACE__ . '\\display_catalog' );
add_filter( 'plugins_api', __NAMESPACE__ . '\\plugin_api', 20, 3 );
add_filter( 'self_admin_url', __NAMESPACE__ . '\\mark_catalog_link', 10, 2 );
add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\\installer_assets' );

function catalog_tabs( array $tabs ): array {
	$tabs[ BROWSE_TAB ] = _x( 'TADL', 'Plugin Installer', 'wp-site-versions' );
	return $tabs;
}

function browse_query(): array {
	global $paged;
	return array(
		REQUEST_KEY => true,
		'search'    => search_term(),
		'page'      => $paged,
		'per_page'  => 36,
	);
}

function request_value( array $input, string $key ): string {
	return is_string( $input[ $key ] ?? null ) ? wp_unslash( $input[ $key ] ) : '';
}

function search_term(): string {
	return sanitize_text_field( request_value( $_GET, SEARCH_KEY ) );
}

function display_catalog(): void {
	?>
	<form class="tadl-catalog-search" method="get" action="<?php echo esc_url( self_admin_url( 'plugin-install.php' ) ); ?>">
		<input type="hidden" name="tab" value="<?php echo esc_attr( BROWSE_TAB ); ?>" />
		<label class="screen-reader-text" for="tadl-catalog-search"><?php esc_html_e( 'Search TADL plugins', 'wp-site-versions' ); ?></label>
		<input type="search" name="<?php echo esc_attr( SEARCH_KEY ); ?>" id="tadl-catalog-search" value="<?php echo esc_attr( search_term() ); ?>" />
		<button type="submit" class="button"><?php esc_html_e( 'Search TADL plugins', 'wp-site-versions' ); ?></button>
	</form>
	<?php
	$plugins = catalog_plugins();
	if ( is_wp_error( $plugins ) ) {
		// The native retry control triggers WordPress.org live search.
		wp_admin_notice( esc_html( $plugins->get_error_message() ), array( 'type' => 'error', 'additional_classes' => array( 'inline' ) ) );
		return;
	}
	display_plugins_table();
}

function is_catalog_details(): bool {
	return 'plugin-information' === request_value( $_GET, 'tab' ) && '1' === request_value( $_GET, REQUEST_KEY );
}

function installer_assets( string $screen ): void {
	global $tab;
	if ( 'plugin-install.php' !== $screen || ( BROWSE_TAB !== $tab && ! is_catalog_details() ) ) {
		return;
	}

	if ( BROWSE_TAB === $tab ) {
		// Keep the directory search and its statistics on the WordPress.org tabs.
		wp_add_inline_style( 'common', '.plugin-install-tab-tadl-catalog > .wp-filter > .search-plugins, .plugin-install-tab-tadl-catalog .plugin-card .column-rating, .plugin-install-tab-tadl-catalog .plugin-card .column-downloaded { display: none; } .tadl-catalog-search { display: flex; flex-wrap: wrap; gap: 8px; margin: 0 0 12px; }' );
	}

	// Carry the source of the native Install Now link through WordPress's AJAX and retry flows.
	wp_add_inline_script(
		'updates',
		<<<'JS'
		jQuery(document).on('wp-plugin-installing.tadlCatalog', function (event, args) {
			const links = document.querySelectorAll('#plugin-filter a.install-now, #plugin-information-footer a.install-now');
			if (Array.from(links).some(function (link) {
				return link.dataset.slug === args.slug && new URL(link.href).searchParams.get('tadl_catalog') === '1';
			})) {
				args.tadl_catalog = '1';
			}
		});
		JS
	);
}

function mark_catalog_link( string $url, string $path ): string {
	$browse = doing_action( 'install_plugins_' . BROWSE_TAB );
	$details_path = 'plugin-install.php?tab=plugin-information&';
	if ( $browse && 0 === strpos( $path, $details_path ) ) {
		// Thickbox discards the iframe control parameters and everything after them.
		return str_replace( $details_path, $details_path . REQUEST_KEY . '=1&', $url );
	}
	if ( 0 === strpos( $path, 'update.php?action=install-plugin&' )
		&& ( $browse || ( doing_action( 'install_plugins_pre_plugin-information' ) && is_catalog_details() ) ) ) {
		// Core carries from through the filesystem credentials form.
		return add_query_arg( array( REQUEST_KEY => '1', 'from' => BROWSE_TAB ), $url );
	}
	return $url;
}

function plugin_api( $result, string $action, object $args ) {
	if ( 'query_plugins' === $action && true === ( $args->{REQUEST_KEY} ?? false ) ) {
		return query_plugins( $args );
	}
	if ( 'plugin_information' !== $action ) {
		return $result;
	}

	global $pagenow;
	$ajax_install = doing_action( 'wp_ajax_install-plugin' ) && '1' === request_value( $_POST, REQUEST_KEY )
		&& 'import' !== sanitize_key( request_value( $_POST, 'pagenow' ) );
	$form_install = 'update.php' === $pagenow && 'install-plugin' === request_value( $_GET, 'action' )
		&& ( BROWSE_TAB === request_value( $_GET, 'from' ) || '1' === request_value( $_GET, REQUEST_KEY ) );
	$details = doing_action( 'install_plugins_pre_plugin-information' ) && is_catalog_details();
	if ( ! ( $ajax_install || $form_install || $details ) ) {
		return $result;
	}

	// Other plugin-information lookups on the same request retain their own source.
	$slug = request_value( $_REQUEST, 'plugin' );
	if ( $ajax_install ) {
		$slug = sanitize_key( request_value( $_POST, 'slug' ) );
	} elseif ( $form_install ) {
		$slug = trim( $slug );
	}
	if ( $slug !== ( $args->slug ?? null ) ) {
		return $result;
	}

	$plugins = catalog_plugins();
	if ( is_wp_error( $plugins ) ) {
		return $plugins;
	}
	$plugin = $plugins[ $slug ] ?? null;
	if ( ! $plugin ) {
		return missing_plugin();
	}
	if ( $ajax_install || $form_install ) {
		add_filter(
			'upgrader_pre_download',
			static function ( $reply, $package, $upgrader, $options ) use ( $plugin ) {
				if ( $package !== $plugin['package'] || 'plugin' !== ( $options['type'] ?? null ) || 'install' !== ( $options['action'] ?? null ) || is_wp_error( $reply ) ) {
					return $reply;
				}
				return download_package( $plugin );
			},
			PHP_INT_MAX,
			4
		);
	}

	$information = plugin_information( $plugin );
	$information->homepage = $plugin['url'];
	$information->external = true;
	$information->sections = array( 'description' => '<p>' . esc_html( $plugin['description'] ) . '</p>' );
	return $information;
}

function missing_plugin() {
	return new \WP_Error( 'tadl_catalog_plugin_missing', __( 'This plugin is unavailable in the TADL catalog.', 'wp-site-versions' ) );
}

function query_plugins( $args ) {
	$plugins = catalog_plugins();
	if ( is_wp_error( $plugins ) ) {
		return $plugins;
	}

	$search = is_string( $args->search ?? null ) ? $args->search : '';
	$words  = preg_split( '/\s+/', $search, -1, PREG_SPLIT_NO_EMPTY );
	if ( $words ) {
		$plugins = array_filter(
			$plugins,
			static function ( $plugin ) use ( $words ) {
				$text = $plugin['name'] . ' ' . $plugin['slug'] . ' ' . $plugin['description'];
				foreach ( $words as $word ) {
					if ( false === stripos( $text, $word ) ) {
						return false;
					}
				}
				return true;
			}
		);
	}

	$per_page = min( 100, max( 1, (int) $args->per_page ) );
	$page     = max( 1, (int) $args->page );
	$count    = count( $plugins );
	$items    = $page <= ceil( $count / $per_page ) ? array_slice( $plugins, ( $page - 1 ) * $per_page, $per_page ) : array();
	return (object) array(
		'plugins' => array_values( array_map( __NAMESPACE__ . '\plugin_card', $items ) ),
		'info'    => array( 'results' => $count ),
	);
}

function plugin_information( $plugin ) {
	return (object) array(
		'name'          => esc_html( $plugin['name'] ),
		'slug'          => $plugin['slug'],
		'version'       => $plugin['version'],
		'author'        => AUTHOR,
		'requires'      => $plugin['requires'],
		'requires_php'  => $plugin['requires_php'],
		'tested'        => $plugin['tested'],
		'last_updated'  => $plugin['last_updated'],
		'download_link' => $plugin['package'],
	);
}

function plugin_card( $plugin ) {
	return (array) plugin_information( $plugin ) + array(
		'short_description' => esc_html( $plugin['description'] ),
		'icons'             => $plugin['icons'],
		'rating'            => 0,
		'num_ratings'       => 0,
		'active_installs'   => 0,
	);
}

function catalog_plugins() {
	static $plugins = null;
	if ( null !== $plugins ) {
		return $plugins;
	}
	$cached = get_site_transient( CACHE_KEY );
	if ( is_array( $cached ) ) {
		$plugins = $cached;
		return $plugins;
	}

	$unavailable = new \WP_Error( 'tadl_catalog_unavailable', __( 'The TADL plugin catalog is currently unavailable.', 'wp-site-versions' ) );
	$max_bytes   = 512 * KB_IN_BYTES;
	$response    = wp_safe_remote_get(
		ORIGIN . '/api/v1/plugins',
		array(
			'timeout'             => 5,
			'redirection'         => 0,
			'limit_response_size' => $max_bytes + 1,
		)
	);
	if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
		return $plugins = $unavailable;
	}

	$body    = wp_remote_retrieve_body( $response );
	$payload = strlen( $body ) <= $max_bytes ? json_decode( $body ) : null;
	if ( ! is_array( $payload->plugins ?? null ) ) {
		return $plugins = $unavailable;
	}

	$entries = array();
	foreach ( $payload->plugins as $record ) {
		$entry = normalize_plugin( $record );
		if ( ! $entry || isset( $entries[ $entry['slug'] ] ) ) {
			return $plugins = $unavailable;
		}
		$entries[ $entry['slug'] ] = $entry;
	}
	set_site_transient( CACHE_KEY, $entries, 5 * MINUTE_IN_SECONDS );
	return $plugins = $entries;
}

function normalize_plugin( $record ) {
	if ( ! is_object( $record ) ) {
		return null;
	}
	$slug    = $record->slug ?? null;
	$version = $record->version ?? null;
	$sha256  = $record->sha256 ?? null;
	if ( ! is_string( $slug ) || strlen( $slug ) > 100 || ! preg_match( '/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', $slug ) || ! is_version( $version ) || ! is_string( $sha256 ) || ! preg_match( '/\A[0-9a-f]{64}\z/', $sha256 ) ) {
		return null;
	}

	$url     = ORIGIN . '/plugins/' . $slug;
	$package = ORIGIN . '/downloads/' . $slug . '/' . $version . '.zip';
	if ( ( $record->id ?? null ) !== $url || ( $record->url ?? null ) !== $url || ( $record->package ?? null ) !== $package ) {
		return null;
	}
	if ( ! is_string( $record->name ?? null ) || '' === trim( $record->name ) || ! is_string( $record->description ?? null ) || ! is_string( $record->last_updated ?? null ) || false === strtotime( $record->last_updated ) ) {
		return null;
	}

	$icons  = array( 'default' => includes_url( 'images/wpicons.png' ) );
	$prefix = preg_quote( ORIGIN . '/icons/' . $slug . '/', '~' );
	$icon   = $record->icons->{'2x'} ?? null;
	if ( is_string( $icon ) && preg_match( '~\A' . $prefix . '[0-9a-f]{64}\.png\z~', $icon ) ) {
		$icons['2x'] = $icon;
	}
	$default = $record->icons->default ?? null;
	if ( is_string( $default ) && preg_match( '~\A' . preg_quote( ORIGIN, '~' ) . '/assets/tadl-icon(?:-[0-9a-f]+)?\.png\z~', $default ) ) {
		$icons['default'] = $default;
	}

	return array(
		'slug'         => $slug,
		'name'         => $record->name,
		'description'  => $record->description,
		'version'      => $version,
		'url'          => $url,
		'package'      => $package,
		'sha256'       => $sha256,
		'icons'        => $icons,
		'requires'     => is_version( $record->requires ?? null ) ? $record->requires : '',
		'requires_php' => is_version( $record->requires_php ?? null ) ? $record->requires_php : '',
		'tested'       => is_version( $record->tested ?? null ) ? $record->tested : '',
		'last_updated' => $record->last_updated,
	);
}

function is_version( $version ) {
	return is_string( $version ) && strlen( $version ) <= 64 && preg_match( '/\A[0-9]+(?:\.[0-9]+)*\z/', $version );
}

function download_package( $plugin ) {
	$file = wp_tempnam( $plugin['slug'] . '.zip' );
	if ( ! $file ) {
		return new \WP_Error( 'tadl_catalog_temp_file', __( 'Could not create a temporary file for the TADL plugin.', 'wp-site-versions' ) );
	}

	$response = wp_safe_remote_get(
		$plugin['package'],
		array(
			'timeout'             => 60,
			'redirection'         => 0,
			'limit_response_size' => 66 * MB_IN_BYTES,
			'stream'              => true,
			'filename'            => $file,
		)
	);
	if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
		wp_delete_file( $file );
		return new \WP_Error( 'tadl_catalog_download_failed', __( 'Could not download the TADL plugin package.', 'wp-site-versions' ) );
	}
	$digest = hash_file( 'sha256', $file );
	if ( ! is_string( $digest ) || ! hash_equals( $plugin['sha256'], $digest ) ) {
		wp_delete_file( $file );
		return new \WP_Error( 'tadl_catalog_checksum', __( 'The downloaded TADL plugin did not match its published checksum.', 'wp-site-versions' ) );
	}
	return $file;
}
