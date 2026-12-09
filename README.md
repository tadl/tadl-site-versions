# TADL Site Versions

Browse and install published TADL plugins from **Plugins → Add New Plugin → TADL**. Enrolled sites report installed catalog plugin versions to TADL WordPress Tools. See the [Usage Guide](USAGE.md) for plugin installation, enrollment, and check-ins.

## Development

Edit the plugin in this repository. Keep the filenames in `tadl-wordpress.json` in sync with the runtime files. The catalog uses the file list to build an installable ZIP with the directory name `tadl-site-versions/`.

Run `php tests/catalog.php`, `php tests/reporting.php`, and `php tests/settings.php`, and lint the PHP sources. On the local WordPress fixture, install the packaged ZIP and exercise the TADL tab, enrollment, an immediate check-in, and disconnect with synthetic credentials. The catalog accepts check-ins at `/site-versions/v1/check-ins`.

Before publishing a runtime change, update the native version and the `readme.txt` stable tag, and add a changelog entry. Set `Tested up to` to the WordPress version you tested. Follow the [TADL WordPress development guide](https://github.com/tadl/TADLWordpress/blob/main/AGENTS.md) for packaging.

## License

[GNU General Public License v2.0 or later](https://www.gnu.org/licenses/gpl-2.0.html)
