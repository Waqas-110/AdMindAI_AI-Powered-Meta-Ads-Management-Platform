<?php
/**
 * AdMindAI - Configuration File
 * Supports both Local XAMPP and Vercel Serverless + Cloud MySQL (via Env Vars).
 */

function envVal(string $key, string $default = ''): string {
    $val = getenv($key);
    return ($val !== false && $val !== '') ? $val : $default;
}

// ─── Auto-detect APP_URL (Vercel vs Local XAMPP any port) ───────────────────
$isVercel = (bool) getenv('VERCEL');
if (envVal('APP_URL') !== '') {
    $detectedUrl = rtrim(envVal('APP_URL'), '/');
} elseif ($isVercel && !empty($_SERVER['HTTP_HOST'])) {
    $detectedUrl = 'https://' . $_SERVER['HTTP_HOST'];
} elseif (!empty($_SERVER['HTTP_HOST'])) {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $detectedUrl = $scheme . '://' . $_SERVER['HTTP_HOST'] . '/AdMindAI';
} else {
    $detectedUrl = 'http://localhost:8080/AdMindAI';
}

// ─── App Settings ────────────────────────────────────────────────────────────
define('APP_NAME',    'AdMindAI');
define('APP_TAGLINE', 'Let AI Think. You Profit.');
define('APP_URL',     $detectedUrl);
define('APP_VERSION', '1.0.0');
define('ADMIN_EMAIL', 'admin@admindai.com');
define('IS_VERCEL',   $isVercel);

// ─── Database Configuration (Set Env Vars in Vercel Dashboard) ───────────────
define('DB_HOST',     envVal('DB_HOST', 'localhost'));
define('DB_PORT',     envVal('DB_PORT', '3306'));
define('DB_NAME',     envVal('DB_NAME', 'admindai'));
define('DB_USER',     envVal('DB_USER', 'root'));
define('DB_PASS',     envVal('DB_PASS', ''));
define('DB_CHARSET',  'utf8mb4');
define('DB_SSL',      envVal('DB_SSL', 'false') === 'true');

// ─── Session Security ────────────────────────────────────────────────────────
define('SESSION_LIFETIME', 7200);
define('SESSION_NAME',     'admindai_session');

// ─── Groq AI API (Set GROQ_API_KEY in Vercel Env Vars or config.local.php) ────
if (file_exists(__DIR__ . '/config.local.php')) {
    require_once __DIR__ . '/config.local.php';
}
define('GROQ_API_KEY',  defined('LOCAL_GROQ_API_KEY') ? LOCAL_GROQ_API_KEY : envVal('GROQ_API_KEY', ''));
define('GROQ_API_URL',  'https://api.groq.com/openai/v1/chat/completions');
define('GROQ_MODEL',    'openai/gpt-oss-120b');
define('GROQ_FALLBACK', 'qwen/qwen3.8-27b');

// ─── Meta API (Demo Mode) ────────────────────────────────────────────────────
define('META_ACCESS_TOKEN',  envVal('META_ACCESS_TOKEN', ''));
define('META_AD_ACCOUNT_ID', envVal('META_AD_ACCOUNT_ID', 'act_323124128710589'));
define('META_API_MODE',      envVal('META_API_MODE', 'demo'));

// ─── Instagram ───────────────────────────────────────────────────────────────
define('INSTAGRAM_URL', 'https://www.instagram.com/adpilotaiofficial/');

// ─── Security ────────────────────────────────────────────────────────────────
define('CSRF_TOKEN_LENGTH', 32);
define('PASSWORD_MIN_LEN',   8);
define('MAX_LOGIN_ATTEMPTS', 5);
define('LOGIN_LOCKOUT_TIME', 900);

// ─── Error Reporting ─────────────────────────────────────────────────────────
error_reporting(E_ALL);
ini_set('display_errors', $isVercel ? '0' : '1');
ini_set('log_errors', '1');

date_default_timezone_set('Asia/Karachi');
