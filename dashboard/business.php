<?php
/**
 * AdMindAI - Business Information Management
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
        redirect('/dashboard/business.php');
    }

    $action = $_POST['action'] ?? 'save';
    if ($action === 'delete' && !empty($_POST['id'])) {
        $delId = (int) $_POST['id'];
        dbQuery("DELETE FROM businesses WHERE id = ? AND user_id = ?", [$delId, $userId]);
        logActivity($userId, 'business_deleted', "Deleted business ID {$delId}");
        setFlash('success', 'Business profile deleted.');
        redirect('/dashboard/business.php');
    }

    $name     = sanitize($_POST['business_name']     ?? '', 200);
    $industry = sanitize($_POST['industry']          ?? '', 100);
    $location = sanitize($_POST['location']          ?? '', 200);
    $website  = sanitize($_POST['website_url']       ?? '', 500);
    $products = sanitize($_POST['products_services'] ?? '', 1500);
    $audience = sanitize($_POST['target_audience']   ?? '', 1000);
    $goals    = sanitize($_POST['marketing_goals']   ?? '', 1000);
    $budget   = max(0, (float) ($_POST['monthly_budget'] ?? 0));
    $currency = sanitize($_POST['currency']          ?? 'PKR', 10);
    $editId   = !empty($_POST['id']) ? (int) $_POST['id'] : null;

    if (!$name) {
        setFlash('error', 'Business Name is required.');
        redirect('/dashboard/business.php');
    }
    if ($website && !filter_var($website, FILTER_VALIDATE_URL)) {
        setFlash('error', 'Please enter a valid Website URL (including https://).');
        redirect('/dashboard/business.php');
    }

    $data = [
        'business_name'     => $name,
        'industry'          => $industry,
        'location'          => $location,
        'website_url'       => $website,
        'products_services' => $products,
        'target_audience'   => $audience,
        'marketing_goals'   => $goals,
        'monthly_budget'    => $budget,
        'currency'          => $currency,
    ];

    if ($editId) {
        dbUpdate('businesses', $data, 'id = ? AND user_id = ?', [$editId, $userId]);
        logActivity($userId, 'business_updated', "Updated business: {$name}");
        setFlash('success', 'Business profile updated!');
    } else {
        $data['user_id']    = $userId;
        $data['created_at'] = date('Y-m-d H:i:s');
        dbInsert('businesses', $data);
        logActivity($userId, 'business_created', "Created business: {$name}");
        setFlash('success', 'Business profile saved to database!');
    }
    redirect('/dashboard/business.php');
}

$businesses = dbFetchAll("SELECT * FROM businesses WHERE user_id = ? ORDER BY id DESC", [$userId]);
$editing    = null;
if (!empty($_GET['edit'])) {
    $editing = dbFetch("SELECT * FROM businesses WHERE id = ? AND user_id = ?", [(int) $_GET['edit'], $userId]);
}

renderHeader('Business Profile', 'business');
?>

<div class="row g-4">
    <div class="col-lg-7">
        <div class="am-card">
            <div class="am-card-header">
                <span class="am-card-title"><?= $editing ? 'Edit Business Profile' : 'Add Business Profile' ?></span>
                <?php if ($editing): ?>
                    <a href="business.php" class="btn btn-sm btn-outline-secondary">Cancel Edit</a>
                <?php endif; ?>
            </div>
            <div class="am-card-body">
                <form method="POST" action="">
                    <?= csrfField() ?>
                    <?php if ($editing): ?>
                        <input type="hidden" name="id" value="<?= (int) $editing['id'] ?>">
                    <?php endif; ?>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="am-form-label">Business Name *</label>
                            <input type="text" name="business_name" class="form-control" required
                                   value="<?= e($editing['business_name'] ?? '') ?>" placeholder="e.g., GreenScape Landscaping">
                        </div>
                        <div class="col-md-6">
                            <label class="am-form-label">Industry</label>
                            <input type="text" name="industry" class="form-control"
                                   value="<?= e($editing['industry'] ?? '') ?>" placeholder="e.g., E-Commerce, Real Estate, SaaS">
                        </div>
                        <div class="col-md-6">
                            <label class="am-form-label">Business Location</label>
                            <input type="text" name="location" class="form-control"
                                   value="<?= e($editing['location'] ?? '') ?>" placeholder="e.g., Lahore, Pakistan / Dubai, UAE">
                        </div>
                        <div class="col-md-6">
                            <label class="am-form-label">Website URL</label>
                            <input type="url" name="website_url" class="form-control"
                                   value="<?= e($editing['website_url'] ?? '') ?>" placeholder="https://example.com">
                        </div>
                        <div class="col-12">
                            <label class="am-form-label">Products &amp; Services</label>
                            <textarea name="products_services" rows="3" class="form-control"
                                      placeholder="Describe your main products or services..."><?= e($editing['products_services'] ?? '') ?></textarea>
                        </div>
                        <div class="col-12">
                            <label class="am-form-label">Target Audience</label>
                            <textarea name="target_audience" rows="2" class="form-control"
                                      placeholder="Age, gender, interests, income level, location..."><?= e($editing['target_audience'] ?? '') ?></textarea>
                        </div>
                        <div class="col-12">
                            <label class="am-form-label">Marketing Objectives</label>
                            <input type="text" name="marketing_goals" class="form-control"
                                   value="<?= e($editing['marketing_goals'] ?? '') ?>" placeholder="e.g., Lead Generation, Online Sales, Brand Awareness">
                        </div>
                        <div class="col-md-8">
                            <label class="am-form-label">Monthly Advertising Budget</label>
                            <input type="number" step="0.01" min="0" name="monthly_budget" class="form-control"
                                   value="<?= e((string) ($editing['monthly_budget'] ?? '50000')) ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="am-form-label">Currency</label>
                            <select name="currency" class="form-select">
                                <?php foreach (['PKR', 'USD', 'AED', 'GBP', 'EUR'] as $cur): ?>
                                    <option value="<?= $cur ?>" <?= ($editing['currency'] ?? 'PKR') === $cur ? 'selected' : '' ?>><?= $cur ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12">
                            <button type="submit" class="btn btn-purple px-4">
                                <i class="bi bi-save me-2"></i><?= $editing ? 'Update Business' : 'Save Business Profile' ?>
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="am-card">
            <div class="am-card-header">
                <span class="am-card-title">Saved Businesses (<?= count($businesses) ?>)</span>
            </div>
            <div class="am-card-body">
                <?php if (empty($businesses)): ?>
                    <div class="am-empty py-4">
                        <i class="bi bi-building"></i>
                        <p class="mt-2 mb-0">No business profiles saved yet.</p>
                    </div>
                <?php else: foreach ($businesses as $b): ?>
                    <div class="border rounded p-3 mb-3">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <h6 class="fw-bold mb-1"><?= e($b['business_name']) ?></h6>
                                <div class="small text-muted"><?= e($b['industry'] ?: 'General') ?> &bull; <?= e($b['location'] ?: 'N/A') ?></div>
                                <div class="small fw-semibold text-purple mt-1">
                                    Budget: <?= e($b['currency']) ?> <?= number_format((float) $b['monthly_budget']) ?>/mo
                                </div>
                            </div>
                            <div class="d-flex gap-1">
                                <a href="?edit=<?= (int) $b['id'] ?>" class="btn btn-sm btn-outline-purple"><i class="bi bi-pencil"></i></a>
                                <form method="POST" onsubmit="return confirm('Delete this business profile?');">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= (int) $b['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
                                </form>
                            </div>
                        </div>
                    </div>
                <?php endforeach; endif; ?>
            </div>
        </div>
    </div>
</div>

<?php renderFooter(); ?>
