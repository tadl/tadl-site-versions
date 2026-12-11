# TADL Site Versions user guide

TADL Site Versions adds the published TADL plugin catalog to WordPress and reports installed catalog plugin versions for enrolled sites.

## Install

Download the ZIP from the TADL Site Versions catalog page. In WordPress, choose **Plugins → Add New Plugin → Upload Plugin**, select the ZIP, and choose **Install Now**. Select **Activate Plugin**. On multisite, network-activate the plugin to use the TADL tab in **Network Admin**. [TADL Site Versions downloads](https://wordpress.tools.tadl.org/plugins/tadl-site-versions)

## Browse and install TADL plugins

Open **Plugins → Add New Plugin → TADL** to browse or search the latest published TADL plugins. Choose **Install Now** on a plugin card. Use the standard tabs for the WordPress.org directory. The TADL tab is available as soon as Site Versions is active, before you connect reporting.

If you previously installed the legacy catalog MU plugin, remove `wp-content/mu-plugins/tadl-plugin-catalog.php` to restore the standard installer tabs.

## Connect version reporting

1. Request an enrollment key from the catalog administrator. Give them the hostname in your WordPress Site Address, including `www` if present.
2. Open **Settings → TADL Site Versions**, confirm that the displayed hostname matches the catalog enrollment, and connect with the key. A successful connection sends the first check-in. On multisite, use the main site’s dashboard.

## Check the connection

Settings shows the last successful check-in and warns about a rejected report or exhausted retries. If multiple copies share a catalog slug, review all installations. The catalog receives one version per slug, preferring active copies and then the oldest version. WordPress queues a single delayed report after activating, deactivating or successfully deleting managed plugins.

Use **Check in now** in WordPress when you want an immediate report. Otherwise, WordPress sends a report daily and shortly after its plugin upgrader runs. If your host disables WP-Cron, keep a server task running due WordPress cron events. The catalog marks reports stale after 48 hours.

The report contains your enrolled hostname and the installed versions and activation status of plugins with a TADL catalog `Update URI` header. On multisite, activation status reflects the main site and network-wide activation. The catalog compares each installed version with the latest published release. No Google Analytics or TADL Site Stats account is required.

## Replace a key or disconnect

Request a replacement key from the catalog administrator, then connect again in WordPress. Use **Disconnect** to remove the key saved on the site. To invalidate it, ask the catalog administrator to revoke it. If you clone a site for staging, enroll the clone with its own hostname and key.

If the old `tadl-site-versions.php` connector is in `wp-content/mu-plugins/`, remove it after this plugin checks in successfully so the plugin can take over scheduled reporting.

## Updates

Open **Dashboard → Updates** and choose **Check again**. Select TADL Site Versions when a newer release appears and choose **Update Plugins**. To receive automatic updates, use **Enable auto-updates** beside TADL Site Versions under **Plugins → Installed Plugins**.
