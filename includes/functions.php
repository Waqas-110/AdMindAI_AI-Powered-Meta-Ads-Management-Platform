<?php
/**
 * AdMindAI - Global Helper Functions
 */

/**
 * XSS-safe output
 */
function e(string $str): string {
    return htmlspecialchars($str, ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

/**
 * Redirect helper
 */
function redirect(string $path): void {
    header('Location: ' . APP_URL . $path);
    exit;
}

/**
 * JSON response helper (for API endpoints)
 */
function jsonResponse(array $data, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=UTF-8');
    // Security headers
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('X-XSS-Protection: 1; mode=block');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Sanitize input
 */
function sanitize(string $input, int $maxLen = 500): string {
    return substr(trim(strip_tags($input)), 0, $maxLen);
}

/**
 * Format currency
 */
function formatMoney(float $amount, string $currency = 'PKR'): string {
    return $currency . ' ' . number_format($amount, 0, '.', ',');
}

/**
 * Format numbers
 */
function formatNumber(float $n): string {
    if ($n >= 1_000_000) return round($n / 1_000_000, 1) . 'M';
    if ($n >= 1_000)     return round($n / 1_000, 1) . 'K';
    return (string) $n;
}

/**
 * Time ago
 */
function timeAgo(string $datetime): string {
    $diff = time() - strtotime($datetime);
    if ($diff < 60)     return 'just now';
    if ($diff < 3600)   return floor($diff / 60) . ' min ago';
    if ($diff < 86400)  return floor($diff / 3600) . ' hr ago';
    if ($diff < 604800) return floor($diff / 86400) . ' days ago';
    return date('M d, Y', strtotime($datetime));
}

/**
 * Groq AI API Call — SERVER SIDE ONLY. Never expose API key to frontend.
 */
function callGroqAI(string $systemPrompt, string $userMessage, float $temperature = 0.7, int $maxTokens = 1500): array {
    $payload = json_encode([
        'model'       => GROQ_MODEL,
        'messages'    => [
            ['role' => 'system',  'content' => $systemPrompt],
            ['role' => 'user',    'content' => $userMessage],
        ],
        'temperature' => $temperature,
        'max_tokens'  => $maxTokens,
    ]);

    $ch = curl_init(GROQ_API_URL);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'Authorization: Bearer ' . GROQ_API_KEY,
        ],
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);

    $response  = curl_exec($ch);
    $httpCode  = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);

    if ($curlError) {
        // Try fallback model
        return callGroqAIFallback($systemPrompt, $userMessage, $temperature, $maxTokens);
    }

    $data = json_decode($response, true);

    if ($httpCode !== 200 || !isset($data['choices'][0]['message']['content'])) {
        error_log('[AdMindAI Groq Error] HTTP ' . $httpCode . ' | ' . $response);
        return callGroqAIFallback($systemPrompt, $userMessage, $temperature, $maxTokens);
    }

    return ['success' => true, 'content' => $data['choices'][0]['message']['content']];
}

function callGroqAIFallback(string $systemPrompt, string $userMessage, float $temperature, int $maxTokens): array {
    $payload = json_encode([
        'model'       => GROQ_FALLBACK,
        'messages'    => [
            ['role' => 'system', 'content' => $systemPrompt],
            ['role' => 'user',   'content' => $userMessage],
        ],
        'temperature' => $temperature,
        'max_tokens'  => $maxTokens,
    ]);

    $ch = curl_init(GROQ_API_URL);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'Authorization: Bearer ' . GROQ_API_KEY,
        ],
        CURLOPT_TIMEOUT => 30,
    ]);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $data = json_decode($response, true);
    if ($httpCode === 200 && isset($data['choices'][0]['message']['content'])) {
        return ['success' => true, 'content' => $data['choices'][0]['message']['content'], 'fallback' => true];
    }

    return ['success' => false, 'content' => 'AI service temporarily unavailable. Please try again.'];
}

/**
 * Get campaign statistics for a user
 */
function getUserStats(int $userId): array {
    $campaigns = dbFetchAll(
        "SELECT status, budget, impressions, clicks, conversions, spend FROM campaigns WHERE user_id = ?",
        [$userId]
    );

    $stats = [
        'total_campaigns'  => count($campaigns),
        'active_campaigns' => 0,
        'total_spend'      => 0,
        'total_impressions'=> 0,
        'total_clicks'     => 0,
        'total_conversions'=> 0,
        'ctr'              => 0,
        'cpc'              => 0,
    ];

    foreach ($campaigns as $c) {
        if ($c['status'] === 'active') $stats['active_campaigns']++;
        $stats['total_spend']       += (float) $c['spend'];
        $stats['total_impressions'] += (int)   $c['impressions'];
        $stats['total_clicks']      += (int)   $c['clicks'];
        $stats['total_conversions'] += (int)   $c['conversions'];
    }

    if ($stats['total_impressions'] > 0) {
        $stats['ctr'] = round(($stats['total_clicks'] / $stats['total_impressions']) * 100, 2);
    }
    if ($stats['total_clicks'] > 0) {
        $stats['cpc'] = round($stats['total_spend'] / $stats['total_clicks'], 2);
    }

    return $stats;
}

/**
 * Security headers for every page
 */
function setSecurityHeaders(): void {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('X-XSS-Protection: 1; mode=block');
    header('Referrer-Policy: strict-origin-when-cross-origin');
}

/**
 * Flash messages
 */
function setFlash(string $type, string $message): void {
    if (session_status() === PHP_SESSION_NONE) session_start();
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function getFlash(): ?array {
    if (session_status() === PHP_SESSION_NONE) session_start();
    if (isset($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

function renderFlash(): string {
    $flash = getFlash();
    if (!$flash) return '';
    $type  = $flash['type'] === 'error' ? 'danger' : e($flash['type']);
    return '<div class="alert alert-' . $type . ' alert-dismissible fade show" role="alert">'
         . e($flash['message'])
         . '<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>';
}
