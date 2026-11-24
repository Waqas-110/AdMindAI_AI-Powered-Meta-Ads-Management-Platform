<?php
/**
 * AdMindAI - Main Dashboard & Campaign Performance Analytics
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
$stats  = getUserStats($userId);

$campaigns = dbFetchAll(
    "SELECT c.*, b.business_name FROM campaigns c LEFT JOIN businesses b ON c.business_id = b.id WHERE c.user_id = ? ORDER BY c.id DESC LIMIT 6",
    [$userId]
);
$business  = dbFetch("SELECT * FROM businesses WHERE user_id = ? ORDER BY id DESC LIMIT 1", [$userId]);
$pendingRecs = dbFetch("SELECT COUNT(*) as cnt FROM ai_recommendations WHERE user_id = ? AND status = 'pending'", [$userId])['cnt'] ?? 0;

// Chart data from user's campaigns (or clearly labeled demo trend if none exist)
$hasRealCampaigns = count($campaigns) > 0;
$chartLabels = [];
$chartSpend  = [];
$chartClicks = [];
foreach (array_reverse($campaigns) as $c) {
    $chartLabels[] = $c['name'];
    $chartSpend[]  = (float) $c['spend'];
    $chartClicks[] = (int) $c['clicks'];
}

renderHeader('Dashboard Overview', 'dashboard');
?>

<?php if (!$business): ?>
<div class="alert alert-info d-flex align-items-center justify-content-between flex-wrap gap-2 mb-4">
    <div>
        <i class="bi bi-building me-2"></i>
        <strong>Welcome to AdMindAI!</strong> Set up your Business Profile first so our AI can generate tailored strategies and ad copy.
    </div>
    <a href="business.php" class="btn btn-sm btn-purple">Setup Business Profile</a>
</div>
<?php endif; ?>

<!-- KPI Cards -->
<div class="row g-3 mb-4">
    <div class="col-6 col-xl-3">
        <div class="am-stat-card">
            <div class="am-stat-icon am-icon-purple"><i class="bi bi-megaphone-fill"></i></div>
            <div>
                <div class="am-stat-value"><?= (int) $stats['total_campaigns'] ?></div>
                <div class="am-stat-title">Total Campaigns (<?= (int) $stats['active_campaigns'] ?> Active)</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="am-stat-card">
            <div class="am-stat-icon am-icon-green"><i class="bi bi-cash-stack"></i></div>
            <div>
                <div class="am-stat-value"><?= formatMoney($stats['total_spend']) ?></div>
                <div class="am-stat-title">Total Ad Spend</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="am-stat-card">
            <div class="am-stat-icon am-icon-blue"><i class="bi bi-eye-fill"></i></div>
            <div>
                <div class="am-stat-value"><?= formatNumber($stats['total_impressions']) ?></div>
                <div class="am-stat-title">Impressions &bull; CTR <?= $stats['ctr'] ?>%</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="am-stat-card">
            <div class="am-stat-icon am-icon-orange"><i class="bi bi-cursor-fill"></i></div>
            <div>
                <div class="am-stat-value"><?= formatNumber($stats['total_clicks']) ?></div>
                <div class="am-stat-title">Clicks &bull; CPC <?= formatMoney($stats['cpc']) ?> &bull; Conv: <?= (int) $stats['total_conversions'] ?></div>
            </div>
        </div>
    </div>
</div>

<!-- Chart + Quick Actions -->
<div class="row g-4 mb-4">
    <div class="col-lg-8">
        <div class="am-card h-100">
            <div class="am-card-header">
                <span class="am-card-title"><i class="bi bi-graph-up me-2 text-purple"></i>Campaign Performance</span>
                <span class="am-demo-badge"><i class="bi bi-info-circle"></i> <?= $hasRealCampaigns ? 'Campaign DB Metrics (Demo/Local)' : 'No Campaign Data Yet' ?></span>
            </div>
            <div class="am-card-body">
                <?php if ($hasRealCampaigns): ?>
                    <canvas id="perfChart" height="120"></canvas>
                <?php else: ?>
                    <div class="am-empty py-4">
                        <i class="bi bi-bar-chart"></i>
                        <p class="mt-2 mb-3">Create your first campaign to see performance analytics here.</p>
                        <a href="campaigns.php?action=new" class="btn btn-purple btn-sm">Create Campaign</a>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="am-card h-100">
            <div class="am-card-header">
                <span class="am-card-title"><i class="bi bi-lightning-charge-fill me-2 text-purple"></i>Quick Actions</span>
            </div>
            <div class="am-card-body d-grid gap-2">
                <a href="strategy.php" class="btn btn-outline-purple text-start">
                    <i class="bi bi-lightbulb me-2"></i>Generate AI Strategy
                </a>
                <a href="keywords.php" class="btn btn-outline-purple text-start">
                    <i class="bi bi-search me-2"></i>Generate AI Keywords
                </a>
                <a href="adcopy.php" class="btn btn-outline-purple text-start">
                    <i class="bi bi-stars me-2"></i>Generate Ad Copy
                </a>
                <a href="optimization.php" class="btn btn-outline-purple text-start d-flex justify-content-between align-items-center">
                    <span><i class="bi bi-robot me-2"></i>AI Optimization</span>
                    <?php if ($pendingRecs > 0): ?>
                        <span class="badge bg-danger rounded-pill"><?= (int) $pendingRecs ?> Pending</span>
                    <?php endif; ?>
                </a>
            </div>
        </div>
    </div>
</div>

<!-- Recent Campaigns Table -->
<div class="am-card">
    <div class="am-card-header">
        <span class="am-card-title">Recent Campaigns</span>
        <a href="campaigns.php" class="btn btn-sm btn-outline-purple">View All</a>
    </div>
    <div class="table-responsive">
        <table class="am-table">
            <thead>
                <tr>
                    <th>Campaign</th>
                    <th>Platform</th>
                    <th>Status</th>
                    <th>Budget</th>
                    <th>Spend</th>
                    <th>Impr.</th>
                    <th>Clicks</th>
                    <th>CTR</th>
                    <th>Data Source</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($campaigns)): ?>
                <tr><td colspan="9" class="text-center text-muted py-4">No campaigns found. <a href="campaigns.php?action=new">Create one now</a>.</td></tr>
                <?php else: foreach ($campaigns as $c):
                    $ctr = $c['impressions'] > 0 ? round(($c['clicks'] / $c['impressions']) * 100, 2) : 0;
                ?>
                <tr>
                    <td class="fw-semibold"><?= e($c['name']) ?></td>
                    <td><span class="text-uppercase small fw-bold"><?= e($c['platform']) ?></span></td>
                    <td><span class="am-badge-status am-status-<?= e($c['status']) ?>"><?= ucfirst(e($c['status'])) ?></span></td>
                    <td><?= formatMoney((float) $c['budget']) ?></td>
                    <td><?= formatMoney((float) $c['spend']) ?></td>
                    <td><?= formatNumber((int) $c['impressions']) ?></td>
                    <td><?= formatNumber((int) $c['clicks']) ?></td>
                    <td><?= $ctr ?>%</td>
                    <td><span class="am-demo-badge"><?= $c['is_demo'] ? 'Simulated/Demo' : 'API Live' ?></span></td>
                </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if ($hasRealCampaigns): ?>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const ctx = document.getElementById('perfChart');
    if (!ctx) return;
    new Chart(ctx, {
        type: 'bar',
        data: {
            labels: <?= json_encode($chartLabels) ?>,
            datasets: [
                {
                    label: 'Spend (PKR)',
                    data: <?= json_encode($chartSpend) ?>,
                    backgroundColor: 'rgba(108, 71, 255, 0.75)',
                    borderRadius: 6
                },
                {
                    label: 'Clicks',
                    data: <?= json_encode($chartClicks) ?>,
                    backgroundColor: 'rgba(16, 185, 129, 0.75)',
                    borderRadius: 6
                }
            ]
        },
        options: { responsive: true, plugins: { legend: { position: 'top' } } }
    });
});
</script>
<?php endif; ?>

<?php renderFooter(); ?>
