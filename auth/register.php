<?php
/**
 * AdMindAI - Register Page
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/csrf.php';

startSecureSession();
setSecurityHeaders();

if (isLoggedIn()) redirect('/dashboard/index.php');

$error   = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfSoft()) {
        $error = 'Security token mismatch. Please refresh the page.';
    } else {
        $name     = sanitize($_POST['full_name'] ?? '', 100);
        $email    = sanitize($_POST['email'] ?? '', 191);
        $password = $_POST['password'] ?? '';
        $confirm  = $_POST['confirm_password'] ?? '';
        $terms    = $_POST['terms'] ?? '';

        if (!$name || !$email || !$password || !$confirm) {
            $error = 'All fields are required.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Please enter a valid email address.';
        } elseif (strlen($password) < PASSWORD_MIN_LEN) {
            $error = 'Password must be at least ' . PASSWORD_MIN_LEN . ' characters.';
        } elseif ($password !== $confirm) {
            $error = 'Passwords do not match.';
        } elseif (!$terms) {
            $error = 'You must accept the terms and conditions.';
        } else {
            $result = registerUser($name, $email, $password);
            if ($result['success']) {
                // Auto-login after register
                $login = loginUser($email, $password);
                if ($login['success']) {
                    redirect('/dashboard/index.php');
                }
                setFlash('success', 'Account created! Please sign in.');
                redirect('/auth/login.php');
            } else {
                $error = $result['message'];
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Account – AdMindAI</title>
    <link rel="icon" href="../assets/img/favicon.svg" type="image/svg+xml">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="../assets/css/main.css" rel="stylesheet">
</head>
<body class="am-auth-body">
<div class="am-auth-wrapper">
    <div class="am-auth-card">
        <div class="text-center mb-4">
            <a href="../index.php" class="d-inline-flex align-items-center gap-2 text-decoration-none">
                <svg width="40" height="40" viewBox="0 0 40 40" fill="none">
                    <rect width="40" height="40" rx="10" fill="url(#lg_reg)"/>
                    <path d="M20 8C13.4 8 8 13.4 8 20s5.4 12 12 12 12-5.4 12-12S26.6 8 20 8zm0 4a4 4 0 110 8 4 4 0 010-8zm0 17c-3.3 0-6.2-1.7-8-4.2.1-2.6 5.4-4 8-4s7.9 1.4 8 4c-1.8 2.5-4.7 4.2-8 4.2z" fill="#fff"/>
                    <defs><linearGradient id="lg_reg" x1="0" y1="0" x2="40" y2="40"><stop stop-color="#6C47FF"/><stop offset="1" stop-color="#A855F7"/></linearGradient></defs>
                </svg>
                <span class="fs-4 fw-bold text-dark">AdMind<span class="text-purple">AI</span></span>
            </a>
            <p class="text-muted mt-2 mb-0 small">Create your free account</p>
        </div>

        <?php if ($error): ?>
            <div class="alert alert-danger d-flex align-items-center gap-2 py-2">
                <i class="bi bi-exclamation-triangle-fill"></i> <?= e($error) ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="" novalidate>
            <?= csrfField() ?>
            <div class="mb-3">
                <label for="full_name" class="form-label fw-medium">Full Name</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="bi bi-person"></i></span>
                    <input type="text" class="form-control" id="full_name" name="full_name"
                           placeholder="Your full name"
                           value="<?= e($_POST['full_name'] ?? '') ?>" required autofocus>
                </div>
            </div>
            <div class="mb-3">
                <label for="email" class="form-label fw-medium">Email Address</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="bi bi-envelope"></i></span>
                    <input type="email" class="form-control" id="email" name="email"
                           placeholder="you@example.com"
                           value="<?= e($_POST['email'] ?? '') ?>" required>
                </div>
            </div>
            <div class="mb-3">
                <label for="password" class="form-label fw-medium">Password</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="bi bi-lock"></i></span>
                    <input type="password" class="form-control" id="password" name="password"
                           placeholder="Min 8 characters" required minlength="8">
                    <button class="btn btn-outline-secondary" type="button" id="togglePass">
                        <i class="bi bi-eye"></i>
                    </button>
                </div>
                <div class="am-password-strength mt-1" id="strengthBar"></div>
            </div>
            <div class="mb-3">
                <label for="confirm_password" class="form-label fw-medium">Confirm Password</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="bi bi-lock-fill"></i></span>
                    <input type="password" class="form-control" id="confirm_password" name="confirm_password"
                           placeholder="Repeat your password" required>
                </div>
            </div>
            <div class="mb-3 form-check">
                <input type="checkbox" class="form-check-input" id="terms" name="terms" required>
                <label class="form-check-label small" for="terms">
                    I agree to the <a href="#" class="text-purple">Terms</a> and <a href="#" class="text-purple">Privacy Policy</a>
                </label>
            </div>
            <button type="submit" class="btn btn-purple w-100 py-2 fw-medium">
                <i class="bi bi-person-plus me-2"></i>Create Free Account
            </button>
        </form>

        <div class="am-auth-divider"><span>or</span></div>

        <div class="text-center">
            <p class="text-muted small mb-0">Already have an account?
                <a href="login.php" class="text-purple fw-medium text-decoration-none">Sign In</a>
            </p>
        </div>
    </div>
    <p class="text-center text-muted small mt-3">
        <a href="../index.php" class="text-muted text-decoration-none">← Back to AdMindAI</a>
    </p>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Password toggle
document.getElementById('togglePass')?.addEventListener('click', function() {
    const p = document.getElementById('password');
    const i = this.querySelector('i');
    p.type = p.type === 'password' ? 'text' : 'password';
    i.classList.toggle('bi-eye'); i.classList.toggle('bi-eye-slash');
});

// Password strength
document.getElementById('password')?.addEventListener('input', function() {
    const val = this.value, bar = document.getElementById('strengthBar');
    let score = 0;
    if (val.length >= 8) score++;
    if (/[A-Z]/.test(val)) score++;
    if (/[0-9]/.test(val)) score++;
    if (/[^A-Za-z0-9]/.test(val)) score++;
    const levels = ['', 'am-str-weak', 'am-str-fair', 'am-str-good', 'am-str-strong'];
    bar.className = 'am-password-strength mt-1 ' + (levels[score] || '');
    bar.style.width = (score * 25) + '%';
});

// Confirm password match
document.getElementById('confirm_password')?.addEventListener('input', function() {
    const p = document.getElementById('password');
    this.classList.toggle('is-invalid', this.value !== p.value && this.value.length > 0);
    this.classList.toggle('is-valid',   this.value === p.value && this.value.length > 0);
});
</script>
</body>
</html>
