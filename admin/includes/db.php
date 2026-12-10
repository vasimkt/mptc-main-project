<?php
/**
 * Portable MySQL PDO Connector & Auto-Bootstrapper for MPTC Vadakara.
 *
 * Resolution order for credentials:
 *   1. optional local `config.php` (copy from config.example.php)
 *   2. environment variables (MPTC_DB_* / DB_*)
 *   3. safe local defaults (127.0.0.1:3306, root, blank password)
 *
 * On first run it creates the configured database (if the MySQL user is
 * allowed to) and applies `database/schema.sql` idempotently. The schema file
 * is never allowed to switch the connection to another database: any
 * `CREATE DATABASE` / `USE` statements inside it are ignored.
 *
 * Bump MPTC_SCHEMA_VERSION whenever database/schema.sql changes so existing
 * college PCs re-apply the schema (all statements are CREATE IF NOT EXISTS or
 * explicit column patches, so re-applying is safe).
 */

if (file_exists(__DIR__ . '/config.php')) {
    require_once __DIR__ . '/config.php';
}

const MPTC_SCHEMA_VERSION = '2';

function mptc_env_str(array $keys, string $default): string
{
    foreach ($keys as $k) {
        $val = getenv($k);
        if ($val !== false && $val !== '') {
            return (string) $val;
        }
        if (isset($_ENV[$k]) && $_ENV[$k] !== '') {
            return (string) $_ENV[$k];
        }
    }
    return $default;
}

if (!defined('DB_HOST')) {
    define('DB_HOST', mptc_env_str(['MPTC_DB_HOST', 'DB_HOST'], '127.0.0.1'));
}
if (!defined('DB_PORT')) {
    define('DB_PORT', mptc_env_str(['MPTC_DB_PORT', 'DB_PORT'], '3306'));
}
if (!defined('DB_NAME')) {
    define('DB_NAME', mptc_env_str(['MPTC_DB_NAME', 'DB_NAME'], 'mptc_vadakara'));
}
if (!defined('DB_CHARSET')) {
    define('DB_CHARSET', mptc_env_str(['MPTC_DB_CHARSET', 'DB_CHARSET'], 'utf8mb4'));
}
if (!defined('DB_USER')) {
    define('DB_USER', mptc_env_str(['MPTC_DB_USER', 'DB_USER'], 'root'));
}
if (!defined('DB_PASS')) {
    define('DB_PASS', mptc_env_str(['MPTC_DB_PASS', 'DB_PASS'], ''));
}
if (!defined('DB_SOCKET')) {
    define('DB_SOCKET', mptc_env_str(['MPTC_DB_SOCKET', 'DB_SOCKET'], ''));
}

/**
 * Build a DSN. Uses a Unix socket when configured and available, otherwise
 * TCP host/port. `$withDatabase` = false is used to create a missing database.
 */
function mptc_mysql_dsn(bool $withDatabase = true): string
{
    $charset = DB_CHARSET;
    $dbPart = $withDatabase ? ';dbname=' . DB_NAME : '';
    $socket = (string) DB_SOCKET;
    if ($socket !== '' && @file_exists($socket)) {
        return sprintf('mysql:unix_socket=%s%s;charset=%s', $socket, $dbPart, $charset);
    }
    return sprintf('mysql:host=%s;port=%s%s;charset=%s', DB_HOST, DB_PORT, $dbPart, $charset);
}

function mptc_pdo_options(): array
{
    return [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        // Never let a wrong DB host hang the whole website for the TCP timeout.
        PDO::ATTR_TIMEOUT => 5,
    ];
}

/**
 * Read database/schema.sql and return executable statements.
 * `CREATE DATABASE` / `USE` statements are stripped so a configured custom
 * database name can never be overridden by the schema file.
 */
function mptc_schema_statements(): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $cache = [];
    $schemaFile = __DIR__ . '/../../database/schema.sql';
    if (!is_file($schemaFile)) {
        return $cache;
    }
    $sql = file_get_contents($schemaFile);
    if (!is_string($sql) || trim($sql) === '') {
        return $cache;
    }

    $lines = preg_split('/\R/', $sql) ?: [];
    $cleanLines = [];
    foreach ($lines as $ln) {
        if (preg_match('/^\s*--/', $ln)) {
            continue;
        }
        $cleanLines[] = $ln;
    }
    $stmts = preg_split('/;\s*(?:\R|$)/', implode("\n", $cleanLines)) ?: [];
    foreach ($stmts as $stmt) {
        $stmt = trim($stmt);
        if ($stmt === '') {
            continue;
        }
        if (preg_match('/^(CREATE\s+DATABASE|USE\s+)/i', $stmt)) {
            continue;
        }
        $cache[] = $stmt;
    }
    return $cache;
}

/** Table names declared in database/schema.sql. */
function mptc_expected_tables(): array
{
    static $tables = null;
    if ($tables !== null) {
        return $tables;
    }
    $tables = [];
    foreach (mptc_schema_statements() as $stmt) {
        if (preg_match('/^CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?([A-Za-z0-9_]+)`?/i', $stmt, $m)) {
            $tables[] = strtolower($m[1]);
        }
    }
    return $tables;
}

