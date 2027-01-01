<?php
/**
 * Provider Bookings & Scheduling Management
 * HomeServices Booking Marketplace
 */

require_once __DIR__ . '/../config/config.php';
require_once INCLUDES_PATH . '/location_db_setup.php';
requireLogin();
requireRole(ROLE_PROVIDER);
ensureLocationsTableExists();

$pageTitle = 'Orders & Schedule - HomeServices';
$userId = currentUserId();
$currentUser = currentUser();
$allowedTabs = ['all', 'pending', 'accepted', 'on_the_way', 'in_progress', 'completed', 'cancelled', 'rejected'];
$tab = sanitizeInput($_GET['status'] ?? 'all');
if (!in_array($tab, $allowedTabs, true)) {
    $tab = 'all';
}

$bookings = [];
$profile = null;
$statusCounts = [
    'all' => 0,
    'pending' => 0,
    'accepted' => 0,
    'on_the_way' => 0,
    'in_progress' => 0,
    'completed' => 0
];

try {
    $db = getDB();

    // Fetch provider profile for sidebar card
    $stmtProf = $db->prepare("SELECT * FROM provider_profiles WHERE user_id = ? LIMIT 1");
    $stmtProf->execute([$userId]);
    $profile = $stmtProf->fetch() ?: null;
    $partnerDisplayName = !empty($profile['business_name']) ? $profile['business_name'] : ($currentUser['name'] ?? 'Partner');

    // Handle Status Updates
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_status') {
        verifyCsrfOrDie();

        if (!$profile || (int)$profile['is_approved'] !== 1) {
            setFlash('danger', 'Your provider account must be approved before updating bookings.');
            redirect('provider/bookings.php');
        }

        $bookingId = (int)($_POST['booking_id'] ?? 0);
        $newStatus = sanitizeInput($_POST['new_status'] ?? '');

        $stmtVerify = $db->prepare("SELECT * FROM bookings WHERE id = ? AND provider_id = ? LIMIT 1");
        $stmtVerify->execute([$bookingId, $userId]);
        $bk = $stmtVerify->fetch();

        if ($bk && canTransitionBookingStatus($bk['status'], $newStatus)) {
            $acceptedAt = ($newStatus === 'accepted') ? ($bk['accepted_at'] ?: date('Y-m-d H:i:s')) : $bk['accepted_at'];
            $onTheWayAt = ($newStatus === 'on_the_way') ? ($bk['on_the_way_at'] ?: date('Y-m-d H:i:s')) : $bk['on_the_way_at'];
            $startedAt = ($newStatus === 'in_progress') ? ($bk['started_at'] ?: date('Y-m-d H:i:s')) : $bk['started_at'];
            $completedAt = ($newStatus === 'completed') ? date('Y-m-d H:i:s') : $bk['completed_at'];
            $trackingActive = ($newStatus === 'on_the_way') ? 1 : (in_array($newStatus, ['completed', 'rejected', 'cancelled'], true) ? 0 : (int)$bk['tracking_active']);
            $paymentStatus = ($newStatus === 'completed' && $bk['payment_method'] === 'cash') ? 'paid' : $bk['payment_status'];

            $stmtUpd = $db->prepare("
                UPDATE bookings 
                SET status = ?, payment_status = ?, accepted_at = ?, on_the_way_at = ?, started_at = ?, completed_at = ?, tracking_active = ?, updated_at = NOW()
                WHERE id = ?
            ");
            $stmtUpd->execute([$newStatus, $paymentStatus, $acceptedAt, $onTheWayAt, $startedAt, $completedAt, $trackingActive, $bookingId]);

            if ($newStatus === 'completed' && $paymentStatus === 'paid') {
                $stmtPayUpd = $db->prepare("UPDATE payments SET status = 'completed', paid_at = NOW() WHERE booking_id = ?");
                $stmtPayUpd->execute([$bookingId]);
            }

            $statusFriendly = match ($newStatus) {
                'accepted' => 'Accepted by Partner',
                'on_the_way' => 'Partner is On the Way! Track live location now.',
                'in_progress' => 'Work In Progress',
                'completed' => 'Completed',
                'rejected' => 'Declined by Partner',
                default => ucfirst(str_replace('_', ' ', $newStatus)),
            };

            createNotification(
                $db,
                $bk['customer_id'],
                'Booking #' . $bk['booking_number'] . ' Update',
                $statusFriendly,
                'customer/track-booking.php?id=' . $bookingId
            );

            setFlash('success', "Order #{$bk['booking_number']} updated successfully.");
            redirect('provider/bookings.php?status=' . urlencode($tab));
        } else {
            setFlash('warning', 'Invalid booking status transition requested.');
            redirect('provider/bookings.php?status=' . urlencode($tab));
        }
    }

    // Fetch status counts for tabs & sidebar
    $stmtCounts = $db->prepare("
        SELECT 
            COUNT(*) as total_cnt,
            SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_cnt,
            SUM(CASE WHEN status = 'accepted' THEN 1 ELSE 0 END) as accepted_cnt,
            SUM(CASE WHEN status = 'on_the_way' THEN 1 ELSE 0 END) as on_the_way_cnt,
            SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END) as in_progress_cnt,
            SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_cnt
        FROM bookings
        WHERE provider_id = ?
    ");
    $stmtCounts->execute([$userId]);
    $cntRow = $stmtCounts->fetch();
    if ($cntRow) {
        $statusCounts['all'] = (int)$cntRow['total_cnt'];
        $statusCounts['pending'] = (int)$cntRow['pending_cnt'];
        $statusCounts['accepted'] = (int)$cntRow['accepted_cnt'];
        $statusCounts['on_the_way'] = (int)$cntRow['on_the_way_cnt'];
        $statusCounts['in_progress'] = (int)$cntRow['in_progress_cnt'];
        $statusCounts['completed'] = (int)$cntRow['completed_cnt'];
    }

    $sql = "
        SELECT 
            b.*,
            s.title as service_title,
            s.image as service_image,
            u.name as customer_name,
            u.phone as customer_phone,
            u.email as customer_email,
            a.address_line1,
            a.address_line2,
            a.city as customer_city,
            a.postal_code as customer_pincode
        FROM bookings b
        JOIN services s ON s.id = b.service_id
        JOIN users u ON u.id = b.customer_id
        LEFT JOIN addresses a ON a.id = b.address_id
        WHERE b.provider_id = ?
    ";
    $params = [$userId];

    if ($tab !== 'all') {
        $sql .= " AND b.status = ?";
        $params[] = $tab;
    }

    $sql .= " ORDER BY b.id DESC";
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $bookings = $stmt->fetchAll();

} catch (Throwable $e) {
    setFlash('danger', safeExceptionMessage($e, 'ProviderBookings', 'Unable to load provider bookings right now.'));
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
        <a href="<?= url('provider/dashboard.php') ?>" class="sidebar-link">
            <i class="bi bi-grid-fill"></i> Overview
        </a>
        <a href="<?= url('provider/bookings.php') ?>" class="sidebar-link active">
            <i class="bi bi-calendar2-check"></i> Orders &amp; Schedule
            <?php if ($statusCounts['pending'] > 0): ?>
                <span class="badge bg-warning text-dark rounded-pill" style="font-size: 0.7rem;"><?= $statusCounts['pending'] ?></span>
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
        <!-- Page Header Card -->
        <div class="dashboard-page-header d-flex justify-content-between align-items-center flex-wrap gap-3">
            <div class="d-flex align-items-center gap-3">
                <div class="admin-console-badge-icon" style="background: linear-gradient(135deg, var(--hs-primary) 0%, var(--hs-primary-dark) 100%);">
                    <i class="bi bi-calendar2-check-fill"></i>
                </div>
                <div>
                    <h3 class="fw-bold text-navy mb-0" style="font-size: 1.45rem;">Customer Orders &amp; Schedule</h3>
                    <p class="text-muted small mb-0 mt-1">Accept incoming jobs, manage technician dispatch, and mark orders complete.</p>
                </div>
            </div>
            <div class="d-flex align-items-center gap-2">
                <a href="<?= url('provider/services.php') ?>" class="btn btn-outline-teal btn-sm rounded-pill px-3 py-2">
                    <i class="bi bi-tools me-1"></i> Manage Services
                </a>
            </div>
        </div>

        <!-- Filter Tabs with Live Counts -->
        <div class="orders-filter-bar mb-4">
            <a href="<?= url('provider/bookings.php?status=all') ?>"
               class="orders-tab-pill <?= ($tab === 'all') ? 'active' : '' ?>">
                <span>All Orders</span>
                <span class="orders-tab-count"><?= $statusCounts['all'] ?></span>
            </a>
            <a href="<?= url('provider/bookings.php?status=pending') ?>"
               class="orders-tab-pill <?= ($tab === 'pending') ? 'active' : '' ?>">
                <span>Pending Requests</span>
                <span class="orders-tab-count"><?= $statusCounts['pending'] ?></span>
            </a>
            <a href="<?= url('provider/bookings.php?status=accepted') ?>"
               class="orders-tab-pill <?= ($tab === 'accepted') ? 'active' : '' ?>">
                <span>Accepted</span>
                <span class="orders-tab-count"><?= $statusCounts['accepted'] ?></span>
            </a>
            <a href="<?= url('provider/bookings.php?status=on_the_way') ?>"
               class="orders-tab-pill <?= ($tab === 'on_the_way') ? 'active' : '' ?>">
                <span>On the Way</span>
                <span class="orders-tab-count"><?= $statusCounts['on_the_way'] ?></span>
            </a>
            <a href="<?= url('provider/bookings.php?status=in_progress') ?>"
               class="orders-tab-pill <?= ($tab === 'in_progress') ? 'active' : '' ?>">
                <span>In Progress</span>
                <span class="orders-tab-count"><?= $statusCounts['in_progress'] ?></span>
            </a>
            <a href="<?= url('provider/bookings.php?status=completed') ?>"
               class="orders-tab-pill <?= ($tab === 'completed') ? 'active' : '' ?>">
                <span>Completed</span>
                <span class="orders-tab-count"><?= $statusCounts['completed'] ?></span>
            </a>
        </div>

        <!-- Bookings Cards -->
        <?php if (!empty($bookings)): ?>
            <div class="d-flex flex-column gap-3">
                <?php foreach ($bookings as $b): ?>
                    <?php
                        $st = strtolower(trim($b['status']));
                        $isAcceptedOrLater = in_array($st, ['accepted', 'on_the_way', 'in_progress', 'completed'], true);
                        $isOnWayOrLater = in_array($st, ['on_the_way', 'in_progress', 'completed'], true);
                        $isInProgOrLater = in_array($st, ['in_progress', 'completed'], true);
                        $isCompleted = ($st === 'completed');
                        $fullCustAddr = trim(($b['address_line1'] ?? '') . (!empty($b['address_line2']) ? ', ' . $b['address_line2'] : '') . (!empty($b['customer_city']) ? ', ' . $b['customer_city'] : '') . (!empty($b['customer_pincode']) ? ' ' . $b['customer_pincode'] : ''));
                        $gmapsDest = (!empty($b['customer_lat']) && !empty($b['customer_lng'])) ? ($b['customer_lat'] . ',' . $b['customer_lng']) : urlencode($fullCustAddr ?: 'Delhi, India');
                        $navUrl = 'https://www.google.com/maps/dir/?api=1&destination=' . $gmapsDest;
                    ?>
                    <div class="booking-order-card status-border-<?= e($st) ?>">
                        <!-- Top Meta Bar -->
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 pb-3 mb-3 border-bottom">
                            <div class="d-flex align-items-center flex-wrap gap-2">
                                <span class="badge bg-light text-dark border px-3 py-2 rounded-pill fw-bold" style="font-size: 0.78rem;">
                                    #<?= e($b['booking_number']) ?>
                                </span>
                                <?= getStatusBadge($b['status']) ?>
                                <?= getPaymentBadge($b['payment_status']) ?>
                                <?php if (!empty($b['tracking_active']) && in_array($st, ['accepted', 'on_the_way', 'in_progress'], true)): ?>
                                    <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2 py-1" id="gpsLiveBadge<?= $b['id'] ?>">
                                        <span class="gps-live-dot me-1"></span> GPS Active
                                    </span>
                                <?php endif; ?>
                            </div>
                            <div class="d-flex align-items-baseline gap-2">
                                <span class="badge bg-light text-muted border rounded-pill px-2 py-1" style="font-size: 0.72rem;">
                                    <i class="bi bi-wallet2 me-1"></i><?= ucfirst(e($b['payment_method'])) ?>
                                </span>
                                <span class="fs-4 fw-bold text-navy"><?= formatCurrency($b['total_amount']) ?></span>
                            </div>
                        </div>

                        <!-- Main Card Body -->
                        <div class="row align-items-center g-3">
                            <!-- Service Info & Schedule -->
                            <div class="col-lg-5">
                                <div class="d-flex align-items-start gap-3">
                                    <img src="<?= e(mediaUrl($b['service_image'])) ?>"
                                         alt="<?= e($b['service_title']) ?>"
                                         class="booking-service-thumb">
                                    <div class="min-w-0">
                                        <h5 class="fw-bold text-navy mb-1"><?= e($b['service_title']) ?></h5>
                                        <div class="text-secondary small">
                                            <i class="bi bi-calendar-event me-1 text-teal"></i>
                                            Scheduled: <strong><?= formatDate($b['booking_date'], 'd M Y') ?></strong> at <strong><?= date('h:i A', strtotime($b['booking_time'])) ?></strong>
                                        </div>

                                        <?php if (!in_array($st, ['rejected', 'cancelled'], true)): ?>
                                            <div class="booking-progress-steps flex-wrap">
                                                <span class="booking-step-dot <?= $isAcceptedOrLater ? 'done' : 'current' ?>">
                                                    <i class="bi <?= $isAcceptedOrLater ? 'bi-check-circle-fill' : 'bi-circle-fill' ?>"></i> Accepted
                                                </span>
                                                <span class="booking-step-line <?= $isOnWayOrLater ? 'done' : '' ?>"></span>
                                                <span class="booking-step-dot <?= $isOnWayOrLater ? 'done' : ($st === 'accepted' ? 'current' : '') ?>">
                                                    <i class="bi <?= $isOnWayOrLater ? 'bi-check-circle-fill' : 'bi-circle' ?>"></i> On Way
                                                </span>
                                                <span class="booking-step-line <?= $isInProgOrLater ? 'done' : '' ?>"></span>
                                                <span class="booking-step-dot <?= $isInProgOrLater ? 'done' : ($st === 'on_the_way' ? 'current' : '') ?>">
                                                    <i class="bi <?= $isInProgOrLater ? 'bi-check-circle-fill' : 'bi-circle' ?>"></i> Working
                                                </span>
                                                <span class="booking-step-line <?= $isCompleted ? 'done' : '' ?>"></span>
                                                <span class="booking-step-dot <?= $isCompleted ? 'done' : '' ?>">
                                                    <i class="bi <?= $isCompleted ? 'bi-check-circle-fill' : 'bi-circle' ?>"></i> Done
                                                </span>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <?php if (!empty($b['notes'])): ?>
                                    <div class="p-2 px-3 rounded-3 bg-light border small text-muted mt-3">
                                        <i class="bi bi-chat-left-text text-teal me-1"></i>
                                        <strong>Customer Note:</strong> &ldquo;<?= e($b['notes']) ?>&rdquo;
                                    </div>
                                <?php endif; ?>
                            </div>

                            <!-- Customer Contact & Address Box -->
                            <div class="col-lg-4">
                                <div class="booking-customer-box">
                                    <div class="d-flex align-items-center justify-content-between mb-1">
                                        <span class="fw-bold text-navy"><i class="bi bi-person-fill text-teal me-1"></i> <?= e($b['customer_name']) ?></span>
                                        <div class="d-flex gap-1">
                                            <a href="tel:<?= e($b['customer_phone']) ?>" class="badge bg-teal-subtle text-teal text-decoration-none rounded-pill px-2 py-1">
                                                <i class="bi bi-telephone-fill me-1"></i> Call
                                            </a>
                                            <a href="<?= e($navUrl) ?>" target="_blank" rel="noopener" class="badge bg-primary-subtle text-primary text-decoration-none rounded-pill px-2 py-1">
                                                <i class="bi bi-map-fill me-1"></i> Map
                                            </a>
                                        </div>
                                    </div>
                                    <div class="text-muted small mb-1">
                                        <i class="bi bi-telephone me-1"></i> <?= e($b['customer_phone']) ?>
                                    </div>
                                    <div class="text-muted small">
                                        <i class="bi bi-geo-alt-fill text-teal me-1"></i>
                                        <?= e($b['address_line1'] ?: 'Customer Address') ?><?= !empty($b['address_line2']) ? ', ' . e($b['address_line2']) : '' ?><?= !empty($b['customer_city']) ? ', ' . e($b['customer_city']) : '' ?><?= !empty($b['customer_pincode']) ? ' - ' . e($b['customer_pincode']) : '' ?>
                                    </div>
                                </div>
                            </div>

                            <!-- Workflow Actions & Live GPS -->
                            <div class="col-lg-3 text-lg-end">
                                <?php if ($st === 'pending'): ?>
                                    <div class="d-flex flex-column gap-2">
                                        <form method="POST">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="action" value="update_status">
                                            <input type="hidden" name="booking_id" value="<?= $b['id'] ?>">
                                            <input type="hidden" name="new_status" value="accepted">
                                            <button type="submit" class="btn btn-hs-primary w-100 py-2 rounded-3">
                                                <i class="bi bi-check-lg me-1"></i> Accept Job
                                            </button>
                                        </form>
                                        <form method="POST" onsubmit="return confirm('Decline this booking request?');">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="action" value="update_status">
                                            <input type="hidden" name="booking_id" value="<?= $b['id'] ?>">
                                            <input type="hidden" name="new_status" value="rejected">
                                            <button type="submit" class="btn btn-outline-danger w-100 py-2 rounded-3">
                                                <i class="bi bi-x-lg me-1"></i> Decline
                                            </button>
                                        </form>
                                    </div>
                                <?php elseif ($st === 'accepted'): ?>
                                    <div class="d-flex flex-column gap-2">
                                        <form method="POST">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="action" value="update_status">
                                            <input type="hidden" name="booking_id" value="<?= $b['id'] ?>">
                                            <input type="hidden" name="new_status" value="on_the_way">
                                            <button type="submit" class="btn btn-hs-primary w-100 py-2 rounded-3 fw-bold">
                                                <i class="bi bi-scooter me-1"></i> On the Way (Start Travel)
                                            </button>
                                        </form>
                                        <button type="button" class="btn btn-outline-teal btn-sm w-100 rounded-3 btn-toggle-live-gps" data-booking-id="<?= $b['id'] ?>">
                                            <i class="bi bi-broadcast me-1"></i> Share Live GPS
                                        </button>
                                        <div class="small text-muted text-center gps-status-msg" id="gpsStatusMsg<?= $b['id'] ?>"></div>
                                    </div>
                                <?php elseif ($st === 'on_the_way'): ?>
                                    <div class="d-flex flex-column gap-2">
                                        <form method="POST">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="action" value="update_status">
                                            <input type="hidden" name="booking_id" value="<?= $b['id'] ?>">
                                            <input type="hidden" name="new_status" value="in_progress">
                                            <button type="submit" class="btn btn-primary w-100 py-2 rounded-3 fw-bold">
                                                <i class="bi bi-play-circle-fill me-1"></i> Arrived &amp; Start Service
                                            </button>
                                        </form>
                                        <button type="button" class="btn btn-outline-teal btn-sm w-100 rounded-3 btn-toggle-live-gps" data-booking-id="<?= $b['id'] ?>" data-auto-start="1">
                                            <i class="bi bi-broadcast me-1"></i> Share Live GPS
                                        </button>
                                        <div class="small text-muted text-center gps-status-msg" id="gpsStatusMsg<?= $b['id'] ?>"></div>
                                    </div>
                                <?php elseif ($st === 'in_progress'): ?>
                                    <div class="d-flex flex-column gap-2">
                                        <form method="POST" onsubmit="return confirm('Mark this job as completed?');">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="action" value="update_status">
                                            <input type="hidden" name="booking_id" value="<?= $b['id'] ?>">
                                            <input type="hidden" name="new_status" value="completed">
                                            <button type="submit" class="btn btn-hs-primary w-100 py-2 rounded-3">
                                                <i class="bi bi-check-circle-fill me-1"></i> Mark Job Done
                                            </button>
                                        </form>
                                    </div>
                                <?php elseif ($st === 'completed'): ?>
                                    <div class="p-2 px-3 rounded-3 bg-success-subtle text-success small fw-bold text-center">
                                        <i class="bi bi-patch-check-fill me-1"></i> Job Completed
                                        <?php if (!empty($b['completed_at'])): ?>
                                            <div class="fw-normal text-muted" style="font-size: 0.72rem;"><?= formatDate($b['completed_at'], 'd M, h:i A') ?></div>
                                        <?php endif; ?>
                                    </div>
                                <?php else: ?>
                                    <span class="badge bg-light text-muted border rounded-pill px-3 py-2">No actions needed</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="card border-0 shadow-sm rounded-4 bg-white">
                <div class="dashboard-empty-state">
                    <div class="dashboard-empty-icon">
                        <i class="bi bi-calendar2-x"></i>
                    </div>
                    <h5 class="fw-bold text-navy mb-1">No Orders Found</h5>
                    <p class="text-muted small mb-0">No customer bookings match the selected status filter.</p>
                </div>
            </div>
        <?php endif; ?>
    </main>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const csrfToken = <?= json_encode(getCsrfToken()) ?>;
    const updateApiUrl = <?= json_encode(url('api/update-provider-location.php')) ?>;
    const activeWatchers = {};

    function setGpsButtonState(btn, isSharing, statusText) {
        const bookingId = btn.getAttribute('data-booking-id');
        const msgEl = document.getElementById('gpsStatusMsg' + bookingId);

        if (isSharing) {
            btn.classList.remove('btn-outline-teal');
            btn.classList.add('btn-success');
            btn.innerHTML = '<span class="spinner-grow spinner-grow-sm me-1"></span> Sharing Live GPS (Stop)';
        } else {
            btn.classList.remove('btn-success');
            btn.classList.add('btn-outline-teal');
            btn.innerHTML = '<i class="bi bi-broadcast me-1"></i> Share Live GPS';
        }
        if (msgEl && statusText !== undefined) {
            msgEl.textContent = statusText;
        }
    }

    function sendLocationUpdate(bookingId, lat, lng, active, btn) {
        fetch(updateApiUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken
            },
            body: JSON.stringify({
                booking_id: parseInt(bookingId, 10),
                lat: lat,
                lng: lng,
                active: active
            })
        })
        .then(r => r.json())
        .then(res => {
            if (res.success && active === 1) {
                const msgEl = document.getElementById('gpsStatusMsg' + bookingId);
                if (msgEl) {
                    msgEl.innerHTML = `<span class="text-success fw-semibold"><i class="bi bi-check2-circle"></i> Live (${lat.toFixed(4)}, ${lng.toFixed(4)})</span>`;
                }
            }
        })
        .catch(() => {});
    }

    function startSharing(btn) {
        const bookingId = btn.getAttribute('data-booking-id');
        const msgEl = document.getElementById('gpsStatusMsg' + bookingId);

        if (!navigator.geolocation) {
            if (msgEl) msgEl.innerHTML = '<span class="text-danger">GPS not supported by browser.</span>';
            return;
        }

        if (activeWatchers[bookingId]) {
            navigator.geolocation.clearWatch(activeWatchers[bookingId]);
            delete activeWatchers[bookingId];
            sendLocationUpdate(bookingId, 0, 0, 0, btn);
            setGpsButtonState(btn, false, 'GPS sharing paused.');
            return;
        }

        setGpsButtonState(btn, true, 'Requesting GPS location...');

        let lastSentAt = 0;
        const watchId = navigator.geolocation.watchPosition(
            function(pos) {
                const now = Date.now();
                if (now - lastSentAt < 4500) return; // Throttle updates to ~5 seconds
                lastSentAt = now;
                sendLocationUpdate(bookingId, pos.coords.latitude, pos.coords.longitude, 1, btn);
            },
            function(err) {
                navigator.geolocation.clearWatch(watchId);
                delete activeWatchers[bookingId];
                let errTxt = 'Unable to get GPS location.';
                if (err.code === err.PERMISSION_DENIED) errTxt = 'Location permission denied in browser.';
                setGpsButtonState(btn, false, '');
                if (msgEl) msgEl.innerHTML = `<span class="text-danger">${errTxt}</span>`;
            },
            { enableHighAccuracy: true, timeout: 15000, maximumAge: 5000 }
        );
        activeWatchers[bookingId] = watchId;
    }

    document.querySelectorAll('.btn-toggle-live-gps').forEach(btn => {
        btn.addEventListener('click', function() {
            startSharing(this);
        });
        // Auto-start GPS watch for orders currently in 'on_the_way' state
        if (btn.getAttribute('data-auto-start') === '1') {
            startSharing(btn);
        }
    });
});
</script>

<?php require_once INCLUDES_PATH . '/footer.php'; ?>
