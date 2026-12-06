<?php declare(strict_types=1);

namespace Juslintek\DatabaseTools;

defined('ABSPATH') || exit;

/**
 * Lists database tables with their size and reclaimable overhead, and runs
 * OPTIMIZE TABLE (or ANALYZE on SQLite) to reclaim space and refresh stats.
 */
final class TableOptimizer {

    /** Detect whether the active database engine is SQLite. */
    private static function is_sqlite(): bool {
        global $wpdb;
        if (defined('DB_ENGINE') && 'sqlite' === constant('DB_ENGINE')) {
            return true;
        }
        return is_object($wpdb) && false !== stripos(get_class($wpdb), 'sqlite');
    }

    /**
     * Return size/overhead information for every table in the WordPress database.
     *
     * @return array<int, array{name: string, engine: string, rows: int, size: int, overhead: int}>
     */
    public static function tables(): array {
        global $wpdb;

        if (self::is_sqlite()) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $names = $wpdb->get_col("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name");
            if (!is_array($names)) {
                return [];
            }
            $tables = [];
            foreach ($names as $name) {
                $safe = preg_replace('/[^A-Za-z0-9_]/', '', (string) $name);
                if ('' === $safe) {
                    continue;
                }
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $count    = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i', $safe));
                $tables[] = [
                    'name'     => (string) $name,
                    'engine'   => 'SQLite',
                    'rows'     => $count,
                    'size'     => 0,
                    'overhead' => 0,
                ];
            }
            return $tables;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
        $rows = $wpdb->get_results('SHOW TABLE STATUS', ARRAY_A);
        if (!is_array($rows)) {
            return [];
        }

        $tables = [];
        foreach ($rows as $row) {
            $tables[] = [
                'name'     => (string) ($row['Name'] ?? ''),
                'engine'   => (string) ($row['Engine'] ?? ''),
                'rows'     => (int) ($row['Rows'] ?? 0),
                'size'     => (int) ($row['Data_length'] ?? 0) + (int) ($row['Index_length'] ?? 0),
                'overhead' => (int) ($row['Data_free'] ?? 0),
            ];
        }
        return $tables;
    }

    /**
     * Optimize the given tables (or all WordPress tables when none are given).
     *
     * @param array<int, string> $names Optional explicit table names.
     * @return array{optimized: int, reclaimed_estimate: int}
     */
    public static function optimize(array $names = []): array {
        global $wpdb;

        $existing = self::tables();
        if (empty($names)) {
            $names = array_map(static fn($t): string => $t['name'], $existing);
        }

        $overheadByName = [];
        foreach ($existing as $t) {
            $overheadByName[$t['name']] = $t['overhead'];
        }

        $isSqlite  = self::is_sqlite();
        $reclaim   = 0;
        $optimized = 0;
        foreach ($names as $name) {
            $name = preg_replace('/[^A-Za-z0-9_]/', '', (string) $name);
            if ('' === $name) {
                continue;
            }
            $reclaim += $overheadByName[$name] ?? 0;
            if ($isSqlite) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- explicit admin table statistics refresh on SQLite.
                $result = $wpdb->query($wpdb->prepare('ANALYZE %i', $name));
            } else {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- explicit admin table optimization.
                $result = $wpdb->query($wpdb->prepare('OPTIMIZE TABLE %i', $name));
            }
            if (false !== $result) {
                ++$optimized;
            }
        }

        return ['optimized' => $optimized, 'reclaimed_estimate' => $reclaim];
    }
}
