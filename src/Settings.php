<?php declare(strict_types=1);

namespace Juslintek\DatabaseTools;

defined('ABSPATH') || exit;

/**
 * Admin screen for Juslintek Database Tools.
 *
 * Shows read-only SQLite drop-in status + downloadable/copyable drop-in config,
 * MySQL-to-SQLite data copy readiness, table optimization, and slow query logging.
 */
final class Settings {

    private const GROUP = 'juslintek_db_settings_group';
    private const PAGE  = 'juslintek-database-tools';

    /** Register the Tools submenu page. */
    public static function register_menu(): void {
        add_management_page(
            __('Juslintek Database Tools', 'juslintek-database-tools'),
            __('Database Tools', 'juslintek-database-tools'),
            'manage_options',
            self::PAGE,
            [__CLASS__, 'render_page']
        );
    }

    /** Register the slow query logging options. */
    public static function register_settings(): void {
        register_setting(self::GROUP, 'juslintek_db_slow_log_enabled', ['type' => 'boolean', 'sanitize_callback' => [__CLASS__, 'sanitize_bool'], 'default' => false]);
        register_setting(self::GROUP, 'juslintek_db_slow_threshold', ['type' => 'number', 'sanitize_callback' => [__CLASS__, 'sanitize_threshold'], 'default' => 0.05]);
    }

    /** Coerce a checkbox to a boolean. */
    public static function sanitize_bool($value): bool {
        return (bool) $value;
    }

    /** Clamp the slow query threshold to a sensible range (seconds). */
    public static function sanitize_threshold($value): float {
        $value = (float) $value;
        if ($value < 0.001) {
            $value = 0.001;
        }
        if ($value > 10) {
            $value = 10;
        }
        return round($value, 4);
    }

    /** Register admin-post handlers (optimize, clear log, migrate, download drop-in). */
    public static function register_actions(): void {
        add_action('admin_post_juslintek_db_optimize', [__CLASS__, 'handle_optimize']);
        add_action('admin_post_juslintek_db_clear_log', [__CLASS__, 'handle_clear_log']);
        add_action('admin_post_juslintek_db_migrate', [__CLASS__, 'handle_migrate']);
        add_action('admin_post_juslintek_db_download_dropin', [__CLASS__, 'handle_download_dropin']);
    }

    /** Optimize all tables (nonce + capability gated). */
    public static function handle_optimize(): void {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to optimize tables.', 'juslintek-database-tools'));
        }
        check_admin_referer('juslintek_db_optimize');