/**
 * Add columns that `CREATE TABLE IF NOT EXISTS` cannot add to tables created
 * by older project versions.
 */
function mptc_apply_column_patches(PDO $pdo): void
{
    $patches = [
        ['timetable_periods', 'start_time', 'VARCHAR(10) NULL AFTER period_no'],
        ['timetable_periods', 'end_time', 'VARCHAR(10) NULL AFTER start_time'],
    ];
    foreach ($patches as [$table, $column, $definition]) {
        try {
            $stmt = $pdo->prepare(
                'SELECT COUNT(*) FROM information_schema.columns
                 WHERE table_schema = DATABASE() AND table_name = :t AND column_name = :c'
            );
            $stmt->execute(['t' => $table, 'c' => $column]);
            if ((int) $stmt->fetchColumn() === 0) {
                $pdo->exec("ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$definition}");
            }
        } catch (Throwable $e) {
            error_log("[MPTC DB] Column patch {$table}.{$column} failed: " . $e->getMessage());
        }
    }
}

function mptc_apply_schema_if_needed(PDO $pdo): bool
{
    static $checked = false;
    if ($checked) {
        return false;
    }
    $checked = true;

    $expected = mptc_expected_tables();
    if (empty($expected)) {
        return false;
    }

    $existing = [];
    $version = null;
    try {
        $existing = $pdo->query(
            'SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE()'
        )->fetchAll(PDO::FETCH_COLUMN) ?: [];
        $existing = array_map('strtolower', $existing);

        if (in_array('schema_meta', $existing, true)) {
            try {
                $vStmt = $pdo->query("SELECT meta_value FROM schema_meta WHERE meta_key = 'schema_version' LIMIT 1");
                $version = $vStmt->fetchColumn() ?: null;
            } catch (Throwable $ignored) {
                $version = null;
            }
        }
    } catch (Throwable $e) {
        error_log('[MPTC DB] Schema inspection failed: ' . $e->getMessage());
        return false;
    }

    $missing = array_values(array_diff($expected, $existing));
    if (empty($missing) && $version === MPTC_SCHEMA_VERSION) {
        return false;
    }

    foreach (mptc_schema_statements() as $stmt) {
        try {
            $pdo->exec($stmt);
        } catch (Throwable $e) {
            // Non-fatal: e.g. a table already exists with an older definition.
            error_log('[MPTC DB] Schema statement failed: ' . $e->getMessage());
        }
    }

    mptc_apply_column_patches($pdo);

    try {
        $pdo->prepare(
            "INSERT INTO schema_meta (meta_key, meta_value) VALUES ('schema_version', :v)
             ON DUPLICATE KEY UPDATE meta_value = :v2"
        )->execute(['v' => MPTC_SCHEMA_VERSION, 'v2' => MPTC_SCHEMA_VERSION]);
    } catch (Throwable $e) {
        error_log('[MPTC DB] Could not record schema version: ' . $e->getMessage());
    }

    return true;
}

function mptc_db_info(): array
{
    $err = null;
    $pdo = mptc_get_pdo(true, $err);
    return [
        'connected' => $pdo instanceof PDO,
        'host' => DB_HOST,
        'port' => DB_PORT,
        'database' => DB_NAME,
        'charset' => DB_CHARSET,
        'error' => $pdo instanceof PDO ? '' : (string) ($err ?? 'Unavailable'),
    ];
}

function mptc_get_pdo(bool $nonFatal = true, ?string &$errorOut = null): ?PDO
{
    static $cachedPdo = null;
    static $attempted = false;

    if ($cachedPdo instanceof PDO) {
        return $cachedPdo;
    }
    if ($attempted && $nonFatal) {
        return null;
    }
    $attempted = true;

    $opts = mptc_pdo_options();
    $dsn = mptc_mysql_dsn(true);

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $opts);
        mptc_apply_schema_if_needed($pdo);
        $cachedPdo = $pdo;
        return $pdo;
    } catch (Throwable $e) {
        $msg = $e->getMessage();
        $isUnknownDb = str_contains($msg, '1049') || stripos($msg, 'Unknown database') !== false;
        if ($isUnknownDb) {
            try {
                $rootPdo = new PDO(mptc_mysql_dsn(false), DB_USER, DB_PASS, $opts);
                $safeDb = preg_replace('/[^a-zA-Z0-9_]/', '', (string) DB_NAME) ?: 'mptc_vadakara';
                $rootPdo->exec("CREATE DATABASE IF NOT EXISTS `{$safeDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
                $pdo = new PDO($dsn, DB_USER, DB_PASS, $opts);
                mptc_apply_schema_if_needed($pdo);
                $cachedPdo = $pdo;
                return $pdo;
            } catch (Throwable $createEx) {
                $msg = $createEx->getMessage();
            }
        }
        $errorOut = $msg;
        error_log('[MPTC DB] Connection failed: ' . $msg);
        if (!$nonFatal) {
            throw $e;
        }
        return null;
    }
}

function getDbConnection(): ?PDO
{
    return mptc_get_pdo(true);
}
