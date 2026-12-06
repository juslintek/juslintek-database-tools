=== Juslintek Database Tools ===
Contributors: juslintek
Tags: sqlite, database, migration, performance, optimization
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 8.1
Stable tag: 1.0.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

SQLite compatibility scanner, MySQL-to-SQLite data copier, table optimizer, slow query log, and read-only db.php drop-in generator.

== Description ==

Juslintek Database Tools provides database diagnostics, MySQL-to-SQLite migration planning, and read-only `wp-content/db.php` drop-in generation.

**Features:**

* Compatibility scanner for active plugins and themes before migrating to SQLite
* Read-only `wp-content/db.php` drop-in inspection, preview, and downloadable setup file (requires the `sqlite-database-integration` plugin; never modifies `wp-content/db.php` automatically)
* MySQL-to-SQLite schema and row copier with pre-migration SQL backup and per-table row-count verification
* Table size and overhead reporting with `OPTIMIZE TABLE` / SQLite `ANALYZE` support
* Slow query log that records slow queries from `$wpdb->queries` when `SAVEQUERIES` is enabled in `wp-config.php`
* WP-CLI commands (`wp juslintek-db status`, `scan`, `plan`, `migrate`, `dropin`, `rollback`)

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/`.
2. Activate the plugin through the **Plugins** menu in WordPress.
3. Open **Tools → Database Tools** in the WordPress admin.

== Frequently Asked Questions ==

= Does this plugin write wp-content/db.php automatically? =

No. To avoid modifying files outside the plugin directory, Juslintek Database Tools inspects `wp-content/db.php` read-only and provides a downloadable/copyable `db.php` file (along with `wp juslintek-db dropin --export`) that you place manually.

= Why does the slow query log ask me to enable SAVEQUERIES? =

Defining `SAVEQUERIES` globally in a plugin adds overhead to every request. Enable `define( 'SAVEQUERIES', true );` in `wp-config.php` only when profiling queries; the plugin reads `$wpdb->queries` when it is active.

= Does this plugin make external HTTP requests? =

No. This plugin runs entirely locally and does not send telemetry or contact external servers.

= Where do I get support? =

Open an issue on the plugin's GitHub repository: https://github.com/juslintek/juslintek-database-tools

== Changelog ==

= 1.0.0 =
* Initial public release.

== Upgrade Notice ==

= 1.0.0 =
Initial public release.
