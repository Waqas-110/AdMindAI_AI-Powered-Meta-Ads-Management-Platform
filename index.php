<?php
/**
 * AdMindAI - Landing Page
 * Clean, modern SaaS landing page
 */
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

startSecureSession();
setSecurityHeaders();

// If already logged in, redirect to dashboard
if (isLoggedIn()) {
    redirect(isAdmin() ? '/admin/index.php' : '/dashboard/index.php');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="AdMindAI - AI-Powered Digital Marketing Platform. Create, manage and optimize your ad campaigns with artificial intelligence.">
    <title>AdMindAI – Let AI Think. You Profit.</title>
    <link rel="icon" href="assets/img/favicon.svg" type="image/svg+xml">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="assets/css/main.css" rel="stylesheet">
</head>
<body>

<!-- ─── Navbar ─────────────────────────────────────────────────────────────── -->
<nav class="navbar navbar-expand-lg navbar-dark fixed-top am-navbar">
    <div class="container">
        <a class="navbar-brand d-flex align-items-center gap-2" href="index.php">
            <div class="am-logo-icon">
                <svg width="32" height="32" viewBox="0 0 40 40" fill="none">
                    <rect width="40" height="40" rx="10" fill="url(#lg1)"/>
                    <path d="M20 8C13.4 8 8 13.4 8 20s5.4 12 12 12 12-5.4 12-12S26.6 8 20 8zm0 4a4 4 0 110 8 4 4 0 010-8zm0 17c-3.3 0-6.2-1.7-8-4.2.1-2.6 5.4-4 8-4s7.9 1.4 8 4c-1.8 2.5-4.7 4.2-8 4.2z" fill="#fff"/>
                    <path d="M14 20h12M20 14v12" stroke="#fff" stroke-width="1.5" stroke-linecap="round" opacity="0.6"/>
                    <defs>
                        <linearGradient id="lg1" x1="0" y1="0" x2="40" y2="40" gradientUnits="userSpaceOnUse">
                            <stop stop-color="#6C47FF"/>
                            <stop offset="1" stop-color="#A855F7"/>
                        </linearGradient>
                    </defs>
                </svg>
            </div>
            <span class="fw-bold fs-5">AdMind<span class="text-purple">AI</span></span>
        </a>
        <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#navMenu">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="navMenu">
            <ul class="navbar-nav ms-auto me-4 gap-2">
                <li class="nav-item"><a class="nav-link" href="#features">Features</a></li>
                <li class="nav-item"><a class="nav-link" href="#pricing">Pricing</a></li>
                <li class="nav-item"><a class="nav-link" href="#about">About</a></li>
                <li class="nav-item">
                    <a class="nav-link" href="<?= INSTAGRAM_URL ?>" target="_blank" rel="noopener">
                        <i class="bi bi-instagram"></i> Instagram
                    </a>
                </li>
            </ul>
            <div class="d-flex gap-2">
                <a href="auth/login.php"    class="btn btn-outline-light btn-sm px-3">Sign In</a>
                <a href="auth/register.php" class="btn btn-purple btn-sm px-3">Get Started Free</a>
            </div>
        </div>
    </div>
</nav>

<!-- ─── Hero ────────────────────────────────────────────────────────────────── -->
<section class="am-hero d-flex align-items-center min-vh-100">
    <div class="container text-center text-white">
        <div class="am-badge mb-3">
            <i class="bi bi-stars me-1"></i> AI-Powered Marketing Platform
        </div>
        <h1 class="display-3 fw-bold mb-3">
            Let AI Think.<br><span class="text-gradient">You Profit.</span>
        </h1>
        <p class="lead mb-5 opacity-75 mx-auto" style="max-width:600px">
            AdMindAI uses cutting-edge AI to generate marketing strategies, ad copy, keywords,
            and campaign optimizations — all in one powerful SaaS platform.
        </p>
        <div class="d-flex gap-3 justify-content-center flex-wrap">
            <a href="auth/register.php" class="btn btn-purple btn-lg px-5 py-3">
                <i class="bi bi-rocket-takeoff me-2"></i>Start Free Today
            </a>
            <a href="#features" class="btn btn-outline-light btn-lg px-5 py-3">
                <i class="bi bi-play-circle me-2"></i>See Features
            </a>
        </div>
        <div class="mt-5 d-flex justify-content-center gap-4 flex-wrap opacity-75">
            <span><i class="bi bi-check-circle-fill text-success me-1"></i> No Credit Card</span>
            <span><i class="bi bi-check-circle-fill text-success me-1"></i> AI-Powered</span>
            <span><i class="bi bi-check-circle-fill text-success me-1"></i> Real Campaign Tools</span>
        </div>
    </div>
    <div class="am-hero-bg"></div>
</section>

<!-- ─── Stats ───────────────────────────────────────────────────────────────── -->
<section class="py-4 am-stats-bar">
    <div class="container">
        <div class="row g-3 text-center">
            <div class="col-6 col-md-3">
                <div class="am-stat-item">
                    <div class="am-stat-num">10K+</div>
                    <div class="am-stat-label">Campaigns Created</div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="am-stat-item">
                    <div class="am-stat-num">3.2M</div>
                    <div class="am-stat-label">Impressions Generated</div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="am-stat-item">
                    <div class="am-stat-num">98%</div>
                    <div class="am-stat-label">AI Accuracy Rate</div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="am-stat-item">
                    <div class="am-stat-num">24/7</div>
                    <div class="am-stat-label">AI Support</div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- ─── Features ────────────────────────────────────────────────────────────── -->
<section id="features" class="py-6">
    <div class="container">
        <div class="text-center mb-5">
            <span class="am-section-badge">Platform Features</span>
            <h2 class="display-5 fw-bold mt-2">Everything You Need to Win at Ads</h2>
            <p class="text-muted lead">One platform, all your AI marketing tools</p>
        </div>
        <div class="row g-4">
            <?php
            $features = [
                ['bi-lightbulb-fill',   'AI Strategy Generator',    'purple', 'Get a complete marketing strategy tailored to your business, audience, and budget using Groq LLM AI.'],
                ['bi-search',           'Keyword Intelligence',      'blue',   'Generate targeted keywords, long-tail variations, and negative keywords — organized by category and type.'],
                ['bi-megaphone-fill',   'Ad Copy Generator',         'green',  'Create compelling headlines, primary text, descriptions, and CTAs with multiple variation options.'],
                ['bi-graph-up-arrow',   'Campaign Analytics',        'orange', 'Real-time dashboard with CTR, CPC, conversions, spend, and performance trend charts.'],
                ['bi-robot',            'AI Optimization Engine',    'pink',   'AI identifies underperforming campaigns and suggests improvements — with your approval before any change.'],
                ['bi-shield-check',     'Secure & Compliant',        'teal',   'CSRF protection, SQL injection prevention, XSS filtering, and secure password hashing built in.'],
            ];
            foreach ($features as [$icon, $title, $color, $desc]):
            ?>
            <div class="col-md-6 col-lg-4">
                <div class="am-feature-card h-100">
                    <div class="am-feature-icon am-icon-<?= $color ?>">
                        <i class="bi <?= $icon ?>"></i>
                    </div>
                    <h5 class="fw-semibold mt-3 mb-2"><?= $title ?></h5>
                    <p class="text-muted small"><?= $desc ?></p>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- ─── How It Works ─────────────────────────────────────────────────────────── -->
<section class="py-6 bg-dark-subtle">
    <div class="container">
        <div class="text-center mb-5">
            <span class="am-section-badge">How It Works</span>
            <h2 class="display-5 fw-bold mt-2">From Business Info to Live Campaign</h2>
        </div>
        <div class="row g-4 align-items-center">
            <?php
            $steps = [
                ['1', 'Create Your Profile',     'Enter your business details, target audience, and marketing goals.'],
                ['2', 'Generate AI Strategy',    'Our AI analyzes your data and creates a custom marketing strategy.'],
                ['3', 'Build Your Campaigns',    'Create campaigns, ad sets, and compelling ad copy with AI assistance.'],
                ['4', 'Optimize & Scale',         'AI monitors performance and suggests improvements for approval.'],
            ];
            foreach ($steps as [$num, $title, $desc]):
            ?>
            <div class="col-md-6 col-lg-3">
                <div class="am-step-card text-center">
                    <div class="am-step-num"><?= $num ?></div>
                    <h6 class="fw-bold mt-3 mb-2"><?= $title ?></h6>
                    <p class="text-muted small mb-0"><?= $desc ?></p>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- ─── Pricing ──────────────────────────────────────────────────────────────── -->
<section id="pricing" class="py-6">
    <div class="container">
        <div class="text-center mb-5">
            <span class="am-section-badge">Pricing</span>
            <h2 class="display-5 fw-bold mt-2">Simple, Transparent Pricing</h2>
        </div>
        <div class="row g-4 justify-content-center">
            <div class="col-md-5">
                <div class="am-pricing-card">
                    <div class="am-pricing-name">Starter</div>
                    <div class="am-pricing-price">Free</div>
                    <div class="am-pricing-period">Forever</div>
                    <ul class="am-pricing-features">
                        <li><i class="bi bi-check2-circle text-success me-2"></i>5 Campaigns</li>
                        <li><i class="bi bi-check2-circle text-success me-2"></i>AI Strategy Generator</li>
                        <li><i class="bi bi-check2-circle text-success me-2"></i>Keyword Generator</li>
                        <li><i class="bi bi-check2-circle text-success me-2"></i>Basic Analytics</li>
                        <li><i class="bi bi-x-circle text-danger me-2"></i>API Integrations</li>
                    </ul>
                    <a href="auth/register.php" class="btn btn-outline-purple w-100 mt-3">Get Started Free</a>
                </div>
            </div>
            <div class="col-md-5">
                <div class="am-pricing-card am-pricing-featured">
                    <div class="am-pricing-badge">Most Popular</div>
                    <div class="am-pricing-name text-white">Pro</div>
                    <div class="am-pricing-price text-white">PKR 4,999</div>
                    <div class="am-pricing-period text-white opacity-75">/month</div>
                    <ul class="am-pricing-features text-white-50">
                        <li><i class="bi bi-check2-circle text-success me-2"></i>Unlimited Campaigns</li>
                        <li><i class="bi bi-check2-circle text-success me-2"></i>Advanced AI Optimization</li>
                        <li><i class="bi bi-check2-circle text-success me-2"></i>Meta & Google API</li>
                        <li><i class="bi bi-check2-circle text-success me-2"></i>Full Analytics + Charts</li>
                        <li><i class="bi bi-check2-circle text-success me-2"></i>Priority Support</li>
                    </ul>
                    <a href="auth/register.php" class="btn btn-white w-100 mt-3 text-purple fw-bold">Start Pro Trial</a>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- ─── Footer ───────────────────────────────────────────────────────────────── -->
<footer class="am-footer py-5">
    <div class="container">
        <div class="row g-4">
            <div class="col-md-4">
                <div class="d-flex align-items-center gap-2 mb-3">
                    <div class="am-logo-icon am-logo-sm">
                        <svg width="24" height="24" viewBox="0 0 40 40" fill="none">
                            <rect width="40" height="40" rx="10" fill="url(#lg2)"/>
                            <path d="M20 8C13.4 8 8 13.4 8 20s5.4 12 12 12 12-5.4 12-12S26.6 8 20 8zm0 4a4 4 0 110 8 4 4 0 010-8zm0 17c-3.3 0-6.2-1.7-8-4.2.1-2.6 5.4-4 8-4s7.9 1.4 8 4c-1.8 2.5-4.7 4.2-8 4.2z" fill="#fff"/>
                            <defs><linearGradient id="lg2" x1="0" y1="0" x2="40" y2="40"><stop stop-color="#6C47FF"/><stop offset="1" stop-color="#A855F7"/></linearGradient></defs>
                        </svg>
                    </div>
                    <span class="fw-bold text-white">AdMind<span class="text-purple">AI</span></span>
                </div>
                <p class="text-muted small">AI-powered digital marketing platform. Create smarter campaigns with the power of artificial intelligence.</p>
                <a href="<?= INSTAGRAM_URL ?>" target="_blank" class="btn btn-sm btn-outline-purple mt-2">
                    <i class="bi bi-instagram me-1"></i>Follow on Instagram
                </a>
            </div>
            <div class="col-md-2">
                <h6 class="text-white fw-bold mb-3">Platform</h6>
                <ul class="list-unstyled">
                    <li><a href="auth/login.php"    class="am-footer-link">Sign In</a></li>
                    <li><a href="auth/register.php" class="am-footer-link">Register</a></li>
                    <li><a href="#features"          class="am-footer-link">Features</a></li>
                    <li><a href="#pricing"           class="am-footer-link">Pricing</a></li>
                </ul>
            </div>
            <div class="col-md-2">
                <h6 class="text-white fw-bold mb-3">AI Tools</h6>
                <ul class="list-unstyled">
                    <li><span class="am-footer-link">Strategy Generator</span></li>
                    <li><span class="am-footer-link">Keyword Tool</span></li>
                    <li><span class="am-footer-link">Ad Copy Builder</span></li>
                    <li><span class="am-footer-link">Optimization AI</span></li>
                </ul>
            </div>
            <div class="col-md-4">
                <h6 class="text-white fw-bold mb-3">About</h6>
                <p class="text-muted small">AdMindAI is an AI-powered SaaS marketing platform developed as a university Web Engineering project.</p>
                <p class="text-muted small mb-0">
                    <i class="bi bi-info-circle me-1"></i>
                    Meta & Google API integrations run in demo mode unless verified API credentials are configured.
                </p>
            </div>
        </div>
        <hr class="border-secondary mt-4">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
            <span class="text-muted small">&copy; <?= date('Y') ?> AdMindAI. All rights reserved.</span>
            <span class="text-muted small">Developed by <strong class="text-white">Waqas Anwar</strong></span>
        </div>
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="assets/js/main.js"></script>
</body>
</html>
