<?php
/**
 * AdMindAI - Admin Panel (Role-Based Access: admin only)
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/layout.php';

startSecureSession();
setSecurityHeaders();
requireAdmin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfSoft()) {
        setFlash('error', 'Security token mismatch.');
        redirect('/admin/index.php');
    }
    $uid = (int) ($_POST['user_id'] ?? 0);
    $act = $_POST['action'] ?? '';
    if ($uid && $uid !== (int) $_SESSION['user_id']) {
        if ($act === 'toggle_active') {
            $u = dbFetch("SELECT is_active FROM users WHERE id = ?", [$uid]);
            if ($u) {
                dbUpdate('users', ['is_active' => $u['is_active'] ? 0 : 1], 'id = ?', [$uid]);
                setFlash('success', 'User status updated.');
            }
        }
    }
    redirect('/admin/index.php');
}

$totalUsers     = dbFetch("SELECT COUNT(*) as c FROM users")['c'] ?? 0;
$totalCampaigns = dbFetch("SELECT COUNT(*) as c FROM campaigns")['c'] ?? 0;
$totalBiz       = dbFetch("SELECT COUNT(*) as c FROM businesses")['c'] ?? 0;
$users          = dbFetchAll("SELECT id, full_name, email, role, is_active, last_login, created_at FROM users ORDER BY id DESC LIMIT 20");
$logs           = dbFetchAll("SELECT a.*, u.email FROM activity_logs a LEFT JOIN users u ON a.user_id = u.id ORDER BY a.id DESC LIMIT 15");

renderHeader('Admin Panel', 'admin');
?>

<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="am-stat-card">
            <div class="am-stat-icon am-icon-purple"><i class="bi bi-people-fill"></i></div>
            <div><div class="am-stat-value"><?= (int) $totalUsers ?></div><div class="am-stat-title">Registered Users</div></div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="am-stat-card">
            <div class="am-stat-icon am-icon-blue"><i class="bi bi-building"></i></div>
            <div><div class="am-stat-value"><?= (int) $totalBiz ?></div><div class="am-stat-title">Business Profiles</div></div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="am-stat-card">
            <div class="am-stat-icon am-icon-green"><i class="bi bi-megaphone-fill"></i></div>
            <div><div class="am-stat-value"><?= (int) $totalCampaigns ?></div><div class="am-stat-title">Total Campaigns</div></div>
        </div>
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-7">
        <div class="am-card">
            <div class="am-card-header"><span class="am-card-title">User Management</span></div>
            <div class="table-responsive">
                <table class="am-table">
                    <thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Status</th><th>Action</th></tr></thead>
                    <tbody>
                        <?php foreach ($users as $u): ?>
                        <tr>
                            <td class="fw-semibold"><?= e($u['full_name']) ?></td>
                            <td class="small"><?= e($u['email']) ?></td>
                            <td><span class="badge bg-secondary"><?= e($u['role']) ?></span></td>
                            <td><span class="am-badge-status <?= $u['is_active'] ? 'am-status-active' : 'am-status-archived' ?>"><?= $u['is_active'] ? 'Active' : 'Disabled' ?></span></td>
                            <td>
                                <?php if ((int) $u['id'] !== (int) $_SESSION['user_id']): ?>
                                <form method="POST">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                                    <input type="hidden" name="action" value="toggle_active">
                                    <button type="submit" class="btn btn-sm btn-outline-purple"><?= $u['is_active'] ? 'Disable' : 'Enable' ?></button>
                                </form>
                                <?php else: ?>
                                <span class="small text-muted">You</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="am-card">
            <div class="am-card-header"><span class="am-card-title">System Activity Logs</span></div>
            <div class="am-card-body">
                <?php foreach ($logs as $l): ?>
                <div class="border-bottom pb-2 mb-2 small">
                    <div class="fw-semibold"><?= e($l['action']) ?> <span class="text-muted fw-normal">(<?= e($l['email'] ?? 'system') ?>)</span></div>
                    <div class="text-muted"><?= e($l['details']) ?> &bull; <?= timeAgo($l['created_at']) ?></div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

<?php renderFooter(); ?>
