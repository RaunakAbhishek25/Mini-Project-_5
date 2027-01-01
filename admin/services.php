<?php
/**
 * Master Admin - Services Moderation & Popularity Control
 * HomeServices Booking Marketplace
 */

require_once __DIR__ . '/../config/config.php';
requireLogin();
requireRole(ROLE_ADMIN);

$pageTitle = 'Manage Services - HomeServices Admin';
$activeAdminPage = 'services.php';
$search = sanitizeInput($_GET['q'] ?? '');
$catFilter = (int)($_GET['category'] ?? 0);
$statusFilter = sanitizeInput($_GET['status'] ?? 'all');
if (!in_array($statusFilter, ['all', 'active', 'inactive', 'popular'], true)) {
    $statusFilter = 'all';
}

$services = [];
$categories = [];

try {
    $db = getDB();

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
        verifyCsrfOrDie();
        $serviceId = (int)($_POST['service_id'] ?? 0);
        $action = $_POST['action'];

        if ($action === 'toggle_active') {
            $db->prepare("UPDATE services SET is_active = NOT is_active WHERE id = ?")->execute([$serviceId]);
            setFlash('info', 'Service listing visibility updated.');
        } elseif ($action === 'toggle_popular') {
            $db->prepare("UPDATE services SET is_popular = NOT is_popular WHERE id = ?")->execute([$serviceId]);
            setFlash('success', 'Featured Popular badge updated.');
        }

        $qs = http_build_query(array_filter(['q' => $search, 'category' => $catFilter ?: null, 'status' => $statusFilter !== 'all' ? $statusFilter : null]));
        redirect('admin/services.php' . ($qs ? '?' . $qs : ''));
    }

    $categories = $db->query("SELECT id, name FROM categories ORDER BY sort_order ASC, name ASC")->fetchAll();

    $sql = "
        SELECT s.*,
               c.name AS category_name,
               u.name AS provider_name,
               u.status AS provider_account_status,
               p.business_name,
               p.city AS provider_city,
               p.is_approved,
               (SELECT COUNT(*) FROM bookings b WHERE b.service_id = s.id) AS total_bookings
        FROM services s
        JOIN categories c ON c.id = s.category_id
        JOIN users u ON u.id = s.provider_id
        LEFT JOIN provider_profiles p ON p.user_id = u.id
        WHERE 1=1
    ";
    $params = [];

    if (!empty($search)) {
        $sql .= " AND (s.title LIKE ? OR p.business_name LIKE ? OR u.name LIKE ? OR p.city LIKE ?)";
        $wc = "%{$search}%";
        array_push($params, $wc, $wc, $wc, $wc);
    }
    if ($catFilter > 0) {
        $sql .= " AND s.category_id = ?";
        $params[] = $catFilter;
    }
    if ($statusFilter === 'active') {
        $sql .= " AND s.is_active = 1";
    } elseif ($statusFilter === 'inactive') {
        $sql .= " AND s.is_active = 0";
    } elseif ($statusFilter === 'popular') {
        $sql .= " AND s.is_popular = 1";
    }

    $sql .= " ORDER BY s.id DESC";
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $services = $stmt->fetchAll();
} catch (Throwable $e) {
    setFlash('danger', safeExceptionMessage($e, 'AdminServices', 'Unable to load services right now.'));
}

require_once INCLUDES_PATH . '/header.php';
?>

