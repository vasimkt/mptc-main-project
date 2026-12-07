<?php
/**
 * Shared MySQL PDO Connector for MPTC Vadakara (`mptc_vadakara`).
 * Reads optional local `config.php` or falls back to `config.example.php` defaults.
 */

if (file_exists(__DIR__ . '/config.php')) {
    require_once __DIR__ . '/config.php';
} elseif (file_exists(__DIR__ . '/config.example.php')) {
    require_once __DIR__ . '/config.example.php';
}

if (!defined('DB_HOST')) {
    define('DB_HOST', '127.0.0.1');
}
if (!defined('DB_PORT')) {
    define('DB_PORT', '3306');
}
if (!defined('DB_NAME')) {
    define('DB_NAME', 'mptc_vadakara');
}
if (!defined('DB_CHARSET')) {
    define('DB_CHARSET', 'utf8mb4');
}
if (!defined('DB_USER')) {
    define('DB_USER', 'root');
}
if (!defined('DB_PASS')) {
    define('DB_PASS', '');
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

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        DB_HOST,
        DB_PORT,
        DB_NAME,
        DB_CHARSET
    );

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $cachedPdo = $pdo;
        return $pdo;
    } catch (Throwable $e) {
        $errorOut = $e->getMessage();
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
