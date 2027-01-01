<?php
/**
 * Customer Bookings & Review Management
 * HomeServices Booking Marketplace
 */

require_once __DIR__ . '/../config/config.php';
requireLogin();
requireRole(ROLE_CUSTOMER);

$pageTitle = 'My Bookings - HomeServices';
$userId = currentUserId();
$allowedTabs = ['all', 'pending', 'accepted', 'on_the_way', 'in_progress', 'completed', 'cancelled'];
$tab = sanitizeInput($_GET['status'] ?? 'all');
if (!in_array($tab, $allowedTabs, true)) {
    $tab = 'all';
}

$bookings = [];

try {
    $db = getDB();

    // Handle Review Submission
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'submit_review') {
        verifyCsrfOrDie();

        $bookingId = (int)($_POST['booking_id'] ?? 0);
        $rating = (int)($_POST['rating'] ?? 5);
        $comment = sanitizeInput($_POST['comment'] ?? '');

        if ($rating < 1 || $rating > 5) {
            setFlash('danger', 'Please select a valid star rating between 1 and 5.');
            redirect('customer/bookings.php');
        }
        if (empty($comment)) {
            setFlash('warning', 'Please enter a short review comment.');
            redirect('customer/bookings.php');
        }

        // Verify booking belongs to this customer and is completed
        $stmtChk = $db->prepare("
            SELECT b.*, s.provider_id, s.id as service_id 
            FROM bookings b
            JOIN services s ON s.id = b.service_id
            WHERE b.id = ? AND b.customer_id = ? AND b.status = 'completed'
            LIMIT 1
        ");
        $stmtChk->execute([$bookingId, $userId]);
        $bk = $stmtChk->fetch();

        if ($bk) {
            $db->beginTransaction();
            // Check if already reviewed
            $stmtRevExists = $db->prepare("SELECT id FROM reviews WHERE booking_id = ? LIMIT 1");
            $stmtRevExists->execute([$bookingId]);

            if ($stmtRevExists->fetch()) {
                $db->rollBack();
                setFlash('warning', 'You have already submitted a review for this booking.');
            } else {
                // Insert Review
                $stmtInsRev = $db->prepare("
                    INSERT INTO reviews (booking_id, customer_id, provider_id, service_id, rating, comment, created_at)
                    VALUES (?, ?, ?, ?, ?, ?, NOW())
                ");
                $stmtInsRev->execute([$bookingId, $userId, $bk['provider_id'], $bk['service_id'], $rating, $comment]);

                // Update Provider average rating and count
                $stmtAvg = $db->prepare("
                    SELECT AVG(rating) as avg_rating, COUNT(*) as cnt 
                    FROM reviews 
                    WHERE provider_id = ?
                ");
                $stmtAvg->execute([$bk['provider_id']]);
                $avgData = $stmtAvg->fetch();

                $stmtUpdProfile = $db->prepare("
                    UPDATE provider_profiles 
                    SET rating_avg = ?, rating_count = ? 
                    WHERE user_id = ?
                ");
                $stmtUpdProfile->execute([
                    round((float)$avgData['avg_rating'], 2),
                    (int)$avgData['cnt'],
                    $bk['provider_id']
                ]);

                $db->commit();
                setFlash('success', 'Thank you! Your verified review has been published.');
                redirect('customer/bookings.php');
            }
        } else {
            setFlash('danger', 'Invalid booking for review submission.');
        }
    }

    // Handle Booking Cancellation
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'cancel_booking') {
        verifyCsrfOrDie();

        $bookingId = (int)($_POST['booking_id'] ?? 0);
        $cancelReason = sanitizeInput($_POST['cancellation_reason'] ?? 'Cancelled by customer');

        // Check if eligible for cancellation (pending or accepted)
        $stmtCancel = $db->prepare("
            UPDATE bookings 
            SET status = 'cancelled', cancellation_reason = ?, updated_at = NOW()
            WHERE id = ? AND customer_id = ? AND status IN ('pending', 'accepted')
        ");
        $stmtCancel->execute([$cancelReason, $bookingId, $userId]);

        if ($stmtCancel->rowCount() > 0) {
            setFlash('info', 'Your booking has been cancelled successfully.');
        } else {
            setFlash('warning', 'This booking cannot be cancelled because it is already in progress or completed.');
        }
        redirect('customer/bookings.php');
    }

    // Fetch Bookings with Review status
    $sql = "
        SELECT 
            b.*,
            s.title as service_title,
            s.image as service_image,
            u.name as provider_name,
            p.business_name,
            p.city as provider_city,
            r.id as review_id,
            r.rating as review_rating,
            r.comment as review_comment
        FROM bookings b
        JOIN services s ON s.id = b.service_id
        JOIN users u ON u.id = b.provider_id
        LEFT JOIN provider_profiles p ON p.user_id = u.id
        LEFT JOIN reviews r ON r.booking_id = b.id
        WHERE b.customer_id = ?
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
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }
    setFlash('danger', safeExceptionMessage($e, 'CustomerBookings', 'Unable to load bookings right now.'));
}

require_once INCLUDES_PATH . '/header.php';
?>

<div class="dashboard-wrapper">
    <!-- Sidebar -->
    <aside class="dashboard-sidebar">
        <div class="sidebar-nav-title">Customer Menu</div>
        <a href="<?= url('customer/dashboard.php') ?>" class="sidebar-link">
            <i class="bi bi-speedometer2"></i> Dashboard
        </a>
        <a href="<?= url('customer/bookings.php') ?>" class="sidebar-link active">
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
                <h3 class="fw-bold text-dark mb-1">My Bookings</h3>
                <p class="text-muted small mb-0">View booking schedule, manage appointments, and write reviews.</p>
            </div>
            <a href="<?= url('services.php') ?>" class="btn btn-hs-primary">
                <i class="bi bi-plus-circle me-1"></i> Book Another Service
            </a>
        </div>

        <!-- Filter Tabs -->
        <div class="bg-white p-2 rounded-4 shadow-sm border mb-4 d-flex flex-wrap gap-1">
            <a href="<?= url('customer/bookings.php?status=all') ?>" 
               class="btn btn-sm rounded-3 fw-semibold <?= ($tab === 'all') ? 'btn-hs-primary' : 'btn-light text-muted' ?>">
                All Bookings
            </a>
            <a href="<?= url('customer/bookings.php?status=pending') ?>" 
               class="btn btn-sm rounded-3 fw-semibold <?= ($tab === 'pending') ? 'btn-hs-primary' : 'btn-light text-muted' ?>">
                Pending
            </a>
            <a href="<?= url('customer/bookings.php?status=accepted') ?>" 
               class="btn btn-sm rounded-3 fw-semibold <?= ($tab === 'accepted') ? 'btn-hs-primary' : 'btn-light text-muted' ?>">
                Accepted
            </a>
            <a href="<?= url('customer/bookings.php?status=on_the_way') ?>" 
               class="btn btn-sm rounded-3 fw-semibold <?= ($tab === 'on_the_way') ? 'btn-hs-primary' : 'btn-light text-muted' ?>">
                On the Way
            </a>
            <a href="<?= url('customer/bookings.php?status=in_progress') ?>" 
               class="btn btn-sm rounded-3 fw-semibold <?= ($tab === 'in_progress') ? 'btn-hs-primary' : 'btn-light text-muted' ?>">
                In Progress
            </a>
            <a href="<?= url('customer/bookings.php?status=completed') ?>" 
               class="btn btn-sm rounded-3 fw-semibold <?= ($tab === 'completed') ? 'btn-hs-primary' : 'btn-light text-muted' ?>">
                Completed
            </a>
            <a href="<?= url('customer/bookings.php?status=cancelled') ?>" 
               class="btn btn-sm rounded-3 fw-semibold <?= ($tab === 'cancelled') ? 'btn-hs-primary' : 'btn-light text-muted' ?>">
                Cancelled
            </a>
        </div>

        <!-- Bookings List -->
        <?php if (!empty($bookings)): ?>
            <div class="d-flex flex-column gap-3">
                <?php foreach ($bookings as $b): ?>
                    <div class="card border-0 shadow-sm rounded-4 p-4 bg-white">
                        <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
                            <div>
                                <span class="badge bg-light text-dark border px-3 py-1 rounded-pill fw-bold">
                                    #<?= e($b['booking_number']) ?>
                                </span>
                                <span class="ms-2"><?= getStatusBadge($b['status']) ?></span>
                                <span class="ms-1"><?= getPaymentBadge($b['payment_status']) ?></span>
                            </div>
                            <div class="text-end">
                                <span class="fs-4 fw-bold text-dark"><?= formatCurrency($b['total_amount']) ?></span>
                                <div class="text-muted small"><?= ucfirst(e($b['payment_method'])) ?> payment</div>
                            </div>
                        </div>

                        <div class="row align-items-center g-3">
                            <div class="col-md-2 text-center text-md-start">
                                <img src="<?= e(mediaUrl($b['service_image'])) ?>" 
                                     alt="<?= e($b['service_title']) ?>" class="rounded-3 img-fluid object-fit-cover" style="width: 100px; height: 80px;">
                            </div>

                            <div class="col-md-6">
                                <h5 class="fw-bold text-dark mb-1"><?= e($b['service_title']) ?></h5>
                                <div class="text-muted small mb-1">
                                    <i class="bi bi-person-fill text-teal" style="color: var(--hs-primary);"></i> Provider: <strong><?= e($b['business_name'] ?: $b['provider_name']) ?></strong>
                                </div>
                                <div class="text-secondary small">
                                    <i class="bi bi-calendar3 me-1"></i> Scheduled for: <strong><?= formatDate($b['booking_date'], 'd M Y') ?></strong> at <?= date('h:i A', strtotime($b['booking_time'])) ?>
                                </div>
                                <?php if (!empty($b['notes'])): ?>
                                    <div class="text-muted small mt-1 fst-italic">Note: "<?= e($b['notes']) ?>"</div>
                                <?php endif; ?>
                            </div>

                            <div class="col-md-4 text-md-end">
                                <!-- Actions depending on status -->
                                <div class="d-flex flex-wrap gap-2 justify-content-md-end">
                                    <?php if (in_array($b['status'], ['pending', 'accepted', 'on_the_way', 'in_progress'], true)): ?>
                                        <a href="<?= url('customer/track-booking.php?id=' . $b['id']) ?>" class="btn btn-hs-primary btn-sm rounded-pill px-3">
                                            <i class="bi bi-geo-alt-fill me-1"></i> Track Live
                                        </a>
                                    <?php endif; ?>

                                    <?php if (in_array($b['status'], ['pending', 'accepted'], true)): ?>
                                        <form method="POST" class="d-inline" onsubmit="return confirm('Are you sure you want to cancel this booking?');">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="action" value="cancel_booking">
                                            <input type="hidden" name="booking_id" value="<?= $b['id'] ?>">
                                            <button type="submit" class="btn btn-outline-danger btn-sm rounded-pill px-3">
                                                <i class="bi bi-x-circle me-1"></i> Cancel Booking
                                            </button>
                                        </form>
                                    <?php elseif ($b['status'] === 'completed'): ?>
                                        <a href="<?= url('customer/track-booking.php?id=' . $b['id']) ?>" class="btn btn-outline-secondary btn-sm rounded-pill px-3">
                                            <i class="bi bi-clock-history me-1"></i> Timeline
                                        </a>
                                        <?php if ($b['review_id']): ?>
                                            <div class="badge bg-success-subtle text-success border border-success-subtle px-3 py-2 rounded-pill">
                                                <i class="bi bi-star-fill text-warning me-1"></i> Rated <?= $b['review_rating'] ?>/5 Stars
                                            </div>
                                        <?php else: ?>
                                            <button type="button" class="btn btn-hs-primary btn-sm rounded-pill px-3" 
                                                    data-bs-toggle="modal" data-bs-target="#reviewModal<?= $b['id'] ?>">
                                                <i class="bi bi-star me-1"></i> Rate & Review
                                            </button>

                                        <!-- Review Submission Modal -->
                                        <div class="modal fade" id="reviewModal<?= $b['id'] ?>" tabindex="-1" aria-hidden="true">
                                            <div class="modal-dialog modal-dialog-centered">
                                                <div class="modal-content rounded-4 border-0">
                                                    <div class="modal-header border-bottom">
                                                        <h5 class="modal-title fw-bold text-dark">Submit Review</h5>
                                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                    </div>
                                                    <form method="POST">
                                                        <?= csrfField() ?>
                                                        <input type="hidden" name="action" value="submit_review">
                                                        <input type="hidden" name="booking_id" value="<?= $b['id'] ?>">
                                                        <div class="modal-body text-start">
                                                            <div class="mb-3">
                                                                <label class="form-label fw-semibold small text-dark">Rating (1 to 5 Stars)</label>
                                                                <select name="rating" class="form-select">
                                                                    <option value="5">★★★★★ - Excellent (5 Stars)</option>
                                                                    <option value="4">★★★★☆ - Very Good (4 Stars)</option>
                                                                    <option value="3">★★★☆☆ - Average (3 Stars)</option>
                                                                    <option value="2">★★☆☆☆ - Poor (2 Stars)</option>
                                                                    <option value="1">★☆☆☆☆ - Terrible (1 Star)</option>
                                                                </select>
                                                            </div>
                                                            <div class="mb-3">
                                                                <label class="form-label fw-semibold small text-dark">Your Review Feedback</label>
                                                                <textarea name="comment" class="form-control" rows="3" placeholder="Share your experience with this service provider..." required></textarea>
                                                            </div>
                                                        </div>
                                                        <div class="modal-footer border-top">
                                                            <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                                                            <button type="submit" class="btn btn-hs-primary">Publish Review</button>
                                                        </div>
                                                    </form>
                                                </div>
                                            </div>
                                        </div>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="card border-0 shadow-sm rounded-4 p-5 text-center bg-white">
                <i class="bi bi-calendar-x fs-1 text-muted mb-3"></i>
                <h5 class="fw-bold text-dark">No Bookings Found</h5>
                <p class="text-muted small">You don't have any <?= ($tab !== 'all') ? e($tab) : '' ?> bookings at the moment.</p>
                <div>
                    <a href="<?= url('services.php') ?>" class="btn btn-hs-primary rounded-pill px-4">Browse Services</a>
                </div>
            </div>
        <?php endif; ?>
    </main>
</div>

<?php require_once INCLUDES_PATH . '/footer.php'; ?>