<div class="dashboard-wrapper">
    <?php require __DIR__ . '/_sidebar.php'; ?>

    <main class="dashboard-main">
        <div class="dashboard-page-header d-flex justify-content-between align-items-center flex-wrap gap-3">
            <div class="d-flex align-items-center gap-3">
                <div class="admin-console-badge-icon">
                    <i class="bi bi-tools"></i>
                </div>
                <div>
                    <h3 class="fw-bold text-navy mb-0" style="font-size: 1.45rem;">Marketplace Services Catalog</h3>
                    <p class="text-muted small mb-0 mt-1">Moderate listings, feature Popular services on homepage, or pause items.</p>
                </div>
            </div>
            <span class="badge bg-light text-dark border rounded-pill px-3 py-2 fw-bold">
                <?= count($services) ?> Listing(s)
            </span>
        </div>

        <!-- Search & Filter Bar -->
        <form method="GET" class="bg-white p-3 rounded-4 shadow-sm border mb-4 row g-2 align-items-center">
            <div class="col-md-5">
                <input type="text" name="q" class="form-control rounded-pill px-3" value="<?= e($search) ?>" placeholder="Search service, provider, or city...">
            </div>
            <div class="col-md-3">
                <select name="category" class="form-select rounded-pill">
                    <option value="0">All Categories</option>
                    <?php foreach ($categories as $c): ?>
                        <option value="<?= (int)$c['id'] ?>" <?= $catFilter === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <select name="status" class="form-select rounded-pill">
                    <option value="all" <?= $statusFilter === 'all' ? 'selected' : '' ?>>All Status</option>
                    <option value="active" <?= $statusFilter === 'active' ? 'selected' : '' ?>>Active</option>
                    <option value="inactive" <?= $statusFilter === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                    <option value="popular" <?= $statusFilter === 'popular' ? 'selected' : '' ?>>Popular Featured</option>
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
                            <th>Service</th>
                            <th>Provider &amp; City</th>
                            <th>Category</th>
                            <th>Price</th>
                            <th>Bookings</th>
                            <th>Visibility</th>
                            <th class="text-end">Moderation</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($services)): ?>
                            <?php foreach ($services as $s): ?>
                                <tr>
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            <img src="<?= e(mediaUrl($s['image'])) ?>" alt="" class="rounded-3 object-fit-cover" style="width: 48px; height: 48px;">
                                            <div>
                                                <div class="fw-bold text-dark"><?= e($s['title']) ?></div>
                                                <div class="text-muted" style="font-size: 0.72rem;"><?= (int)$s['duration_mins'] ?> mins</div>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="fw-semibold small text-dark"><?= e($s['business_name'] ?: $s['provider_name']) ?></div>
                                        <div class="text-muted" style="font-size: 0.72rem;">
                                            <?= e($s['provider_city'] ?: 'India') ?>
                                            <?php if (!(int)$s['is_approved']): ?>
                                                &bull; <span class="text-warning-emphasis fw-bold">KYC Pending</span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td><span class="badge bg-light text-dark border"><?= e($s['category_name']) ?></span></td>
                                    <td class="fw-bold text-dark"><?= formatCurrency($s['price']) ?></td>
                                    <td><span class="badge bg-light text-dark border"><?= (int)$s['total_bookings'] ?></span></td>
                                    <td>
                                        <div class="d-flex flex-column gap-1 align-items-start">
                                            <?= (int)$s['is_active'] === 1 ? '<span class="badge bg-success-subtle text-success border border-success-subtle">Live</span>' : '<span class="badge bg-secondary-subtle text-secondary border">Paused</span>' ?>
                                            <?php if ((int)$s['is_popular'] === 1): ?>
                                                <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle"><i class="bi bi-fire"></i> Popular</span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td class="text-end">
                                        <div class="d-inline-flex gap-1">
                                            <form method="POST" class="d-inline">
                                                <?= csrfField() ?>
                                                <input type="hidden" name="action" value="toggle_popular">
                                                <input type="hidden" name="service_id" value="<?= (int)$s['id'] ?>">
                                                <button type="submit" class="btn btn-sm rounded-pill <?= (int)$s['is_popular'] === 1 ? 'btn-warning text-dark' : 'btn-outline-secondary' ?>" title="Feature as Popular">
                                                    <i class="bi bi-star-fill"></i>
                                                </button>
                                            </form>
                                            <form method="POST" class="d-inline">
                                                <?= csrfField() ?>
                                                <input type="hidden" name="action" value="toggle_active">
                                                <input type="hidden" name="service_id" value="<?= (int)$s['id'] ?>">
                                                <button type="submit" class="btn btn-sm rounded-pill <?= (int)$s['is_active'] === 1 ? 'btn-outline-danger' : 'btn-outline-success' ?>">
                                                    <?= (int)$s['is_active'] === 1 ? 'Pause' : 'Activate' ?>
                                                </button>
                                            </form>
                                            <a href="<?= url('service-details.php?id=' . (int)$s['id']) ?>" target="_blank" class="btn btn-outline-dark btn-sm rounded-pill" title="View Public Listing">
                                                <i class="bi bi-box-arrow-up-right"></i>
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="7" class="text-center py-4 text-muted">No services match your filters.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>
</div>

<?php require_once INCLUDES_PATH . '/footer.php'; ?>
