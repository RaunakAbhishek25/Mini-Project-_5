<?php
/**
 * Customer Addresses Management - Premium Redesign
 * HomeServices Booking Marketplace
 * Design: Urban Company & SaaS Dashboard Inspired
 */

require_once __DIR__ . '/../config/config.php';
requireLogin();
requireRole(ROLE_CUSTOMER);

$pageTitle = 'Saved Addresses - HomeServices';
$userId = currentUserId();
$currentUser = currentUser();
$activeLocation = getUserLocation();

$addresses = [];

try {
    $db = getDB();

    // Handle Set Default Address
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'set_default') {
        verifyCsrfOrDie();
        $addrId = (int)($_POST['address_id'] ?? 0);

        $stmtCheck = $db->prepare("SELECT id FROM addresses WHERE id = ? AND user_id = ? LIMIT 1");
        $stmtCheck->execute([$addrId, $userId]);
        if ($stmtCheck->fetch()) {
            $db->beginTransaction();
            $db->prepare("UPDATE addresses SET is_default = 0 WHERE user_id = ?")->execute([$userId]);
            $db->prepare("UPDATE addresses SET is_default = 1 WHERE id = ? AND user_id = ?")->execute([$addrId, $userId]);
            $db->commit();
            setFlash('success', 'Default service delivery address updated.');
        } else {
            setFlash('danger', 'Invalid address selected.');
        }
        redirect('customer/addresses.php');
    }

    // Handle Add Address
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_address') {
        verifyCsrfOrDie();

        $title = sanitizeInput($_POST['title'] ?? 'Home');
        if (!in_array($title, ['Home', 'Office', 'Other'], true)) {
            $title = 'Home';
        }
        $recipientName = sanitizeInput($_POST['recipient_name'] ?? $currentUser['name']);
        $recipientPhone = sanitizeInput($_POST['recipient_phone'] ?? $currentUser['phone']);
        $line1 = sanitizeInput($_POST['address_line1'] ?? '');
        $line2 = sanitizeInput($_POST['address_line2'] ?? '');
        $city = sanitizeInput($_POST['city'] ?? 'Delhi');
        $state = sanitizeInput($_POST['state'] ?? 'Delhi NCR');
        $pincode = sanitizeInput($_POST['postal_code'] ?? '110001');
        $isDefault = !empty($_POST['is_default']) ? 1 : 0;

        if (empty($line1) || empty($recipientName) || empty($recipientPhone)) {
            setFlash('warning', 'Please provide contact name, phone number, and street address.');
        } elseif (!preg_match('/^\d{6}$/', $pincode)) {
            setFlash('warning', 'Please enter a valid 6-digit PIN code.');
        } else {
            $coords = resolveProviderCoordinates($db, $city ?: 'Delhi', $pincode);
            $db->beginTransaction();
            if ($isDefault) {
                $db->prepare("UPDATE addresses SET is_default = 0 WHERE user_id = ?")->execute([$userId]);
            }

            $stmtAdd = $db->prepare("
                INSERT INTO addresses (user_id, title, recipient_name, recipient_phone, address_line1, address_line2, city, state, postal_code, latitude, longitude, is_default, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
            ");
            $stmtAdd->execute([$userId, $title, $recipientName, $recipientPhone, $line1, $line2, $city, $state, $pincode, $coords['lat'], $coords['lng'], $isDefault]);
            $db->commit();
            setFlash('success', 'New address saved successfully.');
            redirect('customer/addresses.php');
        }
    }

    // Handle Delete Address
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_address') {
        verifyCsrfOrDie();
        $addrId = (int)($_POST['address_id'] ?? 0);

        $stmtDel = $db->prepare("DELETE FROM addresses WHERE id = ? AND user_id = ?");
        $stmtDel->execute([$addrId, $userId]);
        setFlash('info', 'Address removed from your profile.');
        redirect('customer/addresses.php');
    }

    $stmt = $db->prepare("SELECT * FROM addresses WHERE user_id = ? ORDER BY is_default DESC, id DESC");
    $stmt->execute([$userId]);
    $addresses = $stmt->fetchAll();

} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }
    setFlash('danger', safeExceptionMessage($e, 'CustomerAddresses', 'Unable to manage addresses right now.'));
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
        <a href="<?= url('customer/bookings.php') ?>" class="sidebar-link">
            <i class="bi bi-receipt"></i> My Bookings
        </a>
        <a href="<?= url('customer/addresses.php') ?>" class="sidebar-link active">
            <i class="bi bi-geo-alt-fill text-teal"></i> Saved Addresses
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
    <main class="dashboard-main bg-surface">
        <!-- Top Bar Summary -->
        <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-3">
            <div>
                <div class="d-flex align-items-center gap-2">
                    <h3 class="fw-bold text-dark mb-0">Saved Addresses</h3>
                    <span class="badge bg-teal-subtle text-teal rounded-pill px-3 py-1 fw-bold">
                        <?= count($addresses) ?> Saved
                    </span>
                </div>
                <p class="text-muted small mb-0 mt-1">
                    Manage your delivery locations for 1-click doorstep appointment bookings.
                </p>
            </div>
            <button class="btn btn-hs-primary rounded-pill px-4 shadow-sm" data-bs-toggle="modal" data-bs-target="#addAddressModal">
                <i class="bi bi-plus-lg me-1"></i> Add New Address
            </button>
        </div>

        <!-- Addresses Grid -->
        <div class="row g-3">
            <?php if (!empty($addresses)): ?>
                <?php foreach ($addresses as $addr): 
                    $tLower = strtolower($addr['title'] ?? 'home');
                    $isHome = strpos($tLower, 'home') !== false;
                    $isOffice = strpos($tLower, 'office') !== false || strpos($tLower, 'work') !== false;
                    
                    if ($isHome) {
                        $cardClass = 'addr-card-home-style';
                        $iconClass = 'bi-house-heart-fill';
                        $badgeBg = 'bg-teal-subtle text-teal';
                    } elseif ($isOffice) {
                        $cardClass = 'addr-card-office-style';
                        $iconClass = 'bi-building-fill';
                        $badgeBg = 'bg-indigo-subtle text-indigo';
                    } else {
                        $cardClass = 'addr-card-other-style';
                        $iconClass = 'bi-geo-alt-fill';
                        $badgeBg = 'bg-warning-subtle text-warning-emphasis';
                    }
                ?>
                    <div class="col-md-6 col-xl-4">
                        <div class="card border-0 shadow-sm rounded-4 p-4 bg-white h-100 position-relative hs-address-card <?= $cardClass ?> <?= $addr['is_default'] ? 'is-default-card' : '' ?>">
                            
                            <!-- Header with Type Badge and Default status -->
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <div class="d-flex align-items-center gap-2">
                                    <div class="addr-type-icon-circle">
                                        <i class="bi <?= $iconClass ?>"></i>
                                    </div>
                                    <span class="badge <?= $badgeBg ?> fw-bold rounded-pill px-2.5 py-1">
                                        <?= e($addr['title']) ?>
                                    </span>
                                </div>
                                <?php if ($addr['is_default']): ?>
                                    <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill small px-2.5 py-1 fw-bold">
                                        <i class="bi bi-star-fill text-warning me-1"></i> Default
                                    </span>
                                <?php endif; ?>
                            </div>

                            <!-- Recipient Details -->
                            <h6 class="fw-bold text-dark mb-1"><?= e($addr['recipient_name']) ?></h6>
                            <div class="text-muted small mb-2 d-flex align-items-center gap-1">
                                <i class="bi bi-telephone text-secondary"></i>
                                <span><?= e($addr['recipient_phone']) ?></span>
                            </div>

                            <!-- Full Address Text -->
                            <p class="text-secondary small mb-3 flex-grow-1 line-clamp-3">
                                <?= e($addr['address_line1']) ?><?= !empty($addr['address_line2']) ? ', ' . e($addr['address_line2']) : '' ?><br>
                                <span class="fw-semibold text-dark"><?= e($addr['city']) ?></span>, <?= e($addr['state']) ?> - <strong><?= e($addr['postal_code']) ?></strong>
                            </p>

                            <!-- Actions Footer -->
                            <div class="border-top pt-3 d-flex align-items-center justify-content-between">
                                <div>
                                    <?php if (!$addr['is_default']): ?>
                                        <form method="POST" class="d-inline">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="action" value="set_default">
                                            <input type="hidden" name="address_id" value="<?= $addr['id'] ?>">
                                            <button type="submit" class="btn btn-link p-0 text-decoration-none small text-teal fw-semibold">
                                                <i class="bi bi-check-circle me-1"></i> Set as Default
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <span class="small text-muted"><i class="bi bi-shield-check text-teal"></i> Active for booking</span>
                                    <?php endif; ?>
                                </div>

                                <div>
                                    <form method="POST" class="d-inline" onsubmit="return confirm('Remove this address?');">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="action" value="delete_address">
                                        <input type="hidden" name="address_id" value="<?= $addr['id'] ?>">
                                        <button type="submit" class="btn btn-link text-danger p-0 text-decoration-none small" title="Delete address">
                                            <i class="bi bi-trash3"></i> Remove
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="col-12">
                    <div class="card border-0 shadow-sm rounded-4 p-5 text-center bg-white empty-address-card">
                        <div class="empty-addr-icon-box mb-3 mx-auto">
                            <i class="bi bi-geo-alt-fill fs-1 text-teal"></i>
                        </div>
                        <h4 class="fw-bold text-dark mb-2">No Saved Addresses Found</h4>
                        <p class="text-muted small mx-auto" style="max-width: 420px;">
                            Save your Home, Office, or Villa address to book doorstep services in seconds without retyping details.
                        </p>
                        <div class="mt-2">
                            <button class="btn btn-hs-primary rounded-pill px-4 py-2" data-bs-toggle="modal" data-bs-target="#addAddressModal">
                                <i class="bi bi-plus-circle me-1"></i> Add Your First Address
                            </button>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <!-- Add Address Modal with Map & Address Type Pills -->
        <div class="modal fade" id="addAddressModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
                <div class="modal-content rounded-4 border-0 shadow-2xl overflow-hidden">
                    <div class="modal-header border-bottom px-4 pt-3 pb-2 bg-white d-flex align-items-center justify-content-between">
                        <div class="d-flex align-items-center gap-2">
                            <div class="location-modal-icon-badge">
                                <i class="bi bi-plus-lg"></i>
                            </div>
                            <div>
                                <h5 class="modal-title fw-bold text-dark mb-0">Add New Service Address</h5>
                                <p class="text-muted small mb-0">Save doorstep address for fast booking</p>
                            </div>
                        </div>
                        <button type="button" class="btn-close shadow-none" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>

                    <form method="POST" id="formAddNewAddress">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="add_address">
                        <input type="hidden" name="title" id="addrTypeInput" value="Home">

                        <div class="modal-body px-4 py-3 bg-surface">
                            
                            <!-- Address Type Selection (Home, Office, Other) -->
                            <div class="mb-3">
                                <label class="form-label small fw-bold text-uppercase text-muted" style="font-size: 0.72rem; letter-spacing: 0.05em;">
                                    Address Type
                                </label>
                                <div class="d-flex gap-2">
                                    <button type="button" class="btn btn-addr-type-pill active" data-type="Home">
                                        <i class="bi bi-house-heart-fill me-1"></i> Home
                                    </button>
                                    <button type="button" class="btn btn-addr-type-pill" data-type="Office">
                                        <i class="bi bi-building-fill me-1"></i> Office
                                    </button>
                                    <button type="button" class="btn btn-addr-type-pill" data-type="Other">
                                        <i class="bi bi-geo-alt-fill me-1"></i> Other
                                    </button>
                                </div>
                            </div>

                            <!-- Contact Details with Clean Floating Labels -->
                            <div class="row g-2 mb-3">
                                <div class="col-md-6">
                                    <div class="form-floating">
                                        <input type="text" name="recipient_name" id="recName" class="form-control rounded-3" value="<?= e($currentUser['name']) ?>" required placeholder="Full Name">
                                        <label for="recName"><i class="bi bi-person me-1"></i> Contact Name *</label>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-floating">
                                        <input type="tel" name="recipient_phone" id="recPhone" class="form-control rounded-3" value="<?= e($currentUser['phone']) ?>" required placeholder="Phone Number">
                                        <label for="recPhone"><i class="bi bi-telephone me-1"></i> Phone Number *</label>
                                    </div>
                                </div>
                            </div>

                            <!-- Address Line 1 -->
                            <div class="form-floating mb-2">
                                <input type="text" name="address_line1" id="line1Input" class="form-control rounded-3" placeholder="Flat, House No, Building" required>
                                <label for="line1Input"><i class="bi bi-house me-1"></i> House / Flat No, Society, Building *</label>
                            </div>

                            <!-- Address Line 2 -->
                            <div class="form-floating mb-3">
                                <input type="text" name="address_line2" id="line2Input" class="form-control rounded-3" placeholder="Street, Landmark">
                                <label for="line2Input"><i class="bi bi-signpost me-1"></i> Street, Area, Nearby Landmark</label>
                            </div>

                            <!-- City, State & PIN Code -->
                            <div class="row g-2 mb-3">
                                <div class="col-md-5">
                                    <div class="form-floating">
                                        <input type="text" name="city" id="cityInput" class="form-control rounded-3" value="<?= e($activeLocation['city'] ?? 'Delhi') ?>" required placeholder="City">
                                        <label for="cityInput"><i class="bi bi-buildings me-1"></i> City *</label>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-floating">
                                        <input type="text" name="state" id="stateInput" class="form-control rounded-3" value="<?= e($activeLocation['state'] ?? 'Delhi NCR') ?>" required placeholder="State">
                                        <label for="stateInput"><i class="bi bi-map me-1"></i> State *</label>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-floating">
                                        <input type="text" name="postal_code" id="pinInput" class="form-control rounded-3" value="<?= e($activeLocation['pincode'] ?? '110001') ?>" required placeholder="PIN Code">
                                        <label for="pinInput"><i class="bi bi-hash me-1"></i> PIN Code *</label>
                                    </div>
                                </div>
                            </div>

                            <!-- Set Default Checkbox -->
                            <div class="form-check form-switch p-2 ps-5 bg-white rounded-3 border">
                                <input class="form-check-input" type="checkbox" name="is_default" value="1" id="chkDefaultAddr" <?= empty($addresses) ? 'checked' : '' ?>>
                                <label class="form-check-label fw-semibold small text-dark" for="chkDefaultAddr">
                                    Set as my default booking address
                                </label>
                            </div>
                        </div>

                        <div class="modal-footer border-top px-4 py-3 bg-white justify-content-between">
                            <button type="button" class="btn btn-outline-secondary rounded-pill px-4" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-hs-primary rounded-pill px-4 fw-bold">
                                <i class="bi bi-check2-circle me-1"></i> Save Address
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

    </main>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Address Type Pill Toggle (Home, Office, Other)
    const typePills = document.querySelectorAll('.btn-addr-type-pill');
    const typeInput = document.getElementById('addrTypeInput');
    typePills.forEach(pill => {
        pill.addEventListener('click', function() {
            typePills.forEach(p => p.classList.remove('active'));
            this.classList.add('active');
            if (typeInput) {
                typeInput.value = this.getAttribute('data-type');
            }
        });
    });
});
</script>

<?php require_once INCLUDES_PATH . '/footer.php'; ?>
