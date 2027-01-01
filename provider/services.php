<?php
/**
 * Provider Service Management (Add / Edit / Toggle / Delete)
 * HomeServices Booking Marketplace
 */

require_once __DIR__ . '/../config/config.php';
requireLogin();
requireRole(ROLE_PROVIDER);

$pageTitle = 'My Services - HomeServices';
$userId = currentUserId();
$currentUser = currentUser();

$profile = null;
$myServices = [];
$categories = [];

try {
    $db = getDB();

    $stmtProf = $db->prepare("SELECT * FROM provider_profiles WHERE user_id = ? LIMIT 1");
    $stmtProf->execute([$userId]);
    $profile = $stmtProf->fetch() ?: null;
    $partnerDisplayName = !empty($profile['business_name']) ? $profile['business_name'] : ($currentUser['name'] ?? 'Partner');

    $categories = $db->query("SELECT id, name FROM categories WHERE is_active = 1 ORDER BY sort_order ASC")->fetchAll();

    // Handle Add Service
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_service') {
        verifyCsrfOrDie();

        if (!$profile || !(int)$profile['is_approved']) {
            setFlash('danger', 'You cannot add services until your partner account is approved by admin.');
            redirect('provider/services.php');
        }

        $categoryId = (int)($_POST['category_id'] ?? 0);
        $title = sanitizeInput($_POST['title'] ?? '');
        $description = sanitizeInput($_POST['description'] ?? '');
        $price = round((float)($_POST['price'] ?? 0.00), 2);
        $duration = max(15, min(480, (int)($_POST['duration_mins'] ?? 60)));

        // Upload photo if provided
        $imageUrl = 'https://images.unsplash.com/photo-1581578731548-c64695cc6952?auto=format&fit=crop&w=600&q=80';
        $uploadFailed = false;
        if (!empty($_FILES['image']['name'])) {
            $upload = uploadImage($_FILES['image'], 'services');
            if ($upload['success']) {
                $imageUrl = $upload['filename'];
            } else {
                $uploadFailed = true;
                setFlash('danger', 'Service image upload failed: ' . ($upload['error'] ?? 'Invalid image file.'));
            }
        }

        if (!$uploadFailed) {
            if (!empty($title) && $categoryId > 0 && $price > 0) {
                $slug = slugify($title) . '-' . time();
                $stmtAdd = $db->prepare("
                    INSERT INTO services (provider_id, category_id, title, slug, description, price, duration_mins, image, is_active, created_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, NOW())
                ");
                $stmtAdd->execute([$userId, $categoryId, $title, $slug, $description, $price, $duration, $imageUrl]);
                setFlash('success', 'Service listing published successfully!');
                redirect('provider/services.php');
            } else {
                setFlash('danger', 'Please provide a valid title, category and price.');
            }
        }
    }

    // Handle Toggle Active/Inactive
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'toggle_status') {
        verifyCsrfOrDie();
        $serviceId = (int)($_POST['service_id'] ?? 0);

        $stmtToggle = $db->prepare("UPDATE services SET is_active = NOT is_active WHERE id = ? AND provider_id = ?");
        $stmtToggle->execute([$serviceId, $userId]);
        setFlash('info', 'Service status updated.');
        redirect('provider/services.php');
    }

    // Handle Delete Service (deactivate gracefully if linked to past bookings)
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_service') {
        verifyCsrfOrDie();
        $serviceId = (int)($_POST['service_id'] ?? 0);

        $stmtHasBk = $db->prepare("SELECT COUNT(*) FROM bookings WHERE service_id = ?");
        $stmtHasBk->execute([$serviceId]);
        if ((int)$stmtHasBk->fetchColumn() > 0) {
            $db->prepare("UPDATE services SET is_active = 0 WHERE id = ? AND provider_id = ?")
               ->execute([$serviceId, $userId]);
            setFlash('info', 'This service has existing booking history, so it has been deactivated instead of permanently deleted.');
        } else {
            $stmtDel = $db->prepare("DELETE FROM services WHERE id = ? AND provider_id = ?");
            $stmtDel->execute([$serviceId, $userId]);
            setFlash('info', 'Service deleted successfully.');
        }
        redirect('provider/services.php');
    }

    // Fetch Provider's Services
    $stmtServ = $db->prepare("
        SELECT s.*, c.name as category_name
        FROM services s
        JOIN categories c ON c.id = s.category_id
        WHERE s.provider_id = ?
        ORDER BY s.id DESC
    ");
    $stmtServ->execute([$userId]);
    $myServices = $stmtServ->fetchAll();

} catch (Throwable $e) {
    setFlash('danger', safeExceptionMessage($e, 'ProviderServices', 'Unable to manage services right now.'));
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
        <a href="<?= url('provider/bookings.php') ?>" class="sidebar-link">
            <i class="bi bi-calendar2-check"></i> Orders &amp; Schedule
        </a>
        <a href="<?= url('provider/services.php') ?>" class="sidebar-link active">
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
        <div class="dashboard-page-header d-flex justify-content-between align-items-center flex-wrap gap-3">
            <div class="d-flex align-items-center gap-3">
                <div class="admin-console-badge-icon" style="background: linear-gradient(135deg, var(--hs-primary) 0%, var(--hs-primary-dark) 100%);">
                    <i class="bi bi-tools"></i>
                </div>
                <div>
                    <h3 class="fw-bold text-navy mb-0" style="font-size: 1.45rem;">My Service Listings</h3>
                    <p class="text-muted small mb-0 mt-1">Manage services offered, prices, and turnaround durations.</p>
                </div>
            </div>
            <?php if ($profile && (int)$profile['is_approved']): ?>
                <button class="btn btn-hs-primary btn-sm rounded-pill px-3 py-2" data-bs-toggle="modal" data-bs-target="#addServiceModal">
                    <i class="bi bi-plus-circle me-1"></i> Add New Service
                </button>
            <?php else: ?>
                <button class="btn btn-secondary btn-sm rounded-pill px-3 py-2 disabled" title="Account verification required">
                    <i class="bi bi-lock me-1"></i> Add Service (Verification Required)
                </button>
            <?php endif; ?>
        </div>

        <div class="row g-3">
            <?php if (!empty($myServices)): ?>
                <?php foreach ($myServices as $s): ?>
                    <div class="col-md-6 col-xl-4">
                        <div class="card border-0 shadow-sm rounded-4 overflow-hidden bg-white h-100 d-flex flex-column">
                            <div class="position-relative" style="height: 180px;">
                                <img src="<?= e(mediaUrl($s['image'])) ?>" 
                                     alt="<?= e($s['title']) ?>" class="w-100 h-100 object-fit-cover">
                                <span class="badge bg-dark bg-opacity-75 text-white position-absolute top-0 start-0 m-2 rounded-pill small">
                                    <?= e($s['category_name']) ?>
                                </span>
                                <span class="badge <?= $s['is_active'] ? 'bg-success' : 'bg-secondary' ?> position-absolute top-0 end-0 m-2 rounded-pill small">
                                    <?= $s['is_active'] ? 'Active' : 'Inactive' ?>
                                </span>
                            </div>

                            <div class="p-3 d-flex flex-column flex-grow-1">
                                <h6 class="fw-bold text-dark mb-1"><?= e($s['title']) ?></h6>
                                <p class="text-muted small mb-3 flex-grow-1" style="display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;">
                                    <?= e($s['description']) ?>
                                </p>

                                <div class="d-flex justify-content-between align-items-center border-top pt-2">
                                    <div>
                                        <span class="fs-5 fw-bold text-dark"><?= formatCurrency($s['price']) ?></span>
                                        <span class="text-muted small">/ <?= e($s['duration_mins']) ?>m</span>
                                    </div>

                                    <div class="btn-group btn-group-sm">
                                        <form method="POST" class="d-inline">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="action" value="toggle_status">
                                            <input type="hidden" name="service_id" value="<?= $s['id'] ?>">
                                            <button type="submit" class="btn btn-outline-secondary btn-sm" title="Toggle Active">
                                                <i class="bi <?= $s['is_active'] ? 'bi-eye-slash' : 'bi-eye' ?>"></i>
                                            </button>
                                        </form>
                                        <form method="POST" class="d-inline" onsubmit="return confirm('Delete this service permanently?');">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="action" value="delete_service">
                                            <input type="hidden" name="service_id" value="<?= $s['id'] ?>">
                                            <button type="submit" class="btn btn-outline-danger btn-sm" title="Delete">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="col-12">
                    <div class="card border-0 shadow-sm rounded-4 p-5 text-center bg-white">
                        <i class="bi bi-tools fs-1 text-muted mb-3"></i>
                        <h5 class="fw-bold text-dark">No Services Added Yet</h5>
                        <p class="text-muted small">Publish your first service listing to start accepting customer orders.</p>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <!-- Add Service Modal -->
        <div class="modal fade" id="addServiceModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-lg">
                <div class="modal-content rounded-4 border-0">
                    <div class="modal-header border-bottom">
                        <h5 class="modal-title fw-bold text-dark">Add New Service Package</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <form method="POST" enctype="multipart/form-data">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="add_service">
                        <div class="modal-body">
                            <div class="row g-3 mb-3">
                                <div class="col-md-8">
                                    <label class="form-label small fw-semibold">Service Title *</label>
                                    <input type="text" name="title" class="form-control" placeholder="e.g. Split AC Jet Deep Wash" required>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small fw-semibold">Category *</label>
                                    <select name="category_id" class="form-select" required>
                                        <option value="">Select Category...</option>
                                        <?php foreach ($categories as $cat): ?>
                                            <option value="<?= $cat['id'] ?>"><?= e($cat['name']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>

                            <div class="row g-3 mb-3">
                                <div class="col-md-6">
                                    <label class="form-label small fw-semibold">Price (₹) *</label>
                                    <input type="number" step="0.01" name="price" class="form-control" placeholder="499.00" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small fw-semibold">Duration (Minutes) *</label>
                                    <input type="number" name="duration_mins" class="form-control" value="60" required>
                                </div>
                            </div>

                            <div class="mb-3">
                                <label class="form-label small fw-semibold">Service Description & Inclusions *</label>
                                <textarea name="description" class="form-control" rows="4" placeholder="Detail the steps, parts check, and diagnosis included..." required></textarea>
                            </div>

                            <div class="mb-3">
                                <label class="form-label small fw-semibold">Service Image (JPG, PNG, WebP)</label>
                                <input type="file" name="image" class="form-control" accept="image/jpeg,image/png,image/webp">
                                <div class="form-text small">Leave empty to use a default category photo.</div>
                            </div>
                        </div>
                        <div class="modal-footer border-top">
                            <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-hs-primary">Publish Service</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </main>
</div>

<?php require_once INCLUDES_PATH . '/footer.php'; ?>
