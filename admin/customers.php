<?php
/**
 * Master Admin - Customers Directory & Account Moderation
 * HomeServices Booking Marketplace
 */

require_once __DIR__ . '/../config/config.php';
requireLogin();
requireRole(ROLE_ADMIN);

$pageTitle = 'Manage Customers - HomeServices Admin';
$activeAdminPage = 'customers.php';
$search = sanitizeInput($_GET['q'] ?? '');
$tab = sanitizeInput($_GET['status'] ?? 'all');
if (!in_array($tab, ['all', 'active', 'suspended'], true)) {
    $tab = 'all';
}

$customers = [];

try {
    $db = getDB();

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
        verifyCsrfOrDie();
        $targetUserId = (int)($_POST['user_id'] ?? 0);
        $action = $_POST['action'];

        $stmtCheck = $db->prepare("SELECT id FROM users WHERE id = ? AND role = ? LIMIT 1");
        $stmtCheck->execute([$targetUserId, ROLE_CUSTOMER]);
        if ($stmtCheck->fetch()) {
            if ($action === 'suspend') {
                $db->prepare("UPDATE users SET status = 'suspended' WHERE id = ? AND role = ?")->execute([$targetUserId, ROLE_CUSTOMER]);
                setFlash('warning', 'Customer account suspended.');
            } elseif ($action === 'activate') {
                $db->prepare("UPDATE users SET status = 'active' WHERE id = ? AND role = ?")->execute([$targetUserId, ROLE_CUSTOMER]);
                setFlash('success', 'Customer account reactivated.');
            }
        }
        $qs = http_build_query(array_filter(['q' => $search, 'status' => $tab !== 'all' ? $tab : null]));
        redirect('admin/customers.php' . ($qs ? '?' . $qs : ''));
    }

    $sql = "
        SELECT u.*,
               (SELECT COUNT(*) FROM bookings b WHERE b.customer_id = u.id) AS total_bookings,
               (SELECT COALESCE(SUM(b.total_amount), 0) FROM bookings b WHERE b.customer_id = u.id AND b.status = 'completed') AS total_spent,
               (SELECT COUNT(*) FROM addresses a WHERE a.user_id = u.id) AS saved_addresses
        FROM users u
        WHERE u.role = 'customer'
    ";
    $params = [];

    if (!empty($search)) {
        $sql .= " AND (u.name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)";
        $wc = "%{$search}%";
        array_push($params, $wc, $wc, $wc);
    }
    if ($tab !== 'all') {
        $sql .= " AND u.status = ?";
        $params[] = $tab;
    }

    $sql .= " ORDER BY u.id DESC";
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $customers = $stmt->fetchAll();
} catch (Throwable $e) {
    setFlash('danger', safeExceptionMessage($e, 'AdminCustomers', 'Unable to load customer accounts right now.'));
}

require_once INCLUDES_PATH . '/header.php';
?>

<div class="dashboard-wrapper">
    <?php require __DIR__ . '/_sidebar.php'; ?>

    <main class="dashboard-main">
        <div class="dashboard-page-header d-flex justify-content-between align-items-center flex-wrap gap-3">
            <div class="d-flex align-items-center gap-3">
                <div class="admin-console-badge-icon">
                    <i class="bi bi-people-fill"></i>
                </div>
                <div>
                    <h3 class="fw-bold text-navy mb-0" style="font-size: 1.45rem;">Customer Accounts</h3>
                    <p class="text-muted small mb-0 mt-1">View customer lifetime bookings, saved addresses, and account standing.</p>
                </div>
            </div>
            <span class="badge bg-light text-dark border rounded-pill px-3 py-2 fw-bold">
                <?= count($customers) ?> Customer(s)
            </span>
        </div>

        <form method="GET" class="bg-white p-3 rounded-4 shadow-sm border mb-4 row g-2 align-items-center">
            <div class="col-md-7">
                <input type="text" name="q" class="form-control rounded-pill px-3" value="<?= e($search) ?>" placeholder="Search by customer name, email, or phone...">
            </div>
            <div class="col-md-3">
                <select name="status" class="form-select rounded-pill">
                    <option value="all" <?= $tab === 'all' ? 'selected' : '' ?>>All Status</option>
                    <option value="active" <?= $tab === 'active' ? 'selected' : '' ?>>Active</option>
                    <option value="suspended" <?= $tab === 'suspended' ? 'selected' : '' ?>>Suspended</option>
                </select>
            </div>
            <div class="col-md-2 d-grid">
                <button type="submit" class="btn btn-hs-primary rounded-pill">Filter</button>
            </div>
        </form>

        <div class="card border-0 shadow-sm rounded-4 overflow-hidden bg-white">
            <div class="table-responsive">
                <table class="table table-hs mb-0">
                    <thead>
                        <tr>
                            <th>Customer</th>
                            <th>Contact</th>
                            <th>Orders</th>
                            <th>Total Spent</th>
                            <th>Joined</th>
                            <th>Status</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($customers)): ?>
                            <?php foreach ($customers as $c): ?>
                                <tr>
                                    <td>
                                        <div class="fw-bold text-dark"><?= e($c['name']) ?></div>
                                        <div class="text-muted" style="font-size: 0.72rem;"><?= (int)$c['saved_addresses'] ?> saved address(es)</div>
                                    </td>
                                    <td>
                                        <div class="small text-dark"><?= e($c['email']) ?></div>
                                        <div class="text-muted small"><?= e($c['phone'] ?: 'N/A') ?></div>
                                    </td>
                                    <td><span class="badge bg-light text-dark border fw-bold"><?= (int)$c['total_bookings'] ?></span></td>
                                    <td class="fw-bold text-dark"><?= formatCurrency($c['total_spent']) ?></td>
                                    <td class="small text-muted"><?= formatDate($c['created_at'], 'd M Y') ?></td>
                                    <td><?= getStatusBadge($c['status']) ?></td>
                                    <td class="text-end">
                                        <?php if ($c['status'] === 'active'): ?>
                                            <form method="POST" class="d-inline" onsubmit="return confirm('Suspend this customer account?');">
                                                <?= csrfField() ?>
                                                <input type="hidden" name="action" value="suspend">
                                                <input type="hidden" name="user_id" value="<?= (int)$c['id'] ?>">
                                                <button type="submit" class="btn btn-outline-danger btn-sm rounded-pill px-3">Suspend</button>
                                            </form>
                                        <?php else: ?>
                                            <form method="POST" class="d-inline">
                                                <?= csrfField() ?>
                                                <input type="hidden" name="action" value="activate">
                                                <input type="hidden" name="user_id" value="<?= (int)$c['id'] ?>">
                                                <button type="submit" class="btn btn-outline-success btn-sm rounded-pill px-3">Activate</button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="7" class="text-center py-4 text-muted">No customers found.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>
</div>

<?php require_once INCLUDES_PATH . '/footer.php'; ?>
