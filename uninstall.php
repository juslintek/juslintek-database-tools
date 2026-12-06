<?php
/**
 * Uninstall Juslintek Database Tools.
 *
 * Removes plugin options and transients, including legacy `gratis_db_*` entries.
 */

defined('WP_UNINSTALL_PLUGIN') || exit;
defined('ABSPATH') || exit;

global $wpdb;

$juslintek_db_patterns = [
    'juslintek!_db!_%',
    '!_transient!_juslintek!_db!_%',
    '!_transient!_timeout!_juslintek!_db!_%',
    'gratis!_db!_%',
    '!_transient!_gratis!_db!_%',
    '!_transient!_timeout!_gratis!_db!_%',
];

foreach ($juslintek_db_patterns as $juslintek_db_pattern) {
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name LIKE %s ESCAPE '!'", $juslintek_db_pattern));
}
