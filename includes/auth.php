<?php
/**
 * Authentication, RBAC, CSRF, brute-force rate limiting, audit logging, and security headers.
 */

require_once __DIR__ . '/store.php';
require_once __DIR__ . '/academics.php';
require_once __DIR__ . '/db_sync.php';

const AUTH_MAX_ATTEMPTS = 5;
const AUTH_LOCK_SECONDS = 900; // 15 minutes
const AUTH_IDLE_TIMEOUT = 1800; // 30 minutes
const AUTH_REGEN_INTERVAL = 900; // 15 minutes

function clientIpAddress(): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    return preg_replace('/[^0-9a-fA-F:.,]/', '', (string) $ip) ?: '127.0.0.1';
}

function sendSecurityHeaders(string $nonce = ''): void
{
    if (headers_sent()) {
        return;
    }

    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');

    if ($nonce !== '') {
        $csp = "default-src 'self'; "
            . "script-src 'self' 'nonce-{$nonce}'; "
            . "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; "
            . "font-src 'self' https://fonts.gstatic.com; "
            . "img-src 'self' data:; "
            . "form-action 'self'; "
            . "frame-ancestors 'none';";
        header('Content-Security-Policy: ' . $csp);
    }
}

function startSecureSession(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? null) == 443);

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');

    session_name('MPTC_PORTAL_SID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => $isHttps,
    ]);

    session_start();

    $uaHash = hash('sha256', (string) ($_SERVER['HTTP_USER_AGENT'] ?? 'cli'));
    if (isset($_SESSION['auth_user'])) {
        if (!isset($_SESSION['ua_hash']) || !hash_equals($_SESSION['ua_hash'], $uaHash)) {
            recordSecurityEvent('SESSION_UA_MISMATCH', $_SESSION['auth_user']['identifier'] ?? 'unknown', 'Session terminated due to user-agent mismatch.');
            destroyAuthSession();
            session_id(session_create_id());
            session_start();
        } elseif (isset($_SESSION['last_activity']) && (time() - (int) $_SESSION['last_activity']) > AUTH_IDLE_TIMEOUT) {
            recordSecurityEvent('SESSION_TIMEOUT', $_SESSION['auth_user']['identifier'] ?? 'unknown', 'Session expired after inactivity.');
            destroyAuthSession();
            session_id(session_create_id());
            session_start();
            $_SESSION['flash_auth_error'] = 'Your session expired due to inactivity. Please sign in again.';
        } elseif (!isset($_SESSION['regenerated_at']) || (time() - (int) $_SESSION['regenerated_at']) > AUTH_REGEN_INTERVAL) {
            session_regenerate_id(true);
            $_SESSION['regenerated_at'] = time();
        }
    }

    $_SESSION['last_activity'] = time();

    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
}

function getCsrfToken(): string
{
    startSecureSession();
    return $_SESSION['csrf_token'];
}

function verifyCsrfToken(?string $token): bool
{
    startSecureSession();
    if (!is_string($token) || $token === '' || empty($_SESSION['csrf_token'])) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

function rotateCsrfToken(): void
{
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function destroyAuthSession(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return;
    }
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'] ?? '',
            (bool) $params['secure'],
            (bool) $params['httponly']
        );
    }
    session_destroy();
}

function recordSecurityEvent(string $event, string $actor, string $details): void
{
    $entry = [
        'time' => date('c'),
        'ip' => clientIpAddress(),
        'event' => $event,
        'actor' => $actor,
        'details' => $details,
    ];

    storeUpdate('audit_log', static function (array $log) use ($entry): array {
        $events = $log['events'] ?? [];
        array_unshift($events, $entry);
        $events = array_slice($events, 0, 120);
        return ['events' => $events];
    }, ['events' => []]);
}

function rateLimitKey(string $role, string $identifier): string
{
    return hash('sha256', strtolower($role . '|' . trim($identifier) . '|' . clientIpAddress()));
}

