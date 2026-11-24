<?php
/**
 * AdMindAI - AI Campaign Optimization API
 * IMPORTANT: Never automatically changes a live campaign without user approval.
 * Generates recommendations with status = 'pending'.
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

$userId     = (int) $_SESSION['user_id'];
$campaignId = !empty($_POST['campaign_id']) ? (int) $_POST['campaign_id'] : null;

if ($campaignId) {
    $campaigns = dbFetchAll("SELECT * FROM campaigns WHERE id = ? AND user_id = ?", [$campaignId, $userId]);
} else {
    $campaigns = dbFetchAll("SELECT * FROM campaigns WHERE user_id = ? ORDER BY id DESC LIMIT 10", [$userId]);
}

if (empty($campaigns)) {
    jsonResponse(['error' => 'No campaigns found to analyze. Create a campaign first.'], 400);
}

$summaryLines = [];
foreach ($campaigns as $c) {
    $ctr = $c['impressions'] > 0 ? round(($c['clicks'] / $c['impressions']) * 100, 2) : 0;
    $cpc = $c['clicks'] > 0 ? round($c['spend'] / $c['clicks'], 2) : 0;
    $summaryLines[] = sprintf(
        "ID:%d | Name:%s | Platform:%s | Status:%s | Budget:%.2f | Spend:%.2f | Impr:%d | Clicks:%d | CTR:%.2f%% | CPC:%.2f | Conv:%d | Demo:%s",
        $c['id'], $c['name'], $c['platform'], $c['status'], $c['budget'], $c['spend'],
        $c['impressions'], $c['clicks'], $ctr, $cpc, $c['conversions'], $c['is_demo'] ? 'Yes' : 'No'
    );
}

$systemPrompt = "You are a Paid Ads Optimization Auditor. Analyze the campaign metrics and return ONLY valid JSON (no markdown fences): "
    . '{"recommendations":[{"campaign_id":1,"type":"low_ctr|high_cpc|budget|targeting","recommendation":"Clear actionable advice"}]}. '
    . "Identify underperforming campaigns, high CPC, low CTR, budget allocation, or audience targeting issues. "
    . "Return 2-4 concrete recommendations.";

$userPrompt = "Analyze these campaigns:\n" . implode("\n", $summaryLines);

$aiResult = callGroqAI($systemPrompt, $userPrompt, 0.5, 1000);
if (!$aiResult['success']) {
    jsonResponse(['error' => $aiResult['content']], 502);
}

$raw = trim($aiResult['content']);
$raw = preg_replace('/^```json\s*|\s*```$/m', '', $raw);
$parsed = json_decode($raw, true);

if (!is_array($parsed) || empty($parsed['recommendations'])) {
    jsonResponse(['error' => 'AI returned an unexpected format. Please try again.'], 502);
}

$created = 0;
foreach ($parsed['recommendations'] as $rec) {
    $cid  = !empty($rec['campaign_id']) ? (int) $rec['campaign_id'] : $campaigns[0]['id'];
    // Verify campaign belongs to user
    $owns = dbFetch("SELECT id FROM campaigns WHERE id = ? AND user_id = ?", [$cid, $userId]);
    $targetCid = $owns ? $owns['id'] : $campaigns[0]['id'];

    $text = sanitize((string) ($rec['recommendation'] ?? ''), 1000);
    $type = sanitize((string) ($rec['type'] ?? 'optimization'), 100);
    if ($text !== '') {
        dbInsert('ai_recommendations', [
            'user_id'        => $userId,
            'campaign_id'    => $targetCid,
            'type'           => $type,
            'recommendation' => $text,
            'status'         => 'pending',
            'created_at'     => date('Y-m-d H:i:s'),
        ]);
        $created++;
    }
}

logActivity($userId, 'ai_optimization_generated', "Generated {$created} pending optimization recommendations");

jsonResponse([
    'success' => true,
    'created' => $created,
    'message' => "{$created} recommendations generated and awaiting your approval.",
]);