        $result   = TableOptimizer::optimize();
        $redirect = add_query_arg(
            [
                'page'                   => self::PAGE,
                'juslintek_db_optimized' => absint($result['optimized']),
            ],
            admin_url('tools.php')
        );
        wp_safe_redirect($redirect);
        exit;
    }

    /** Clear the slow query log (nonce + capability gated). */
    public static function handle_clear_log(): void {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to do that.', 'juslintek-database-tools'));
        }
        check_admin_referer('juslintek_db_clear_log');

        SlowQueryLog::clear();
        wp_safe_redirect(add_query_arg(['page' => self::PAGE], admin_url('tools.php')));
        exit;
    }

    /** Copy MySQL data to the target SQLite database (nonce + capability gated). */
    public static function handle_migrate(): void {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to migrate the database.', 'juslintek-database-tools'));
        }
        check_admin_referer('juslintek_db_migrate');

        $args = ['page' => self::PAGE];
        try {
            $result = (new Migrator())->migrate(false, true);
            $args['juslintek_db_migrated'] = empty($result['verification']['mismatches']) ? 'ok' : 'mismatch';
        } catch (\Throwable $e) {
            set_transient('juslintek_db_migrate_error', $e->getMessage(), 120);
            $args['juslintek_db_migrated'] = 'error';
        }

        wp_safe_redirect(add_query_arg($args, admin_url('tools.php')));
        exit;
    }

    /** Stream the generated db.php drop-in file for manual placement (nonce + capability gated). */
    public static function handle_download_dropin(): void {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to download the drop-in.', 'juslintek-database-tools'));
        }
        check_admin_referer('juslintek_db_download_dropin');

        $generated = (new DropinManager())->generateDropinContents();
        if (null === $generated['contents']) {
            set_transient('juslintek_db_migrate_error', (string) ($generated['error'] ?? __('Unable to generate db.php.', 'juslintek-database-tools')), 120);
            wp_safe_redirect(add_query_arg(['page' => self::PAGE, 'juslintek_db_migrated' => 'error'], admin_url('tools.php')));
            exit;
        }

        nocache_headers();
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="db.php"');
        header('X-Content-Type-Options: nosniff');
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Intentionally streaming generated PHP file download.
        echo $generated['contents'];
        exit;
    }

    /** Render the admin screen. */
    public static function render_page(): void {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to access this page.', 'juslintek-database-tools'));
        }

        echo '<div class="wrap">';
        echo '<h1>' . esc_html__('Juslintek Database Tools', 'juslintek-database-tools') . '</h1>';

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display flag.
        if (isset($_GET['juslintek_db_optimized'])) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display flag.
            $count = absint(wp_unslash($_GET['juslintek_db_optimized']));
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html(sprintf(/* translators: %d: table count. */ _n('Optimized %d table.', 'Optimized %d tables.', $count, 'juslintek-database-tools'), $count)) . '</p></div>';
        }

        self::render_migration_notice();

        self::render_status();
        self::render_migration();
        self::render_dropin_instructions();
        self::render_optimizer();
        self::render_slow_log();

        echo '</div>';
    }

    /** Render the migration result notice based on the redirect flag. */
    private static function render_migration_notice(): void {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display flag.
        if (!isset($_GET['juslintek_db_migrated'])) {
            return;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display flag.
        $status = sanitize_key(wp_unslash($_GET['juslintek_db_migrated']));

        if ('ok' === $status) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('SQLite database created and row counts verified. MySQL was not modified. Place the generated db.php file in wp-content/db.php when ready to switch backends.', 'juslintek-database-tools') . '</p></div>';
            return;
        }
        if ('mismatch' === $status) {
            echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__('Copy finished, but row-count verification found mismatches. Do not install db.php until the mismatch is resolved; MySQL remains untouched.', 'juslintek-database-tools') . '</p></div>';
            return;
        }

        $message = (string) get_transient('juslintek_db_migrate_error');
        delete_transient('juslintek_db_migrate_error');
        echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__('Operation failed:', 'juslintek-database-tools') . ' ' . esc_html($message) . '</p></div>';
    }

    /** Read-only SQLite module & drop-in status summary. */
    private static function render_status(): void {
        $dropin = new DropinManager();
        echo '<h2>' . esc_html__('SQLite module status', 'juslintek-database-tools') . '</h2>';
        echo '<table class="form-table" role="presentation"><tbody>';
        echo '<tr><th scope="row">' . esc_html__('ext-sqlite3', 'juslintek-database-tools') . '</th><td>' . (extension_loaded('sqlite3') ? esc_html__('Available', 'juslintek-database-tools') : esc_html__('Not available', 'juslintek-database-tools')) . '</td></tr>';
        echo '<tr><th scope="row">' . esc_html__('pdo_sqlite', 'juslintek-database-tools') . '</th><td>' . (extension_loaded('pdo_sqlite') ? esc_html__('Available', 'juslintek-database-tools') : esc_html__('Not available', 'juslintek-database-tools')) . '</td></tr>';
        echo '<tr><th scope="row">' . esc_html__('db.php drop-in', 'juslintek-database-tools') . '</th><td><code>' . esc_html($dropin->currentDropin()) . '</code> (' . esc_html($dropin->dropinPath()) . ')</td></tr>';
        echo '</tbody></table>';
    }

    /**
     * MySQL -> SQLite data copy panel.
     *
     * Capability is verified by render_page(). Uses the lightweight inventory
     * (table list + row counts) rather than the full filesystem compatibility
     * scan so the screen stays responsive; the scan still runs at migrate time.
     */
    private static function render_migration(): void {
        $migrator = new Migrator();
        $dropin   = new DropinManager();

        echo '<h2>' . esc_html__('MySQL → SQLite data copy', 'juslintek-database-tools') . '</h2>';

        if ($migrator->isAlreadySqlite()) {
            echo '<p>' . esc_html__('This site already runs on SQLite.', 'juslintek-database-tools') . '</p>';
            echo '<p>' . esc_html__('To return to MySQL, delete or rename wp-content/db.php via SFTP, SSH, or your hosting file manager.', 'juslintek-database-tools') . '</p>';
            return;
        }

        $inventory = $migrator->inventory();

        $blockers = [];
        if (!extension_loaded('pdo_sqlite')) {
            $blockers[] = __('PHP extension pdo_sqlite is not loaded.', 'juslintek-database-tools');
        }
        foreach ($dropin->canInstall() as $issue) {
            $blockers[] = $issue;
        }

        echo '<table class="form-table" role="presentation"><tbody>';
        echo '<tr><th scope="row">' . esc_html__('Tables', 'juslintek-database-tools') . '</th><td>' . esc_html(number_format_i18n(count($inventory['tables']))) . '</td></tr>';
        echo '<tr><th scope="row">' . esc_html__('Total rows', 'juslintek-database-tools') . '</th><td>' . esc_html(number_format_i18n($inventory['total_rows'])) . '</td></tr>';
        echo '<tr><th scope="row">' . esc_html__('Target SQLite file', 'juslintek-database-tools') . '</th><td><code>' . esc_html($dropin->targetSqlitePath()) . '</code></td></tr>';
        echo '</tbody></table>';

        if (!empty($blockers)) {
            echo '<div class="notice notice-error inline"><p><strong>' . esc_html__('Data copy is blocked:', 'juslintek-database-tools') . '</strong></p><ul style="list-style:disc;margin-left:2em;">';
            foreach ($blockers as $blocker) {
                echo '<li>' . esc_html($blocker) . '</li>';
            }
            echo '</ul></div>';
            return;
        }

        echo '<p>' . esc_html__('A pre-migration MySQL backup is taken automatically, and the MySQL database is never modified. Run "wp juslintek-db scan" for a full compatibility check first. For large sites, run "wp juslintek-db migrate" from WP-CLI to avoid request timeouts.', 'juslintek-database-tools') . '</p>';

        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('juslintek_db_migrate');
        echo '<input type="hidden" name="action" value="juslintek_db_migrate">';
        submit_button(__('Copy MySQL data to SQLite', 'juslintek-database-tools'), 'primary', 'submit', false);
        echo '</form>';
    }

    /** Read-only db.php drop-in preview and download form (never writes to wp-content/). */
    private static function render_dropin_instructions(): void {
        $dropin    = new DropinManager();
        $generated = $dropin->generateDropinContents();

        echo '<h2>' . esc_html__('SQLite db.php drop-in (manual setup)', 'juslintek-database-tools') . '</h2>';
        echo '<p>' . esc_html__('To comply with WordPress security best practices, this plugin does not write or delete PHP files in wp-content/. Inspect, download, or copy the drop-in below and upload it manually when ready.', 'juslintek-database-tools') . '</p>';

        if (null === $generated['contents']) {
            echo '<div class="notice notice-info inline"><p>' . esc_html((string) ($generated['error'] ?? __('sqlite-database-integration is required to build db.php.', 'juslintek-database-tools'))) . '</p></div>';
            return;
        }

        echo '<p>' . esc_html($dropin->installInstructions()) . '</p>';
        echo '<p><textarea readonly rows="10" class="large-text code" aria-label="' . esc_attr__('Generated db.php contents', 'juslintek-database-tools') . '">' . esc_textarea($generated['contents']) . '</textarea></p>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('juslintek_db_download_dropin');
        echo '<input type="hidden" name="action" value="juslintek_db_download_dropin">';
        submit_button(__('Download db.php', 'juslintek-database-tools'), 'secondary', 'submit', false);
        echo '</form>';
    }

    /** Table list + optimize button. */
    private static function render_optimizer(): void {
        $tables         = TableOptimizer::tables();
        $total_overhead = array_sum(array_map(static fn($t): int => $t['overhead'], $tables));

        echo '<h2>' . esc_html__('Table optimization', 'juslintek-database-tools') . '</h2>';
        echo '<p>' . esc_html(sprintf(/* translators: 1: table count, 2: reclaimable size in KB. */ __('%1$d tables · ~%2$s KB reclaimable overhead', 'juslintek-database-tools'), count($tables), number_format_i18n($total_overhead / 1024, 1))) . '</p>';

        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('juslintek_db_optimize');
        echo '<input type="hidden" name="action" value="juslintek_db_optimize">';
        submit_button(__('Optimize all tables', 'juslintek-database-tools'), 'secondary', 'submit', false);
        echo '</form>';

        if (empty($tables)) {
            return;
        }

        echo '<table class="widefat striped" style="margin-top:1em;"><thead><tr>';
        echo '<th>' . esc_html__('Table', 'juslintek-database-tools') . '</th>';
        echo '<th>' . esc_html__('Engine', 'juslintek-database-tools') . '</th>';
        echo '<th>' . esc_html__('Rows', 'juslintek-database-tools') . '</th>';
        echo '<th>' . esc_html__('Size (KB)', 'juslintek-database-tools') . '</th>';
        echo '<th>' . esc_html__('Overhead (KB)', 'juslintek-database-tools') . '</th>';
        echo '</tr></thead><tbody>';
        foreach ($tables as $t) {
            echo '<tr>';
            echo '<td><code>' . esc_html($t['name']) . '</code></td>';
            echo '<td>' . esc_html($t['engine']) . '</td>';
            echo '<td>' . esc_html(number_format_i18n($t['rows'])) . '</td>';
            echo '<td>' . esc_html(number_format_i18n($t['size'] / 1024, 1)) . '</td>';
            echo '<td>' . esc_html(number_format_i18n($t['overhead'] / 1024, 1)) . '</td>';
            echo '</tr>';
        }
        echo '</tbody></table>';
    }

    /** Slow query log controls + recent entries. */
    private static function render_slow_log(): void {
        $enabled            = SlowQueryLog::is_enabled();
        $savequeriesEnabled = SlowQueryLog::savequeries_enabled();
        $threshold          = SlowQueryLog::threshold();

        echo '<h2>' . esc_html__('Slow query log', 'juslintek-database-tools') . '</h2>';

        if (!$savequeriesEnabled) {
            $noticeClass = $enabled ? 'notice-warning' : 'notice-info';
            echo '<div class="notice ' . esc_attr($noticeClass) . ' inline"><p>';
            echo esc_html__('SAVEQUERIES is currently disabled. To record query timings, add', 'juslintek-database-tools') . ' <code>define( \'SAVEQUERIES\', true );</code> ' . esc_html__('to wp-config.php. This plugin never defines global core constants automatically.', 'juslintek-database-tools');
            echo '</p></div>';
        }

        echo '<form method="post" action="options.php">';
        settings_fields(self::GROUP);
        echo '<table class="form-table" role="presentation"><tbody>';
        echo '<tr><th scope="row">' . esc_html__('Enable logging', 'juslintek-database-tools') . '</th><td>';
        echo '<label><input type="checkbox" name="juslintek_db_slow_log_enabled" value="1"' . checked($enabled, true, false) . '> ' . esc_html__('Record queries slower than the threshold when SAVEQUERIES is active', 'juslintek-database-tools') . '</label>';
        echo '</td></tr>';
        echo '<tr><th scope="row"><label for="juslintek_db_threshold">' . esc_html__('Threshold (seconds)', 'juslintek-database-tools') . '</label></th><td>';
        echo '<input type="number" step="0.001" min="0.001" max="10" id="juslintek_db_threshold" class="small-text" name="juslintek_db_slow_threshold" value="' . esc_attr((string) $threshold) . '">';
        echo '</td></tr>';
        echo '</tbody></table>';
        submit_button(__('Save log settings', 'juslintek-database-tools'));
        echo '</form>';

        $entries = SlowQueryLog::get_log();
        if (empty($entries)) {
            echo '<p>' . esc_html__('No slow queries recorded yet.', 'juslintek-database-tools') . '</p>';
            return;
        }

        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="margin-bottom:1em;">';
        wp_nonce_field('juslintek_db_clear_log');
        echo '<input type="hidden" name="action" value="juslintek_db_clear_log">';
        submit_button(__('Clear log', 'juslintek-database-tools'), 'delete', 'submit', false);
        echo '</form>';

        echo '<table class="widefat striped"><thead><tr>';
        echo '<th>' . esc_html__('Duration (s)', 'juslintek-database-tools') . '</th>';
        echo '<th>' . esc_html__('Query', 'juslintek-database-tools') . '</th>';
        echo '<th>' . esc_html__('Time (UTC)', 'juslintek-database-tools') . '</th>';
        echo '</tr></thead><tbody>';
        foreach ($entries as $entry) {
            echo '<tr>';
            echo '<td>' . esc_html((string) ($entry['duration'] ?? '')) . '</td>';
            echo '<td><code>' . esc_html((string) ($entry['sql'] ?? '')) . '</code></td>';
            echo '<td>' . esc_html((string) ($entry['time'] ?? '')) . '</td>';
            echo '</tr>';
        }
        echo '</tbody></table>';
    }
}
