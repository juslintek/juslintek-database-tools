<?php declare(strict_types=1);

namespace Juslintek\DatabaseTools;

defined('ABSPATH') || exit;

/**
 * Read-only SQLite db.php drop-in inspector and template generator.
 *
 * Inspects wp-content/db.php status and builds downloadable/copyable drop-in
 * contents without mutating files in wp-content/.
 */
final class DropinManager {

    private string $dropinPath;

    public function __construct() {
        $this->dropinPath = WP_CONTENT_DIR . '/db.php';
    }

    /** Whether a Juslintek or legacy SQLite drop-in marker is present in db.php. */
    public function isInstalled(): bool {
        if (!file_exists($this->dropinPath)) {
            return false;
        }
        // Reading the local wp-content/db.php drop-in, not a remote URL.
        // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
        $content = (string) @file_get_contents($this->dropinPath);
        return str_contains($content, 'juslintek-database-tools') || str_contains($content, 'gratis-db');
    }

    /** Inspect which db.php drop-in is currently present (read-only). */
    public function currentDropin(): string {
        if (!file_exists($this->dropinPath)) {
            return 'none';
        }
        // Reading the local wp-content/db.php drop-in, not a remote URL.
        // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
        $content = (string) @file_get_contents($this->dropinPath);
        if (str_contains($content, 'juslintek-database-tools') || str_contains($content, 'gratis-db')) {
            return 'juslintek-db';
        }
        if (str_contains($content, 'sqlite')) {
            return 'sqlite-unknown';
        }
        return 'third-party';
    }

    /**
     * Collect read-only environment readiness checks for using the SQLite drop-in.
     *
     * @return string[] Blocking issues, empty when ready.
     */
    public function canInstall(): array {
        $issues = [];
        if (!extension_loaded('sqlite3')) {
            $issues[] = __('ext-sqlite3 is not available.', 'juslintek-database-tools');
        }
        if (null === $this->pluginPath()) {
            $issues[] = __('The sqlite-database-integration plugin (with db.copy) was not found.', 'juslintek-database-tools');
        }
        if (file_exists($this->dropinPath)) {
            $current = $this->currentDropin();
            if ('third-party' === $current) {
                $issues[] = __('A non-SQLite db.php drop-in is already present in wp-content/db.php.', 'juslintek-database-tools');
            }
        }
        return $issues;
    }

    /** Absolute path of the db.php drop-in location. */
    public function dropinPath(): string {
        return $this->dropinPath;
    }

    /** Directory where Juslintek Database Tools stores MySQL migration backups. */
    public function backupDir(): string {
        return WP_CONTENT_DIR . '/juslintek-db-backups';
    }

    /**
     * Locate the sqlite-database-integration plugin (the source of the drop-in
     * template and the runtime translator). Returns null when it is not usable.
     */
    public function pluginPath(): ?string {
        $base = defined('WP_PLUGIN_DIR') ? WP_PLUGIN_DIR : WP_CONTENT_DIR . '/plugins';
        $path = $base . '/sqlite-database-integration';
        if (
            is_dir($path)
            && file_exists($path . '/db.copy')
            && file_exists($path . '/wp-includes/sqlite/db.php')
        ) {
            return $path;
        }
        return null;
    }

    /**
     * Compute the SQLite database file path exactly as the runtime drop-in does
     * (mirrors the integration's constants.php precedence).
     */
    public function targetSqlitePath(): string {
        if (defined('FQDB')) {
            return (string) constant('FQDB');
        }
        if (defined('DB_DIR')) {
            $dir = trailingslashit((string) constant('DB_DIR'));
        } else {
            $dir = WP_CONTENT_DIR . '/database/';
        }
        $fileName = defined('DB_FILE') ? (string) constant('DB_FILE') : '.ht.sqlite';
        return $dir . $fileName;
    }

    /**
     * Build the db.php drop-in PHP contents from sqlite-database-integration's
     * db.copy template without writing to wp-content/.
     *
     * @return array{contents: ?string, error: ?string}
     */
    public function generateDropinContents(): array {
        $plugin = $this->pluginPath();
        if (null === $plugin) {
            return [
                'contents' => null,
                'error'    => __('The sqlite-database-integration plugin was not found.', 'juslintek-database-tools'),
            ];
        }

        // Reading the local plugin db.copy template, not a remote URL.
        // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
        $template = (string) @file_get_contents($plugin . '/db.copy');
        if ('' === $template) {
            return [
                'contents' => null,
                'error'    => __('Could not read the db.copy template from sqlite-database-integration.', 'juslintek-database-tools'),
            ];
        }

        $contents = strtr(
            $template,
            [
                '{SQLITE_IMPLEMENTATION_FOLDER_PATH}' => $plugin,
                '{SQLITE_PLUGIN}'                     => 'sqlite-database-integration/load.php',
            ]
        );

        $marker   = "/* juslintek-database-tools: SQLite drop-in generated by Juslintek Database Tools. Remove this file to roll back to MySQL. */\n";
        $contents = (string) preg_replace('/^<\?php\s*\n?/', "<?php\n" . $marker, $contents, 1);

        return ['contents' => $contents, 'error' => null];
    }

    /** Return plain-text manual placement instructions for wp-content/db.php. */
    public function installInstructions(): string {
        return sprintf(
            /* translators: %s: absolute path to wp-content/db.php. */
            __('Download or copy the generated db.php snippet and place it at %s via SFTP, SSH, or your hosting file manager. Removing that file returns WordPress to MySQL.', 'juslintek-database-tools'),
            $this->dropinPath
        );
    }
}
