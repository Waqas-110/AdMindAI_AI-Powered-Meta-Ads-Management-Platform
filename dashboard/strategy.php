<?php
/**
 * AdMindAI - AI Marketing Strategy Generator
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/layout.php';

startSecureSession();
setSecurityHeaders();
requireLogin();

$userId     = (int) $_SESSION['user_id'];
$businesses = dbFetchAll("SELECT * FROM businesses WHERE user_id = ? ORDER BY id DESC", [$userId]);
$strategies = dbFetchAll("SELECT s.*, b.business_name FROM ai_strategies s LEFT JOIN businesses b ON s.business_id = b.id WHERE s.user_id = ? AND s.type = 'marketing' ORDER BY s.id DESC LIMIT 5", [$userId]);

renderHeader('AI Marketing Strategy', 'strategy');
?>

<div class="row g-4">
    <div class="col-lg-5">
        <div class="am-card">
            <div class="am-card-header">
                <span class="am-card-title"><i class="bi bi-lightbulb-fill text-purple me-2"></i>Strategy Generator</span>
                <span class="am-ai-label">Groq AI</span>
            </div>
            <div class="am-card-body">
                <form id="strategyForm">
                    <?php if (!empty($businesses)): ?>
                    <div class="mb-3">
                        <label class="am-form-label">Select Saved Business</label>
                        <select id="bizSelect" name="business_id" class="form-select">
                            <?php foreach ($businesses as $b): ?>
                                <option value="<?= (int) $b['id'] ?>"
                                        data-name="<?= e($b['business_name']) ?>"
                                        data-industry="<?= e($b['industry'] ?? '') ?>"
                                        data-location="<?= e($b['location'] ?? '') ?>"
                                        data-products="<?= e($b['products_services'] ?? '') ?>"
                                        data-audience="<?= e($b['target_audience'] ?? '') ?>"
                                        data-goals="<?= e($b['marketing_goals'] ?? '') ?>"
                                        data-budget="<?= e((string) $b['monthly_budget']) ?>"
                                        data-currency="<?= e($b['currency']) ?>">
                                    <?= e($b['business_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php endif; ?>

                    <div class="mb-3">
                        <label class="am-form-label">Business Name *</label>
                        <input type="text" id="s_name" name="business_name" class="form-control" required
                               value="<?= e($businesses[0]['business_name'] ?? '') ?>">
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="am-form-label">Industry</label>
                            <input type="text" id="s_industry" name="industry" class="form-control"
                                   value="<?= e($businesses[0]['industry'] ?? '') ?>">
                        </div>
                        <div class="col-6">
                            <label class="am-form-label">Location</label>
                            <input type="text" id="s_location" name="location" class="form-control"
                                   value="<?= e($businesses[0]['location'] ?? '') ?>">
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="am-form-label">Products &amp; Services *</label>
                        <textarea id="s_products" name="products" rows="3" class="form-control" required><?= e($businesses[0]['products_services'] ?? '') ?></textarea>
                    </div>
                    <div class="mb-3">
                        <label class="am-form-label">Target Audience</label>
                        <input type="text" id="s_audience" name="audience" class="form-control"
                               value="<?= e($businesses[0]['target_audience'] ?? '') ?>">
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="am-form-label">Objectives</label>
                            <input type="text" id="s_goals" name="goals" class="form-control"
                                   value="<?= e($businesses[0]['marketing_goals'] ?? 'Lead Generation') ?>">
                        </div>
                        <div class="col-6">
                            <label class="am-form-label">Monthly Budget</label>
                            <input type="number" id="s_budget" name="budget" class="form-control"
                                   value="<?= e((string) ($businesses[0]['monthly_budget'] ?? '50000')) ?>">
                        </div>
                    </div>
                    <button type="submit" id="genStrategyBtn" class="btn btn-purple w-100">
                        <i class="bi bi-stars me-2"></i>Generate AI Strategy
                    </button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-7">
        <div class="am-card mb-4">
            <div class="am-card-header">
                <span class="am-card-title">Generated Strategy</span>
                <span class="am-demo-badge"><i class="bi bi-info-circle"></i> AI Estimates (Unverified Market Data)</span>
            </div>
            <div class="am-card-body">
                <div id="strategyOutput" class="am-ai-output">
                    <?= !empty($strategies[0]) ? e($strategies[0]['strategy']) : 'Fill out your business details and click "Generate AI Strategy" to receive a customized marketing plan.' ?>
                </div>
            </div>
        </div>

        <?php if (count($strategies) > 1): ?>
        <div class="am-card">
            <div class="am-card-header"><span class="am-card-title">Previous Strategies</span></div>
            <div class="am-card-body">
                <?php foreach (array_slice($strategies, 1) as $st): ?>
                    <div class="border-bottom pb-2 mb-2">
                        <div class="small fw-bold"><?= e($st['business_name'] ?? 'Business') ?> &bull; <span class="text-muted"><?= timeAgo($st['created_at']) ?></span></div>
                        <div class="small text-muted text-truncate"><?= e(substr($st['strategy'], 0, 140)) ?>...</div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<script>
document.getElementById('bizSelect')?.addEventListener('change', function() {
    const opt = this.options[this.selectedIndex];
    document.getElementById('s_name').value     = opt.dataset.name || '';
    document.getElementById('s_industry').value = opt.dataset.industry || '';
    document.getElementById('s_location').value = opt.dataset.location || '';
    document.getElementById('s_products').value = opt.dataset.products || '';
    document.getElementById('s_audience').value = opt.dataset.audience || '';
    document.getElementById('s_goals').value    = opt.dataset.goals || '';
    document.getElementById('s_budget').value   = opt.dataset.budget || '0';
});

document.getElementById('strategyForm').addEventListener('submit', async function(e) {
    e.preventDefault();
    const btn = document.getElementById('genStrategyBtn');
    const out = document.getElementById('strategyOutput');
    setLoading(btn, true);
    out.textContent = 'Analyzing your business and generating AI strategy...';

    const data = Object.fromEntries(new FormData(this).entries());
    const res  = await amFetch('<?= APP_URL ?>/api/ai_strategy.php', data);
    setLoading(btn, false);

    if (res.success) {
        out.textContent = res.strategy;
        showToast('AI Strategy generated and saved!', 'success');
    } else {
        out.textContent = res.error || 'Failed to generate strategy.';
        showToast(res.error || 'Error generating strategy', 'danger');
    }
});
</script>

<?php renderFooter(); ?>
