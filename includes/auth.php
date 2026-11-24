<?php
/**
 * AdMindAI - Authentication Helpers
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/db.php';

// ─── Database Session Handler (Required for Vercel Serverless) ──────────────
class DbSessionHandler implements \SessionHandlerInterface {
    public function open($path, $name): bool { return true; }
    public function close(): bool { return true; }
    public function read($id): string|false {
        try {
            $row = dbFetch("SELECT data FROM sessions WHERE id = ? LIMIT 1", [$id]);
            return $row ? (string) $row['data'] : '';
        } catch (\Exception $e) {
            return '';
        }
    }
    public function write($id, $data): bool {
        try {
            dbQuery(
                "REPLACE INTO sessions (id, data, last_access) VALUES (?, ?, ?)",
                [$id, $data, time()]
            );
            return true;
        } catch (\Exception $e) {
            return false;
        }
    }
    public function destroy($id): bool {
        try {
            dbQuery("DELETE FROM sessions WHERE id = ?", [$id]);
            return true;
        } catch (\Exception $e) {
            return false;
        }
    }
    public function gc($max_lifetime): int|false {
        try {
            $stmt = dbQuery("DELETE FROM sessions WHERE last_access < ?", [time() - $max_lifetime]);
            return $stmt->rowCount();
        } catch (\Exception $e) {
            return false;
        }
    }
}

// ─── Session Bootstrap ────────────────────────────────────────────────────────
function startSecureSession(): void {
    if (session_status() === PHP_SESSION_NONE) {
        if (defined('IS_VERCEL') && IS_VERCEL) {
            session_set_save_handler(new DbSessionHandler(), true);
        }
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (defined('IS_VERCEL') && IS_VERCEL);
        session_name(SESSION_NAME);
        session_set_cookie_params([
            'lifetime' => SESSION_LIFETIME,
            'path'     => '/',
            'secure'   => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }
}

// ─── Auth Checks ─────────────────────────────────────────────────────────────
function isLoggedIn(): bool {
    startSecureSession();
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

function isAdmin(): bool {
    return isLoggedIn() && ($_SESSION['user_role'] ?? '') === 'admin';
}

function requireLogin(string $redirect = '/auth/login.php'): void {
    if (!isLoggedIn()) {
        header('Location: ' . APP_URL . $redirect);
        exit;
    }
}

function requireAdmin(): void {
    requireLogin();
    if (!isAdmin()) {
        header('Location: ' . APP_URL . '/dashboard/index.php');
        exit;
    }
}

// ─── Login ───────────────────────────────────────────────────────────────────
function loginUser(string $email, string $password): array {
    $email = strtolower(trim($email));

    // Check lockout
    $attempts = $_SESSION['login_attempts'][$email] ?? 0;
    $lockTime  = $_SESSION['login_lockout'][$email]  ?? 0;
    if ($attempts >= MAX_LOGIN_ATTEMPTS && time() < $lockTime) {
        $wait = ceil(($lockTime - time()) / 60);
        return ['success' => false, 'message' => "Too many attempts. Try again in {$wait} minutes."];
    }

    $user = dbFetch("SELECT * FROM users WHERE email = ? AND is_active = 1 LIMIT 1", [$email]);

    if (!$user || !password_verify($password, $user['password_hash'])) {
        $_SESSION['login_attempts'][$email] = ($attempts + 1);
        if ($_SESSION['login_attempts'][$email] >= MAX_LOGIN_ATTEMPTS) {
            $_SESSION['login_lockout'][$email] = time() + LOGIN_LOCKOUT_TIME;
        }
        return ['success' => false, 'message' => 'Invalid email or password.'];
    }

    // Successful login
    unset($_SESSION['login_attempts'][$email], $_SESSION['login_lockout'][$email]);
    session_regenerate_id(true);

    $_SESSION['user_id']    = $user['id'];
    $_SESSION['user_name']  = $user['full_name'];
    $_SESSION['user_email'] = $user['email'];
    $_SESSION['user_role']  = $user['role'];

    // Update last login
    dbUpdate('users', ['last_login' => date('Y-m-d H:i:s')], 'id = ?', [$user['id']]);

    return ['success' => true, 'role' => $user['role']];
}

// ─── Register ────────────────────────────────────────────────────────────────
function registerUser(string $name, string $email, string $password): array {
    $email = strtolower(trim($email));
    $name  = trim($name);

    if (strlen($password) < PASSWORD_MIN_LEN) {
        return ['success' => false, 'message' => 'Password must be at least ' . PASSWORD_MIN_LEN . ' characters.'];
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['success' => false, 'message' => 'Invalid email address.'];
    }

    $existing = dbFetch("SELECT id FROM users WHERE email = ? LIMIT 1", [$email]);
    if ($existing) {
        return ['success' => false, 'message' => 'This email is already registered.'];
    }

    $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
    $id   = dbInsert('users', [
        'full_name'     => $name,
        'email'         => $email,
        'password_hash' => $hash,
        'role'          => 'user',
        'is_active'     => 1,
        'created_at'    => date('Y-m-d H:i:s'),
    ]);

    logActivity($id, 'register', 'New user registered');
    return ['success' => true, 'user_id' => $id];
}

// ─── Logout ──────────────────────────────────────────────────────────────────
function logoutUser(): void {
    startSecureSession();
    logActivity($_SESSION['user_id'] ?? 0, 'logout', 'User logged out');
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

// ─── Password Reset ───────────────────────────────────────────────────────────
function generateResetToken(string $email): array {
    $email = strtolower(trim($email));
    $user  = dbFetch("SELECT id, full_name FROM users WHERE email = ? AND is_active = 1", [$email]);
    if (!$user) {
        // Don't reveal if email exists
        return ['success' => true, 'message' => 'If that email exists, reset instructions were sent.'];
    }

    $token   = bin2hex(random_bytes(32));
    $expires = date('Y-m-d H:i:s', time() + 3600); // 1 hour

    dbUpdate('users', [
        'reset_token'   => password_hash($token, PASSWORD_BCRYPT),
        'reset_expires' => $expires,
    ], 'id = ?', [$user['id']]);

    // Store plain token in session for demo (in production, email it)
    $_SESSION['reset_token_plain'][$email] = $token;
    $_SESSION['reset_email']               = $email;

    return [
        'success' => true,
        'token'   => $token, // In production: send via email, don't return
        'message' => 'Reset token generated. Check your email.',
    ];
}

function resetPassword(string $email, string $token, string $newPassword): array {
    $email = strtolower(trim($email));
    $user  = dbFetch("SELECT * FROM users WHERE email = ? AND reset_expires > NOW()", [$email]);

    if (!$user || !$user['reset_token'] || !password_verify($token, $user['reset_token'])) {
        return ['success' => false, 'message' => 'Invalid or expired reset token.'];
    }

    if (strlen($newPassword) < PASSWORD_MIN_LEN) {
        return ['success' => false, 'message' => 'Password must be at least ' . PASSWORD_MIN_LEN . ' characters.'];
    }

    $hash = password_hash($newPassword, PASSWORD_BCRYPT, ['cost' => 12]);
    dbUpdate('users', [
        'password_hash' => $hash,
        'reset_token'   => null,
        'reset_expires' => null,
    ], 'id = ?', [$user['id']]);

    return ['success' => true, 'message' => 'Password reset successfully.'];
}

// ─── Activity Log ─────────────────────────────────────────────────────────────
function logActivity(int $userId, string $action, string $details = '', ?int $campaignId = null): void {
    try {
        dbInsert('activity_logs', [
            'user_id'     => $userId,
            'campaign_id' => $campaignId,
            'action'      => $action,
            'details'     => $details,
            'ip_address'  => $_SERVER['REMOTE_ADDR'] ?? '',
            'created_at'  => date('Y-m-d H:i:s'),
        ]);
    } catch (\Exception $e) {
        error_log('[AdMindAI Log Error] ' . $e->getMessage());
    }
}

// ─── Current User ────────────────────────────────────────────────────────────
function getCurrentUser(): ?array {
    if (!isLoggedIn()) return null;
    return dbFetch("SELECT id, full_name, email, role, created_at FROM users WHERE id = ?", [$_SESSION['user_id']]);
}
