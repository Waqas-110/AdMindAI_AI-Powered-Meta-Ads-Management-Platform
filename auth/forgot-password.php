<?php
/**
 * AdMindAI - Forgot Password Page
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/csrf.php';

startSecureSession();
setSecurityHeaders();
if (isLoggedIn()) redirect('/dashboard/index.php');

$error = $success = $resetToken = '';
$step = $_GET['step'] ?? '1';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfSoft()) { $error = 'Security token mismatch.'; }
    elseif ($step === '1') {
        $email  = sanitize($_POST['email'] ?? '', 191);
        if (!$email || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Please enter a valid email address.';
        } else {
            $result = generateResetToken($email);
            if ($result['success']) {
                $success = 'Reset instructions sent! In demo mode, your token is shown below.';
                $resetToken = $result['token'] ?? '';
                // In production: send email with link containing $resetToken
                // Store email in session for step 2
                $_SESSION['reset_email_pending'] = $email;
            } else {
                $error = $result['message'];
            }
        }
    } elseif ($step === '2') {
        $email    = $_SESSION['reset_email_pending'] ?? sanitize($_POST['email'] ?? '', 191);
        $token    = sanitize($_POST['token'] ?? '', 100);
        $newPass  = $_POST['new_password'] ?? '';
        $confirm  = $_POST['confirm_password'] ?? '';

        if ($newPass !== $confirm) { $error = 'Passwords do not match.'; }
        elseif (strlen($newPass) < PASSWORD_MIN_LEN) { $error = 'Password must be at least ' . PASSWORD_MIN_LEN . ' characters.'; }
        else {
            $result = resetPassword($email, $token, $newPass);
            if ($result['success']) {
                unset($_SESSION['reset_email_pending']);
                setFlash('success', 'Password reset successfully! Please sign in with your new password.');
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
    <title>Reset Password – AdMindAI</title>
    <link rel="icon" href="../assets/img/favicon.svg" type="image/svg+xml">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="../assets/css/main.css" rel="stylesheet">
</head>
<body class="am-auth-body">
<div class="am-auth-wrapper">
    <div class="am-auth-card">
        <div class="text-center mb-4">
            <div class="am-reset-icon mb-3"><i class="bi bi-shield-lock-fill fs-1 text-purple"></i></div>
            <h4 class="fw-bold">Reset Your Password</h4>
            <p class="text-muted small">Enter your email to receive reset instructions</p>
        </div>

        <?php if ($error): ?>
            <div class="alert alert-danger py-2"><i class="bi bi-exclamation-triangle me-2"></i><?= e($error) ?></div>
        <?php endif; ?>
        <?php if ($success): ?>
            <div class="alert alert-success py-2"><i class="bi bi-check-circle me-2"></i><?= e($success) ?></div>
        <?php endif; ?>
        <?php if ($resetToken): ?>
            <div class="am-demo-notice mb-3">
                <strong>Demo Token:</strong> <code><?= e($resetToken) ?></code><br>
                <small>In production, this would be emailed to you.</small>
            </div>
        <?php endif; ?>

        <?php if ($step === '1' && !$success): ?>
        <form method="POST" action="?step=1">
            <?= csrfField() ?>
            <div class="mb-3">
                <label class="form-label fw-medium">Email Address</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="bi bi-envelope"></i></span>
                    <input type="email" name="email" class="form-control" placeholder="your@email.com" required autofocus>
                </div>
            </div>
            <button type="submit" class="btn btn-purple w-100 py-2">
                <i class="bi bi-send me-2"></i>Send Reset Instructions
            </button>
        </form>
        <?php endif; ?>

        <?php if ($success || $step === '2'): ?>
        <form method="POST" action="?step=2" class="mt-3">
            <?= csrfField() ?>
            <?php if (!isset($_SESSION['reset_email_pending'])): ?>
            <div class="mb-3">
                <label class="form-label fw-medium">Email</label>
                <input type="email" name="email" class="form-control" required>
            </div>
            <?php endif; ?>
            <div class="mb-3">
                <label class="form-label fw-medium">Reset Token</label>
                <input type="text" name="token" class="form-control" placeholder="Paste your token"
                       value="<?= e($resetToken) ?>" required>
            </div>
            <div class="mb-3">
                <label class="form-label fw-medium">New Password</label>
                <input type="password" name="new_password" class="form-control" placeholder="Min 8 characters" required minlength="8">
            </div>
            <div class="mb-3">
                <label class="form-label fw-medium">Confirm New Password</label>
                <input type="password" name="confirm_password" class="form-control" placeholder="Repeat password" required>
            </div>
            <button type="submit" class="btn btn-purple w-100 py-2">
                <i class="bi bi-check-lg me-2"></i>Reset Password
            </button>
        </form>
        <?php endif; ?>

        <div class="text-center mt-3">
            <a href="login.php" class="small text-muted text-decoration-none">← Back to Sign In</a>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
