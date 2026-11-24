<?php
/**
 * AdMindAI - AI Keyword Generator & Manager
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
        redirect('/dashboard/keywords.php');
    }
    $act = $_POST['action'] ?? '';
    if ($act === 'add_manual') {
        $kw   = sanitize($_POST['keyword'] ?? '', 255);
        $type = sanitize($_POST['type'] ?? 'broad', 20);
        $cat  = sanitize($_POST['category'] ?? 'Custom', 100);
        if ($kw !== '') {
            dbInsert('keywords', [
                'user_id'    => $userId,
                'keyword'    => $kw,
                'type'       => $type,
                'category'   => $cat,
                'est_volume' => 'Manual Entry',
                'is_saved'   => 1,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
            setFlash('success', 'Keyword added.');
        }
    } elseif ($act === 'delete' && !empty($_POST['id'])) {
        dbQuery("DELETE FROM keywords WHERE id = ? AND user_id = ?", [(int) $_POST['id'], $userId]);
        setFlash('success', 'Keyword removed.');
    }
    redirect('/dashboard/keywords.php');
}

$keywords = dbFetchAll("SELECT * FROM keywords WHERE user_id = ? ORDER BY id DESC", [$userId]);
$business = dbFetch("SELECT * FROM businesses WHERE user_id = ? ORDER BY id DESC LIMIT 1", [$userId]);

renderHeader('AI Keyword Generator', 'keywords');
?>

<div class="alert alert-warning d-flex align-items-center gap-2 mb-4 py-2 small">
    <i class="bi bi-exclamation-circle-fill"></i>
    <span><strong>Note:</strong> AI-generated keywords do not include verified live search volume or CPC unless connected to an authorized Google Ads Keyword Planner API.</span>
</div>

<div class="row g-4">
    <div class="col-lg-4">
        <div class="am-card mb-4">
            <div class="am-card-header">
                <span class="am-card-title"><i class="bi bi-stars text-purple me-2"></i>Generate with AI</span>
            </div>
            <div class="am-card-body">
                <form id="kwAiForm">
                    <div class="mb-3">
                        <label class="am-form-label">Product / Service Topic *</label>
                        <input type="text" name="topic" class="form-control" required
                               value="<?= e($business['products_services'] ?? '') ?>" placeholder="e.g., Garden Landscaping Dubai">
                    </div>
                    <div class="mb-3">
                        <label class="am-form-label">Target Location</label>
                        <input type="text" name="location" class="form-control"
                               value="<?= e($business['location'] ?? 'Pakistan') ?>">
                    </div>
                    <button type="submit" id="kwBtn" class="btn btn-purple w-100">
                        <i class="bi bi-search me-2"></i>Generate Keywords
                    </button>
                </form>
            </div>
        </div>

        <div class="am-card">
            <div class="am-card-header"><span class="am-card-title">Add Keyword Manually</span></div>
            <div class="am-card-body">
                <form method="POST">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="add_manual">
                    <div class="mb-2">
                        <input type="text" name="keyword" class="form-control" placeholder="Enter keyword..." required>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <select name="type" class="form-select">
                                <option value="broad">Broad</option>
                                <option value="exact">Exact</option>
                                <option value="phrase">Phrase</option>
                                <option value="longtail">Long-Tail</option>
                                <option value="negative">Negative</option>
                            </select>
                        </div>
                        <div class="col-6">
                            <input type="text" name="category" class="form-control" placeholder="Category" value="Custom">
                        </div>
                    </div>
                    <button type="submit" class="btn btn-outline-purple w-100 btn-sm">Add Keyword</button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="am-card">
            <div class="am-card-header">
                <span class="am-card-title">Saved Keywords (<?= count($keywords) ?>)</span>
            </div>
            <div class="table-responsive">
                <table class="am-table">
                    <thead>
                        <tr>
                            <th>Keyword</th>
                            <th>Category</th>
                            <th>Match Type</th>
                            <th>Data Source</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($keywords)): ?>
                        <tr><td colspan="5" class="text-center text-muted py-4">No keywords saved yet. Generate keywords using AI on the left.</td></tr>
                        <?php else: foreach ($keywords as $k): ?>
                        <tr>
                            <td class="fw-semibold"><?= e($k['keyword']) ?></td>
                            <td><?= e($k['category'] ?? 'General') ?></td>
                            <td>
                                <span class="am-badge-status <?= $k['type'] === 'negative' ? 'am-status-archived' : 'am-status-active' ?>">
                                    <?= ucfirst(e($k['type'])) ?>
                                </span>
                            </td>
                            <td class="small text-muted"><?= e($k['est_volume'] ?? 'AI Estimate') ?></td>
                            <td>
                                <form method="POST" class="d-inline">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= (int) $k['id'] ?>">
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

<script>
document.getElementById('kwAiForm').addEventListener('submit', async function(e) {
    e.preventDefault();
    const btn = document.getElementById('kwBtn');
    setLoading(btn, true);
    const data = Object.fromEntries(new FormData(this).entries());
    const res  = await amFetch('<?= APP_URL ?>/api/ai_keywords.php', data);
    setLoading(btn, false);
    if (res.success) {
        showToast(res.saved + ' keywords generated and saved!', 'success');
        setTimeout(() => location.reload(), 900);
    } else {
        showToast(res.error || 'Failed to generate keywords', 'danger');
    }
});
</script>

<?php renderFooter(); ?>
