<?php

namespace TADL\SiteVersions\Plugin;

defined( 'ABSPATH' ) || exit;

const SETTINGS_PAGE = 'tadl-site-versions';
const ENROLLMENT_ACTION = 'wp_site_versions_manage_enrollment';

function settings_capability(): string {
	return is_multisite() ? 'manage_network_options' : 'manage_options';
}

function can_manage_enrollment(): bool {
	return ( ! is_multisite() || is_main_site() ) && current_user_can( settings_capability() );
}

function settings_url(): string {
	return admin_url( 'options-general.php?page=' . SETTINGS_PAGE );
}

function redirect_legacy_settings(): void {
	global $pagenow;

	if ( 'options-general.php' !== $pagenow || 'wp-site-versions' !== ( $_GET['page'] ?? '' )
		|| ! in_array( $_SERVER['REQUEST_METHOD'] ?? '', array( 'GET', 'HEAD' ), true ) ) {
		return;
	}
	if ( ! can_manage_enrollment() ) {
		wp_die( esc_html__( 'You do not have permission to manage TADL Site Versions.', 'wp-site-versions' ), '', array( 'response' => 403 ) );
	}

	wp_safe_redirect( settings_url(), 302 );
	exit;
}

add_action( 'admin_menu', __NAMESPACE__ . '\\redirect_legacy_settings' );
add_action(
	'admin_menu',
	static function (): void {
		if ( ! is_multisite() || is_main_site() ) {
			add_options_page(
				__( 'TADL Site Versions', 'wp-site-versions' ),
				__( 'TADL Site Versions', 'wp-site-versions' ),
				settings_capability(),
				SETTINGS_PAGE,
				__NAMESPACE__ . '\\render_settings'
			);
		}
	}
);

function notice_key(): string {
	return 'wp_site_versions_notice_' . get_current_user_id();
}

function finish_enrollment_action( string $status ): void {
	set_transient( notice_key(), $status, MINUTE_IN_SECONDS );
	wp_safe_redirect( settings_url(), 303 );
	exit;
}

function handle_enrollment_action(): void {
	if ( ! can_manage_enrollment() ) {
		wp_die( esc_html__( 'You do not have permission to manage TADL Site Versions.', 'wp-site-versions' ), '', array( 'response' => 403 ) );
	}
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
		wp_die( esc_html__( 'Submit the TADL Site Versions settings form to manage enrollment.', 'wp-site-versions' ), '', array( 'response' => 405 ) );
	}

	$operation = is_string( $_POST['operation'] ?? null ) ? $_POST['operation'] : '';
	check_admin_referer( ENROLLMENT_ACTION, 'save' === $operation ? 'wp_site_versions_save_nonce' : 'wp_site_versions_manage_nonce' );

	switch ( $operation ) {
		case 'save':
			$key = is_string( $_POST['enrollment_key'] ?? null ) ? trim( wp_unslash( $_POST['enrollment_key'] ) ) : '';
			if ( ! valid_key( $key ) ) {
				finish_enrollment_action( 'invalid_key' );
			}
			$host = site_hostname();
			if ( '' === $host ) {
				finish_enrollment_action( 'invalid_hostname' );
			}
			$enrollment = array( 'host' => $host, 'key' => $key );
			$duplicates = array();
			if ( true !== check_in( $enrollment, 0, $duplicates ) ) {
				finish_enrollment_action( 'check_in_failed' );
			}
			if ( ! save_enrollment( $enrollment ) ) {
				finish_enrollment_action( 'save_failed' );
			}
			record_result( true, $duplicates );
			finish_enrollment_action( 'saved' );
			break;
		case 'check-in':
			finish_enrollment_action( true === check_in() ? 'checked_in' : 'check_in_failed' );
			break;
		case 'disconnect':
			finish_enrollment_action( clear_enrollment() ? 'disconnected' : 'disconnect_failed' );
			break;
		default:
			wp_die( esc_html__( 'Unknown TADL Site Versions action.', 'wp-site-versions' ), '', array( 'response' => 400 ) );
	}
}

add_action( 'admin_post_' . ENROLLMENT_ACTION, __NAMESPACE__ . '\\handle_enrollment_action' );

function render_enrollment_notice(): void {
	$status = get_transient( notice_key() );
	if ( ! is_string( $status ) ) {
		return;
	}
	delete_transient( notice_key() );

	$messages = array(
		'invalid_key'       => __( 'Enter a valid enrollment key from the catalog.', 'wp-site-versions' ),
		'invalid_hostname'  => __( 'WordPress needs a valid Site Address hostname to enroll.', 'wp-site-versions' ),
		'check_in_failed'   => __( 'The check-in failed. Check that the catalog is reachable and that the key belongs to this hostname.', 'wp-site-versions' ),
		'save_failed'       => __( 'The check-in succeeded, but WordPress could not save the key.', 'wp-site-versions' ),
		'disconnect_failed' => __( 'WordPress could not remove the saved key.', 'wp-site-versions' ),
		'saved'             => __( 'Enrollment key saved and plugin versions reported.', 'wp-site-versions' ),
		'checked_in'        => __( 'Plugin versions reported.', 'wp-site-versions' ),
		'disconnected'      => __( 'The enrollment key was removed from WordPress.', 'wp-site-versions' ),
	);
	if ( ! isset( $messages[ $status ] ) ) {
		return;
	}

	$style = in_array( $status, array( 'saved', 'checked_in', 'disconnected' ), true ) ? 'notice-success' : 'notice-error';
	printf( '<div class="notice %s"><p>%s</p></div>', esc_attr( $style ), esc_html( $messages[ $status ] ) );
}

