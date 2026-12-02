<?php
require_once __DIR__ . '/../includes/auth.php';

startSecureSession();
sendSecurityHeaders();

$actor = $_SESSION['auth_user']['identifier'] ?? 'student';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && verifyCsrfToken($_POST['csrf_token'] ?? '')) {
    recordSecurityEvent('LOGOUT', $actor, 'Student signed out.');
    destroyAuthSession();
} elseif (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    if (!empty($_SESSION['auth_user'])) {
        recordSecurityEvent('LOGOUT', $actor, 'Student signed out.');
    }
    destroyAuthSession();
}

header('Location: ../login/student-login.php');
exit;
