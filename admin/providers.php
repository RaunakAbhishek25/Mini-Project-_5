<?php
/**
 * Master Admin - Provider Management & Approvals
 * HomeServices Booking Marketplace
 */

require_once __DIR__ . '/../config/config.php';
require_once INCLUDES_PATH . '/location_db_setup.php';
requireLogin();
requireRole(ROLE_ADMIN);
ensureLocationsTableExists();

$pageTitle = 'Manage Providers - HomeServices Admin';
$activeAdminPage = 'providers.php';
$tab = sanitizeInput($_GET['status'] ?? 'all');
$providers = [];

try {
    $db = getDB();

    // Handle Status Updates (Approve / Suspend / Activate)
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
        verifyCsrfOrDie();
        $targetUserId = (int)($_POST['user_id'] ?? 0);
        $action = $_POST['action'];

        $stmtRoleChk = $db->prepare("SELECT id FROM users WHERE id = ? AND role = ? LIMIT 1");
        $stmtRoleChk->execute([$targetUserId, ROLE_PROVIDER]);
        if (!$stmtRoleChk->fetch()) {
            setFlash('danger', 'Target provider account not found.');
            redirect('admin/providers.php?status=' . urlencode($tab));
        }

        if ($action === 'approve') {
            $db->prepare("UPDATE provider_profiles SET is_approved = 1, approved_at = NOW() WHERE user_id = ?")->execute([$targetUserId]);
            $db->prepare("UPDATE users SET status = 'active' WHERE id = ? AND role = ?")->execute([$targetUserId, ROLE_PROVIDER]);
            ensureProviderStarterService($db, $targetUserId);
            createNotification($db, $targetUserId, 'Application Approved', 'Your service provider account is approved! Your starter service is now live for customers.', 'provider/dashboard.php');
            setFlash('success', 'Provider approved and starter service activated.');
        } elseif ($action === 'suspend') {
            $db->prepare("UPDATE users SET status = 'suspended' WHERE id = ? AND role = ?")->execute([$targetUserId, ROLE_PROVIDER]);
            setFlash('warning', 'Provider account has been suspended.');
        } elseif ($action === 'activate') {
            $db->prepare("UPDATE users SET status = 'active' WHERE id = ? AND role = ?")->execute([$targetUserId, ROLE_PROVIDER]);
            ensureProviderStarterService($db, $targetUserId);
            setFlash('success', 'Provider account has been reactivated.');
        } elseif ($action === 'seed_service') {
            ensureProviderStarterService($db, $targetUserId);
            setFlash('success', 'Starter service created and published to customer marketplace.');
        }

        redirect('admin/providers.php?status=' . urlencode($tab));
    }

    $sql = "
        SELECT p.*, u.name as contact_name, u.email as contact_email, u.phone as contact_phone, u.status as account_status, c.name as category_name,
               (SELECT COUNT(*) FROM services s WHERE s.provider_id = p.user_id AND s.is_active = 1) as active_services_count
        FROM provider_profiles p
        JOIN users u ON u.id = p.user_id
        LEFT JOIN categories c ON c.id = p.category_id
        WHERE 1=1
    ";
    $params = [];

    if ($tab === 'pending') {
        $sql .= " AND p.is_approved = 0";
    } elseif ($tab === 'approved') {
        $sql .= " AND p.is_approved = 1 AND u.status = 'active'";
    } elseif ($tab === 'suspended') {
        $sql .= " AND u.status = 'suspended'";
    }

    $sql .= " ORDER BY p.id DESC";
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $providers = $stmt->fetchAll();

} catch (Throwable $e) {
    setFlash('danger', safeExceptionMessage($e, 'AdminProviders', 'Unable to process provider management right now.'));
}

require_once INCLUDES_PATH . '/header.php';
?>

