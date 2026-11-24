<?php
/**
 * AdMindAI - AI Campaign Optimization & Approval Workflow
 * Rule: NEVER automatically change a live campaign without user approval.
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/layout.php';

startSecureSession();
setSecurityHeaders();
requireLogin();

$userId = (int) $_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfSoft()) {
        setFlash('error', 'Security token mismatch.');
        redirect('/dashboard/optimization.php');
    }
    $recId  = (int) ($_POST['rec_id'] ?? 0);
    $decision = $_POST['decision'] ?? '';

    $rec = dbFetch("SELECT * FROM ai_recommendations WHERE id = ? AND user_id = ? AND status = 'pending'", [$recId, $userId]);
    if ($rec && in_array($decision, ['approved', 'rejected'], true)) {
        $now = date('Y-m-d H:i:s');
        if ($decision === 'approved') {
            // Check if live API is connected; otherwise mark approved (Demo Mode) without faking live execution
            $finalStatus = (META_API_MODE === 'live') ? 'executed' : 'approved';
            dbUpdate('ai_recommendations', [
                'status'      => $finalStatus,
                'approved_at' => $now,
                'executed_at' => $finalStatus === 'executed' ? $now : null,
            ], 'id = ?', [$recId]);

            logActivity($userId, 'optimization_approved', "Approved AI recommendation #{$recId} (Mode: " . META_API_MODE . ")", $rec['campaign_id']);
            setFlash('success', 'Recommendation approved and logged! (Demo mode: no live ad account modified)');
        } else {
            dbUpdate('ai_recommendations', ['status' => 'rejected'], 'id = ?', [$recId]);
            logActivity($userId, 'optimization_rejected', "Rejected AI recommendation #{$recId}", $rec['campaign_id']);
            setFlash('info', 'Recommendation rejected and logged.');
        }
    }
    redirect('/dashboard/optimization.php');
}

$recs = dbFetchAll(
    "SELECT r.*, c.name as campaign_name FROM ai_recommendations r LEFT JOIN campaigns c ON r.campaign_id = c.id WHERE r.user_id = ? ORDER BY r.id DESC",
    [$userId]
);
$logs = dbFetchAll("SELECT * FROM activity_logs WHERE user_id = ? ORDER BY id DESC LIMIT 12", [$userId]);

renderHeader('AI Campaign Optimization', 'optimization');
?>

<div class="alert alert-info d-flex align-items-center justify-content-between flex-wrap gap-2 mb-4">
    <div>
        <i class="bi bi-shield-check me-2"></i>
        <strong>Human-in-the-Loop Safety:</strong> AdMindAI never modifies campaigns automatically. Every AI recommendation requires your explicit approval.
    </div>
    <button id="runAuditBtn" class="btn btn-purple btn-sm">
        <i class="bi bi-robot me-1"></i>Analyze Campaigns Now
    </button>
</div>

<div class="row g-4">
    <div class="col-lg-7">
        <div class="am-card">
            <div class="am-card-header">
                <span class="am-card-title">AI Optimization Recommendations (<?= count($recs) ?>)</span>
            </div>
            <div class="am-card-body">
                <?php if (empty($recs)): ?>
                    <div class="am-empty py-4">
                        <i class="bi bi-robot"></i>
                        <p class="mt-2 mb-0">Click "Analyze Campaigns Now" to generate AI optimization recommendations.</p>
                    </div>
                <?php else: foreach ($recs as $r): ?>
                    <div class="am-rec-card <?= $r['status'] === 'pending' ? 'warning' : '' ?>">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="fw-bold small text-uppercase text-purple">
                                <?= e($r['campaign_name'] ?? 'General') ?> &bull; <?= e($r['type']) ?>
                            </span>
                            <span class="am-badge-status <?= $r['status'] === 'approved' || $r['status'] === 'executed' ? 'am-status-active' : ($r['status'] === 'rejected' ? 'am-status-archived' : 'am-status-paused') ?>">
                                <?= ucfirst(e($r['status'])) ?>
                            </span>
                        </div>
                        <p class="small mb-2"><?= e($r['recommendation']) ?></p>
                        <?php if ($r['status'] === 'pending'): ?>
                        <div class="d-flex gap-2">
                            <form method="POST">
                                <?= csrfField() ?>
                                <input type="hidden" name="rec_id" value="<?= (int) $r['id'] ?>">
                                <input type="hidden" name="decision" value="approved">
                                <button type="submit" class="btn btn-sm btn-success"><i class="bi bi-check-lg me-1"></i>Approve</button>
                            </form>
                            <form method="POST">
                                <?= csrfField() ?>
                                <input type="hidden" name="rec_id" value="<?= (int) $r['id'] ?>">
                                <input type="hidden" name="decision" value="rejected">
                                <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-x-lg me-1"></i>Reject</button>
                            </form>
                        </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; endif; ?>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="am-card">
            <div class="am-card-header"><span class="am-card-title">Approval &amp; Activity Log</span></div>
            <div class="am-card-body">
                <?php if (empty($logs)): ?>
                    <p class="text-muted small mb-0">No activity recorded yet.</p>
                <?php else: foreach ($logs as $l): ?>
                    <div class="border-bottom pb-2 mb-2 small">
                        <div class="fw-semibold"><?= e($l['action']) ?></div>
                        <div class="text-muted"><?= e($l['details']) ?></div>
                        <div class="text-muted" style="font-size:.72rem;"><?= timeAgo($l['created_at']) ?></div>
                    </div>
                <?php endforeach; endif; ?>
            </div>
        </div>
    </div>
</div>

<script>
document.getElementById('runAuditBtn')?.addEventListener('click', async function() {
    setLoading(this, true);
    const res = await amFetch('<?= APP_URL ?>/api/ai_optimize.php', {});
    setLoading(this, false);
    if (res.success) {
        showToast(res.message, 'success');
        setTimeout(() => location.reload(), 900);
    } else {
        showToast(res.error || 'Could not analyze campaigns', 'danger');
    }
});
</script>

<?php renderFooter(); ?>
