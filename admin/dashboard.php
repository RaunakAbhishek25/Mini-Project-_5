<?php
/**
 * Master Admin Dashboard
 * HomeServices Booking Marketplace
 */

require_once __DIR__ . '/../config/config.php';
require_once INCLUDES_PATH . '/location_db_setup.php';
requireLogin();
requireRole(ROLE_ADMIN);
ensureLocationsTableExists();

$pageTitle = 'Admin Dashboard - HomeServices';
$activeAdminPage = 'dashboard.php';
$currentUser = currentUser();

$stats = [
    'total_revenue' => 0.00,
    'total_bookings' => 0,
    'approved_providers' => 0,
    'pending_providers' => 0,
    'total_customers' => 0,
    'active_services' => 0,
    'total_categories' => 0,
    'open_complaints' => 0,
];
$pendingProviders = [];
$recentBookings = [];
$topCategories = [];

try {
    $db = getDB();

    // Handle Quick Provider Approval
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'approve_provider') {
        verifyCsrfOrDie();
        $providerUserId = (int)($_POST['user_id'] ?? 0);

        $stmtApprove = $db->prepare("
            UPDATE provider_profiles 
            SET is_approved = 1, approved_at = NOW() 
            WHERE user_id = ?
        ");
        $stmtApprove->execute([$providerUserId]);

        // Activate User status (scoped strictly to provider role)
        $db->prepare("UPDATE users SET status = 'active' WHERE id = ? AND role = ?")->execute([$providerUserId, ROLE_PROVIDER]);

        // Ensure partner has resolved coordinates and at least one active starter service
        ensureProviderStarterService($db, $providerUserId);

        createNotification(
            $db,
            $providerUserId,
            'Account Approved!',
            'Congratulations! Your provider account has been approved. You can now publish services and accept customer bookings.',
            'provider/dashboard.php'
        );

        setFlash('success', 'Provider has been approved successfully.');
        redirect('admin/dashboard.php');
    }

    // Fetch Stats
    $stats['total_revenue'] = (float)$db->query("SELECT COALESCE(SUM(total_amount), 0) FROM bookings WHERE status = 'completed'")->fetchColumn();
    $stats['total_bookings'] = (int)$db->query("SELECT COUNT(*) FROM bookings")->fetchColumn();
    $stats['approved_providers'] = (int)$db->query("SELECT COUNT(*) FROM provider_profiles WHERE is_approved = 1")->fetchColumn();
    $stats['pending_providers'] = (int)$db->query("SELECT COUNT(*) FROM provider_profiles WHERE is_approved = 0")->fetchColumn();
    $stats['total_customers'] = (int)$db->query("SELECT COUNT(*) FROM users WHERE role = 'customer'")->fetchColumn();
    $stats['active_services'] = (int)$db->query("SELECT COUNT(*) FROM services WHERE is_active = 1")->fetchColumn();
    $stats['total_categories'] = (int)$db->query("SELECT COUNT(*) FROM categories WHERE is_active = 1")->fetchColumn();
    $stats['open_complaints'] = (int)$db->query("SELECT COUNT(*) FROM complaints WHERE status IN ('open', 'in_review')")->fetchColumn();

    $topCategories = $db->query("
        SELECT c.name, COUNT(b.id) AS order_count, COALESCE(SUM(CASE WHEN b.status = 'completed' THEN b.total_amount ELSE 0 END), 0) AS revenue
        FROM categories c
        LEFT JOIN services s ON s.category_id = c.id
        LEFT JOIN bookings b ON b.service_id = s.id
        WHERE c.is_active = 1
        GROUP BY c.id
        ORDER BY order_count DESC, c.sort_order ASC
        LIMIT 5
    ")->fetchAll();

    // Fetch Pending Providers Queue
    $stmtPending = $db->query("
        SELECT p.*, u.name as contact_name, u.email as contact_email, u.phone as contact_phone, c.name as category_name
        FROM provider_profiles p
        JOIN users u ON u.id = p.user_id
        LEFT JOIN categories c ON c.id = p.category_id
        WHERE p.is_approved = 0
        ORDER BY p.id DESC
        LIMIT 5
    ");
    $pendingProviders = $stmtPending->fetchAll();

    // Fetch Recent Bookings
    $stmtBk = $db->query("
        SELECT 
            b.*,
            s.title as service_title,
            cu.name as customer_name,
            pu.name as provider_name,
            pp.business_name
        FROM bookings b
        JOIN services s ON s.id = b.service_id
        JOIN users cu ON cu.id = b.customer_id
        JOIN users pu ON pu.id = b.provider_id
        LEFT JOIN provider_profiles pp ON pp.user_id = pu.id
        ORDER BY b.id DESC
        LIMIT 6
    ");
    $recentBookings = $stmtBk->fetchAll();

} catch (Throwable $e) {
    setFlash('danger', safeExceptionMessage($e, 'AdminDashboard', 'Unable to load admin console right now.'));
}

require_once INCLUDES_PATH . '/header.php';
?>

<div class="dashboard-wrapper">
    <?php require __DIR__ . '/_sidebar.php'; ?>

    <!-- Main Content -->
    <main class="dashboard-main">
        <!-- Executive Console Header -->
        <div class="dashboard-page-header d-flex justify-content-between align-items-center flex-wrap gap-3">
            <div class="d-flex align-items-center gap-3">
                <div class="admin-console-badge-icon">
                    <i class="bi bi-shield-check"></i>
                </div>
                <div>
                    <h3 class="fw-bold text-navy mb-0" style="font-size: 1.45rem;">Super Admin Console</h3>
                    <p class="text-muted small mb-0 mt-1">Marketplace performance, provider verifications, and transaction monitoring.</p>
                </div>
            </div>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <span class="root-admin-pill">
                    <i class="bi bi-shield-lock-fill"></i> Root Administrator
                </span>
                <a href="<?= url('admin/providers.php?status=pending') ?>" class="btn btn-hs-primary btn-sm rounded-pill px-3 py-2">
                    <i class="bi bi-person-check me-1"></i> Review KYC
                </a>
            </div>
        </div>

        <!-- KPI Metrics -->
        <div class="row g-3 mb-4">
            <div class="col-sm-6 col-xl">
                <div class="stat-card">
                    <div>
                        <div class="stat-label">Total Revenue</div>
                        <div class="stat-value text-teal" style="font-size: 1.5rem;">
                            <?= formatCurrency($stats['total_revenue']) ?>
                        </div>
                        <div class="stat-subtext">Completed orders</div>
                    </div>
                    <div class="stat-icon bg-teal-subtle text-teal">
                        <i class="bi bi-cash-stack"></i>
                    </div>
                </div>
            </div>

            <div class="col-sm-6 col-xl">
                <div class="stat-card">
                    <div>
                        <div class="stat-label">Total Orders</div>
                        <div class="stat-value"><?= $stats['total_bookings'] ?></div>
                        <div class="stat-subtext">All-time bookings</div>
                    </div>
                    <div class="stat-icon bg-primary-subtle text-primary">
                        <i class="bi bi-receipt"></i>
                    </div>
                </div>
            </div>

            <div class="col-sm-6 col-xl">
                <div class="stat-card">
                    <div>
                        <div class="stat-label">Pending KYC</div>
                        <div class="stat-value text-warning-emphasis"><?= $stats['pending_providers'] ?></div>
                        <div class="stat-subtext">Awaiting review</div>
                    </div>
                    <div class="stat-icon bg-warning-subtle text-warning-emphasis">
                        <i class="bi bi-person-exclamation"></i>
                    </div>
                </div>
            </div>

            <div class="col-sm-6 col-xl">
                <div class="stat-card">
                    <div>
                        <div class="stat-label">Verified Pros</div>
                        <div class="stat-value text-success"><?= $stats['approved_providers'] ?></div>
                        <div class="stat-subtext">Active partners</div>
                    </div>
                    <div class="stat-icon bg-success-subtle text-success">
                        <i class="bi bi-patch-check"></i>
                    </div>
                </div>
            </div>

            <div class="col-sm-6 col-xl">
                <div class="stat-card">
                    <div>
                        <div class="stat-label">Customers</div>
                        <div class="stat-value"><?= $stats['total_customers'] ?></div>
                        <div class="stat-subtext">Registered users</div>
                    </div>
                    <div class="stat-icon bg-secondary-subtle text-secondary">
                        <i class="bi bi-people"></i>
                    </div>
                </div>
            </div>
        </div>

        <!-- Quick Management Actions -->
        <div class="row g-3 mb-4">
            <div class="col-md-4 col-xl-3">
                <a href="<?= url('admin/providers.php') ?>" class="admin-quick-action-card">
                    <div class="d-flex align-items-center gap-3">
                        <div class="admin-quick-icon"><i class="bi bi-person-badge-fill"></i></div>
                        <div>
                            <div class="fw-bold small">Service Partners</div>
                            <div class="text-muted" style="font-size: 0.74rem;">Approve KYC &amp; accounts</div>
                        </div>
                    </div>
                    <i class="bi bi-chevron-right text-muted"></i>
                </a>
            </div>
            <div class="col-md-4 col-xl-3">
                <a href="<?= url('admin/services.php') ?>" class="admin-quick-action-card">
                    <div class="d-flex align-items-center gap-3">
                        <div class="admin-quick-icon"><i class="bi bi-tools"></i></div>
                        <div>
                            <div class="fw-bold small">Services (<?= (int)$stats['active_services'] ?>)</div>
                            <div class="text-muted" style="font-size: 0.74rem;">Feature Popular &amp; moderate</div>
                        </div>
                    </div>
                    <i class="bi bi-chevron-right text-muted"></i>
                </a>
            </div>
            <div class="col-md-4 col-xl-3">
                <a href="<?= url('admin/categories.php') ?>" class="admin-quick-action-card">
                    <div class="d-flex align-items-center gap-3">
                        <div class="admin-quick-icon"><i class="bi bi-grid-3x3-gap-fill"></i></div>
                        <div>
                            <div class="fw-bold small">Categories (<?= (int)$stats['total_categories'] ?>)</div>
                            <div class="text-muted" style="font-size: 0.74rem;">Manage verticals &amp; icons</div>
                        </div>
                    </div>
                    <i class="bi bi-chevron-right text-muted"></i>
                </a>
            </div>
            <div class="col-md-4 col-xl-3">
                <a href="<?= url('admin/reviews.php?tab=complaints') ?>" class="admin-quick-action-card">
                    <div class="d-flex align-items-center gap-3">
                        <div class="admin-quick-icon"><i class="bi bi-chat-square-heart-fill"></i></div>
                        <div>
                            <div class="fw-bold small">Reviews &amp; Support</div>
                            <div class="text-muted" style="font-size: 0.74rem;"><?= (int)$stats['open_complaints'] ?> open ticket(s)</div>
                        </div>
                    </div>
                    <i class="bi bi-chevron-right text-muted"></i>
                </a>
            </div>
        </div>

        <!-- Pending Provider Approvals Queue -->
        <?php if (!empty($pendingProviders)): ?>
            <div class="card border-0 shadow-sm rounded-4 overflow-hidden bg-white mb-4">
                <div class="card-header bg-warning-subtle py-3 px-4 border-bottom d-flex justify-content-between align-items-center">
                    <h6 class="fw-bold text-warning-emphasis mb-0">
                        <i class="bi bi-exclamation-circle-fill me-2"></i> Provider Approval Requests (<?= count($pendingProviders) ?>)
                    </h6>
                    <a href="<?= url('admin/providers.php') ?>" class="small fw-bold text-dark">Manage All</a>
                </div>

                <div class="table-responsive">
                    <table class="table table-hs mb-0">
                        <thead>
                            <tr>
                                <th>Business Name</th>
                                <th>Contact Person</th>
                                <th>Category</th>
                                <th>Experience</th>
                                <th>City</th>
                                <th class="text-end">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($pendingProviders as $p): ?>
                                <tr>
                                    <td>
                                        <div class="fw-bold text-dark"><?= e($p['business_name']) ?></div>
                                        <span class="badge bg-warning text-dark small">Pending Approval</span>
                                    </td>
                                    <td>
                                        <div class="fw-semibold small text-dark"><?= e($p['contact_name']) ?></div>
                                        <div class="text-muted" style="font-size: 0.75rem;"><?= e($p['contact_email']) ?> | <?= e($p['contact_phone']) ?></div>
                                    </td>
                                    <td>
                                        <span class="badge bg-light text-dark border"><?= e($p['category_name'] ?: 'General') ?></span>
                                    </td>
                                    <td><?= e($p['experience_years']) ?> Years</td>
                                    <td><?= e($p['city']) ?></td>
                                    <td class="text-end">
                                        <form method="POST" class="d-inline">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="action" value="approve_provider">
                                            <input type="hidden" name="user_id" value="<?= $p['user_id'] ?>">
                                            <button type="submit" class="btn btn-success btn-sm rounded-pill px-3">
                                                <i class="bi bi-check-circle me-1"></i> Approve Partner
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>

        <!-- Recent Bookings Table -->
        <div class="card border-0 shadow-sm rounded-4 overflow-hidden bg-white">
            <div class="card-header bg-white py-3 px-4 border-bottom d-flex justify-content-between align-items-center">
                <h6 class="fw-bold text-navy mb-0"><i class="bi bi-receipt me-2 text-teal"></i> Latest Orders Across Marketplace</h6>
                <a href="<?= url('admin/bookings.php') ?>" class="btn btn-sm btn-outline-teal rounded-pill px-3">View All</a>
            </div>

            <div class="table-responsive">
                <table class="table table-hs mb-0">
                    <thead>
                        <tr>
                            <th>Order #</th>
                            <th>Service</th>
                            <th>Customer</th>
                            <th>Provider</th>
                            <th>Date</th>
                            <th>Amount</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($recentBookings)): ?>
                            <?php foreach ($recentBookings as $b): ?>
                                <tr>
                                    <td>
                                        <span class="fw-bold text-dark">#<?= e($b['booking_number']) ?></span>
                                    </td>
                                    <td>
                                        <div class="fw-semibold text-dark"><?= e($b['service_title']) ?></div>
                                    </td>
                                    <td>
                                        <span class="small text-dark"><?= e($b['customer_name']) ?></span>
                                    </td>
                                    <td>
                                        <span class="small text-muted"><?= e($b['business_name'] ?: $b['provider_name']) ?></span>
                                    </td>
                                    <td>
                                        <div class="small fw-semibold"><?= formatDate($b['booking_date'], 'd M Y') ?></div>
                                    </td>
                                    <td>
                                        <span class="fw-bold text-dark"><?= formatCurrency($b['total_amount']) ?></span>
                                    </td>
                                    <td>
                                        <?= getStatusBadge($b['status']) ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7" class="p-0">
                                    <div class="dashboard-empty-state">
                                        <div class="dashboard-empty-icon">
                                            <i class="bi bi-inbox"></i>
                                        </div>
                                        <h6 class="fw-bold text-navy mb-1">No Orders Placed Yet</h6>
                                        <p class="text-muted small mb-0">Customer service bookings and transactions will appear here in real time.</p>
                                    </div>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>
</div>

<?php require_once INCLUDES_PATH . '/footer.php'; ?>
