# Juslintek Database Tools

SQLite compatibility scanner, MySQL-to-SQLite migration planner and copier, table optimizer, slow query log, and read-only `db.php` drop-in generator for WordPress.

## Safety First
- Never mutates your MySQL database during SQLite copy
- Never writes or deletes `wp-content/db.php` automatically (provides read-only inspection, admin download/copy, and `wp juslintek-db dropin --export`)
- Never defines core `SAVEQUERIES` constants at runtime (captures slow queries only when `SAVEQUERIES` is already enabled in `wp-config.php`)
- Pre-migration logical SQL backup and per-table row-count verification

## Implemented Features
- Read-only `wp-content/db.php` drop-in status inspector and generator (`DropinManager`)
- Plugin/theme SQLite compatibility scanner (`CompatibilityScanner`)
- MySQL-to-SQLite data copier via `sqlite-database-integration` translator (`Migrator`)
- Table overhead inspector and optimizer (`TableOptimizer`)
- Slow query logger (`SlowQueryLog`)
- WP-CLI commands (`wp juslintek-db status|scan|plan|migrate|dropin|rollback`)

## Requirements
- WordPress 6.2+
- PHP 8.1+
- `ext-sqlite3` and `pdo_sqlite` (plus `sqlite-database-integration` plugin for SQLite migration/drop-in generation)

## License
GPL-2.0-or-later
