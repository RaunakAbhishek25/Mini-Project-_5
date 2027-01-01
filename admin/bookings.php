<?php
/**
 * Master Admin - Marketplace Bookings & Orders
 * HomeServices Booking Marketplace
 */

require_once __DIR__ . '/../config/config.php';
requireLogin();
requireRole(ROLE_ADMIN);

$pageTitle = 'Manage Bookings - HomeServices Admin';
$activeAdminPage = 'bookings.php';
$allowedTabs = ['all', 'pending', 'accepted', 'on_the_way', 'in_progress', 'completed', 'cancelled', 'rejected'];
$tab = sanitizeInput($_GET['status'] ?? 'all');
if (!in_array($tab, $allowedTabs, true)) {
    $tab = 'all';
}
$search = sanitizeInput($_GET['q'] ?? '');
$bookings = [];

try {
    $db = getDB();

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
        verifyCsrfOrDie();
        $bookingId = (int)($_POST['booking_id'] ?? 0);
        $action = $_POST['action'];

        $stmtBk = $db->prepare("SELECT * FROM bookings WHERE id = ? LIMIT 1");
        $stmtBk->execute([$bookingId]);
        $bkRow = $stmtBk->fetch();

        if ($bkRow) {
            if ($action === 'cancel_booking' && !in_array($bkRow['status'], ['completed', 'cancelled'], true)) {
                $db->prepare("UPDATE bookings SET status = 'cancelled', tracking_active = 0, cancellation_reason = 'Cancelled by Admin', updated_at = NOW() WHERE id = ?")
                   ->execute([$bookingId]);
                createNotification($db, (int)$bkRow['customer_id'], "Booking #{$bkRow['booking_number']} Cancelled", 'Your booking was cancelled by marketplace support.', 'customer/bookings.php');
                setFlash('warning', "Booking #{$bkRow['booking_number']} cancelled.");
            } elseif ($action === 'mark_paid') {
                $db->prepare("UPDATE bookings SET payment_status = 'paid', updated_at = NOW() WHERE id = ?")->execute([$bookingId]);
                $db->prepare("UPDATE payments SET status = 'completed', paid_at = COALESCE(paid_at, NOW()) WHERE booking_id = ?")->execute([$bookingId]);
                setFlash('success', "Booking #{$bkRow['booking_number']} marked as Paid.");
            } elseif ($action === 'refund_payment') {
                $db->prepare("UPDATE bookings SET payment_status = 'refunded', updated_at = NOW() WHERE id = ?")->execute([$bookingId]);
                $db->prepare("UPDATE payments SET status = 'refunded' WHERE booking_id = ?")->execute([$bookingId]);
                setFlash('info', "Payment for #{$bkRow['booking_number']} marked as Refunded.");
            }
        }
        $qs = http_build_query(array_filter(['status' => $tab !== 'all' ? $tab : null, 'q' => $search]));
        redirect('admin/bookings.php' . ($qs ? '?' . $qs : ''));
    }

    $sql = "
        SELECT 
            b.*,
            s.title as service_title,
            cu.name as customer_name,
            cu.phone as customer_phone,
            pu.name as provider_name,
            pp.business_name
        FROM bookings b
        JOIN services s ON s.id = b.service_id
        JOIN users cu ON cu.id = b.customer_id
        JOIN users pu ON pu.id = b.provider_id
        LEFT JOIN provider_profiles pp ON pp.user_id = pu.id
        WHERE 1=1
    ";
    $params = [];

    if (!empty($search)) {
        $sql .= " AND (b.booking_number LIKE ? OR s.title LIKE ? OR cu.name LIKE ? OR pu.name LIKE ? OR pp.business_name LIKE ?)";
        $wc = "%{$search}%";
        array_push($params, $wc, $wc, $wc, $wc, $wc);
    }

    if ($tab !== 'all') {
        $sql .= " AND b.status = ?";
        $params[] = $tab;
    }

    $sql .= " ORDER BY b.id DESC";
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $bookings = $stmt->fetchAll();

} catch (Throwable $e) {
    setFlash('danger', safeExceptionMessage($e, 'AdminBookings', 'Unable to load bookings ledger right now.'));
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
                    <i class="bi bi-calendar-check-fill"></i>
                </div>
                <div>
                    <h3 class="fw-bold text-navy mb-0" style="font-size: 1.4rem;">All Marketplace Bookings</h3>
                    <p class="text-muted small mb-0 mt-1">Track customer appointments, provider fulfillment, and payment statuses.</p>
                </div>
            </div>
            <span class="root-admin-pill">
                <i class="bi bi-shield-lock-fill"></i> Order Ledger
            </span>
        </div>

        <!-- Search & Filter Tabs -->
        <form method="GET" class="bg-white p-3 rounded-4 shadow-sm border mb-3 row g-2 align-items-center">
            <input type="hidden" name="status" value="<?= e($tab) ?>">
            <div class="col-md-10">
                <input type="text" name="q" class="form-control rounded-pill px-3" value="<?= e($search) ?>" placeholder="Search by booking #HS-..., service, customer, or provider...">
            </div>
            <div class="col-md-2 d-grid">
                <button type="submit" class="btn btn-hs-primary rounded-pill">Search</button>
            </div>
        </form>

        <div class="bg-white p-2 rounded-4 shadow-sm border mb-4 d-flex flex-wrap gap-1">
            <a href="<?= url('admin/bookings.php?status=all') ?>" class="btn btn-sm rounded-3 fw-semibold <?= ($tab === 'all') ? 'btn-hs-primary' : 'btn-light text-muted' ?>">
                All (<?= count($bookings) ?>)
            </a>
            <a href="<?= url('admin/bookings.php?status=pending') ?>" class="btn btn-sm rounded-3 fw-semibold <?= ($tab === 'pending') ? 'btn-hs-primary' : 'btn-light text-muted' ?>">
                Pending
            </a>
            <a href="<?= url('admin/bookings.php?status=accepted') ?>" class="btn btn-sm rounded-3 fw-semibold <?= ($tab === 'accepted') ? 'btn-hs-primary' : 'btn-light text-muted' ?>">
                Accepted
            </a>
            <a href="<?= url('admin/bookings.php?status=on_the_way') ?>" class="btn btn-sm rounded-3 fw-semibold <?= ($tab === 'on_the_way') ? 'btn-hs-primary' : 'btn-light text-muted' ?>">
                On the Way
            </a>
            <a href="<?= url('admin/bookings.php?status=in_progress') ?>" class="btn btn-sm rounded-3 fw-semibold <?= ($tab === 'in_progress') ? 'btn-hs-primary' : 'btn-light text-muted' ?>">
                In Progress
            </a>
            <a href="<?= url('admin/bookings.php?status=completed') ?>" class="btn btn-sm rounded-3 fw-semibold <?= ($tab === 'completed') ? 'btn-hs-primary' : 'btn-light text-muted' ?>">
                Completed
            </a>
            <a href="<?= url('admin/bookings.php?status=cancelled') ?>" class="btn btn-sm rounded-3 fw-semibold <?= ($tab === 'cancelled') ? 'btn-hs-primary' : 'btn-light text-muted' ?>">
                Cancelled
            </a>
        </div>

        <!-- Bookings Table -->
        <div class="card border-0 shadow-sm rounded-4 overflow-hidden bg-white">
            <div class="table-responsive">
                <table class="table table-hs mb-0">
                    <thead>
                        <tr>
                            <th>Order #</th>
                            <th>Service</th>
                            <th>Customer</th>
                            <th>Provider</th>
                            <th>Date & Time</th>
                            <th>Amount</th>
                            <th>Payment</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($bookings)): ?>
                            <?php foreach ($bookings as $b): ?>
                                <tr>
                                    <td>
                                        <span class="fw-bold text-dark">#<?= e($b['booking_number']) ?></span>
                                    </td>
                                    <td>
                                        <div class="fw-semibold text-dark"><?= e($b['service_title']) ?></div>
                                    </td>
                                    <td>
                                        <div class="small fw-semibold text-dark"><?= e($b['customer_name']) ?></div>
                                        <div class="text-muted" style="font-size: 0.72rem;"><?= e($b['customer_phone']) ?></div>
                                    </td>
                                    <td>
                                        <div class="small text-muted"><?= e($b['business_name'] ?: $b['provider_name']) ?></div>
                                    </td>
                                    <td>
                                        <div class="small fw-semibold"><?= formatDate($b['booking_date'], 'd M Y') ?></div>
                                        <div class="text-muted" style="font-size: 0.72rem;"><?= date('h:i A', strtotime($b['booking_time'])) ?></div>
                                    </td>
                                    <td>
                                        <span class="fw-bold text-dark"><?= formatCurrency($b['total_amount']) ?></span>
                                    </td>
                                    <td>
                                        <div><?= getPaymentBadge($b['payment_status']) ?></div>
                                        <div class="text-muted" style="font-size: 0.72rem;"><?= ucfirst(e($b['payment_method'])) ?></div>
                                    </td>
                                    <td>
                                        <?= getStatusBadge($b['status']) ?>
                                    </td>
                                    <td class="text-end">
                                        <div class="d-inline-flex gap-1">
                                            <a href="<?= url('customer/track-booking.php?id=' . (int)$b['id']) ?>" class="btn btn-outline-dark btn-sm rounded-pill" title="Live Track &amp; Details">
                                                <i class="bi bi-geo-alt"></i>
                                            </a>
                                            <?php if ($b['payment_status'] === 'pending'): ?>
                                                <form method="POST" class="d-inline">
                                                    <?= csrfField() ?>
                                                    <input type="hidden" name="action" value="mark_paid">
                                                    <input type="hidden" name="booking_id" value="<?= (int)$b['id'] ?>">
                                                    <button type="submit" class="btn btn-outline-success btn-sm rounded-pill" title="Mark Payment Paid">
                                                        <i class="bi bi-check2"></i>
                                                    </button>
                                                </form>
                                            <?php elseif ($b['payment_status'] === 'paid'): ?>
                                                <form method="POST" class="d-inline" onsubmit="return confirm('Mark payment as refunded?');">
                                                    <?= csrfField() ?>
                                                    <input type="hidden" name="action" value="refund_payment">
                                                    <input type="hidden" name="booking_id" value="<?= (int)$b['id'] ?>">
                                                    <button type="submit" class="btn btn-outline-secondary btn-sm rounded-pill" title="Refund Payment">
                                                        <i class="bi bi-arrow-counterclockwise"></i>
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                            <?php if (!in_array($b['status'], ['completed', 'cancelled', 'rejected'], true)): ?>
                                                <form method="POST" class="d-inline" onsubmit="return confirm('Cancel this booking as Admin?');">
                                                    <?= csrfField() ?>
                                                    <input type="hidden" name="action" value="cancel_booking">
                                                    <input type="hidden" name="booking_id" value="<?= (int)$b['id'] ?>">
                                                    <button type="submit" class="btn btn-outline-danger btn-sm rounded-pill" title="Cancel Booking">
                                                        <i class="bi bi-x-lg"></i>
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="9" class="text-center py-4 text-muted">No bookings found.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>
</div>

<?php require_once INCLUDES_PATH . '/footer.php'; ?>
