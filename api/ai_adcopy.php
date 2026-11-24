<?php
/**
 * AdMindAI - AI Advertisement Content Generator API
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/csrf.php';

startSecureSession();
if (!isLoggedIn()) {
    jsonResponse(['error' => 'Unauthorized.'], 401);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['error' => 'Method not allowed.'], 405);
}
verifyCsrf();

$userId   = (int) $_SESSION['user_id'];
$product  = sanitize($_POST['product']  ?? '', 300);
$audience = sanitize($_POST['audience'] ?? 'General Audience', 200);
$platform = sanitize($_POST['platform'] ?? 'Meta Ads', 50);
$tone     = sanitize($_POST['tone']     ?? 'Professional & Persuasive', 80);

if (!$product) {
    jsonResponse(['error' => 'Please enter a product or offer description.'], 400);
}

$systemPrompt = "You are a Senior Direct-Response Copywriter. Return ONLY valid JSON (no markdown fences) with this exact structure: "
    . '{"variations":[{"headline":"...","primary_text":"...","description":"...","cta":"..."}]}. '
    . "Generate 3 distinct variations with compelling hooks, clear benefits, and strong calls to action.";

$userPrompt = "Write 3 ad copy variations for {$platform}.\nProduct/Offer: {$product}\nTarget Audience: {$audience}\nTone: {$tone}";

$aiResult = callGroqAI($systemPrompt, $userPrompt, 0.8, 1200);
if (!$aiResult['success']) {
    jsonResponse(['error' => $aiResult['content']], 502);
}

$raw = trim($aiResult['content']);
$raw = preg_replace('/^```json\s*|\s*```$/m', '', $raw);
$parsed = json_decode($raw, true);

if (!is_array($parsed) || empty($parsed['variations'])) {
    jsonResponse(['error' => 'AI returned an unexpected format. Please try again.'], 502);
}

logActivity($userId, 'ai_adcopy_generated', "Generated ad copy variations for {$product}");

jsonResponse([
    'success'    => true,
    'variations' => $parsed['variations'],
]);
