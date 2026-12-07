<?php

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/includes/reporting.php';

\TADL\SiteVersions\Plugin\on_main_site( '\TADL\SiteVersions\Plugin\clear_enrollment' );
