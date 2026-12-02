<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/academics.php';
require_once __DIR__ . '/../includes/portal_components.php';

ensureSeedData();
startSecureSession();
$cspNonce = base64_encode(random_bytes(16));
sendSecurityHeaders($cspNonce);

$existing = currentAuthUser();
if ($existing && ($existing['role'] ?? '') === 'parent') {
    header('Location: ../parent/dashboard.php');
    exit;
}

$error = $_SESSION['flash_auth_error'] ?? '';
unset($_SESSION['flash_auth_error']);
$parentIdValue = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $error = 'Security token mismatch. Please refresh the page and try again.';
    } else {
        $parentIdValue = strtoupper(trim((string) ($_POST['parent_id'] ?? '')));
        $password = (string) ($_POST['password'] ?? '');
        if ($parentIdValue === '' || $password === '') {
            $error = 'Please enter your Parent ID and password.';
        } else {
            $res = attemptLogin('parent', $parentIdValue, $password);
            if ($res['ok']) {
                header('Location: ../parent/dashboard.php');
                exit;
            }
            $error = $res['message'];
        }
    }
}

renderPortalLoginPage([
    'title' => 'Parent Login',
    'heading' => 'Parent Portal',
    'pill' => '🔒 Secured: Ward-Scoped Access + CSRF + Rate Limit',
    'id_label' => 'Parent ID',
    'id_name' => 'parent_id',
    'id_placeholder' => 'e.g. PAR_24CE001',
    'id_value' => $parentIdValue,
    'submit_text' => 'Sign In to Parent Portal',
    'error' => $error,
    'csrf' => getCsrfToken(),
    'nonce' => $cspNonce,
    'demo_html' => '<strong>Sample Parent Accounts:</strong><br><code>PAR_24CE001</code> • <code>PAR_24BME012</code> • <code>PAR_24ELE007</code><br>Password: <code>Parent@2026</code>',
    'other_href' => 'teacher-login.php',
    'other_text' => 'Teacher Login →',
]);
