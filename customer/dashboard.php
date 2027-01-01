<?php
/**
 * Customer Dashboard
 * HomeServices Booking Marketplace
 */

require_once __DIR__ . '/../config/config.php';
requireLogin();
requireRole(ROLE_CUSTOMER);

$pageTitle = 'Customer Dashboard - HomeServices';
$userId = currentUserId();
$currentUser = currentUser();

$stats = [
    'total_bookings' => 0,
    'active_bookings' => 0,
    'completed_bookings' => 0,
    'total_spent' => 0.00
];
$recentBookings = [];

try {
    $db = getDB();

    // Fetch Stats
    $stmtStats = $db->prepare("
        SELECT 
            COUNT(*) as total_bookings,
            SUM(CASE WHEN status IN ('pending', 'accepted', 'on_the_way', 'in_progress') THEN 1 ELSE 0 END) as active_bookings,
            SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_bookings,
            COALESCE(SUM(CASE WHEN status = 'completed' THEN total_amount ELSE 0 END), 0) as total_spent
        FROM bookings
        WHERE customer_id = ?
    ");
    $stmtStats->execute([$userId]);
    $stats = $stmtStats->fetch() ?: $stats;

    // Fetch Recent Bookings
    $stmtRecent = $db->prepare("
        SELECT 
            b.*,
            s.title as service_title,
            s.image as service_image,
            u.name as provider_name,
            p.business_name
        FROM bookings b
        JOIN services s ON s.id = b.service_id
        JOIN users u ON u.id = b.provider_id
        LEFT JOIN provider_profiles p ON p.user_id = u.id
        WHERE b.customer_id = ?
        ORDER BY b.id DESC
        LIMIT 5
    ");
    $stmtRecent->execute([$userId]);
    $recentBookings = $stmtRecent->fetchAll();

} catch (Throwable $e) {
    setFlash('danger', safeExceptionMessage($e, 'CustomerDashboard', 'Unable to load dashboard data right now.'));
}

require_once INCLUDES_PATH . '/header.php';
?>

<div class="dashboard-wrapper">
    <!-- Sidebar -->
    <aside class="dashboard-sidebar">
        <div class="sidebar-nav-title">Customer Menu</div>
        <a href="<?= url('customer/dashboard.php') ?>" class="sidebar-link active">
            <i class="bi bi-speedometer2"></i> Dashboard
        </a>
        <a href="<?= url('customer/bookings.php') ?>" class="sidebar-link">
            <i class="bi bi-receipt"></i> My Bookings
        </a>
        <a href="<?= url('customer/addresses.php') ?>" class="sidebar-link">
            <i class="bi bi-geo-alt"></i> Saved Addresses
        </a>
        <a href="<?= url('services.php') ?>" class="sidebar-link">
            <i class="bi bi-search"></i> Book a Service
        </a>

        <div class="sidebar-nav-title mt-4">Account</div>
        <a href="<?= url('logout.php') ?>" class="sidebar-link text-danger">
            <i class="bi bi-box-arrow-right"></i> Sign Out
        </a>
    </aside>

    <!-- Main Content -->
    <main class="dashboard-main">
        <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
            <div>
                <h3 class="fw-bold text-dark mb-1">Hello, <?= e($currentUser['name']) ?>! 👋</h3>
                <p class="text-muted small mb-0">Track your home service appointments and booking history.</p>
            </div>
            <a href="<?= url('services.php') ?>" class="btn btn-hs-primary">
                <i class="bi bi-plus-circle me-1"></i> Book New Service
            </a>
        </div>

        <!-- KPI Metrics -->
        <div class="row g-3 mb-4">
            <div class="col-sm-6 col-xl-3">
                <div class="stat-card">
                    <div>
                        <div class="stat-label">Total Bookings</div>
                        <div class="stat-value"><?= (int)$stats['total_bookings'] ?></div>
                    </div>
                    <div class="stat-icon bg-teal-subtle text-teal" style="background-color: var(--hs-primary-light); color: var(--hs-primary-dark);">
                        <i class="bi bi-calendar-check"></i>
                    </div>
                </div>
            </div>

            <div class="col-sm-6 col-xl-3">
                <div class="stat-card">
                    <div>
                        <div class="stat-label">Active Bookings</div>
                        <div class="stat-value text-primary"><?= (int)$stats['active_bookings'] ?></div>
                    </div>
                    <div class="stat-icon bg-primary-subtle text-primary">
                        <i class="bi bi-hourglass-split"></i>
                    </div>
                </div>
            </div>

            <div class="col-sm-6 col-xl-3">
                <div class="stat-card">
                    <div>
                        <div class="stat-label">Completed Jobs</div>
                        <div class="stat-value text-success"><?= (int)$stats['completed_bookings'] ?></div>
                    </div>
                    <div class="stat-icon bg-success-subtle text-success">
                        <i class="bi bi-patch-check"></i>
                    </div>
                </div>
            </div>

            <div class="col-sm-6 col-xl-3">
                <div class="stat-card">
                    <div>
                        <div class="stat-label">Total Spent</div>
                        <div class="stat-value" style="font-size: 1.5rem;"><?= formatCurrency($stats['total_spent']) ?></div>
                    </div>
                    <div class="stat-icon bg-warning-subtle text-warning-emphasis">
                        <i class="bi bi-wallet2"></i>
                    </div>
                </div>
            </div>
        </div>

        <!-- Recent Bookings Table -->
        <div class="card border-0 shadow-sm rounded-4 overflow-hidden bg-white">
            <div class="card-header bg-white py-3 px-4 border-bottom d-flex justify-content-between align-items-center">
                <h6 class="fw-bold text-dark mb-0"><i class="bi bi-clock-history me-2 text-teal" style="color: var(--hs-primary);"></i> Recent Bookings</h6>
                <a href="<?= url('customer/bookings.php') ?>" class="small fw-semibold text-teal" style="color: var(--hs-primary);">View All</a>
            </div>

            <div class="table-responsive">
                <table class="table table-hs mb-0">
                    <thead>
                        <tr>
                            <th>Booking #</th>
                            <th>Service</th>
                            <th>Provider</th>
                            <th>Date & Time</th>
                            <th>Amount</th>
                            <th>Status</th>
                            <th class="text-end">Track</th>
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
                                        <span class="small text-muted"><?= e($b['business_name'] ?: $b['provider_name']) ?></span>
                                    </td>
                                    <td>
                                        <div class="small fw-semibold"><?= formatDate($b['booking_date'], 'd M Y') ?></div>
                                        <div class="text-muted" style="font-size: 0.75rem;"><?= date('h:i A', strtotime($b['booking_time'])) ?></div>
                                    </td>
                                    <td>
                                        <span class="fw-bold text-dark"><?= formatCurrency($b['total_amount']) ?></span>
                                    </td>
                                    <td>
                                        <?= getStatusBadge($b['status']) ?>
                                    </td>
                                    <td class="text-end">
                                        <?php if (in_array($b['status'], ['pending', 'accepted', 'on_the_way', 'in_progress'], true)): ?>
                                            <a href="<?= url('customer/track-booking.php?id=' . $b['id']) ?>" class="btn btn-hs-primary btn-sm rounded-pill px-3">
                                                <i class="bi bi-geo-alt-fill me-1"></i> Track
                                            </a>
                                        <?php else: ?>
                                            <a href="<?= url('customer/track-booking.php?id=' . $b['id']) ?>" class="btn btn-outline-secondary btn-sm rounded-pill px-3">
                                                View
                                            </a>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7" class="text-center py-4 text-muted">
                                    No bookings yet. <a href="<?= url('services.php') ?>">Browse services</a> and make your first booking!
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
