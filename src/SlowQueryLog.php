<?php declare(strict_types=1);

namespace Juslintek\DatabaseTools;

defined('ABSPATH') || exit;

/**
 * Slow query logger.
 *
 * When enabled and WordPress's SAVEQUERIES constant is already active in
 * wp-config.php, captures queries that exceed a configurable threshold from
 * {@see $wpdb->queries}. Never defines core constants at runtime.
 */
final class SlowQueryLog {

    private const OPTION      = 'juslintek_db_slow_queries';
    private const MAX_ENTRIES = 100;

    /** Wire the shutdown capture hook when logging and SAVEQUERIES are active. */
    public static function init(): void {
        if (!self::is_enabled() || !self::savequeries_enabled()) {
            return;
        }
        add_action('shutdown', [__CLASS__, 'capture'], 0);
    }

    /** Whether slow query logging is enabled in plugin settings. */
    public static function is_enabled(): bool {
        return (bool) get_option('juslintek_db_slow_log_enabled', false);
    }

    /** Whether WordPress core SAVEQUERIES query recording is enabled. */
    public static function savequeries_enabled(): bool {
        return defined('SAVEQUERIES') && SAVEQUERIES;
    }

    /** The slow query threshold in seconds. */
    public static function threshold(): float {
        $value = (float) get_option('juslintek_db_slow_threshold', 0.05);
        return $value > 0 ? $value : 0.05;
    }

    /** Inspect the request's queries and persist any that exceed the threshold. */
    public static function capture(): void {
        global $wpdb;

        if (!self::savequeries_enabled() || !isset($wpdb->queries) || !is_array($wpdb->queries) || empty($wpdb->queries)) {
            return;
        }

        $threshold = self::threshold();
        $slow      = [];
        foreach ($wpdb->queries as $query) {
            $sql      = (string) ($query[0] ?? '');
            $duration = (float) ($query[1] ?? 0);
            if ($duration < $threshold) {
                continue;
            }
            $slow[] = [
                'sql'      => mb_substr(trim($sql), 0, 500),
                'duration' => round($duration, 4),
                'caller'   => (string) ($query[2] ?? ''),
                'time'     => gmdate('Y-m-d H:i:s'),
            ];
        }

        if (empty($slow)) {
            return;
        }

        $log = get_option(self::OPTION, []);
        if (!is_array($log)) {
            $log = [];
        }
        // Newest first, capped.
        $log = array_slice(array_merge(array_reverse($slow), $log), 0, self::MAX_ENTRIES);
        update_option(self::OPTION, $log, false);
    }

    /**
     * Return the logged slow queries (newest first).
     *
     * @return array<int, array{sql: string, duration: float, caller: string, time: string}>
     */
    public static function get_log(): array {
        $log = get_option(self::OPTION, []);
        return is_array($log) ? $log : [];
    }

    /** Clear the slow query log. */
    public static function clear(): void {
        update_option(self::OPTION, [], false);
    }
}
