<?php
/**
 * Plugin Name: Juslintek Database Tools
 * Plugin URI: https://github.com/juslintek/juslintek-database-tools
 * Description: SQLite compatibility scanner, MySQL-to-SQLite migration planner and copier, table optimizer, slow query log, and read-only db.php drop-in generator.
 * Version: 1.0.0
 * Requires at least: 6.2
 * Requires PHP: 8.1
 * Author: Linas Jusys
 * Author URI: https://github.com/juslintek
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: juslintek-database-tools
 */

defined('ABSPATH') || exit;

define('JUSLINTEK_DB_VERSION', '1.0.0');
define('JUSLINTEK_DB_FILE', __FILE__);
define('JUSLINTEK_DB_DIR', plugin_dir_path(__FILE__));
define('JUSLINTEK_DB_URL', plugin_dir_url(__FILE__));

require_once __DIR__ . '/autoload.php';

add_action('plugins_loaded', function () {
    if (defined('WP_CLI') && WP_CLI) {
        \WP_CLI::add_command('juslintek-db', \Juslintek\DatabaseTools\CLI\DBCommand::class);
    }

    // Slow query capture (active only when both plugin logging and SAVEQUERIES are enabled).
    \Juslintek\DatabaseTools\SlowQueryLog::init();
});

// Admin settings page + table-optimize / clear-log / migrate / drop-in download actions.
add_action('admin_menu', [\Juslintek\DatabaseTools\Settings::class, 'register_menu']);
add_action('admin_init', [\Juslintek\DatabaseTools\Settings::class, 'register_settings']);
\Juslintek\DatabaseTools\Settings::register_actions();
