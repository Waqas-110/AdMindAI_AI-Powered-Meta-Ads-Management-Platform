<?php
/**
 * AdMindAI - AI Keyword Generator API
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
$topic    = sanitize($_POST['topic']    ?? '', 300);
$location = sanitize($_POST['location'] ?? 'Global', 100);
$bizId    = !empty($_POST['business_id']) ? (int) $_POST['business_id'] : null;

if (!$topic) {
    jsonResponse(['error' => 'Please enter a product, service, or business topic.'], 400);
}

$systemPrompt = "You are a Google Ads & Meta Ads Keyword Specialist. Return ONLY valid JSON (no markdown fences) with this exact structure: "
    . '{"business_keywords":["..."],"product_keywords":["..."],"service_keywords":["..."],"longtail_keywords":["..."],"negative_keywords":["..."]}. '
    . "Provide 5-6 items per array tailored to the location and business. Do NOT claim search volume or CPC is verified.";

$userPrompt = "Generate advertising keywords for: {$topic}. Target location: {$location}.";

$aiResult = callGroqAI($systemPrompt, $userPrompt, 0.6, 1000);
if (!$aiResult['success']) {
    jsonResponse(['error' => $aiResult['content']], 502);
}

$raw = trim($aiResult['content']);
$raw = preg_replace('/^```json\s*|\s*```$/m', '', $raw);
$parsed = json_decode($raw, true);

if (!is_array($parsed)) {
    jsonResponse(['error' => 'AI returned an unexpected format. Please try again.'], 502);
}

$savedCount = 0;
$map = [
    'business_keywords' => ['type' => 'broad',    'cat' => 'Business'],
    'product_keywords'  => ['type' => 'exact',    'cat' => 'Product'],
    'service_keywords'  => ['type' => 'phrase',   'cat' => 'Service'],
    'longtail_keywords' => ['type' => 'longtail', 'cat' => 'Long-Tail'],
    'negative_keywords' => ['type' => 'negative', 'cat' => 'Negative'],
];

foreach ($map as $key => $meta) {
    if (!empty($parsed[$key]) && is_array($parsed[$key])) {
        foreach ($parsed[$key] as $kw) {
            $kwClean = sanitize((string) $kw, 255);
            if ($kwClean !== '') {
                dbInsert('keywords', [
                    'user_id'     => $userId,
                    'business_id' => $bizId,
                    'keyword'     => $kwClean,
                    'type'        => $meta['type'],
                    'category'    => $meta['cat'],
                    'est_cpc'     => null,
                    'est_volume'  => 'AI Estimate (Unverified)',
                    'is_saved'    => 1,
                    'created_at'  => date('Y-m-d H:i:s'),
                ]);
                $savedCount++;
            }
        }
    }
}

logActivity($userId, 'ai_keywords_generated', "Generated {$savedCount} keywords for {$topic}");

jsonResponse([
    'success'    => true,
    'keywords'   => $parsed,
    'saved'      => $savedCount,
    'disclaimer' => 'Keywords are AI-generated suggestions. Search volume and CPC are not verified live data.',
]);
