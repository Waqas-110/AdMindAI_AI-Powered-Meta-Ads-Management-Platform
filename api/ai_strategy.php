<?php
/**
 * AdMindAI - AI Marketing Strategy Generator API
 * Server-side only; Groq API key is never exposed to frontend.
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/csrf.php';

startSecureSession();
if (!isLoggedIn()) {
    jsonResponse(['error' => 'Unauthorized. Please sign in.'], 401);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['error' => 'Method not allowed.'], 405);
}
verifyCsrf();

$userId = (int) $_SESSION['user_id'];
$businessId = isset($_POST['business_id']) ? (int) $_POST['business_id'] : null;

$business = null;
if ($businessId) {
    $business = dbFetch("SELECT * FROM businesses WHERE id = ? AND user_id = ?", [$businessId, $userId]);
}
if (!$business) {
    $business = dbFetch("SELECT * FROM businesses WHERE user_id = ? ORDER BY id DESC LIMIT 1", [$userId]);
}

$bizName  = sanitize($_POST['business_name'] ?? ($business['business_name'] ?? ''), 200);
$industry = sanitize($_POST['industry']      ?? ($business['industry'] ?? ''), 100);
$location = sanitize($_POST['location']      ?? ($business['location'] ?? ''), 200);
$products = sanitize($_POST['products']      ?? ($business['products_services'] ?? ''), 800);
$audience = sanitize($_POST['audience']      ?? ($business['target_audience'] ?? ''), 500);
$goals    = sanitize($_POST['goals']         ?? ($business['marketing_goals'] ?? ''), 500);
$budget   = (float) ($_POST['budget']        ?? ($business['monthly_budget'] ?? 0));
$currency = sanitize($_POST['currency']      ?? ($business['currency'] ?? 'PKR'), 10);

if (!$bizName || !$products) {
    jsonResponse(['error' => 'Please provide at least Business Name and Products/Services.'], 400);
}

$systemPrompt = "You are a Senior Digital Marketing Strategist. Generate a structured, actionable digital marketing strategy. "
    . "Always clearly state that all performance projections, CPCs, and reach estimates are AI-generated estimates and NOT verified market data. "
    . "Format your response clearly with sections: 1) Executive Summary, 2) Recommended Platforms, 3) Target Audience Segments, "
    . "4) Campaign Objectives, 5) Budget Allocation, and 6) Key Recommendations.";

$userPrompt = "Create a digital marketing strategy for:\n"
    . "- Business Name: {$bizName}\n"
    . "- Industry: {$industry}\n"
    . "- Location: {$location}\n"
    . "- Products/Services: {$products}\n"
    . "- Target Audience: {$audience}\n"
    . "- Marketing Objectives: {$goals}\n"
    . "- Monthly Budget: {$budget} {$currency}\n";

$aiResult = callGroqAI($systemPrompt, $userPrompt, 0.7, 1600);
if (!$aiResult['success']) {
    jsonResponse(['error' => $aiResult['content']], 502);
}

$strategyText = $aiResult['content'];
dbInsert('ai_strategies', [
    'user_id'     => $userId,
    'business_id' => $business['id'] ?? null,
    'strategy'    => $strategyText,
    'type'        => 'marketing',
    'created_at'  => date('Y-m-d H:i:s'),
]);

logActivity($userId, 'ai_strategy_generated', "Generated AI marketing strategy for {$bizName}");

jsonResponse([
    'success'  => true,
    'strategy' => $strategyText,
    'fallback' => $aiResult['fallback'] ?? false,
    'disclaimer' => 'AI-generated estimate: projections are not verified live market data.',
]);
