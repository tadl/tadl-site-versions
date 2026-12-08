# TADL Site Versions user guide

TADL Site Versions shows site administrators which installed catalog plugins are out of date.

## Install

1. Request an enrollment key from the catalog administrator. Give them the hostname in your WordPress Site Address, including `www` if present.
2. Download the ZIP from the TADL Site Versions catalog page. In WordPress, choose **Plugins → Add New Plugin → Upload Plugin**, select the ZIP, and choose **Install Now**. Select **Activate Plugin**. [TADL Site Versions downloads](https://wordpress.tools.tadl.org/plugins/tadl-site-versions)
3. Open **Settings → TADL Site Versions**, confirm that the displayed hostname matches the catalog enrollment, and connect with the key. A successful connection sends the first check-in. On multisite, use the main site’s dashboard.

## Check the connection

Use **Check in now** in WordPress when you want an immediate report. Otherwise, WordPress sends a report daily and shortly after its plugin upgrader runs. If your host disables WP-Cron, keep a server task running due WordPress cron events. The catalog marks reports stale after 48 hours.

The report contains your enrolled hostname and the installed versions and activation status of plugins with a TADL catalog `Update URI` header. On multisite, activation status reflects the main site and network-wide activation. The catalog compares each installed version with the latest published release. No Google Analytics or TADL Site Stats account is required.

## Replace a key or disconnect

Request a replacement key from the catalog administrator, then connect again in WordPress. Use **Disconnect** to remove the key saved on the site. To invalidate it, ask the catalog administrator to revoke it. If you clone a site for staging, enroll the clone with its own hostname and key.

If the old `tadl-site-versions.php` connector is in `wp-content/mu-plugins/`, remove it after this plugin checks in successfully so the plugin can take over scheduled reporting.

## Updates

Open **Dashboard → Updates** and choose **Check again**. Select TADL Site Versions when a newer release appears and choose **Update Plugins**. To receive automatic updates, use **Enable auto-updates** beside TADL Site Versions under **Plugins → Installed Plugins**.