<div class="dashboard-wrapper">
    <?php require __DIR__ . '/_sidebar.php'; ?>

    <!-- Main Content -->
    <main class="dashboard-main">
        <div class="dashboard-page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div class="d-flex align-items-center gap-3">
                <div class="admin-console-badge-icon">
                    <i class="bi bi-person-check-fill"></i>
                </div>
                <div>
                    <h3 class="fw-bold text-navy mb-0" style="font-size: 1.4rem;">Service Providers Management</h3>
                    <p class="text-muted small mb-0 mt-1">Review partner applications, verify KYC, and manage active accounts.</p>
                </div>
            </div>
            <span class="root-admin-pill">
                <i class="bi bi-shield-lock-fill"></i> Partner KYC
            </span>
        </div>

        <!-- Filter Tabs -->
        <div class="bg-white p-2 rounded-4 shadow-sm border mb-4 d-flex flex-wrap gap-1">
            <a href="<?= url('admin/providers.php?status=all') ?>" class="btn btn-sm rounded-3 fw-semibold <?= ($tab === 'all') ? 'btn-hs-primary' : 'btn-light text-muted' ?>">
                All Partners
            </a>
            <a href="<?= url('admin/providers.php?status=pending') ?>" class="btn btn-sm rounded-3 fw-semibold <?= ($tab === 'pending') ? 'btn-hs-primary' : 'btn-light text-muted' ?>">
                Pending Verification
            </a>
            <a href="<?= url('admin/providers.php?status=approved') ?>" class="btn btn-sm rounded-3 fw-semibold <?= ($tab === 'approved') ? 'btn-hs-primary' : 'btn-light text-muted' ?>">
                Approved & Active
            </a>
            <a href="<?= url('admin/providers.php?status=suspended') ?>" class="btn btn-sm rounded-3 fw-semibold <?= ($tab === 'suspended') ? 'btn-hs-primary' : 'btn-light text-muted' ?>">
                Suspended
            </a>
        </div>

        <!-- Providers Table -->
        <div class="card border-0 shadow-sm rounded-4 overflow-hidden bg-white">
            <div class="table-responsive">
                <table class="table table-hs mb-0">
                    <thead>
                        <tr>
                            <th>Business / Company</th>
                            <th>Contact Info</th>
                            <th>Category</th>
                            <th>Experience</th>
                            <th>City</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($providers)): ?>
                            <?php foreach ($providers as $p): ?>
                                <tr>
                                    <td>
                                        <div class="fw-bold text-dark"><?= e($p['business_name']) ?></div>
                                        <div class="text-muted small">★ <?= number_format((float)$p['rating_avg'], 1) ?> (<?= $p['rating_count'] ?> jobs)</div>
                                    </td>
                                    <td>
                                        <div class="fw-semibold small text-dark"><?= e($p['contact_name']) ?></div>
                                        <div class="text-muted small"><?= e($p['contact_email']) ?></div>
                                        <div class="text-muted small"><?= e($p['contact_phone']) ?></div>
                                    </td>
                                    <td>
                                        <span class="badge bg-light text-dark border"><?= e($p['category_name'] ?: 'General') ?></span>
                                    </td>
                                    <td><?= e($p['experience_years']) ?> yrs</td>
                                    <td><?= e($p['city']) ?></td>
                                    <td>
                                        <?php if (!(int)$p['is_approved']): ?>
                                            <span class="badge bg-warning text-dark">Pending KYC</span>
                                        <?php elseif ($p['account_status'] === 'suspended'): ?>
                                            <span class="badge bg-danger">Suspended</span>
                                        <?php else: ?>
                                            <span class="badge bg-success">Verified Active</span>
                                        <?php endif; ?>
                                        <div class="text-muted mt-1" style="font-size: 0.72rem;">
                                            <i class="bi bi-tools me-1"></i> <?= (int)($p['active_services_count'] ?? 0) ?> live service(s)
                                        </div>
                                    </td>
                                    <td class="text-end">
                                        <div class="btn-group btn-group-sm">
                                            <?php if (!(int)$p['is_approved']): ?>
                                                <form method="POST" class="d-inline">
                                                    <?= csrfField() ?>
                                                    <input type="hidden" name="action" value="approve">
                                                    <input type="hidden" name="user_id" value="<?= $p['user_id'] ?>">
                                                    <button type="submit" class="btn btn-success btn-sm rounded me-1">
                                                        <i class="bi bi-check-circle"></i> Approve
                                                    </button>
                                                </form>
                                            <?php elseif ((int)($p['active_services_count'] ?? 0) === 0): ?>
                                                <form method="POST" class="d-inline">
                                                    <?= csrfField() ?>
                                                    <input type="hidden" name="action" value="seed_service">
                                                    <input type="hidden" name="user_id" value="<?= $p['user_id'] ?>">
                                                    <button type="submit" class="btn btn-hs-primary btn-sm rounded me-1">
                                                        <i class="bi bi-plus-circle"></i> Publish Service
                                                    </button>
                                                </form>
                                            <?php endif; ?>

                                            <?php if ($p['account_status'] === 'active'): ?>
                                                <form method="POST" class="d-inline" onsubmit="return confirm('Suspend this provider account?');">
                                                    <?= csrfField() ?>
                                                    <input type="hidden" name="action" value="suspend">
                                                    <input type="hidden" name="user_id" value="<?= $p['user_id'] ?>">
                                                    <button type="submit" class="btn btn-outline-danger btn-sm rounded">
                                                        <i class="bi bi-slash-circle"></i> Suspend
                                                    </button>
                                                </form>
                                            <?php else: ?>
                                                <form method="POST" class="d-inline">
                                                    <?= csrfField() ?>
                                                    <input type="hidden" name="action" value="activate">
                                                    <input type="hidden" name="user_id" value="<?= $p['user_id'] ?>">
                                                    <button type="submit" class="btn btn-outline-success btn-sm rounded">
                                                        <i class="bi bi-check2"></i> Activate
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7" class="text-center py-4 text-muted">No providers found in this view.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>
</div>

<?php require_once INCLUDES_PATH . '/footer.php'; ?>
