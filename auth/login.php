<?php
/**
 * AdMindAI - Login Page
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/csrf.php';

startSecureSession();
setSecurityHeaders();

if (isLoggedIn()) redirect(isAdmin() ? '/admin/index.php' : '/dashboard/index.php');

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfSoft()) {
        $error = 'Security token mismatch. Please refresh the page.';
    } else {
        $email    = sanitize($_POST['email'] ?? '', 191);
        $password = $_POST['password'] ?? '';

        if (empty($email) || empty($password)) {
            $error = 'Please enter your email and password.';
        } else {
            $result = loginUser($email, $password);
            if ($result['success']) {
                redirect($result['role'] === 'admin' ? '/admin/index.php' : '/dashboard/index.php');
            } else {
                $error = $result['message'];
            }
        }
    }
}

$flash = getFlash();
if ($flash) {
    if ($flash['type'] === 'success') $success = $flash['message'];
    else $error = $flash['message'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign In – AdMindAI</title>
    <link rel="icon" href="../assets/img/favicon.svg" type="image/svg+xml">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="../assets/css/main.css" rel="stylesheet">
</head>
<body class="am-auth-body">
<div class="am-auth-wrapper">
    <div class="am-auth-card">
        <!-- Logo -->
        <div class="text-center mb-4">
            <a href="../index.php" class="d-inline-flex align-items-center gap-2 text-decoration-none">
                <svg width="40" height="40" viewBox="0 0 40 40" fill="none">
                    <rect width="40" height="40" rx="10" fill="url(#lg_login)"/>
                    <path d="M20 8C13.4 8 8 13.4 8 20s5.4 12 12 12 12-5.4 12-12S26.6 8 20 8zm0 4a4 4 0 110 8 4 4 0 010-8zm0 17c-3.3 0-6.2-1.7-8-4.2.1-2.6 5.4-4 8-4s7.9 1.4 8 4c-1.8 2.5-4.7 4.2-8 4.2z" fill="#fff"/>
                    <defs><linearGradient id="lg_login" x1="0" y1="0" x2="40" y2="40"><stop stop-color="#6C47FF"/><stop offset="1" stop-color="#A855F7"/></linearGradient></defs>
                </svg>
                <span class="fs-4 fw-bold text-dark">AdMind<span class="text-purple">AI</span></span>
            </a>
            <p class="text-muted mt-2 mb-0 small">Sign in to your account</p>
        </div>

        <?php if ($error): ?>
            <div class="alert alert-danger d-flex align-items-center gap-2 py-2">
                <i class="bi bi-exclamation-triangle-fill"></i> <?= e($error) ?>
            </div>
        <?php endif; ?>
        <?php if ($success): ?>
            <div class="alert alert-success d-flex align-items-center gap-2 py-2">
                <i class="bi bi-check-circle-fill"></i> <?= e($success) ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="" novalidate>
            <?= csrfField() ?>
            <div class="mb-3">
                <label for="email" class="form-label fw-medium">Email Address</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="bi bi-envelope"></i></span>
                    <input type="email" class="form-control" id="email" name="email"
                           placeholder="you@example.com"
                           value="<?= e($_POST['email'] ?? '') ?>" required autofocus>
                </div>
            </div>
            <div class="mb-3">
                <div class="d-flex justify-content-between">
                    <label for="password" class="form-label fw-medium">Password</label>
                    <a href="forgot-password.php" class="small text-purple text-decoration-none">Forgot password?</a>
                </div>
                <div class="input-group">
                    <span class="input-group-text"><i class="bi bi-lock"></i></span>
                    <input type="password" class="form-control" id="password" name="password"
                           placeholder="Enter your password" required>
                    <button class="btn btn-outline-secondary" type="button" id="togglePassword">
                        <i class="bi bi-eye"></i>
                    </button>
                </div>
            </div>
            <div class="mb-3 form-check">
                <input type="checkbox" class="form-check-input" id="rememberMe" name="remember">
                <label class="form-check-label small" for="rememberMe">Remember me for 7 days</label>
            </div>
            <button type="submit" class="btn btn-purple w-100 py-2 fw-medium">
                <i class="bi bi-box-arrow-in-right me-2"></i>Sign In
            </button>
        </form>

        <div class="am-auth-divider"><span>or</span></div>

        <div class="text-center">
            <p class="text-muted small mb-0">Don't have an account?
                <a href="register.php" class="text-purple fw-medium text-decoration-none">Create one free</a>
            </p>
        </div>

        <!-- Demo Credentials Notice -->
        <div class="am-demo-notice mt-3">
            <i class="bi bi-info-circle me-1"></i>
            <strong>Admin:</strong> admin@admindai.com &nbsp;|&nbsp; <strong>Pass:</strong> Admin@123456
        </div>
    </div>
    <p class="text-center text-muted small mt-3">
        <a href="../index.php" class="text-muted text-decoration-none">← Back to AdMindAI</a>
    </p>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.getElementById('togglePassword')?.addEventListener('click', function() {
    const pwd = document.getElementById('password');
    const icon = this.querySelector('i');
    if (pwd.type === 'password') { pwd.type = 'text'; icon.classList.replace('bi-eye','bi-eye-slash'); }
    else { pwd.type = 'password'; icon.classList.replace('bi-eye-slash','bi-eye'); }
});
</script>
</body>
</html>
