<?php
/**
 * Portable MySQL PDO Connector & Auto-Bootstrapper for MPTC Vadakara.
 * Resolution order: optional local `config.php` -> environment variables (`MPTC_DB_*` / `DB_*`) -> safe defaults.
 * Automatically creates the configured database and missing tables from `database/schema.sql` on a new server.
 */

if (file_exists(__DIR__ . '/config.php')) {
    require_once __DIR__ . '/config.php';
}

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

function mptc_apply_schema_if_needed(PDO $pdo): bool
{
    static $checked = false;
    if ($checked) {
        return false;
    }
    $checked = true;

    $hasUsers = (bool) $pdo->query("SHOW TABLES LIKE 'users'")->fetchColumn();
    $hasEnq = (bool) $pdo->query("SHOW TABLES LIKE 'public_enquiries'")->fetchColumn();
    if ($hasUsers && $hasEnq) {
        return false;
    }

    $schemaFile = __DIR__ . '/../../database/schema.sql';
    if (!is_file($schemaFile)) {
        return false;
    }
    $sql = file_get_contents($schemaFile);
    if (!is_string($sql) || trim($sql) === '') {
        return false;
    }

    $lines = preg_split('/\R/', $sql) ?: [];
    $cleanLines = [];
    foreach ($lines as $ln) {
        if (preg_match('/^\s*--/', $ln)) {
            continue;
        }
        $cleanLines[] = $ln;
    }
    $cleanSql = implode("\n", $cleanLines);
    $stmts = preg_split('/;\s*(?:\R|$)/', $cleanSql) ?: [];
    foreach ($stmts as $stmt) {
        $stmt = trim($stmt);
        if ($stmt === '') {
            continue;
        }
        try {
            $pdo->exec($stmt);
        } catch (Throwable $ignored) {
            // Ignore non-fatal re-run constraints while completing missing tables
        }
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

    $opts = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];
    $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=%s', DB_HOST, DB_PORT, DB_NAME, DB_CHARSET);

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
                $rootDsn = sprintf('mysql:host=%s;port=%s;charset=%s', DB_HOST, DB_PORT, DB_CHARSET);
                $rootPdo = new PDO($rootDsn, DB_USER, DB_PASS, $opts);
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
