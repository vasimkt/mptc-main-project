<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/academics.php';
require_once __DIR__ . '/../includes/portal_components.php';

ensureSeedData();
startSecureSession();
$cspNonce = base64_encode(random_bytes(16));
sendSecurityHeaders($cspNonce);

$existing = currentAuthUser();
if ($existing && ($existing['role'] ?? '') === 'teacher') {
    header('Location: ../teacher/dashboard.php');
    exit;
}

$error = $_SESSION['flash_auth_error'] ?? '';
unset($_SESSION['flash_auth_error']);
$staffIdValue = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $error = 'Security token mismatch. Please refresh the page and try again.';
    } else {
        $staffIdValue = strtoupper(trim((string) ($_POST['staff_id'] ?? '')));
        $password = (string) ($_POST['password'] ?? '');
        if ($staffIdValue === '' || $password === '') {
            $error = 'Please enter your Faculty Staff ID and password.';
        } else {
            $res = attemptLogin('teacher', $staffIdValue, $password);
            if ($res['ok']) {
                header('Location: ../teacher/dashboard.php');
                exit;
            }
            $error = $res['message'];
        }
    }
}

renderPortalLoginPage([
    'title' => 'Faculty Login',
    'heading' => 'Faculty Portal',
    'pill' => '🔒 HOD · Sub HOD · Class Tutor · Teacher',
    'id_label' => 'Faculty Staff ID',
    'id_name' => 'staff_id',
    'id_placeholder' => 'e.g. HOD_CT01 or 0001',
    'id_value' => $staffIdValue,
    'submit_text' => 'Sign In to Faculty Portal',
    'error' => $error,
    'csrf' => getCsrfToken(),
    'nonce' => $cspNonce,
    'demo_html' => '<strong>Role Accounts (Password: <code>Teacher@2026</code>):</strong><br>HOD: <code>HOD_CT01</code> • Sub HOD: <code>SUBHOD_CT01</code><br>Teacher: <code>TCH_CT01</code> • Class Tutor: <code>TCH_BM01</code> / <code>TCH_EE01</code>',
    'other_href' => 'student-login.php',
    'other_text' => 'Student Login →',
]);
