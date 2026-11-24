/**
 * AdMindAI - Main JavaScript
 * Vanilla JS only. No React, No Vue, No jQuery needed.
 */

'use strict';

// ─── Sidebar Toggle ───────────────────────────────────────────
document.addEventListener('DOMContentLoaded', () => {
    const toggleBtn = document.getElementById('sidebarToggle');
    const sidebar   = document.getElementById('amSidebar');
    const overlay   = document.getElementById('sidebarOverlay');

    if (toggleBtn && sidebar) {
        toggleBtn.addEventListener('click', () => {
            sidebar.classList.toggle('open');
            if (overlay) overlay.classList.toggle('show');
        });
    }
    if (overlay) {
        overlay.addEventListener('click', () => {
            sidebar?.classList.remove('open');
            overlay.classList.remove('show');
        });
    }

    // Auto-dismiss alerts
    document.querySelectorAll('.alert-auto-dismiss').forEach(el => {
        setTimeout(() => el.remove(), 5000);
    });

    // Active nav link highlight
    const currentPath = window.location.pathname;
    document.querySelectorAll('.am-nav-link').forEach(link => {
        if (link.getAttribute('href') && currentPath.includes(link.getAttribute('href'))) {
            link.classList.add('active');
        }
    });
});

// ─── AJAX helper ─────────────────────────────────────────────
async function amFetch(url, data = {}, method = 'POST') {
    const formData = new FormData();
    // Get CSRF token from meta tag
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;
    if (csrfToken) formData.append('csrf_token', csrfToken);

    Object.entries(data).forEach(([k, v]) => formData.append(k, v));

    const opts = { method, headers: { 'X-Requested-With': 'XMLHttpRequest' } };
    if (method !== 'GET') opts.body = formData;

    try {
        const res  = await fetch(url, opts);
        const json = await res.json();
        return json;
    } catch (err) {
        console.error('[AdMindAI] Fetch error:', err);
        return { error: 'Network error. Please try again.' };
    }
}

// ─── Loading State ────────────────────────────────────────────
function setLoading(buttonEl, loading = true, originalText = '') {
    if (loading) {
        buttonEl.dataset.originalText = buttonEl.innerHTML;
        buttonEl.disabled = true;
        buttonEl.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Processing...';
    } else {
        buttonEl.disabled = false;
        buttonEl.innerHTML = buttonEl.dataset.originalText || originalText;
    }
}

// ─── Notification Toast ───────────────────────────────────────
function showToast(message, type = 'success', duration = 4000) {
    let container = document.getElementById('toastContainer');
    if (!container) {
        container = document.createElement('div');
        container.id = 'toastContainer';
        container.style.cssText = 'position:fixed;top:1rem;right:1rem;z-index:9999;display:flex;flex-direction:column;gap:.5rem;';
        document.body.appendChild(container);
    }

    const icons = { success: 'check-circle-fill', danger: 'exclamation-triangle-fill', warning: 'exclamation-circle-fill', info: 'info-circle-fill' };
    const toast = document.createElement('div');
    toast.className = `alert alert-${type} d-flex align-items-center gap-2 mb-0 shadow`;
    toast.style.cssText = 'min-width:280px;max-width:380px;animation:slideIn .3s ease;';
    toast.innerHTML = `<i class="bi bi-${icons[type] || 'info-circle-fill'}"></i>${escHtml(message)}`;
    container.appendChild(toast);

    setTimeout(() => { toast.style.opacity = '0'; toast.style.transition = 'opacity .4s'; setTimeout(() => toast.remove(), 400); }, duration);
}

// ─── XSS-safe HTML escape ────────────────────────────────────
function escHtml(str) {
    return String(str).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;').replace(/'/g,'&#39;');
}

// ─── Copy to Clipboard ────────────────────────────────────────
function copyText(text, btn) {
    navigator.clipboard.writeText(text).then(() => {
        const original = btn ? btn.innerHTML : '';
        if (btn) btn.innerHTML = '<i class="bi bi-check2 me-1"></i>Copied!';
        showToast('Copied to clipboard!', 'success', 2000);
        if (btn) setTimeout(() => btn.innerHTML = original, 2000);
    }).catch(() => showToast('Failed to copy.', 'danger'));
}

// ─── Confirm Dialog ───────────────────────────────────────────
function amConfirm(message) {
    return confirm(message); // Simple; replace with custom modal if needed
}

// ─── Auto-resize Textareas ────────────────────────────────────
document.addEventListener('input', e => {
    if (e.target.classList.contains('am-autoresize')) {
        e.target.style.height = 'auto';
        e.target.style.height = e.target.scrollHeight + 'px';
    }
});

// ─── Format numbers ───────────────────────────────────────────
function formatNum(n) {
    if (n >= 1e6) return (n / 1e6).toFixed(1) + 'M';
    if (n >= 1e3) return (n / 1e3).toFixed(1) + 'K';
    return String(n);
}

// ─── Character Counter ────────────────────────────────────────
document.querySelectorAll('[data-maxlength]').forEach(el => {
    const max     = parseInt(el.dataset.maxlength);
    const counter = document.querySelector(`[data-counter-for="${el.id}"]`);
    if (!counter) return;
    const update = () => {
        const rem = max - el.value.length;
        counter.textContent = rem + ' left';
        counter.style.color = rem < 20 ? '#EF4444' : '#6B7280';
    };
    el.addEventListener('input', update);
    update();
});

// ─── CSS Animation ────────────────────────────────────────────
const style = document.createElement('style');
style.textContent = `
@keyframes slideIn {
  from { transform: translateX(100%); opacity: 0; }
  to   { transform: translateX(0);   opacity: 1; }
}`;
document.head.appendChild(style);
