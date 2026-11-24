<?php
/**
 * AdMindAI - Shared Dashboard Layout (Sidebar + Topbar + Footer)
 */

function renderHeader(string $pageTitle = 'Dashboard', string $activeNav = 'dashboard'): void {
    $user = getCurrentUser();
    $userName = $user ? e($user['full_name']) : 'User';
    $userRole = $user ? e($user['role']) : 'user';
    $initials = strtoupper(substr($userName, 0, 1));
    $csrf = csrfToken();
    $base = APP_URL;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= e($csrf) ?>">
    <title><?= e($pageTitle) ?> – <?= APP_NAME ?></title>
    <link rel="icon" href="<?= $base ?>/assets/img/favicon.svg" type="image/svg+xml">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?= $base ?>/assets/css/main.css" rel="stylesheet">
</head>
<body>
<div class="am-layout">
    <!-- Sidebar -->
    <aside class="am-sidebar" id="amSidebar">
        <div class="am-sidebar-brand">
            <img src="<?= $base ?>/assets/img/logo-icon.svg" alt="AdMindAI" width="32" height="32">
            <span class="am-sidebar-brand-text">AdMind<span class="text-purple">AI</span></span>
        </div>

        <nav class="am-sidebar-nav">
            <div class="am-sidebar-section">Overview</div>
            <a href="<?= $base ?>/dashboard/index.php" class="am-nav-link <?= $activeNav === 'dashboard' ? 'active' : '' ?>">
                <i class="bi bi-grid-1x2-fill"></i> Dashboard
            </a>
            <a href="<?= $base ?>/dashboard/business.php" class="am-nav-link <?= $activeNav === 'business' ? 'active' : '' ?>">
                <i class="bi bi-building"></i> Business Profile
            </a>

            <div class="am-sidebar-section">AI Studio</div>
            <a href="<?= $base ?>/dashboard/strategy.php" class="am-nav-link <?= $activeNav === 'strategy' ? 'active' : '' ?>">
                <i class="bi bi-lightbulb"></i> AI Strategy
            </a>
            <a href="<?= $base ?>/dashboard/keywords.php" class="am-nav-link <?= $activeNav === 'keywords' ? 'active' : '' ?>">
                <i class="bi bi-search"></i> AI Keywords
            </a>
            <a href="<?= $base ?>/dashboard/adcopy.php" class="am-nav-link <?= $activeNav === 'adcopy' ? 'active' : '' ?>">
                <i class="bi bi-stars"></i> Ad Copy Generator
            </a>

            <div class="am-sidebar-section">Campaigns</div>
            <a href="<?= $base ?>/dashboard/campaigns.php" class="am-nav-link <?= $activeNav === 'campaigns' ? 'active' : '' ?>">
                <i class="bi bi-megaphone"></i> Campaigns &amp; Ad Sets
            </a>
            <a href="<?= $base ?>/dashboard/optimization.php" class="am-nav-link <?= $activeNav === 'optimization' ? 'active' : '' ?>">
                <i class="bi bi-robot"></i> AI Optimization
            </a>
            <a href="<?= $base ?>/dashboard/integrations.php" class="am-nav-link <?= $activeNav === 'integrations' ? 'active' : '' ?>">
                <i class="bi bi-plug"></i> API Integrations
            </a>

            <?php if ($userRole === 'admin'): ?>
            <div class="am-sidebar-section">Administration</div>
            <a href="<?= $base ?>/admin/index.php" class="am-nav-link <?= $activeNav === 'admin' ? 'active' : '' ?>">
                <i class="bi bi-shield-lock"></i> Admin Panel
            </a>
            <?php endif; ?>
        </nav>

        <div class="am-sidebar-footer">
            <div class="d-flex align-items-center justify-content-between mb-2">
                <div class="d-flex align-items-center gap-2 text-white">
                    <div class="rounded-circle bg-purple d-flex align-items-center justify-content-center fw-bold" style="width:32px;height:32px;font-size:.85rem;">
                        <?= $initials ?>
                    </div>
                    <div style="line-height:1.2;">
                        <div class="small fw-semibold"><?= $userName ?></div>
                        <div class="text-white-50" style="font-size:.7rem;"><?= ucfirst($userRole) ?></div>
                    </div>
                </div>
                <a href="<?= $base ?>/auth/logout.php" class="btn btn-sm btn-outline-light border-0" title="Logout">
                    <i class="bi bi-box-arrow-right"></i>
                </a>
            </div>
            <a href="<?= INSTAGRAM_URL ?>" target="_blank" rel="noopener" class="d-block text-white-50 text-decoration-none small mt-1">
                <i class="bi bi-instagram me-1"></i> @adpilotaiofficial
            </a>
        </div>
    </aside>

    <!-- Main Content Wrapper -->
    <div class="am-main">
        <header class="am-topbar">
            <div class="d-flex align-items-center gap-3">
                <button class="btn btn-sm btn-outline-secondary d-lg-none" id="sidebarToggle" type="button">
                    <i class="bi bi-list fs-5"></i>
                </button>
                <span class="am-topbar-title"><?= e($pageTitle) ?></span>
            </div>
            <div class="d-flex align-items-center gap-2">
                <span class="am-demo-badge" title="Meta &amp; Google Ads run in Demo Mode unless verified API credentials are connected">
                    <i class="bi bi-info-circle"></i> Demo Mode
                </span>
                <a href="<?= $base ?>/dashboard/campaigns.php?action=new" class="btn btn-purple btn-sm">
                    <i class="bi bi-plus-lg me-1"></i>New Campaign
                </a>
            </div>
        </header>

        <main class="am-content flex-grow-1">
            <?= renderFlash() ?>
<?php
}

function renderFooter(): void {
?>
        </main>
        <footer class="px-4 py-3 border-top bg-white d-flex justify-content-between align-items-center flex-wrap gap-2 small text-muted">
            <span>&copy; <?= date('Y') ?> <?= APP_NAME ?> – <?= APP_TAGLINE ?></span>
            <span>Developed by <strong>Waqas Anwar</strong> &nbsp;|&nbsp;
                <a href="<?= INSTAGRAM_URL ?>" target="_blank" rel="noopener" class="text-purple text-decoration-none">
                    <i class="bi bi-instagram"></i> Instagram
                </a>
            </span>
        </footer>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script src="<?= APP_URL ?>/assets/js/main.js"></script>
</body>
</html>
<?php
}
