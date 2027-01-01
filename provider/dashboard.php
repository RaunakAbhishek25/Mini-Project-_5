<?php
/**
 * Service Provider Dashboard
 * HomeServices Booking Marketplace
 */

require_once __DIR__ . '/../config/config.php';
require_once INCLUDES_PATH . '/location_db_setup.php';
requireLogin();
requireRole(ROLE_PROVIDER);
ensureLocationsTableExists();

$pageTitle = 'Provider Dashboard - HomeServices';
$userId = currentUserId();
$currentUser = currentUser();

$profile = null;
$categories = [];
$stats = [
    'total_earnings' => 0.00,
    'pending_requests' => 0,
    'in_progress' => 0,
    'completed' => 0
];
$recentBookings = [];

try {
    $db = getDB();

    // Fetch Profile
    $stmtProf = $db->prepare("SELECT * FROM provider_profiles WHERE user_id = ? LIMIT 1");
    $stmtProf->execute([$userId]);
    $profile = $stmtProf->fetch() ?: null;
    $partnerDisplayName = !empty($profile['business_name']) ? $profile['business_name'] : ($currentUser['name'] ?? 'Partner');

    if (empty($profile)) {
        $categories = $db->query("SELECT id, name FROM categories WHERE is_active = 1 ORDER BY sort_order ASC")->fetchAll();
    }

    // Handle Creating Missing Partner Profile
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'create_profile') {
        verifyCsrfOrDie();
        if (empty($profile)) {
            $bizName = sanitizeInput($_POST['business_name'] ?? '');
            $catId = (int)($_POST['category_id'] ?? 0);
            $expYears = max(1, (int)($_POST['experience_years'] ?? 2));
            $city = sanitizeInput($_POST['city'] ?? 'Delhi');
            $areas = sanitizeInput($_POST['service_areas'] ?? $city);

            if (!empty($bizName) && $catId > 0) {
                $coords = resolveProviderCoordinates($db, $city, $areas);
                $stmtCreateProf = $db->prepare("
                    INSERT INTO provider_profiles (
                        user_id, category_id, business_name, experience_years,
                        city, postal_code, latitude, longitude, service_areas, is_approved, created_at
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 0, NOW())
                ");
                $stmtCreateProf->execute([
                    $userId,
                    $catId,
                    $bizName,
                    $expYears,
                    $city ?: 'Delhi',
                    $coords['pincode'],
                    $coords['lat'],
                    $coords['lng'],
                    $areas ?: $city
                ]);
                ensureProviderStarterService($db, $userId);
                $adminIds = $db->query("SELECT id FROM users WHERE role = 'admin'")->fetchAll(PDO::FETCH_COLUMN);
                foreach ($adminIds as $adminId) {
                    createNotification(
                        $db,
                        (int)$adminId,
                        'New Partner Profile Submitted',
                        "Partner {$bizName} ({$currentUser['name']}) submitted their business profile for approval.",
                        'admin/providers.php'
                    );
                }
                setFlash('success', 'Business profile submitted! Your account is now in the Admin KYC approval queue.');
                redirect('provider/dashboard.php');
            } else {
                setFlash('danger', 'Please enter your business name and select a primary category.');
            }
        }
    }

    // Fetch Stats
    $stmtStats = $db->prepare("
        SELECT 
            COALESCE(SUM(CASE WHEN status = 'completed' THEN total_amount ELSE 0 END), 0) as total_earnings,
            SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_requests,
            SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END) as in_progress,
            SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed
        FROM bookings
        WHERE provider_id = ?
    ");
    $stmtStats->execute([$userId]);
    $stats = $stmtStats->fetch() ?: $stats;

    // Handle Quick Booking Status Transition from Dashboard
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_status') {
        verifyCsrfOrDie();

        if (!$profile || (int)$profile['is_approved'] !== 1) {
            setFlash('danger', 'Your provider account must be approved before updating bookings.');
            redirect('provider/dashboard.php');
        }

        $bookingId = (int)($_POST['booking_id'] ?? 0);
        $newStatus = sanitizeInput($_POST['new_status'] ?? '');

        // Verify ownership & strict transition rules
        $stmtVerify = $db->prepare("SELECT * FROM bookings WHERE id = ? AND provider_id = ? LIMIT 1");
        $stmtVerify->execute([$bookingId, $userId]);
        $bk = $stmtVerify->fetch();

        if ($bk && canTransitionBookingStatus($bk['status'], $newStatus)) {
            $acceptedAt = ($newStatus === 'accepted') ? ($bk['accepted_at'] ?: date('Y-m-d H:i:s')) : $bk['accepted_at'];
            $onTheWayAt = ($newStatus === 'on_the_way') ? ($bk['on_the_way_at'] ?: date('Y-m-d H:i:s')) : $bk['on_the_way_at'];
            $startedAt = ($newStatus === 'in_progress') ? ($bk['started_at'] ?: date('Y-m-d H:i:s')) : $bk['started_at'];
            $completedAt = ($newStatus === 'completed') ? date('Y-m-d H:i:s') : $bk['completed_at'];
            $trackingActive = ($newStatus === 'on_the_way') ? 1 : (in_array($newStatus, ['completed', 'rejected', 'cancelled'], true) ? 0 : (int)($bk['tracking_active'] ?? 0));
            $paymentStatus = ($newStatus === 'completed' && $bk['payment_method'] === 'cash') ? 'paid' : $bk['payment_status'];

            $stmtUpd = $db->prepare("
                UPDATE bookings 
                SET status = ?, payment_status = ?, accepted_at = ?, on_the_way_at = ?, started_at = ?, completed_at = ?, tracking_active = ?, updated_at = NOW()
                WHERE id = ?
            ");
            $stmtUpd->execute([$newStatus, $paymentStatus, $acceptedAt, $onTheWayAt, $startedAt, $completedAt, $trackingActive, $bookingId]);

            // Also update payments table if completed
            if ($newStatus === 'completed' && $paymentStatus === 'paid') {
                $stmtPayUpd = $db->prepare("
                    UPDATE payments 
                    SET status = 'completed', paid_at = NOW() 
                    WHERE booking_id = ?
                ");
                $stmtPayUpd->execute([$bookingId]);
            }

            // Notify Customer
            $statusMessage = match($newStatus) {
                'accepted' => 'Your booking has been accepted by the provider.',
                'on_the_way' => 'Technician is on the way! Track live location now.',
                'rejected' => 'Your booking request was declined by the provider.',
                'in_progress' => 'Technician has started work on your service.',
                'completed' => 'Your service has been completed. Please rate your experience!',
                default => 'Your booking status has been updated.'
            };

            createNotification(
                $db,
                $bk['customer_id'],
                'Booking #' . $bk['booking_number'] . ' Update',
                $statusMessage,
                'customer/track-booking.php?id=' . $bookingId
            );

            setFlash('success', "Booking #{$bk['booking_number']} updated to " . ucfirst(str_replace('_', ' ', $newStatus)) . ".");
            redirect('provider/dashboard.php');
        } else {
            setFlash('warning', 'Invalid booking status transition requested.');
            redirect('provider/dashboard.php');
        }
    }

    // Fetch incoming & active bookings
    $stmtBk = $db->prepare("
        SELECT 
            b.*,
            s.title as service_title,
            u.name as customer_name,
            u.phone as customer_phone,
            a.address_line1,
            a.city as customer_city
        FROM bookings b
        JOIN services s ON s.id = b.service_id
        JOIN users u ON u.id = b.customer_id
        LEFT JOIN addresses a ON a.id = b.address_id
        WHERE b.provider_id = ?
        ORDER BY FIELD(b.status, 'pending', 'accepted', 'on_the_way', 'in_progress', 'completed', 'cancelled', 'rejected'), b.id DESC
        LIMIT 6
    ");
    $stmtBk->execute([$userId]);
    $recentBookings = $stmtBk->fetchAll();

} catch (Throwable $e) {
    setFlash('danger', safeExceptionMessage($e, 'ProviderDashboard', 'Unable to load dashboard data right now.'));
}

require_once INCLUDES_PATH . '/header.php';
?>

<div class="dashboard-wrapper">
    <!-- Sidebar -->
    <aside class="dashboard-sidebar">
        <div class="sidebar-role-card">
            <div class="sidebar-role-avatar">
                <i class="bi bi-briefcase-fill"></i>
            </div>
            <div class="min-w-0">
                <div class="fw-bold text-navy small text-truncate"><?= e($partnerDisplayName ?? ($currentUser['name'] ?? 'Partner')) ?></div>
                <div class="text-teal fw-semibold" style="font-size: 0.72rem;">
                    <?= (!empty($profile) && (int)($profile['is_approved'] ?? 0)) ? 'Verified Partner' : 'Verification Pending' ?>
                </div>
            </div>
        </div>

        <div class="sidebar-nav-title">Partner Panel</div>
        <a href="<?= url('provider/dashboard.php') ?>" class="sidebar-link active">
            <i class="bi bi-grid-fill"></i> Overview
        </a>
        <a href="<?= url('provider/bookings.php') ?>" class="sidebar-link">
            <i class="bi bi-calendar2-check"></i> Orders &amp; Schedule
            <?php if ((int)$stats['pending_requests'] > 0): ?>
                <span class="badge bg-warning text-dark rounded-pill" style="font-size: 0.7rem;"><?= (int)$stats['pending_requests'] ?></span>
            <?php endif; ?>
        </a>
        <a href="<?= url('provider/services.php') ?>" class="sidebar-link">
            <i class="bi bi-tools"></i> My Services
        </a>
        <a href="<?= url('provider/availability.php') ?>" class="sidebar-link">
            <i class="bi bi-clock-history"></i> Availability
        </a>

        <div class="sidebar-nav-title mt-4">Account</div>
        <a href="<?= url('logout.php') ?>" class="sidebar-link text-danger">
            <i class="bi bi-box-arrow-right"></i> Sign Out
        </a>
    </aside>

    <!-- Main Content -->
    <main class="dashboard-main">
        <!-- Approval Status Notice -->
        <?php if (empty($profile)): ?>
            <div class="card border-0 shadow-sm rounded-4 bg-white p-4 mb-4 border-start border-4 border-teal" style="border-left-color: var(--hs-primary) !important;">
                <h6 class="fw-bold text-navy mb-1"><i class="bi bi-briefcase-fill text-teal me-2"></i> Complete Your Partner Business Profile</h6>
                <p class="small text-muted mb-3">
                    No business profile exists yet for <strong><?= e($currentUser['name'] ?? 'Partner') ?></strong>. Add your details below so Admin can approve your account and list your services.
                </p>
                <form method="POST" class="row g-2 align-items-end">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="create_profile">
                    <div class="col-md-3">
                        <label class="form-label small fw-bold">Business Name *</label>
                        <input type="text" name="business_name" class="form-control form-control-sm" placeholder="e.g. SparkPro Electricians" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-bold">Category *</label>
                        <select name="category_id" class="form-select form-select-sm" required>
                            <option value="">Choose Category...</option>
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?= $cat['id'] ?>"><?= e($cat['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-bold">City *</label>
                        <input type="text" name="city" class="form-control form-control-sm" value="Delhi" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-bold">Exp (Yrs)</label>
                        <input type="number" name="experience_years" class="form-control form-control-sm" value="2" min="1" max="50">
                    </div>
                    <div class="col-md-2">
                        <button type="submit" class="btn btn-hs-primary btn-sm w-100 py-2">
                            Submit KYC
                        </button>
                    </div>
                </form>
            </div>
        <?php elseif (!(int)($profile['is_approved'] ?? 0)): ?>
            <div class="alert alert-warning border-warning shadow-sm rounded-4 p-3 mb-4 d-flex align-items-center gap-3">
                <i class="bi bi-hourglass-top fs-2 text-warning flex-shrink-0"></i>
                <div>
                    <h6 class="fw-bold mb-1">Account Verification In Progress</h6>
                    <p class="mb-0 small text-secondary">
                        Your partner application for <strong><?= e($partnerDisplayName) ?></strong> has been received and is pending administrator approval. 
                        Once approved by admin, your services will be activated for customer bookings.
                    </p>
                </div>
            </div>
        <?php endif; ?>

        <div class="dashboard-page-header d-flex justify-content-between align-items-center flex-wrap gap-3">
            <div class="d-flex align-items-center gap-3">
                <div class="admin-console-badge-icon" style="background: linear-gradient(135deg, var(--hs-primary) 0%, var(--hs-primary-dark) 100%);">
                    <i class="bi bi-tools"></i>
                </div>
                <div>
                    <h3 class="fw-bold text-navy mb-0" style="font-size: 1.45rem;"><?= e($partnerDisplayName ?? ($currentUser['name'] ?? 'Partner')) ?></h3>
                    <p class="text-muted small mb-0 mt-1">Manage customer bookings, schedule, and job execution.</p>
                </div>
            </div>
            <?php if (!empty($profile) && (int)($profile['is_approved'] ?? 0)): ?>
                <a href="<?= url('provider/services.php') ?>" class="btn btn-hs-primary btn-sm rounded-pill px-3 py-2">
                    <i class="bi bi-plus-circle me-1"></i> Add New Service
                </a>
            <?php endif; ?>
        </div>

        <!-- KPI Metrics -->
        <div class="row g-3 mb-4">
            <div class="col-sm-6 col-xl-3">
                <div class="stat-card">
                    <div>
                        <div class="stat-label">Total Earnings</div>
                        <div class="stat-value text-teal" style="color: var(--hs-primary); font-size: 1.6rem;">
                            <?= formatCurrency($stats['total_earnings']) ?>
                        </div>
                    </div>
                    <div class="stat-icon bg-teal-subtle text-teal" style="background-color: var(--hs-primary-light); color: var(--hs-primary-dark);">
                        <i class="bi bi-wallet2"></i>
                    </div>
                </div>
            </div>

            <div class="col-sm-6 col-xl-3">
                <div class="stat-card">
                    <div>
                        <div class="stat-label">Pending Requests</div>
                        <div class="stat-value text-warning-emphasis"><?= (int)$stats['pending_requests'] ?></div>
                    </div>
                    <div class="stat-icon bg-warning-subtle text-warning-emphasis">
                        <i class="bi bi-bell-fill"></i>
                    </div>
                </div>
            </div>

            <div class="col-sm-6 col-xl-3">
                <div class="stat-card">
                    <div>
                        <div class="stat-label">In Progress</div>
                        <div class="stat-value text-primary"><?= (int)$stats['in_progress'] ?></div>
                    </div>
                    <div class="stat-icon bg-primary-subtle text-primary">
                        <i class="bi bi-gear-wide-connected"></i>
                    </div>
                </div>
            </div>

            <div class="col-sm-6 col-xl-3">
                <div class="stat-card">
                    <div>
                        <div class="stat-label">Completed Jobs</div>
                        <div class="stat-value text-success"><?= (int)$stats['completed'] ?></div>
                    </div>
                    <div class="stat-icon bg-success-subtle text-success">
                        <i class="bi bi-check2-all"></i>
                    </div>
                </div>
            </div>
        </div>

        <!-- Incoming & Active Bookings -->
        <div class="card border-0 shadow-sm rounded-4 overflow-hidden bg-white">
            <div class="card-header bg-white py-3 px-4 border-bottom d-flex justify-content-between align-items-center">
                <h6 class="fw-bold text-dark mb-0"><i class="bi bi-list-task me-2 text-teal" style="color: var(--hs-primary);"></i> Orders & Action Required</h6>
                <a href="<?= url('provider/bookings.php') ?>" class="small fw-semibold text-teal" style="color: var(--hs-primary);">View All Bookings</a>
            </div>

            <div class="table-responsive">
                <table class="table table-hs mb-0">
                    <thead>
                        <tr>
                            <th>Order #</th>
                            <th>Service</th>
                            <th>Customer</th>
                            <th>Scheduled Date</th>
                            <th>Amount</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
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
                                        <div class="text-muted" style="font-size: 0.75rem;"><?= e($b['address_line1'] ?: 'Customer Location') ?></div>
                                    </td>
                                    <td>
                                        <div class="fw-semibold small text-dark"><?= e($b['customer_name']) ?></div>
                                        <div class="text-muted" style="font-size: 0.75rem;"><i class="bi bi-telephone me-1"></i><?= e($b['customer_phone']) ?></div>
                                    </td>
                                    <td>
                                        <div class="small fw-semibold"><?= formatDate($b['booking_date'], 'd M Y') ?></div>
                                        <div class="text-muted" style="font-size: 0.75rem;"><?= date('h:i A', strtotime($b['booking_time'])) ?></div>
                                    </td>
                                    <td>
                                        <span class="fw-bold text-dark"><?= formatCurrency($b['total_amount']) ?></span>
                                        <div class="text-muted" style="font-size: 0.72rem;"><?= ucfirst(e($b['payment_method'])) ?></div>
                                    </td>
                                    <td>
                                        <?= getStatusBadge($b['status']) ?>
                                    </td>
                                    <td class="text-end">
                                        <?php if ($b['status'] === 'pending'): ?>
                                            <div class="btn-group btn-group-sm">
                                                <form method="POST" class="d-inline">
                                                    <?= csrfField() ?>
                                                    <input type="hidden" name="action" value="update_status">
                                                    <input type="hidden" name="booking_id" value="<?= $b['id'] ?>">
                                                    <input type="hidden" name="new_status" value="accepted">
                                                    <button type="submit" class="btn btn-success btn-sm me-1 rounded">
                                                        <i class="bi bi-check-lg"></i> Accept
                                                    </button>
                                                </form>
                                                <form method="POST" class="d-inline" onsubmit="return confirm('Reject this booking request?');">
                                                    <?= csrfField() ?>
                                                    <input type="hidden" name="action" value="update_status">
                                                    <input type="hidden" name="booking_id" value="<?= $b['id'] ?>">
                                                    <input type="hidden" name="new_status" value="rejected">
                                                    <button type="submit" class="btn btn-outline-danger btn-sm rounded">
                                                        <i class="bi bi-x-lg"></i> Reject
                                                    </button>
                                                </form>
                                            </div>
                                        <?php elseif ($b['status'] === 'accepted'): ?>
                                            <form method="POST" class="d-inline">
                                                <?= csrfField() ?>
                                                <input type="hidden" name="action" value="update_status">
                                                <input type="hidden" name="booking_id" value="<?= $b['id'] ?>">
                                                <input type="hidden" name="new_status" value="on_the_way">
                                                <button type="submit" class="btn btn-hs-primary btn-sm rounded">
                                                    <i class="bi bi-scooter me-1"></i> On the Way
                                                </button>
                                            </form>
                                        <?php elseif ($b['status'] === 'on_the_way'): ?>
                                            <form method="POST" class="d-inline">
                                                <?= csrfField() ?>
                                                <input type="hidden" name="action" value="update_status">
                                                <input type="hidden" name="booking_id" value="<?= $b['id'] ?>">
                                                <input type="hidden" name="new_status" value="in_progress">
                                                <button type="submit" class="btn btn-primary btn-sm rounded">
                                                    <i class="bi bi-play-circle me-1"></i> Start Job
                                                </button>
                                            </form>
                                        <?php elseif ($b['status'] === 'in_progress'): ?>
                                            <form method="POST" class="d-inline" onsubmit="return confirm('Confirm job completion and cash collection (if applicable)?');">
                                                <?= csrfField() ?>
                                                <input type="hidden" name="action" value="update_status">
                                                <input type="hidden" name="booking_id" value="<?= $b['id'] ?>">
                                                <input type="hidden" name="new_status" value="completed">
                                                <button type="submit" class="btn btn-success btn-sm rounded">
                                                    <i class="bi bi-check-circle-fill me-1"></i> Mark Done
                                                </button>
                                            </form>
                                        <?php else: ?>
                                            <span class="text-muted small">—</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7" class="text-center py-4 text-muted">
                                    No incoming bookings at this time.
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
