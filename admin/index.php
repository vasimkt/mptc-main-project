<?php
require_once __DIR__ . '/../includes/auth.php';
startSecureSession();
$user = currentAuthUser();
if ($user && ($user['role'] ?? '') === 'admin') {
    header('Location: dashboard.php');
    exit;
}
header('Location: login.php');
exit;

