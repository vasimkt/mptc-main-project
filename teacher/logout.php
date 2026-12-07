<?php
require_once __DIR__ . '/../includes/auth.php';

startSecureSession();
sendSecurityHeaders();

$actor = $_SESSION['auth_user']['identifier'] ?? 'teacher';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        recordSecurityEvent('LOGOUT', $actor, 'Teacher signed out.');
        destroyAuthSession();
        header('Location: ../login/teacher-login.php');
        exit;
    }
    header('Location: dashboard.php');
    exit;
}

if (!empty($_SESSION['auth_user']) && ($_SESSION['auth_user']['role'] ?? '') === 'teacher') {
    header('Location: dashboard.php');
    exit;
}

header('Location: ../login/teacher-login.php');
exit;
