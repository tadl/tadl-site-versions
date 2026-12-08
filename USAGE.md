# TADL Site Versions user guide

TADL Site Versions lets library administrators see which installed catalog plugins are out of date.

## Install

1. In [TADL WordPress Tools](https://wordpress.tools.tadl.org/admin/site-versions), open **Manage catalog → Site versions → Enroll a site**. Enter the hostname of your WordPress site, including `www` if present. Copy the generated key while it is visible.
2. Download the TADL Site Versions ZIP. In WordPress, choose **Plugins → Add New Plugin → Upload Plugin**, select the ZIP, and choose **Install Now**. Select **Activate Plugin**.
3. Open **Settings → TADL Site Versions**, confirm that the displayed hostname matches the catalog enrollment, and connect with the key. A successful connection sends the first check-in. On multisite, use the main site’s dashboard.

## Check the connection

Use **Check in now** in WordPress when you want an immediate report. Otherwise, WordPress sends a report daily and shortly after its plugin upgrader runs. If your host disables WP-Cron, keep a server task running due WordPress cron events. The catalog marks reports stale after 48 hours.

The report contains your enrolled hostname and the installed versions and activation status of plugins with a TADL catalog `Update URI` header. On multisite, activation status reflects the main site and network-wide activation. The catalog compares each installed version with the latest published release. No Google Analytics or TADL Site Stats account is required.

## Replace a key or disconnect

Replace the key in the catalog under **Site versions → Manage site key** and connect again in WordPress. Use **Disconnect** in WordPress to remove the locally saved key. To invalidate it at the catalog, use **Revoke site key** there. If you clone a site for staging, enroll the clone with its own hostname and key.

If you previously used `tadl-site-versions.php` as a must-use connector, connect this plugin with the same site key or a replacement. After it checks in successfully, remove the old PHP file from `wp-content/mu-plugins/`. The old `TADL_SITE_VERSIONS_HOST` and `TADL_SITE_VERSIONS_KEY` definitions can then be removed from `wp-config.php`.

## Updates

Open **Dashboard → Updates** and choose **Check again**. Select TADL Site Versions when a newer release appears and choose **Update Plugins**. To receive automatic updates, use **Enable auto-updates** beside TADL Site Versions under **Plugins → Installed Plugins**.
