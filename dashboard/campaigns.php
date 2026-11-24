<?php
/**
 * AdMindAI - Campaign & Ad Set Management System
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
        redirect('/dashboard/campaigns.php');
    }

    $action = $_POST['action'] ?? '';
    if ($action === 'save_campaign') {
        $id       = !empty($_POST['id']) ? (int) $_POST['id'] : null;
        $name     = sanitize($_POST['name'] ?? '', 200);
        $bizId    = !empty($_POST['business_id']) ? (int) $_POST['business_id'] : null;
        $obj      = sanitize($_POST['objective'] ?? 'awareness', 100);
        $platform = sanitize($_POST['platform'] ?? 'meta', 50);
        $status   = sanitize($_POST['status'] ?? 'draft', 20);
        $budget   = max(0, (float) ($_POST['budget'] ?? 0));
        $notes    = sanitize($_POST['notes'] ?? '', 1000);

        if (!$name) {
            setFlash('error', 'Campaign Name is required.');
            redirect('/dashboard/campaigns.php');
        }

        $data = [
            'business_id' => $bizId,
            'name'        => $name,
            'objective'   => $obj,
            'platform'    => $platform,
            'status'      => $status,
            'budget'      => $budget,
            'notes'       => $notes,
            'is_demo'     => 1,
        ];

        if ($id) {
            dbUpdate('campaigns', $data, 'id = ? AND user_id = ?', [$id, $userId]);
            logActivity($userId, 'campaign_updated', "Updated campaign: {$name}", $id);
            setFlash('success', 'Campaign updated!');
        } else {
            $data['user_id']    = $userId;
            $data['created_at'] = date('Y-m-d H:i:s');
            // Seed clearly-labeled demo metrics if active so dashboard analytics can be tested
            if ($status === 'active') {
                $data['impressions'] = rand(1200, 9500);
                $data['clicks']      = rand(35, 320);
                $data['spend']       = round($budget * 0.25, 2);
                $data['conversions'] = rand(2, 24);
            }
            $newId = dbInsert('campaigns', $data);
            logActivity($userId, 'campaign_created', "Created campaign: {$name}", $newId);
            setFlash('success', 'Campaign created! (Demo/Local mode)');
        }
    } elseif ($action === 'save_adset') {
        $cid       = (int) ($_POST['campaign_id'] ?? 0);
        $owns      = dbFetch("SELECT id FROM campaigns WHERE id = ? AND user_id = ?", [$cid, $userId]);
        if ($owns) {
            dbInsert('ad_sets', [
                'campaign_id'  => $cid,
                'name'         => sanitize($_POST['adset_name'] ?? 'Ad Set 1', 200),
                'audience'     => sanitize($_POST['audience'] ?? '', 500),
                'placement'    => sanitize($_POST['placement'] ?? 'Feed & Stories', 200),
                'daily_budget' => max(0, (float) ($_POST['daily_budget'] ?? 0)),
                'created_at'   => date('Y-m-d H:i:s'),
            ]);
            logActivity($userId, 'adset_created', "Added Ad Set to campaign #{$cid}", $cid);
            setFlash('success', 'Ad Set added to campaign!');
        }
    } elseif ($action === 'delete_campaign' && !empty($_POST['id'])) {
        $delId = (int) $_POST['id'];
        dbQuery("DELETE FROM campaigns WHERE id = ? AND user_id = ?", [$delId, $userId]);
        logActivity($userId, 'campaign_deleted', "Deleted campaign #{$delId}");
        setFlash('success', 'Campaign deleted.');
    }
    redirect('/dashboard/campaigns.php');
}

$businesses = dbFetchAll("SELECT id, business_name FROM businesses WHERE user_id = ?", [$userId]);
$campaigns  = dbFetchAll("SELECT c.*, b.business_name FROM campaigns c LEFT JOIN businesses b ON c.business_id = b.id WHERE c.user_id = ? ORDER BY c.id DESC", [$userId]);
$adSets     = dbFetchAll("SELECT a.*, c.name as campaign_name FROM ad_sets a INNER JOIN campaigns c ON a.campaign_id = c.id WHERE c.user_id = ? ORDER BY a.id DESC", [$userId]);

$editing = null;
if (!empty($_GET['edit'])) {
    $editing = dbFetch("SELECT * FROM campaigns WHERE id = ? AND user_id = ?", [(int) $_GET['edit'], $userId]);
}

renderHeader('Campaign Management', 'campaigns');
?>

<div class="row g-4 mb-4">
    <div class="col-lg-5">
        <div class="am-card">
            <div class="am-card-header">
                <span class="am-card-title"><?= $editing ? 'Edit Campaign' : 'Create New Campaign' ?></span>
                <span class="am-demo-badge">Local / Demo Mode</span>
            </div>
            <div class="am-card-body">
                <form method="POST">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="save_campaign">
                    <?php if ($editing): ?>
                        <input type="hidden" name="id" value="<?= (int) $editing['id'] ?>">
                    <?php endif; ?>

                    <div class="mb-3">
                        <label class="am-form-label">Campaign Name *</label>
                        <input type="text" name="name" class="form-control" required
                               value="<?= e($editing['name'] ?? '') ?>" placeholder="e.g., Summer Lead Gen 2026">
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="am-form-label">Business</label>
                            <select name="business_id" class="form-select">
                                <option value="">-- Select --</option>
                                <?php foreach ($businesses as $b): ?>
                                    <option value="<?= (int) $b['id'] ?>" <?= ($editing['business_id'] ?? '') == $b['id'] ? 'selected' : '' ?>>
                                        <?= e($b['business_name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="am-form-label">Platform</label>
                            <select name="platform" class="form-select">
                                <?php foreach (['meta' => 'Meta Ads', 'google' => 'Google Ads', 'tiktok' => 'TikTok Ads'] as $val => $lbl): ?>
                                    <option value="<?= $val ?>" <?= ($editing['platform'] ?? 'meta') === $val ? 'selected' : '' ?>><?= $lbl ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-4">
                            <label class="am-form-label">Objective</label>
                            <select name="objective" class="form-select">
                                <?php foreach (['awareness' => 'Awareness', 'traffic' => 'Traffic', 'leads' => 'Leads', 'sales' => 'Sales'] as $val => $lbl): ?>
                                    <option value="<?= $val ?>" <?= ($editing['objective'] ?? 'leads') === $val ? 'selected' : '' ?>><?= $lbl ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-4">
                            <label class="am-form-label">Budget (PKR)</label>
                            <input type="number" step="100" min="0" name="budget" class="form-control"
                                   value="<?= e((string) ($editing['budget'] ?? '25000')) ?>">
                        </div>
                        <div class="col-4">
                            <label class="am-form-label">Status</label>
                            <select name="status" class="form-select">
                                <?php foreach (['draft', 'active', 'paused', 'completed'] as $st): ?>
                                    <option value="<?= $st ?>" <?= ($editing['status'] ?? 'active') === $st ? 'selected' : '' ?>><?= ucfirst($st) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="am-form-label">Ad Copy / Notes</label>
                        <textarea name="notes" rows="2" class="form-control" placeholder="Campaign notes or primary ad copy..."><?= e($editing['notes'] ?? '') ?></textarea>
                    </div>
                    <button type="submit" class="btn btn-purple w-100">
                        <i class="bi bi-save me-2"></i><?= $editing ? 'Update Campaign' : 'Save Campaign' ?>
                    </button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-7">
        <div class="am-card mb-4">
            <div class="am-card-header"><span class="am-card-title">Add Ad Set to Campaign</span></div>
            <div class="am-card-body">
                <?php if (empty($campaigns)): ?>
                    <p class="text-muted small mb-0">Create a campaign first to configure Ad Sets, target audiences, and placements.</p>
                <?php else: ?>
                <form method="POST" class="row g-2">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="save_adset">
                    <div class="col-md-4">
                        <select name="campaign_id" class="form-select" required>
                            <?php foreach ($campaigns as $c): ?>
                                <option value="<?= (int) $c['id'] ?>"><?= e($c['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <input type="text" name="adset_name" class="form-control" placeholder="Ad Set Name" required>
                    </div>
                    <div class="col-md-4">
                        <input type="number" name="daily_budget" class="form-control" placeholder="Daily Budget" value="1500">
                    </div>
                    <div class="col-md-6">
                        <input type="text" name="audience" class="form-control" placeholder="Target Audience (e.g. Age 25-45, Lahore)">
                    </div>
                    <div class="col-md-4">
                        <input type="text" name="placement" class="form-control" placeholder="Placements (Feed, Reels)" value="Instagram & FB Feed">
                    </div>
                    <div class="col-md-2">
                        <button type="submit" class="btn btn-outline-purple w-100">Add</button>
                    </div>
                </form>
                <?php endif; ?>
            </div>
        </div>

        <div class="am-card">
            <div class="am-card-header"><span class="am-card-title">Your Campaigns (<?= count($campaigns) ?>)</span></div>
            <div class="table-responsive">
                <table class="am-table">
                    <thead>
                        <tr><th>Name</th><th>Platform</th><th>Budget</th><th>Status</th><th>Actions</th></tr>
                    </thead>
                    <tbody>
                        <?php if (empty($campaigns)): ?>
                        <tr><td colspan="5" class="text-center text-muted py-4">No campaigns created yet.</td></tr>
                        <?php else: foreach ($campaigns as $c): ?>
                        <tr>
                            <td>
                                <div class="fw-semibold"><?= e($c['name']) ?></div>
                                <div class="small text-muted"><?= e($c['business_name'] ?? 'No business linked') ?> &bull; <?= ucfirst(e($c['objective'])) ?></div>
                            </td>
                            <td class="text-uppercase small fw-bold"><?= e($c['platform']) ?></td>
                            <td><?= formatMoney((float) $c['budget']) ?></td>
                            <td><span class="am-badge-status am-status-<?= e($c['status']) ?>"><?= ucfirst(e($c['status'])) ?></span></td>
                            <td>
                                <a href="?edit=<?= (int) $c['id'] ?>" class="btn btn-sm btn-outline-purple"><i class="bi bi-pencil"></i></a>
                                <form method="POST" class="d-inline" onsubmit="return confirm('Delete this campaign?');">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="delete_campaign">
                                    <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php if (!empty($adSets)): ?>
<div class="am-card">
    <div class="am-card-header"><span class="am-card-title">Configured Ad Sets (<?= count($adSets) ?>)</span></div>
    <div class="table-responsive">
        <table class="am-table">
            <thead><tr><th>Ad Set</th><th>Campaign</th><th>Target Audience</th><th>Placement</th><th>Daily Budget</th></tr></thead>
            <tbody>
                <?php foreach ($adSets as $as): ?>
                <tr>
                    <td class="fw-semibold"><?= e($as['name']) ?></td>
                    <td><?= e($as['campaign_name']) ?></td>
                    <td class="small"><?= e($as['audience']) ?></td>
                    <td class="small"><?= e($as['placement']) ?></td>
                    <td><?= formatMoney((float) $as['daily_budget']) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<?php renderFooter(); ?>