function checkLoginLockout(string $role, string $identifier): array
{
    $key = rateLimitKey($role, $identifier);
    $limits = storeRead('rate_limits', ['buckets' => []]);
    $bucket = $limits['buckets'][$key] ?? null;

    if (!$bucket) {
        return ['locked' => false, 'remaining_seconds' => 0, 'attempts' => 0];
    }

    $now = time();
    $lockedUntil = (int) ($bucket['locked_until'] ?? 0);
    if ($lockedUntil > $now) {
        return [
            'locked' => true,
            'remaining_seconds' => $lockedUntil - $now,
            'attempts' => (int) ($bucket['attempts'] ?? 0),
        ];
    }

    return ['locked' => false, 'remaining_seconds' => 0, 'attempts' => (int) ($bucket['attempts'] ?? 0)];
}

function registerFailedAttempt(string $role, string $identifier): array
{
    $key = rateLimitKey($role, $identifier);
    $now = time();
    $result = ['locked' => false, 'attempts' => 1, 'remaining_attempts' => AUTH_MAX_ATTEMPTS - 1];

    storeUpdate('rate_limits', static function (array $limits) use ($key, $now, $role, $identifier, &$result): array {
        $buckets = $limits['buckets'] ?? [];
        $bucket = $buckets[$key] ?? ['attempts' => 0, 'first_attempt' => $now, 'locked_until' => 0];

        if (($now - (int) $bucket['first_attempt']) > AUTH_LOCK_SECONDS) {
            $bucket = ['attempts' => 0, 'first_attempt' => $now, 'locked_until' => 0];
        }

        $bucket['attempts'] = (int) $bucket['attempts'] + 1;
        $bucket['role'] = $role;
        $bucket['identifier'] = $identifier;
        $bucket['ip'] = clientIpAddress();

        if ($bucket['attempts'] >= AUTH_MAX_ATTEMPTS) {
            $bucket['locked_until'] = $now + AUTH_LOCK_SECONDS;
            $result = ['locked' => true, 'attempts' => $bucket['attempts'], 'remaining_attempts' => 0];
        } else {
            $result = [
                'locked' => false,
                'attempts' => $bucket['attempts'],
                'remaining_attempts' => AUTH_MAX_ATTEMPTS - $bucket['attempts'],
            ];
        }

        $buckets[$key] = $bucket;
        return ['buckets' => $buckets];
    }, ['buckets' => []]);

    return $result;
}

function clearLoginAttempts(string $role, string $identifier): void
{
    $key = rateLimitKey($role, $identifier);
    storeUpdate('rate_limits', static function (array $limits) use ($key): array {
        $buckets = $limits['buckets'] ?? [];
        unset($buckets[$key]);
        return ['buckets' => $buckets];
    }, ['buckets' => []]);
}

