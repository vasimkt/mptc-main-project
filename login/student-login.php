<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/academics.php';

ensureSeedData();
startSecureSession();
$cspNonce = base64_encode(random_bytes(16));
sendSecurityHeaders($cspNonce);

$existing = currentAuthUser();
if ($existing && ($existing['role'] ?? '') === 'student') {
    header('Location: ../student/dashboard.php');
    exit;
}

$error = $_SESSION['flash_auth_error'] ?? '';
unset($_SESSION['flash_auth_error']);
$regNoValue = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $error = 'Security token mismatch. Please refresh the page and try again.';
    } else {
        $regNoValue = strtoupper(trim((string) ($_POST['reg_no'] ?? '')));
        $password = (string) ($_POST['password'] ?? '');
        if ($regNoValue === '' || $password === '') {
            $error = 'Please enter your Register Number and password.';
        } else {
            $res = attemptLogin('student', $regNoValue, $password);
            if ($res['ok']) {
                header('Location: ../student/dashboard.php');
                exit;
            }
            $error = $res['message'];
        }
    }
}

$csrf = getCsrfToken();
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Login | Model Polytechnic College, Vadakara</title>
    <link href="https://fonts.googleapis.com/css2?family=Instrument+Serif:ital@0;1&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/portal.css?v=<?= @filemtime(__DIR__ . '/../assets/portal.css') ?: '2' ?>">
</head>

<body>
    <main class="auth-shell">
        <section class="auth-card" aria-labelledby="student-login-heading">
            <div class="auth-header">
                <img src="../assets/college-logo.png" alt="MPTC Vadakara Logo" width="48" height="48">
                <div>
                    <h1 id="student-login-heading">Student Portal</h1>
                    <p>Model Polytechnic College, Vadakara</p>
                </div>
            </div>

            <div class="security-pill">🎓 Attendance, Marks, Reports &amp; Question Banks</div>

            <?php if ($error !== ''): ?>
                <div class="alert alert-error" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
            <?php endif; ?>

            <form action="" method="POST">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">

                <div class="field">
                    <label for="reg_no">Register Number</label>
                    <input
                        type="text"
                        id="reg_no"
                        name="reg_no"
                        value="<?= htmlspecialchars($regNoValue, ENT_QUOTES, 'UTF-8') ?>"
                        placeholder="e.g. 2401130167"
                        autocomplete="username"
                        autocorrect="off"
                        autocapitalize="characters"
                        spellcheck="false"
                        required>
                </div>

                <div class="field">
                    <label for="password">Password</label>
                    <div class="input-wrap">
                        <input
                            type="password"
                            id="password"
                            name="password"
                            autocomplete="current-password"
                            required>
                        <button type="button" class="pw-toggle" id="toggle-pw" aria-pressed="false" aria-label="Show password">Show</button>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary btn-full">Sign In to Student Portal</button>
            </form>

            <div class="demo-box">
                <strong>Student Access:</strong> Sign in with your 10-digit PRN / Register Number (e.g. <code>2401130167</code>).<br>
                Initial password for newly imported batches: <code>Student@2026</code> — please change it after login.
            </div>

            <div class="auth-links">
                <a href="../index.html">← Back to College Home</a>
                <a href="../admin/login.php">Admin Portal →</a>
            </div>
        </section>
    </main>

    <script nonce="<?= htmlspecialchars($cspNonce, ENT_QUOTES, 'UTF-8') ?>">
        (function () {
            const btn = document.getElementById('toggle-pw');
            const input = document.getElementById('password');
            if (!btn || !input) return;
            btn.addEventListener('click', () => {
                const show = input.type === 'password';
                input.type = show ? 'text' : 'password';
                btn.setAttribute('aria-pressed', String(show));
                btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
                btn.textContent = show ? 'Hide' : 'Show';
            });
        })();
    </script>
</body>

</html>
