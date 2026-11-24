<?php
/**
 * AdMindAI - API Integrations & Verification Status
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/layout.php';

startSecureSession();
setSecurityHeaders();
requireLogin();

renderHeader('API Integrations', 'integrations');
?>

<div class="alert alert-warning mb-4">
    <i class="bi bi-exclamation-triangle-fill me-2"></i>
    <strong>Transparency Notice:</strong> Meta Marketing API and Google Ads API require OAuth app review and verified ad account permissions for live campaign publishing. Until verified credentials are configured, these integrations operate in <strong>Demonstration Mode</strong>.
</div>

<div class="row g-4">
    <div class="col-md-4">
        <div class="am-card h-100">
            <div class="am-card-header">
                <span class="am-card-title"><i class="bi bi-cpu text-purple me-2"></i>Groq LLM AI API</span>
                <span class="am-badge-status am-status-active">Connected</span>
            </div>
            <div class="am-card-body small">
                <p>Powers Strategy Generator, Keyword Generator, Ad Copy Studio, and Optimization Auditor.</p>
                <ul class="list-unstyled text-muted mb-0">
                    <li><strong>Model:</strong> <?= e(GROQ_MODEL) ?></li>
                    <li><strong>Fallback:</strong> <?= e(GROQ_FALLBACK) ?></li>
                    <li><strong>Key Security:</strong> Server-side PHP cURL only</li>
                </ul>
            </div>
        </div>
    </div>

    <div class="col-md-4">
        <div class="am-card h-100">
            <div class="am-card-header">
                <span class="am-card-title"><i class="bi bi-meta text-primary me-2"></i>Meta Marketing API</span>
                <span class="am-badge-status am-status-demo">Demo Mode</span>
            </div>
            <div class="am-card-body small">
                <p>Facebook &amp; Instagram campaign sync. Live publishing requires Meta App Review (`ads_management` permission).</p>
                <ul class="list-unstyled text-muted mb-0">
                    <li><strong>Account ID:</strong> <?= e(META_AD_ACCOUNT_ID) ?></li>
                    <li><strong>Status:</strong> Demonstration Mode</li>
                </ul>
            </div>
        </div>
    </div>

    <div class="col-md-4">
        <div class="am-card h-100">
            <div class="am-card-header">
                <span class="am-card-title"><i class="bi bi-google text-danger me-2"></i>Google Ads API</span>
                <span class="am-badge-status am-status-demo">Demo Mode</span>
            </div>
            <div class="am-card-body small">
                <p>Search &amp; Display campaigns. Requires Google Ads Developer Token and OAuth 2.0 client credentials.</p>
                <ul class="list-unstyled text-muted mb-0">
                    <li><strong>OAuth Status:</strong> Not configured</li>
                    <li><strong>Status:</strong> Demonstration Mode</li>
                </ul>
            </div>
        </div>
    </div>
</div>

<?php renderFooter(); ?>
