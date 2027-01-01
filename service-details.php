<?php
/**
 * Service Details & Booking Action
 * HomeServices Booking Marketplace
 */

require_once __DIR__ . '/config/config.php';
require_once INCLUDES_PATH . '/location_db_setup.php';
ensureLocationsTableExists();

$serviceId = (int)($_GET['id'] ?? 0);
if ($serviceId <= 0) {
    setFlash('warning', 'Please select a valid service.');
    redirect('services.php');
}

$service = null;
$reviews = [];
$customerAddresses = [];
$isCustomer = hasRole(ROLE_CUSTOMER);
$currentUser = currentUser();
$nextAvailableSlot = null;
$initialSchedule = null;
$initialDate = date('Y-m-d');

try {
    $db = getDB();

    // Fetch Service with Category and Provider details
    $stmtService = $db->prepare("
        SELECT 
            s.*,
            c.name as category_name,
            c.slug as category_slug,
            u.id as provider_user_id,
            u.name as provider_name,
            u.avatar as provider_avatar,
            p.business_name,
            p.bio as provider_bio,
            p.experience_years,
            p.city as provider_city,
            p.service_areas,
            p.postal_code as provider_pincode,
            p.rating_avg,
            p.rating_count
        FROM services s
        JOIN categories c ON c.id = s.category_id
        JOIN users u ON u.id = s.provider_id
        JOIN provider_profiles p ON p.user_id = u.id
        WHERE s.id = ? AND s.is_active = 1 AND p.is_approved = 1 AND u.status = 'active'
        LIMIT 1
    ");
    $stmtService->execute([$serviceId]);
    $service = $stmtService->fetch();

    if (!$service) {
        setFlash('danger', 'The requested service was not found or is currently unavailable.');
        redirect('services.php');
    }

    // Fetch Reviews for this service
    $stmtReviews = $db->prepare("
        SELECT r.*, u.name as customer_name, u.avatar as customer_avatar
        FROM reviews r
        JOIN users u ON u.id = r.customer_id
        WHERE r.service_id = ?
        ORDER BY r.id DESC
        LIMIT 10
    ");
    $stmtReviews->execute([$serviceId]);
    $reviews = $stmtReviews->fetchAll();

    // If logged in customer, fetch their saved addresses
    if ($isCustomer) {
        $stmtAddr = $db->prepare("SELECT * FROM addresses WHERE user_id = ? ORDER BY is_default DESC, id DESC");
        $stmtAddr->execute([$currentUser['id']]);
        $customerAddresses = $stmtAddr->fetchAll();
    }

    // Smart availability computation (earliest open slot + default day schedule)
    $nextAvailableSlot = findNextAvailableSlot($db, (int)$service['provider_user_id'], 7);
    $initialDate = $nextAvailableSlot['date'] ?? date('Y-m-d', strtotime('+1 day'));
    $initialSchedule = getProviderSlotSchedule($db, (int)$service['provider_user_id'], $initialDate);

} catch (Throwable $e) {
    setFlash('danger', safeExceptionMessage($e, 'ServiceDetails', 'Unable to load service details right now.'));
    redirect('services.php');
}

// Handle Booking Form Submission
$bookingError = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'book_service') {
    requireLogin();
    requireRole(ROLE_CUSTOMER);
    verifyCsrfOrDie();

    $bookingDate = sanitizeInput($_POST['booking_date'] ?? '');
    $bookingTime = sanitizeInput($_POST['booking_time'] ?? '');
    $addressId = !empty($_POST['address_id']) ? (int)$_POST['address_id'] : null;
    $paymentMethod = ($_POST['payment_method'] ?? 'cash') === 'online' ? 'online' : 'cash';
    $notes = sanitizeInput($_POST['notes'] ?? '');

    // If customer entered a new address directly in form
    $newAddressLine = sanitizeInput($_POST['new_address_line1'] ?? '');
    $newCity = sanitizeInput($_POST['new_city'] ?? '');
    $newPincode = sanitizeInput($_POST['new_pincode'] ?? '');

    // Validations
    $parsedDate = DateTime::createFromFormat('Y-m-d', $bookingDate);
    $isDateValid = $parsedDate && $parsedDate->format('Y-m-d') === $bookingDate && $bookingDate >= date('Y-m-d');
    $isTimeValid = !empty($bookingTime) && (bool)preg_match('/^([01]?\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $bookingTime);

    if (!$isDateValid) {
        $bookingError = 'Please select a valid upcoming service date.';
    } elseif (!$isTimeValid) {
        $bookingError = 'Please select a valid service time slot.';
    } elseif (!$addressId && empty($newAddressLine)) {
        $bookingError = 'Please choose an existing address or enter a new service location.';
    } elseif (!$addressId && !empty($newPincode) && !preg_match('/^\d{6}$/', $newPincode)) {
        $bookingError = 'Please enter a valid 6-digit Indian PIN code.';
    }

    if (!$bookingError) {
        try {
            $db->beginTransaction();

            // Server-side Smart Availability & Race-Safe Capacity Guard
            $normalizedTime = strlen($bookingTime) === 5 ? $bookingTime . ':00' : $bookingTime;
            $slotCheck = getProviderSlotSchedule($db, (int)$service['provider_user_id'], $bookingDate);
            $slotValid = false;
            $slotMaxCap = 1;
            foreach ($slotCheck['slots'] as $sl) {
                if ($sl['time'] === $normalizedTime && $sl['status'] === 'available') {
                    $slotValid = true;
                    $slotMaxCap = (int)$sl['max_capacity'];
                    break;
                }
            }
            if (!$slotValid) {
                throw new RuntimeException($slotCheck['reason'] ?: 'Selected time slot is no longer available. Please choose another slot.');
            }

            // Lock active bookings in that slot to prevent concurrent double-booking
            $stmtLockSlot = $db->prepare("
                SELECT COUNT(*) FROM bookings
                WHERE provider_id = ? AND booking_date = ? AND booking_time = ? AND status NOT IN ('cancelled', 'rejected')
                FOR UPDATE
            ");
            $stmtLockSlot->execute([(int)$service['provider_user_id'], $bookingDate, $normalizedTime]);
            if ((int)$stmtLockSlot->fetchColumn() >= $slotMaxCap) {
                throw new RuntimeException('That time slot was just booked by another customer. Please select another slot.');
            }

            // Prevent duplicate booking by same customer on same date/time
            $stmtCustDup = $db->prepare("
                SELECT COUNT(*) FROM bookings
                WHERE customer_id = ? AND provider_id = ? AND booking_date = ? AND booking_time = ? AND status NOT IN ('cancelled', 'rejected')
            ");
            $stmtCustDup->execute([$currentUser['id'], (int)$service['provider_user_id'], $bookingDate, $normalizedTime]);
            if ((int)$stmtCustDup->fetchColumn() > 0) {
                throw new RuntimeException('You already have an active booking with this provider at that date & time.');
            }
            $bookingTime = $normalizedTime;

            $activeUserLoc = getUserLocation();
            $custLat = !empty($activeUserLoc['lat']) ? (float)$activeUserLoc['lat'] : null;
            $custLng = !empty($activeUserLoc['lng']) ? (float)$activeUserLoc['lng'] : null;

            // Save new address if provided
            if (!$addressId && !empty($newAddressLine)) {
                $newTitle = sanitizeInput($_POST['new_address_title'] ?? 'Home');
                $newAddressLine2 = sanitizeInput($_POST['new_address_line2'] ?? '');
                $newState = sanitizeInput($_POST['new_state'] ?? 'Delhi NCR');

                if (!$custLat || !$custLng) {
                    $resolvedAddrCoords = resolveProviderCoordinates($db, $newCity ?: 'Delhi', $newPincode ?: '');
                    $custLat = $resolvedAddrCoords['lat'];
                    $custLng = $resolvedAddrCoords['lng'];
                }

                $stmtNewAddr = $db->prepare("
                    INSERT INTO addresses (user_id, title, recipient_name, recipient_phone, address_line1, address_line2, city, state, postal_code, latitude, longitude, is_default, created_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, NOW())
                ");
                $stmtNewAddr->execute([
                    $currentUser['id'],
                    $newTitle ?: 'Home',
                    $currentUser['name'],
                    $currentUser['phone'],
                    $newAddressLine,
                    $newAddressLine2,
                    $newCity ?: 'Delhi',
                    $newState ?: 'Delhi NCR',
                    $newPincode ?: '110001',
                    $custLat,
                    $custLng
                ]);
                $addressId = (int)$db->lastInsertId();
            } elseif ($addressId) {
                $stmtSelAddr = $db->prepare("SELECT latitude, longitude, city, postal_code FROM addresses WHERE id = ? AND user_id = ? LIMIT 1");
                $stmtSelAddr->execute([$addressId, $currentUser['id']]);
                $selAddr = $stmtSelAddr->fetch();
                if (!$selAddr) {
                    throw new RuntimeException('Selected service address does not belong to your account.');
                }
                if (!empty($selAddr['latitude']) && !empty($selAddr['longitude'])) {
                    $custLat = (float)$selAddr['latitude'];
                    $custLng = (float)$selAddr['longitude'];
                } elseif (!$custLat || !$custLng) {
                    $resolvedAddrCoords = resolveProviderCoordinates($db, $selAddr['city'] ?? 'Delhi', $selAddr['postal_code'] ?? '');
                    $custLat = $resolvedAddrCoords['lat'];
                    $custLng = $resolvedAddrCoords['lng'];
                }
            }

            // Create Booking
            $bookingNumber = generateBookingNumber();
            $paymentStatus = ($paymentMethod === 'online') ? 'paid' : 'pending'; // In mock structure

            $stmtCreate = $db->prepare("
                INSERT INTO bookings (
                    booking_number, customer_id, provider_id, service_id, address_id,
                    booking_date, booking_time, status, total_amount, payment_method, 
                    payment_status, notes, customer_lat, customer_lng, created_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, 'pending', ?, ?, ?, ?, ?, ?, NOW())
            ");
            $stmtCreate->execute([
                $bookingNumber,
                $currentUser['id'],
                $service['provider_user_id'],
                $service['id'],
                $addressId,
                $bookingDate,
                $bookingTime,
                $service['price'],
                $paymentMethod,
                $paymentStatus,
                $notes,
                $custLat,
                $custLng
            ]);
            $bookingId = (int)$db->lastInsertId();

            // Record Payment ledger
            $stmtPay = $db->prepare("
                INSERT INTO payments (
                    booking_id, customer_id, amount, payment_method, 
                    transaction_id, status, paid_at, created_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
            ");
            $txnId = ($paymentMethod === 'online') ? 'TXN_ONLINE_' . time() : 'TXN_CASH_' . time();
            $paidAt = ($paymentMethod === 'online') ? date('Y-m-d H:i:s') : null;
            $payStatus = ($paymentMethod === 'online') ? 'completed' : 'pending';

            $stmtPay->execute([
                $bookingId,
                $currentUser['id'],
                $service['price'],
                $paymentMethod,
                $txnId,
                $payStatus,
                $paidAt
            ]);

            // Notify Provider of new incoming booking
            createNotification(
                $db,
                $service['provider_user_id'],
                'New Booking Request #' . $bookingNumber,
                "Customer {$currentUser['name']} booked {$service['title']} for " . formatDate($bookingDate, 'd M Y') . " at {$bookingTime}.",
                'provider/bookings.php'
            );

            // Notify Customer
            createNotification(
                $db,
                $currentUser['id'],
                'Booking Submitted #' . $bookingNumber,
                "Your booking for {$service['title']} has been submitted. Provider will accept shortly.",
                'customer/bookings.php'
            );

            $db->commit();

            setFlash('success', "Booking #{$bookingNumber} confirmed successfully! You can track status in your dashboard.");
            redirect('customer/bookings.php');

        } catch (Throwable $e) {
            if (isset($db) && $db->inTransaction()) {
                $db->rollBack();
            }
            $bookingError = safeExceptionMessage($e, 'BookService', 'Unable to complete your booking right now. Please try again.');
        }
    }
}

$pageTitle = e($service['title']) . ' - HomeServices';
require_once INCLUDES_PATH . '/header.php';
?>

<div class="container py-4">
    <!-- Breadcrumb -->
    <nav aria-label="breadcrumb" class="mb-3">
        <ol class="breadcrumb small">
            <li class="breadcrumb-item"><a href="<?= url('') ?>">Home</a></li>
            <li class="breadcrumb-item"><a href="<?= url('services.php') ?>">Services</a></li>
            <li class="breadcrumb-item"><a href="<?= url('services.php?category=' . urlencode($service['category_slug'])) ?>"><?= e($service['category_name']) ?></a></li>
            <li class="breadcrumb-item active text-dark fw-bold"><?= e($service['title']) ?></li>
        </ol>
    </nav>

    <div class="row g-4">
        <!-- Main Service Content -->
        <div class="col-lg-8">
            <!-- Cover Photo & Overview Card -->
            <div class="card border-0 shadow-sm rounded-4 overflow-hidden bg-white mb-4">
                <div class="position-relative" style="height: 380px;">
                    <img src="<?= e(mediaUrl($service['image'])) ?>" 
                         alt="<?= e($service['title']) ?>" 
                         class="w-100 h-100 object-fit-cover">
                    <span class="badge bg-dark bg-opacity-75 text-white position-absolute top-0 start-0 m-3 px-3 py-2 rounded-pill">
                        <i class="bi bi-tag-fill me-1 text-teal" style="color: var(--hs-accent);"></i> <?= e($service['category_name']) ?>
                    </span>
                </div>

                <div class="p-4 p-md-5">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                        <div class="service-rating-chip px-3 py-1">
                            <i class="bi bi-star-fill text-warning"></i>
                            <span class="fs-6 fw-bold"><?= number_format((float)$service['rating_avg'], 1) ?></span>
                            <span class="text-muted fw-normal ms-1">(<?= e($service['rating_count']) ?> reviews)</span>
                        </div>
                        <span class="badge bg-light text-secondary border px-3 py-2 rounded-pill">
                            <i class="bi bi-clock me-1"></i> Est. Duration: <?= e($service['duration_mins']) ?> mins
                        </span>
                    </div>

                    <h2 class="fw-bold text-navy mb-3" style="font-family: var(--hs-font-display); font-size: 2.35rem;"><?= e($service['title']) ?></h2>

                    <div class="d-flex align-items-center gap-3 p-3 bg-light rounded-3 border mb-4">
                        <div class="rounded-circle bg-white text-teal fw-bold d-flex align-items-center justify-content-center shadow-sm" style="width: 48px; height: 48px; color: var(--hs-primary);">
                            <i class="bi bi-person-check-fill fs-4"></i>
                        </div>
                        <div>
                            <div class="fw-bold text-dark mb-0"><?= e($service['business_name'] ?: $service['provider_name']) ?></div>
                            <div class="text-muted small">
                                <i class="bi bi-patch-check-fill text-primary me-1"></i> Verified Partner &bull; <?= e($service['experience_years']) ?> Years Experience &bull; <?= e($service['provider_city']) ?>
                            </div>
                        </div>
                    </div>

                    <h5 class="fw-bold text-dark mb-3">Service Description</h5>
                    <div class="text-secondary leading-relaxed mb-4">
                        <?= nl2br(e($service['description'])) ?>
                    </div>

                    <h5 class="fw-bold text-dark mb-3">What's Included</h5>
                    <div class="row g-2 mb-4">
                        <div class="col-sm-6">
                            <div class="d-flex align-items-center gap-2 small text-secondary">
                                <i class="bi bi-check-circle-fill text-success fs-5"></i>
                                <span>Certified background-checked technician</span>
                            </div>
                        </div>
                        <div class="col-sm-6">
                            <div class="d-flex align-items-center gap-2 small text-secondary">
                                <i class="bi bi-check-circle-fill text-success fs-5"></i>
                                <span>Professional diagnostics and tools included</span>
                            </div>
                        </div>
                        <div class="col-sm-6">
                            <div class="d-flex align-items-center gap-2 small text-secondary">
                                <i class="bi bi-check-circle-fill text-success fs-5"></i>
                                <span>30-Day post-service rework warranty</span>
                            </div>
                        </div>
                        <div class="col-sm-6">
                            <div class="d-flex align-items-center gap-2 small text-secondary">
                                <i class="bi bi-check-circle-fill text-success fs-5"></i>
                                <span>Transparent fixed pricing (No surprise costs)</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Reviews Section -->
            <div class="card border-0 shadow-sm rounded-4 p-4 p-md-5 bg-white">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h4 class="fw-bold text-dark mb-0">Customer Reviews</h4>
                    <span class="badge bg-light text-dark border px-3 py-2 rounded-pill">
                        ★ <?= number_format((float)$service['rating_avg'], 1) ?> out of 5
                    </span>
                </div>

                <?php if (!empty($reviews)): ?>
                    <div class="d-flex flex-column gap-3">
                        <?php foreach ($reviews as $rev): ?>
                            <div class="p-3 rounded-3 bg-light border">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <div class="d-flex align-items-center gap-2">
                                        <div class="rounded-circle bg-teal-subtle text-teal fw-bold d-flex align-items-center justify-content-center" style="width: 34px; height: 34px; background-color: var(--hs-primary-light); color: var(--hs-primary-dark);">
                                            <?= strtoupper(substr($rev['customer_name'] ?? 'C', 0, 1)) ?>
                                        </div>
                                        <div class="fw-bold small text-dark"><?= e($rev['customer_name']) ?></div>
                                    </div>
                                    <div class="text-warning small">
                                        <?php for ($i = 1; $i <= 5; $i++): ?>
                                            <i class="bi <?= ($i <= $rev['rating']) ? 'bi-star-fill' : 'bi-star' ?>"></i>
                                        <?php endfor; ?>
                                    </div>
                                </div>
                                <p class="mb-1 small text-secondary"><?= nl2br(e($rev['comment'])) ?></p>
                                <div class="text-muted text-end" style="font-size: 0.72rem;">
                                    <?= formatDate($rev['created_at'], 'd M Y') ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p class="text-muted small mb-0">No reviews yet for this service package. Be the first to book and rate!</p>
                <?php endif; ?>
            </div>
        </div>

        <!-- Sticky Booking Summary & Action Sidebar -->
        <div class="col-lg-4">
            <div class="card border-0 shadow-lg rounded-4 p-4 bg-white sticky-top" style="top: 90px; z-index: 10;">
                <div class="d-flex justify-content-between align-items-baseline mb-3">
                    <span class="text-muted small">Standard Package Rate</span>
                    <span class="fs-2 fw-bold text-dark"><?= formatCurrency($service['price']) ?></span>
                </div>

                <hr class="my-2">

                <?php 
                $custLoc = getUserLocation(); 
                $isServing = isProviderServingLocation($service, $custLoc);
                ?>
                <div class="p-2 px-3 rounded-3 small mb-3 d-flex align-items-center justify-content-between <?= $isServing ? 'bg-success-subtle text-success-emphasis' : 'bg-warning-subtle text-warning-emphasis' ?>">
                    <div class="d-flex align-items-center gap-2">
                        <i class="bi <?= $isServing ? 'bi-check-circle-fill text-success' : 'bi-exclamation-triangle-fill text-warning' ?>"></i>
                        <span>
                            <?= $isServing ? 'Available in' : 'Provider operates from' ?> 
                            <strong><?= e($isServing ? $custLoc['formatted'] : $service['provider_city']) ?></strong>
                        </span>
                    </div>
                    <button type="button" class="btn btn-sm btn-link p-0 text-decoration-underline small text-dark fw-bold" data-bs-toggle="modal" data-bs-target="#smartLocationModal">
                        Change
                    </button>
                </div>

                <?php if ($bookingError): ?>
                    <div class="alert alert-danger small py-2 px-3 my-3 rounded-3" role="alert">
                        <i class="bi bi-exclamation-triangle-fill me-1"></i> <?= e($bookingError) ?>
                    </div>
                <?php endif; ?>

                <?php if (!isLoggedIn()): ?>
                    <div class="p-3 bg-light rounded-3 border text-center my-3">
                        <i class="bi bi-shield-lock-fill text-teal fs-3 mb-2 d-block" style="color: var(--hs-primary);"></i>
                        <h6 class="fw-bold text-dark">Sign in to book this service</h6>
                        <p class="text-muted small mb-3">Create a free account or login to pick a date & time slot.</p>
                        <a href="<?= url('login.php') ?>" class="btn btn-hs-primary w-100 py-2">
                            Sign In / Register
                        </a>
                    </div>
                <?php elseif (!hasRole(ROLE_CUSTOMER)): ?>
                    <div class="alert alert-info small my-3">
                        <i class="bi bi-info-circle-fill me-1"></i> You are logged in as a <strong><?= ucfirst(currentUserRole()) ?></strong>. Only customer accounts can book services.
                    </div>
                <?php else: ?>
                    <!-- Booking Form for Authenticated Customers -->
                    <form method="POST" action="<?= url('service-details.php?id=' . $service['id']) ?>" class="mt-3">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="book_service">

                        <?php if ($nextAvailableSlot): ?>
                            <div class="p-2 px-3 rounded-3 mb-3 d-flex align-items-center justify-content-between gap-2" style="background: var(--hs-gold-mist); border: 1px solid var(--hs-gold-border);">
                                <div class="small" style="color: var(--hs-primary);">
                                    <i class="bi bi-lightning-charge-fill me-1" style="color: var(--hs-gold-ink);"></i>
                                    Earliest open: <strong><?= e($nextAvailableSlot['day_label']) ?>, <?= e($nextAvailableSlot['short_label']) ?></strong>
                                </div>
                                <button type="button" class="btn btn-link btn-sm p-0 fw-bold text-decoration-underline" style="color: var(--hs-gold-ink); font-size: 0.76rem;" id="btnJumpEarliestSlot" data-date="<?= e($nextAvailableSlot['date']) ?>" data-time="<?= e($nextAvailableSlot['time']) ?>">
                                    Auto-pick
                                </button>
                            </div>
                        <?php else: ?>
                            <div class="alert alert-warning small py-2 px-3 mb-3 rounded-3">
                                <i class="bi bi-calendar-x me-1"></i> No open slots available in the next 7 days. Please pick a later date below.
                            </div>
                        <?php endif; ?>

                        <!-- Smart Quick 7-Day Date Selector + Date Input -->
                        <div class="mb-3">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <label class="form-label fw-semibold small text-dark mb-0">Select Service Date *</label>
                                <input type="date" name="booking_date" id="smartBookingDateInput"
                                       class="form-control form-control-sm w-auto rounded-pill px-3"
                                       min="<?= date('Y-m-d') ?>"
                                       value="<?= e($initialDate) ?>" required>
                            </div>
                            <div class="smart-date-strip" id="smartDateStrip">
                                <?php for ($dIdx = 0; $dIdx < 7; $dIdx++):
                                    $dVal = date('Y-m-d', strtotime("+{$dIdx} days"));
                                    $dDay = ($dIdx === 0) ? 'Today' : (($dIdx === 1) ? 'Tmrw' : date('D', strtotime($dVal)));
                                    $dNum = date('d M', strtotime($dVal));
                                ?>
                                    <button type="button"
                                            class="smart-date-pill <?= $dVal === $initialDate ? 'active' : '' ?>"
                                            data-date="<?= $dVal ?>">
                                        <span class="day-name"><?= $dDay ?></span>
                                        <span class="day-num"><?= $dNum ?></span>
                                    </button>
                                <?php endfor; ?>
                            </div>
                        </div>

                        <!-- Live Interactive Time Slots Grid -->
                        <div class="mb-3">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <label class="form-label fw-semibold small text-dark mb-0">Available Time Slots *</label>
                                <span class="small text-muted" id="slotCapacityHint" style="font-size: 0.72rem;">Live availability</span>
                            </div>
                            <input type="hidden" name="booking_time" id="smartBookingTimeInput" value="<?= e($initialSchedule['first_available'] ?? '') ?>" required>
                            <div id="smartSlotGridContainer">
                                <?php if (!empty($initialSchedule['slots'])): ?>
                                    <div class="smart-slot-grid">
                                        <?php foreach ($initialSchedule['slots'] as $sl):
                                            $isAvail = $sl['status'] === 'available';
                                            $isRec = !empty($sl['recommended']);
                                        ?>
                                            <button type="button"
                                                    class="smart-slot-btn <?= $isRec ? 'active' : '' ?> <?= !$isAvail ? 'slot-disabled' : '' ?>"
                                                    data-time="<?= e($sl['time']) ?>"
                                                    <?= !$isAvail ? 'disabled' : '' ?>>
                                                <div class="slot-time-main"><?= e($sl['short_label']) ?></div>
                                                <div class="slot-time-sub"><?= e($sl['period']) ?></div>
                                                <span class="slot-status-tag <?= $isAvail ? 'tag-open' : 'tag-closed' ?>">
                                                    <?= $sl['status'] === 'past' ? 'Passed' : ($sl['status'] === 'full' ? 'Booked' : ($sl['spots_left'] > 1 ? $sl['spots_left'] . ' left' : 'Open')) ?>
                                                </span>
                                            </button>
                                        <?php endforeach; ?>
                                    </div>
                                <?php else: ?>
                                    <div class="p-3 rounded-3 bg-light border text-center small text-muted">
                                        <?= e($initialSchedule['reason'] ?? 'No slots available for this date.') ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Address Selection -->
                        <div class="mb-3">
                            <div class="d-flex align-items-center justify-content-between mb-2">
                                <label class="form-label fw-bold small text-dark mb-0">
                                    <i class="bi bi-geo-alt-fill text-teal me-1"></i> Service Delivery Address *
                                </label>
                                <span class="badge bg-teal-subtle text-teal rounded-pill small" style="font-size: 0.68rem;">Doorstep</span>
                            </div>

                            <?php if (!empty($customerAddresses)): ?>
                                <!-- Saved Addresses Cards Grid -->
                                <div class="booking-address-cards-list d-flex flex-column gap-2 mb-2" id="bookingAddressCardsContainer">
                                    <?php 
                                    $hasDefault = false;
                                    foreach ($customerAddresses as $a) {
                                        if ($a['is_default']) $hasDefault = true;
                                    }
                                    foreach ($customerAddresses as $idx => $addr): 
                                        $tLower = strtolower($addr['title'] ?? 'home');
                                        $isHome = strpos($tLower, 'home') !== false;
                                        $isOffice = strpos($tLower, 'office') !== false || strpos($tLower, 'work') !== false;
                                        
                                        $iconClass = $isHome ? 'bi-house-heart-fill' : ($isOffice ? 'bi-building-fill' : 'bi-geo-alt-fill');
                                        $iconTheme = $isHome ? 'home-theme' : ($isOffice ? 'office-theme' : 'other-theme');
                                        $isSelected = $addr['is_default'] || (!$hasDefault && $idx === 0);
                                    ?>
                                        <label class="booking-addr-card d-flex align-items-center justify-content-between p-3 rounded-4 border bg-white cursor-pointer <?= $isSelected ? 'active-booking-addr' : '' ?>" data-id="<?= $addr['id'] ?>">
                                            <div class="d-flex align-items-start gap-2.5">
                                                <input type="radio" name="address_id" value="<?= $addr['id'] ?>" class="d-none booking-addr-radio" <?= $isSelected ? 'checked' : '' ?>>
                                                <div class="booking-addr-icon-pill <?= $iconTheme ?>">
                                                    <i class="bi <?= $iconClass ?>"></i>
                                                </div>
                                                <div>
                                                    <div class="d-flex align-items-center gap-1.5">
                                                        <span class="fw-bold text-dark small"><?= e($addr['title']) ?></span>
                                                        <?php if ($addr['is_default']): ?>
                                                            <span class="badge bg-secondary-subtle text-secondary rounded-pill" style="font-size: 0.65rem;">Default</span>
                                                        <?php endif; ?>
                                                    </div>
                                                    <p class="text-secondary small mb-0 line-clamp-1" style="font-size: 0.78rem;">
                                                        <?= e($addr['address_line1']) ?>, <?= e($addr['city']) ?> - <?= e($addr['postal_code']) ?>
                                                    </p>
                                                </div>
                                            </div>
                                            <div class="booking-addr-check-indicator">
                                                <i class="bi <?= $isSelected ? 'bi-check-circle-fill text-teal fs-5' : 'bi-circle text-muted fs-5' ?>"></i>
                                            </div>
                                        </label>
                                    <?php endforeach; ?>

                                    <!-- + Deliver to a New Address Option Card -->
                                    <label class="booking-addr-card d-flex align-items-center justify-content-between p-3 rounded-4 border bg-white cursor-pointer" id="btnToggleNewAddrOption" data-id="new">
                                        <div class="d-flex align-items-center gap-2.5">
                                            <input type="radio" name="address_id" value="" class="d-none booking-addr-radio" id="radioNewAddr">
                                            <div class="booking-addr-icon-pill new-theme">
                                                <i class="bi bi-plus-lg"></i>
                                            </div>
                                            <div>
                                                <span class="fw-bold text-dark small">+ Deliver to a New Address</span>
                                                <div class="text-muted small" style="font-size: 0.72rem;">Enter new doorstep location</div>
                                            </div>
                                        </div>
                                        <div class="booking-addr-check-indicator">
                                            <i class="bi bi-circle text-muted fs-5"></i>
                                        </div>
                                    </label>
                                </div>
                            <?php endif; ?>

                            <!-- New Address Form (Collapsed if saved addresses exist, shown if none) -->
                            <div id="newAddressContainer" class="<?= !empty($customerAddresses) ? 'd-none' : '' ?> p-3 bg-surface rounded-4 border mt-2">
                                <div class="d-flex align-items-center justify-content-between mb-2">
                                    <span class="small fw-bold text-dark"><i class="bi bi-pin-map text-teal me-1"></i> New Service Location</span>
                                    <button type="button" class="btn btn-sm btn-link text-teal p-0 text-decoration-none small" role="button" data-bs-toggle="modal" data-bs-target="#smartLocationModal">
                                        <i class="bi bi-crosshair me-1"></i> Pin on Map
                                    </button>
                                </div>

                                <!-- Address Type Pills -->
                                <div class="mb-2">
                                    <input type="hidden" name="new_address_title" id="bookingAddrTypeInput" value="Home">
                                    <div class="d-flex gap-1.5">
                                        <button type="button" class="btn btn-sm btn-addr-type-pill active py-1 px-3 small" data-type="Home">
                                            <i class="bi bi-house-heart-fill me-1"></i> Home
                                        </button>
                                        <button type="button" class="btn btn-sm btn-addr-type-pill py-1 px-3 small" data-type="Office">
                                            <i class="bi bi-building-fill me-1"></i> Office
                                        </button>
                                        <button type="button" class="btn btn-sm btn-addr-type-pill py-1 px-3 small" data-type="Other">
                                            <i class="bi bi-geo-alt-fill me-1"></i> Other
                                        </button>
                                    </div>
                                </div>

                                <div class="form-floating mb-2">
                                    <input type="text" name="new_address_line1" id="newAddrLine1" class="form-control form-control-sm rounded-3" placeholder="Flat / House / Building" value="<?= !empty($custLoc['area']) ? e($custLoc['area']) : '' ?>">
                                    <label for="newAddrLine1" class="small"><i class="bi bi-house me-1"></i> Flat / House No, Building *</label>
                                </div>

                                <div class="form-floating mb-2">
                                    <input type="text" name="new_address_line2" id="newAddrLine2" class="form-control form-control-sm rounded-3" placeholder="Street / Landmark">
                                    <label for="newAddrLine2" class="small"><i class="bi bi-signpost me-1"></i> Street, Area, Landmark</label>
                                </div>

                                <div class="row g-2">
                                    <div class="col-7">
                                        <div class="form-floating">
                                            <input type="text" name="new_city" id="newCityInput" class="form-control form-control-sm rounded-3" placeholder="City" value="<?= e($custLoc['city'] ?? 'Delhi') ?>">
                                            <label for="newCityInput" class="small"><i class="bi bi-buildings me-1"></i> City</label>
                                        </div>
                                    </div>
                                    <div class="col-5">
                                        <div class="form-floating">
                                            <input type="text" name="new_pincode" id="newPinInput" class="form-control form-control-sm rounded-3" placeholder="Pincode" value="<?= e($custLoc['pincode'] ?? '110001') ?>">
                                            <label for="newPinInput" class="small"><i class="bi bi-hash me-1"></i> PIN Code</label>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Payment Method -->
                        <div class="mb-3">
                            <label class="form-label fw-semibold small text-dark">Payment Method</label>
                            <div class="d-flex flex-column gap-2">
                                <label class="form-check p-2 border rounded-3 bg-light d-flex align-items-center gap-2 cursor-pointer mb-0">
                                    <input class="form-check-input ms-1" type="radio" name="payment_method" value="cash" checked>
                                    <span class="small fw-semibold text-dark"><i class="bi bi-cash-stack text-success me-1"></i> Cash on Service (Pay after job)</span>
                                </label>
                                <label class="form-check p-2 border rounded-3 bg-light d-flex align-items-center gap-2 cursor-pointer mb-0">
                                    <input class="form-check-input ms-1" type="radio" name="payment_method" value="online">
                                    <span class="small fw-semibold text-dark"><i class="bi bi-credit-card-2-front text-primary me-1"></i> Online Payment (Instant)</span>
                                </label>
                            </div>
                        </div>

                        <!-- Special Instructions -->
                        <div class="mb-4">
                            <label class="form-label fw-semibold small text-dark">Notes for Technician (Optional)</label>
                            <textarea name="notes" class="form-control form-control-sm" rows="2" placeholder="e.g. Please call before arrival..."></textarea>
                        </div>

                        <!-- Booking Price Summary Box -->
                        <div class="p-3 bg-light rounded-3 border mb-3 small">
                            <div class="d-flex justify-content-between mb-1">
                                <span class="text-muted">Service Charge</span>
                                <span class="fw-semibold text-dark"><?= formatCurrency($service['price']) ?></span>
                            </div>
                            <div class="d-flex justify-content-between mb-1">
                                <span class="text-muted">Visiting &amp; Convenience Fee</span>
                                <span class="text-success fw-semibold">FREE</span>
                            </div>
                            <hr class="my-2">
                            <div class="d-flex justify-content-between fw-bold text-dark fs-6">
                                <span>Total Payable</span>
                                <span class="text-teal" style="color: var(--hs-primary);"><?= formatCurrency($service['price']) ?></span>
                            </div>
                        </div>

                        <!-- Submit Button -->
                        <button type="submit" class="btn btn-hs-primary w-100 py-3 fw-bold">
                            <i class="bi bi-calendar-check me-1"></i> Confirm & Book Service
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const addrCards = document.querySelectorAll('.booking-addr-card');
    const newAddrContainer = document.getElementById('newAddressContainer');
    const typePills = document.querySelectorAll('#newAddressContainer .btn-addr-type-pill');
    const typeInput = document.getElementById('bookingAddrTypeInput');

    addrCards.forEach(card => {
        card.addEventListener('click', function() {
            addrCards.forEach(c => {
                c.classList.remove('active-booking-addr');
                const radio = c.querySelector('.booking-addr-radio');
                if (radio) radio.checked = false;
                const icon = c.querySelector('.booking-addr-check-indicator i');
                if (icon) {
                    icon.className = 'bi bi-circle text-muted fs-5';
                }
            });

            this.classList.add('active-booking-addr');
            const thisRadio = this.querySelector('.booking-addr-radio');
            if (thisRadio) thisRadio.checked = true;

            const thisIcon = this.querySelector('.booking-addr-check-indicator i');
            if (thisIcon) {
                thisIcon.className = 'bi bi-check-circle-fill text-teal fs-5';
            }

            if (this.getAttribute('data-id') === 'new') {
                if (newAddrContainer) {
                    newAddrContainer.classList.remove('d-none');
                    const line1Input = document.getElementById('newAddrLine1');
                    if (line1Input) line1Input.focus();
                }
            } else {
                if (newAddrContainer) {
                    newAddrContainer.classList.add('d-none');
                }
            }
        });
    });

    typePills.forEach(pill => {
        pill.addEventListener('click', function(e) {
            e.preventDefault();
            typePills.forEach(p => p.classList.remove('active'));
            this.classList.add('active');
            if (typeInput) {
                typeInput.value = this.getAttribute('data-type');
            }
        });
    });

    // Smart Real-Time Availability & Time Slot Fetcher
    const providerIdForSlots = <?= (int)$service['provider_user_id'] ?>;
    const dateInput = document.getElementById('smartBookingDateInput');
    const timeInput = document.getElementById('smartBookingTimeInput');
    const datePills = document.querySelectorAll('.smart-date-pill');
    const slotContainer = document.getElementById('smartSlotGridContainer');
    const slotHint = document.getElementById('slotCapacityHint');
    const jumpEarliestBtn = document.getElementById('btnJumpEarliestSlot');
    const submitBookingBtn = document.querySelector('form button[type="submit"]');

    function bindSlotButtonClicks() {
        if (!slotContainer) return;
        const buttons = slotContainer.querySelectorAll('.smart-slot-btn:not(:disabled)');
        buttons.forEach(btn => {
            btn.addEventListener('click', function() {
                slotContainer.querySelectorAll('.smart-slot-btn').forEach(b => b.classList.remove('active'));
                this.classList.add('active');
                if (timeInput) timeInput.value = this.getAttribute('data-time') || '';
                if (submitBookingBtn) submitBookingBtn.disabled = false;
            });
        });
    }

    function loadSlotsForDate(targetDate, preferredTime = null) {
        if (!targetDate || !slotContainer) return;

        datePills.forEach(p => {
            p.classList.toggle('active', p.getAttribute('data-date') === targetDate);
        });
        if (dateInput) dateInput.value = targetDate;

        slotContainer.innerHTML = '<div class="p-3 rounded-3 bg-light border text-center small text-muted"><span class="spinner-border spinner-border-sm me-2"></span>Checking real-time slots...</div>';
        if (timeInput) timeInput.value = '';
        if (submitBookingBtn) submitBookingBtn.disabled = true;

        const apiUrl = '<?= url("api/check-availability.php") ?>?provider_id=' + encodeURIComponent(providerIdForSlots) + '&date=' + encodeURIComponent(targetDate);
        fetch(apiUrl)
            .then(r => r.json())
            .then(data => {
                if (!data.success || !data.slots || data.slots.length === 0) {
                    slotContainer.innerHTML = `<div class="p-3 rounded-3 bg-light border text-center small text-muted"><i class="bi bi-calendar-x me-1"></i> ${data.reason || 'Provider is unavailable on this date.'}</div>`;
                    if (slotHint) slotHint.textContent = 'Unavailable';
                    return;
                }

                let selectedTime = '';
                const openSlots = data.slots.filter(s => s.status === 'available');
                if (preferredTime && openSlots.some(s => s.time === preferredTime)) {
                    selectedTime = preferredTime;
                } else if (data.first_available) {
                    selectedTime = data.first_available;
                }

                let html = '<div class="smart-slot-grid">';
                data.slots.forEach(sl => {
                    const isAvail = sl.status === 'available';
                    const isActive = isAvail && sl.time === selectedTime;
                    const tagText = sl.status === 'past' ? 'Passed' : (sl.status === 'full' ? 'Booked' : (sl.spots_left > 1 ? `${sl.spots_left} left` : 'Open'));
                    html += `
                        <button type="button"
                                class="smart-slot-btn ${isActive ? 'active' : ''} ${!isAvail ? 'slot-disabled' : ''}"
                                data-time="${sl.time}"
                                ${!isAvail ? 'disabled' : ''}>
                            <div class="slot-time-main">${sl.short_label}</div>
                            <div class="slot-time-sub">${sl.period}</div>
                            <span class="slot-status-tag ${isAvail ? 'tag-open' : 'tag-closed'}">${tagText}</span>
                        </button>
                    `;
                });
                html += '</div>';
                slotContainer.innerHTML = html;

                if (timeInput) timeInput.value = selectedTime;
                if (submitBookingBtn) submitBookingBtn.disabled = !selectedTime;
                if (slotHint) {
                    slotHint.textContent = openSlots.length > 0 ? `${openSlots.length} slot(s) open` : 'Fully booked';
                }
                bindSlotButtonClicks();
            })
            .catch(() => {
                slotContainer.innerHTML = '<div class="alert alert-warning small mb-0">Unable to load availability. Please refresh.</div>';
            });
    }

    datePills.forEach(pill => {
        pill.addEventListener('click', function() {
            loadSlotsForDate(this.getAttribute('data-date'));
        });
    });

    if (dateInput) {
        dateInput.addEventListener('change', function() {
            loadSlotsForDate(this.value);
        });
    }

    if (jumpEarliestBtn) {
        jumpEarliestBtn.addEventListener('click', function() {
            loadSlotsForDate(this.getAttribute('data-date'), this.getAttribute('data-time'));
        });
    }

    bindSlotButtonClicks();
});
</script>

<?php require_once INCLUDES_PATH . '/footer.php'; ?>
