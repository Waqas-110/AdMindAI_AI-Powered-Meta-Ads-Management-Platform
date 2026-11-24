<?php
/**
 * AdMindAI - Advertisement Content Generator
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
        redirect('/dashboard/adcopy.php');
    }
    $act = $_POST['action'] ?? '';
    if ($act === 'save_ad') {
        dbInsert('advertisements', [
            'user_id'      => $userId,
            'campaign_id'  => !empty($_POST['campaign_id']) ? (int) $_POST['campaign_id'] : null,
            'headline'     => sanitize($_POST['headline'] ?? '', 255),
            'primary_text' => sanitize($_POST['primary_text'] ?? '', 1500),
            'description'  => sanitize($_POST['description'] ?? '', 500),
            'cta'          => sanitize($_POST['cta'] ?? 'Learn More', 100),
            'created_at'   => date('Y-m-d H:i:s'),
        ]);
        logActivity($userId, 'adcopy_saved', 'Saved advertisement copy');
        setFlash('success', 'Ad copy saved to your library!');
    } elseif ($act === 'delete' && !empty($_POST['id'])) {
        dbQuery("DELETE FROM advertisements WHERE id = ? AND user_id = ?", [(int) $_POST['id'], $userId]);
        setFlash('success', 'Ad copy deleted.');
    }
    redirect('/dashboard/adcopy.php');
}

$ads       = dbFetchAll("SELECT * FROM advertisements WHERE user_id = ? ORDER BY id DESC", [$userId]);
$campaigns = dbFetchAll("SELECT id, name FROM campaigns WHERE user_id = ?", [$userId]);
$business  = dbFetch("SELECT * FROM businesses WHERE user_id = ? ORDER BY id DESC LIMIT 1", [$userId]);

renderHeader('Ad Copy Generator', 'adcopy');
?>

<div class="row g-4">
    <div class="col-lg-5">
        <div class="am-card">
            <div class="am-card-header">
                <span class="am-card-title"><i class="bi bi-stars text-purple me-2"></i>AI Ad Copy Studio</span>
                <span class="am-ai-label">Groq AI</span>
            </div>
            <div class="am-card-body">
                <form id="adcopyForm">
                    <div class="mb-3">
                        <label class="am-form-label">Product / Offer *</label>
                        <textarea name="product" rows="3" class="form-control" required
                                  placeholder="Describe what you are promoting..."><?= e($business['products_services'] ?? '') ?></textarea>
                    </div>
                    <div class="mb-3">
                        <label class="am-form-label">Target Audience</label>
                        <input type="text" name="audience" class="form-control"
                               value="<?= e($business['target_audience'] ?? 'Homeowners & Business Owners') ?>">
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="am-form-label">Platform</label>
                            <select name="platform" class="form-select">
                                <option>Meta Ads (FB/IG)</option>
                                <option>Google Search Ads</option>
                                <option>TikTok Ads</option>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="am-form-label">Tone</label>
                            <select name="tone" class="form-select">
                                <option>Professional &amp; Persuasive</option>
                                <option>Urgent &amp; Action-Oriented</option>
                                <option>Friendly &amp; Conversational</option>
                            </select>
                        </div>
                    </div>
                    <button type="submit" id="adcopyBtn" class="btn btn-purple w-100">
                        <i class="bi bi-magic me-2"></i>Generate 3 Ad Variations
                    </button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-7">
        <div id="variationsContainer" class="mb-4"></div>

        <div class="am-card">
            <div class="am-card-header"><span class="am-card-title">Saved Ad Copy Library (<?= count($ads) ?>)</span></div>
            <div class="am-card-body">
                <?php if (empty($ads)): ?>
                    <div class="am-empty py-3">
                        <i class="bi bi-megaphone"></i>
                        <p class="mt-2 mb-0">No saved ads yet. Generate variations on the left and save your favorites.</p>
                    </div>
                <?php else: foreach ($ads as $ad): ?>
                    <div class="border rounded p-3 mb-3">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <div class="fw-bold text-purple"><?= e($ad['headline']) ?></div>
                                <p class="small my-1"><?= e($ad['primary_text']) ?></p>
                                <div class="small text-muted"><?= e($ad['description']) ?> &bull; <span class="badge bg-secondary"><?= e($ad['cta']) ?></span></div>
                            </div>
                            <form method="POST">
                                <?= csrfField() ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= (int) $ad['id'] ?>">
                                <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; endif; ?>
            </div>
        </div>
    </div>
</div>

<script>
const csrfVal = document.querySelector('meta[name="csrf-token"]')?.content || '';
document.getElementById('adcopyForm').addEventListener('submit', async function(e) {
    e.preventDefault();
    const btn = document.getElementById('adcopyBtn');
    const box = document.getElementById('variationsContainer');
    setLoading(btn, true);
    box.innerHTML = '<div class="alert alert-info">Generating high-converting ad copy variations...</div>';

    const data = Object.fromEntries(new FormData(this).entries());
    const res  = await amFetch('<?= APP_URL ?>/api/ai_adcopy.php', data);
    setLoading(btn, false);

    if (res.success && Array.isArray(res.variations)) {
        box.innerHTML = res.variations.map((v, i) => `
            <div class="am-card mb-3">
                <div class="am-card-header">
                    <span class="am-card-title">Variation #${i + 1} (Editable)</span>
                    <span class="am-ai-label">AI Draft</span>
                </div>
                <form method="POST" class="am-card-body">
                    <input type="hidden" name="csrf_token" value="${escHtml(csrfVal)}">
                    <input type="hidden" name="action" value="save_ad">
                    <div class="mb-2">
                        <label class="small fw-bold">Headline</label>
                        <input type="text" name="headline" class="form-control form-control-sm" value="${escHtml(v.headline || '')}">
                    </div>
                    <div class="mb-2">
                        <label class="small fw-bold">Primary Text</label>
                        <textarea name="primary_text" rows="2" class="form-control form-control-sm">${escHtml(v.primary_text || '')}</textarea>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-8">
                            <label class="small fw-bold">Description</label>
                            <input type="text" name="description" class="form-control form-control-sm" value="${escHtml(v.description || '')}">
                        </div>
                        <div class="col-4">
                            <label class="small fw-bold">CTA</label>
                            <input type="text" name="cta" class="form-control form-control-sm" value="${escHtml(v.cta || 'Learn More')}">
                        </div>
                    </div>
                    <button type="submit" class="btn btn-sm btn-purple"><i class="bi bi-bookmark-plus me-1"></i>Save to Library</button>
                </form>
            </div>
        `).join('');
        showToast('3 Ad Copy variations generated!', 'success');
    } else {
        box.innerHTML = `<div class="alert alert-danger">${escHtml(res.error || 'Error generating ad copy')}</div>`;
    }
});
</script>

<?php renderFooter(); ?>
