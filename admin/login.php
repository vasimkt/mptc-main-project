<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/academics.php';

ensureSeedData();
startSecureSession();
$cspNonce = base64_encode(random_bytes(16));
sendSecurityHeaders($cspNonce);

$existing = currentAuthUser();
if ($existing && ($existing['role'] ?? '') === 'admin') {
    header('Location: dashboard.php');
    exit;
}

$error = $_SESSION['flash_auth_error'] ?? '';
unset($_SESSION['flash_auth_error']);
$usernameValue = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $error = 'Security token mismatch. Please refresh the page and try again.';
    } else {
        $usernameValue = trim((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        if ($usernameValue === '' || $password === '') {
            $error = 'Please enter both admin username and password.';
        } else {
            $res = attemptLogin('admin', $usernameValue, $password);
            if ($res['ok']) {
                header('Location: dashboard.php');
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
    <title>Admin Login | Model Polytechnic College, Vadakara</title>
    <link href="https://fonts.googleapis.com/css2?family=Instrument+Serif:ital@0;1&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/portal.css?v=<?= @filemtime(__DIR__ . '/../assets/portal.css') ?: '2' ?>">
</head>

<body>
    <main class="auth-shell">
        <section class="auth-card" aria-labelledby="admin-login-heading">
            <div class="auth-header">
                <img src="../assets/college-logo.png" alt="MPTC Vadakara Logo" width="48" height="48">
                <div>
                    <h1 id="admin-login-heading">Admin Portal</h1>
                    <p>Model Polytechnic College, Vadakara</p>
                </div>
            </div>

            <div class="security-pill">🔒 Protected: CSRF + Session Lock + Rate Limiting</div>

            <?php if ($error !== ''): ?>
                <div class="alert alert-error" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
            <?php endif; ?>

            <form action="" method="POST">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">

                <div class="field">
                    <label for="username">Admin Username</label>
                    <input
                        type="text"
                        id="username"
                        name="username"
                        value="<?= htmlspecialchars($usernameValue, ENT_QUOTES, 'UTF-8') ?>"
                        autocomplete="username"
                        autocorrect="off"
                        autocapitalize="none"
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

                <button type="submit" class="btn btn-primary btn-full">Sign In to Admin Dashboard</button>
            </form>

            <div class="demo-box">
                <strong>Starter Admin Account:</strong> Username <code>admin</code> • Password <code>Admin@Mptc2026</code><br>
                Change this default password inside the <strong>Security</strong> tab after signing in.
            </div>

            <div class="auth-links">
                <a href="../index.html">← Back to College Home</a>
                <a href="../login/student-login.php">Student Login →</a>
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

