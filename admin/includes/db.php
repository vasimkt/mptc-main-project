<?php
if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
    session_name('MPTC_PORTAL_SID');
    session_start();
}

$localConfig = __DIR__ . '/config.php';
$exampleConfig = __DIR__ . '/config.example.php';

if (file_exists($localConfig)) {
    require_once $localConfig;
} elseif (file_exists($exampleConfig)) {
    require_once $exampleConfig;
} else {
    die('Database configuration file missing.');
}

/**
 * Create or reuse a PDO connection to mptc_vadakara without terminating
 * caller scripts when $failSilently is true.
 */
function mptc_get_pdo(bool $failSilently = false, ?string &$errorOut = null): ?PDO
{
    static $cachedPdo = null;
    static $cachedTried = false;
    static $lastError = null;

    if ($cachedPdo instanceof PDO) {
        $errorOut = null;
        return $cachedPdo;
    }

    if ($cachedTried && $failSilently) {
        $errorOut = $lastError;
        return null;
    }

    $cachedTried = true;
    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];

    $dsns = [
        sprintf('mysql:host=%s;port=%s;dbname=%s;charset=%s', DB_HOST, DB_PORT, DB_NAME, DB_CHARSET),
    ];

    if (defined('DB_SOCKET') && DB_SOCKET !== '' && file_exists(DB_SOCKET)) {
        $dsns[] = sprintf('mysql:unix_socket=%s;dbname=%s;charset=%s', DB_SOCKET, DB_NAME, DB_CHARSET);
    }

    foreach ($dsns as $dsn) {
        try {
            $cachedPdo = new PDO($dsn, DB_USER, DB_PASS, $options);
            $lastError = null;
            $errorOut = null;
            return $cachedPdo;
        } catch (PDOException $e) {
            $lastError = $e->getMessage();
        }
    }

    $errorOut = $lastError;
    if ($failSilently) {
        return null;
    }

    die('Database connection failed: ' . htmlspecialchars((string)$lastError, ENT_QUOTES, 'UTF-8'));
}

if (!defined('MPTC_DB_NONFATAL')) {
    $pdo = mptc_get_pdo(false);
} else {
    $pdo = mptc_get_pdo(true);
}

if (!function_exists('h')) {
    function h(?string $value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('csrf_token')) {
    function csrf_token(): string
    {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }
}

if (!function_exists('verify_csrf')) {
    function verify_csrf(): void
    {
        $token = $_POST['csrf_token'] ?? '';
        if (!hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
            http_response_code(403);
            die('Invalid CSRF token.');
        }
    }
}

if (!function_exists('require_admin')) {
    function require_admin(): void
    {
        $isLegacyAdmin = !empty($_SESSION['user_id']) && (($_SESSION['role'] ?? '') === 'admin');
        $isPortalAdmin = (($_SESSION['auth_user']['role'] ?? '') === 'admin');
        if (!$isLegacyAdmin && !$isPortalAdmin) {
            header('Location: /admin/login.php');
            exit;
        }
        if ($isPortalAdmin && empty($_SESSION['user_id'])) {
            $uname = (string)($_SESSION['auth_user']['identifier'] ?? 'admin');
            $_SESSION['username'] = $uname;
            $_SESSION['role'] = 'admin';
            $pdo = mptc_get_pdo(true);
            if ($pdo) {
                $st = $pdo->prepare("SELECT id FROM users WHERE role = 'admin' AND username = :u LIMIT 1");
                $st->execute(['u' => strtolower($uname)]);
                $uid = $st->fetchColumn();
                $_SESSION['user_id'] = $uid ? (int)$uid : null;
            }
        }
    }
}