function attemptLogin(string $role, string $identifier, string $password): array
{
    ensureSeedData();
    $cleanId = trim($identifier);

    $lockStatus = checkLoginLockout($role, $cleanId);
    if ($lockStatus['locked']) {
        $mins = (int) ceil($lockStatus['remaining_seconds'] / 60);
        return [
            'ok' => false,
            'message' => "Too many failed login attempts. Account sign-in temporarily locked for {$mins} minute(s).",
        ];
    }

    $roleMap = [
        'admin' => ['bucket' => 'admins', 'field' => 'username'],
        'student' => ['bucket' => 'students', 'field' => 'reg_no'],
        'teacher' => ['bucket' => 'teachers', 'field' => 'staff_id'],
        'parent' => ['bucket' => 'parents', 'field' => 'parent_id'],
    ];

    if (!isset($roleMap[$role])) {
        return ['ok' => false, 'message' => 'Unsupported login role.'];
    }

    $users = storeRead('users', []);
    $bucket = $roleMap[$role]['bucket'];
    $idField = $roleMap[$role]['field'];
    $matched = null;

    foreach ($users[$bucket] ?? [] as $row) {
        if (isset($row[$idField]) && strcasecmp((string) $row[$idField], $cleanId) === 0) {
            $matched = $row;
            break;
        }
    }

    $fromDbFallback = false;
    // Fallback: check MySQL database if user was created directly in DB / admin/*.php
    if (!$matched) {
        $pdo = dbSyncGetPdo();
        if ($pdo) {
            try {
                if ($role === 'student') {
                    $st = $pdo->prepare(
                        'SELECT u.id AS uid, u.password_hash, u.is_active, s.register_number AS reg_no, s.full_name AS name, d.code AS department, s.current_semester, s.email, s.photo_path
                         FROM students s
                         JOIN users u ON u.id = s.user_id
                         JOIN departments d ON d.id = s.department_id
                         WHERE s.register_number = :id LIMIT 1'
                    );
                    $st->execute(['id' => strtoupper($cleanId)]);
                    if ($dbRow = $st->fetch()) {
                        $fromDbFallback = true;
                        $matched = [
                            'id' => 'stu-db-' . (int)$dbRow['uid'],
                            'reg_no' => strtoupper((string)$dbRow['reg_no']),
                            'name' => (string)$dbRow['name'],
                            'department' => (string)$dbRow['department'],
                            'semester' => 'Semester ' . (int)$dbRow['current_semester'],
                            'photo_path' => (string)($dbRow['photo_path'] ?? ''),
                            'email' => (string)$dbRow['email'],
                            'password_hash' => (string)$dbRow['password_hash'],
                            'active' => (int)$dbRow['is_active'] === 1,
                            'created_at' => date('c'),
                        ];
                    }
                } elseif ($role === 'teacher') {
                    $st = $pdo->prepare(
                        'SELECT u.id AS uid, u.password_hash, u.is_active, t.staff_id, t.full_name, d.code AS department, t.designation, t.assigned_class, t.mobile, t.photo_path
                         FROM teachers t
                         JOIN users u ON u.id = t.user_id
                         LEFT JOIN departments d ON d.id = t.department_id
                         WHERE t.staff_id = :id LIMIT 1'
                    );
                    $st->execute(['id' => strtoupper($cleanId)]);
                    if ($dbRow = $st->fetch()) {
                        $fromDbFallback = true;
                        $matched = [
                            'id' => 'tch-db-' . (int)$dbRow['uid'],
                            'staff_id' => strtoupper((string)$dbRow['staff_id']),
                            'full_name' => (string)$dbRow['full_name'],
                            'name' => (string)$dbRow['full_name'],
                            'department' => (string)($dbRow['department'] ?? 'CT'),
                            'role' => (string)($dbRow['designation'] ?? 'Subject Teacher'),
                            'designation' => (string)($dbRow['designation'] ?? 'Subject Teacher'),
                            'assigned_class' => (string)($dbRow['assigned_class'] ?? ''),
                            'subjects' => [],
                            'password_hash' => (string)$dbRow['password_hash'],
                            'mobile' => (string)($dbRow['mobile'] ?? ''),
                            'photo_path' => (string)($dbRow['photo_path'] ?? ''),
                            'active' => (int)$dbRow['is_active'] === 1,
                            'created_at' => date('c'),
                        ];
                    }
                } elseif ($role === 'admin') {
                    $st = $pdo->prepare(
                        'SELECT id AS uid, username, password_hash, is_active FROM users WHERE role = \'admin\' AND username = :id LIMIT 1'
                    );
                    $st->execute(['id' => strtolower($cleanId)]);
                    if ($dbRow = $st->fetch()) {
                        $fromDbFallback = true;
                        $matched = [
                            'id' => 'adm-db-' . (int)$dbRow['uid'],
                            'username' => (string)$dbRow['username'],
                            'name' => 'College Administrator',
                            'password_hash' => (string)$dbRow['password_hash'],
                            'active' => (int)$dbRow['is_active'] === 1,
                        ];
                    }
                }
            } catch (Throwable $e) {
                // Ignore fallback DB read error
            }
        }
    }

    // Constant-time fallback verification to resist user enumeration timing differences
    $dummyHash = '$2y$10$abcdefghijklmnopqrstuvABCDEFGHIJKLMNOPQRSTUVWXYZ01234';
    $hashToCheck = $matched['password_hash'] ?? $dummyHash;
    $passwordValid = password_verify($password, $hashToCheck);

    if (!$matched || !$passwordValid) {
        $fail = registerFailedAttempt($role, $cleanId);
        if ($fail['locked']) {
            recordSecurityEvent('LOGIN_LOCKOUT', $cleanId, "Role={$role} locked after " . AUTH_MAX_ATTEMPTS . ' failed attempts.');
            return [
                'ok' => false,
                'message' => 'Too many failed login attempts. Sign-in is locked for 15 minutes.',
            ];
        }
        recordSecurityEvent('LOGIN_FAILED', $cleanId, "Failed {$role} login attempt ({$fail['attempts']}/" . AUTH_MAX_ATTEMPTS . ').');
        return [
            'ok' => false,
            'message' => "Invalid credentials. {$fail['remaining_attempts']} attempt(s) remaining before temporary lockout.",
        ];
    }

    if (empty($matched['active'])) {
        recordSecurityEvent('LOGIN_BLOCKED_INACTIVE', $cleanId, "Inactive {$role} account tried to sign in.");
        return [
            'ok' => false,
            'message' => 'This account is currently disabled. Contact the college administrator.',
        ];
    }

    clearLoginAttempts($role, $cleanId);
    if ($fromDbFallback && $matched) {
        storeUpdate('users', static function (array $u) use ($bucket, $matched, $idField): array {
            foreach ($u[$bucket] ?? [] as $existing) {
                if (isset($existing[$idField]) && strcasecmp((string)$existing[$idField], (string)$matched[$idField]) === 0) {
                    return $u;
                }
            }
            $u[$bucket][] = $matched;
            return $u;
        }, ['admins' => [], 'students' => [], 'teachers' => [], 'parents' => []]);
    }
    dbRunSync(static function (PDO $pdo) use ($role, $cleanId): void {
        dbRecordLoginTimestamp($pdo, $role, $cleanId);
    });
    session_regenerate_id(true);
    rotateCsrfToken();

    $_SESSION['auth_user'] = [
        'role' => $role,
        'id' => $matched['id'],
        'identifier' => $matched[$idField],
        'name' => $matched['name'],
    ];
    $_SESSION['ua_hash'] = hash('sha256', (string) ($_SERVER['HTTP_USER_AGENT'] ?? 'cli'));
    $_SESSION['regenerated_at'] = time();
    $_SESSION['last_activity'] = time();

    recordSecurityEvent('LOGIN_SUCCESS', $_SESSION['auth_user']['identifier'], "Successful {$role} sign-in.");
    return ['ok' => true, 'user' => $matched];
}

function parentHasStudentAccess(array $parentRecord, string $regNo): bool
{
    foreach ($parentRecord['linked_students'] ?? [] as $linked) {
        if (strcasecmp((string) $linked, $regNo) === 0) {
            return true;
        }
    }
    return false;
}

function teacherHasDepartmentAccess(array $teacherRecord, string $dept): bool
{
    return strcasecmp((string) ($teacherRecord['department'] ?? ''), $dept) === 0;
}

function currentAuthUser(): ?array
{
    startSecureSession();
    return $_SESSION['auth_user'] ?? null;
}

function requireAuth(string $requiredRole, string $loginRedirect): array
{
    startSecureSession();
    $user = $_SESSION['auth_user'] ?? null;
    if (!$user || ($user['role'] ?? '') !== $requiredRole) {
        header('Location: ' . $loginRedirect);
        exit;
    }
    return $user;
}