function render_check_in_status(): void {
	$status = check_in_status();
	$failures = array(
		'tadl_site_versions_retry' => __( 'The last check-in could not reach the catalog or received a temporary error.', 'wp-site-versions' ),
		'retries_exhausted' => __( 'Automatic retries failed. Check connectivity and try a manual check-in.', 'wp-site-versions' ),
		'tadl_site_versions_rejected' => __( 'The catalog rejected the last check-in. Verify the enrollment key and hostname.', 'wp-site-versions' ),
		'tadl_site_versions_inventory_too_large' => __( 'The inventory exceeds the 100-plugin reporting limit.', 'wp-site-versions' ),
	);
	?>
	<p>
		<?php if ( $status['success'] ) : ?>
			<?php
			/* translators: %s is a date and time in the site timezone. */
			printf( esc_html__( 'Last successful check-in on %s.', 'wp-site-versions' ), esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $status['success'] ) ) );
			?>
		<?php else : ?>
			<?php esc_html_e( 'No successful check-in recorded yet.', 'wp-site-versions' ); ?>
		<?php endif; ?>
	</p>
	<?php if ( isset( $failures[ $status['failure'] ] ) ) : ?>
		<div class="notice notice-error inline"><p><?php echo esc_html( $failures[ $status['failure'] ] ); ?></p></div>
	<?php endif; ?>
	<?php if ( $status['duplicates'] ) : ?>
		<div class="notice notice-warning inline"><p>
			<?php
			/* translators: %s is a list of catalog slugs. */
			printf( esc_html__( 'Multiple copies found for %s. Review the installed copies. The catalog receives only one version per plugin.', 'wp-site-versions' ), esc_html( implode( ', ', $status['duplicates'] ) ) );
			?>
		</p></div>
	<?php endif; ?>
	<?php
}

function render_settings(): void {
	if ( ! can_manage_enrollment() ) {
		wp_die( esc_html__( 'You do not have permission to manage TADL Site Versions.', 'wp-site-versions' ), '', array( 'response' => 403 ) );
	}

	$host       = site_hostname();
	$enrollment = get_enrollment();
	$catalog    = 'https://wordpress.tools.tadl.org/admin/site-versions';
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'TADL Site Versions', 'wp-site-versions' ); ?></h1>
		<?php render_enrollment_notice(); ?>
		<p>
			<strong><?php esc_html_e( 'WordPress hostname', 'wp-site-versions' ); ?></strong>
			<?php if ( '' !== $host ) : ?>
				<code><?php echo esc_html( $host ); ?></code>
			<?php else : ?>
				<?php esc_html_e( 'Unavailable', 'wp-site-versions' ); ?>
			<?php endif; ?>
		</p>
		<p>
			<?php
			if ( ! $enrollment ) {
				esc_html_e( 'No enrollment key saved.', 'wp-site-versions' );
			} elseif ( $host === ( $enrollment['host'] ?? null ) ) {
				esc_html_e( 'An enrollment key is saved for this hostname.', 'wp-site-versions' );
			} else {
				esc_html_e( 'The saved key belongs to a different hostname. Enroll this hostname to resume reporting.', 'wp-site-versions' );
			}
			?>
		</p>
		<?php if ( $enrollment && $host === ( $enrollment['host'] ?? null ) ) : ?>
			<?php render_check_in_status(); ?>
		<?php endif; ?>
		<?php if ( using_legacy_connector() ) : ?>
			<p><?php esc_html_e( 'An earlier must-use connector is installed. Remove it after confirming a successful check-in here.', 'wp-site-versions' ); ?></p>
		<?php endif; ?>
		<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
			<input type="hidden" name="action" value="<?php echo esc_attr( ENROLLMENT_ACTION ); ?>">
			<input type="hidden" name="operation" value="save">
			<?php wp_nonce_field( ENROLLMENT_ACTION, 'wp_site_versions_save_nonce' ); ?>
			<p>
				<label for="wp-site-versions-enrollment-key"><?php esc_html_e( 'Enrollment key', 'wp-site-versions' ); ?></label>
				<input type="password" class="regular-text" id="wp-site-versions-enrollment-key" name="enrollment_key" maxlength="48" autocomplete="new-password" spellcheck="false" autocapitalize="none" aria-describedby="wp-site-versions-key-help" required>
			</p>
			<p class="description" id="wp-site-versions-key-help">
				<?php esc_html_e( 'Generate a key for this hostname in the catalog.', 'wp-site-versions' ); ?>
				<a href="<?php echo esc_url( $catalog ); ?>"><?php esc_html_e( 'Open Site versions in the catalog', 'wp-site-versions' ); ?></a>
			</p>
			<p><?php submit_button( __( 'Save and check in', 'wp-site-versions' ), 'primary', 'submit', false ); ?></p>
		</form>
		<?php if ( $enrollment ) : ?>
			<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
				<input type="hidden" name="action" value="<?php echo esc_attr( ENROLLMENT_ACTION ); ?>">
				<?php wp_nonce_field( ENROLLMENT_ACTION, 'wp_site_versions_manage_nonce' ); ?>
				<p>
					<button class="button" type="submit" name="operation" value="check-in"><?php esc_html_e( 'Check in now', 'wp-site-versions' ); ?></button>
					<button class="button" type="submit" name="operation" value="disconnect"><?php esc_html_e( 'Disconnect', 'wp-site-versions' ); ?></button>
				</p>
			</form>
		<?php endif; ?>
	</div>
	<?php
}
