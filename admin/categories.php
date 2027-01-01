<?php
/**
 * Master Admin - Categories Management
 * HomeServices Booking Marketplace
 */

require_once __DIR__ . '/../config/config.php';
requireLogin();
requireRole(ROLE_ADMIN);

$pageTitle = 'Manage Categories - HomeServices Admin';
$activeAdminPage = 'categories.php';
$categories = [];

$iconOptions = [
    'bi-lightning-charge-fill' => 'Electrician / Lightning',
    'bi-water' => 'Plumbing / Water',
    'bi-snow' => 'AC / Cooling',
    'bi-stars' => 'Cleaning / Sparkle',
    'bi-wrench' => 'Carpentry / Wrench',
    'bi-paint-bucket' => 'Painting / Bucket',
    'bi-tv' => 'Appliances / TV',
    'bi-mortarboard-fill' => 'Tutor / Education',
    'bi-shield-check' => 'Security / Verification',
    'bi-tools' => 'General Repair / Tools',
    'bi-house-heart-fill' => 'Home Care',
];

$colorClassOptions = [
    'cat-electrician', 'cat-plumber', 'cat-ac', 'cat-cleaner',
    'cat-carpenter', 'cat-painter', 'cat-appliance', 'cat-tutor', 'cat-more'
];

try {
    $db = getDB();

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
        verifyCsrfOrDie();
        $action = $_POST['action'];

        if ($action === 'save_category') {
            $catId = (int)($_POST['category_id'] ?? 0);
            $name = sanitizeInput($_POST['name'] ?? '');
            $icon = sanitizeInput($_POST['icon'] ?? 'bi-tools');
            $colorClass = sanitizeInput($_POST['color_class'] ?? 'cat-electrician');
            $description = sanitizeInput($_POST['description'] ?? '');
            $sortOrder = (int)($_POST['sort_order'] ?? 0);
            $isActive = isset($_POST['is_active']) ? 1 : 0;
            $image = sanitizeInput($_POST['image'] ?? '');

            if (!array_key_exists($icon, $iconOptions)) {
                $icon = 'bi-tools';
            }
            if (!in_array($colorClass, $colorClassOptions, true)) {
                $colorClass = 'cat-electrician';
            }

            if (empty($name)) {
                setFlash('danger', 'Category name is required.');
            } else {
                $slug = slugify($name);
                if ($catId > 0) {
                    $stmtUpd = $db->prepare("
                        UPDATE categories
                        SET name = ?, slug = ?, icon = ?, color_class = ?, image = ?, description = ?, is_active = ?, sort_order = ?
                        WHERE id = ?
                    ");
                    $stmtUpd->execute([$name, $slug, $icon, $colorClass, $image ?: null, $description, $isActive, $sortOrder, $catId]);
                    setFlash('success', "Category '{$name}' updated.");
                } else {
                    $stmtIns = $db->prepare("
                        INSERT INTO categories (name, slug, icon, color_class, image, description, is_active, sort_order, created_at)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
                    ");
                    $stmtIns->execute([$name, $slug, $icon, $colorClass, $image ?: null, $description, $isActive, $sortOrder]);
                    setFlash('success', "Category '{$name}' created.");
                }
            }
            redirect('admin/categories.php');
        } elseif ($action === 'toggle_category') {
            $catId = (int)($_POST['category_id'] ?? 0);
            $db->prepare("UPDATE categories SET is_active = NOT is_active WHERE id = ?")->execute([$catId]);
            setFlash('info', 'Category visibility updated.');
            redirect('admin/categories.php');
        } elseif ($action === 'delete_category') {
            $catId = (int)($_POST['category_id'] ?? 0);
            $stmtCnt = $db->prepare("SELECT COUNT(*) FROM services WHERE category_id = ?");
            $stmtCnt->execute([$catId]);
            if ((int)$stmtCnt->fetchColumn() > 0) {
                $db->prepare("UPDATE categories SET is_active = 0 WHERE id = ?")->execute([$catId]);
                setFlash('warning', 'Category has active or historical services, so it was deactivated instead of deleted.');
            } else {
                $db->prepare("DELETE FROM categories WHERE id = ?")->execute([$catId]);
                setFlash('info', 'Category deleted successfully.');
            }
            redirect('admin/categories.php');
        }
    }

    $categories = $db->query("
        SELECT c.*,
               (SELECT COUNT(*) FROM services s WHERE s.category_id = c.id) AS total_services,
               (SELECT COUNT(*) FROM services s WHERE s.category_id = c.id AND s.is_active = 1) AS active_services
        FROM categories c
        ORDER BY c.sort_order ASC, c.id ASC
    ")->fetchAll();
} catch (Throwable $e) {
    setFlash('danger', safeExceptionMessage($e, 'AdminCategories', 'Unable to load categories right now.'));
}

require_once INCLUDES_PATH . '/header.php';
?>

<div class="dashboard-wrapper">
    <?php require __DIR__ . '/_sidebar.php'; ?>

    <main class="dashboard-main">
        <div class="dashboard-page-header d-flex justify-content-between align-items-center flex-wrap gap-3">
            <div class="d-flex align-items-center gap-3">
                <div class="admin-console-badge-icon">
                    <i class="bi bi-grid-3x3-gap-fill"></i>
                </div>
                <div>
                    <h3 class="fw-bold text-navy mb-0" style="font-size: 1.45rem;">Service Categories</h3>
                    <p class="text-muted small mb-0 mt-1">Organize homepage icons, display order, and active marketplace verticals.</p>
                </div>
            </div>
            <button type="button" class="btn btn-hs-primary rounded-pill px-4" data-bs-toggle="modal" data-bs-target="#categoryModal" onclick="resetCatForm()">
                <i class="bi bi-plus-circle me-1"></i> Add Category
            </button>
        </div>

        <div class="card border-0 shadow-sm rounded-4 overflow-hidden bg-white">
            <div class="table-responsive">
                <table class="table table-hs mb-0">
                    <thead>
                        <tr>
                            <th>Order</th>
                            <th>Category</th>
                            <th>Slug</th>
                            <th>Services</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($categories)): ?>
                            <?php foreach ($categories as $cat): ?>
                                <tr>
                                    <td><span class="badge bg-light text-dark border fw-bold">#<?= (int)$cat['sort_order'] ?></span></td>
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            <div class="cat-circle-wrapper <?= e($cat['color_class']) ?>" style="width: 38px; height: 38px; margin-bottom: 0; font-size: 1rem;">
                                                <i class="bi <?= e($cat['icon']) ?>"></i>
                                            </div>
                                            <div>
                                                <div class="fw-bold text-dark"><?= e($cat['name']) ?></div>
                                                <div class="text-muted small text-truncate" style="max-width: 280px;"><?= e($cat['description']) ?></div>
                                            </div>
                                        </div>
                                    </td>
                                    <td><code><?= e($cat['slug']) ?></code></td>
                                    <td>
                                        <span class="fw-semibold text-dark"><?= (int)$cat['active_services'] ?></span>
                                        <span class="text-muted small">/ <?= (int)$cat['total_services'] ?> total</span>
                                    </td>
                                    <td>
                                        <?php if ((int)$cat['is_active'] === 1): ?>
                                            <span class="badge bg-success-subtle text-success border border-success-subtle">Active</span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary-subtle text-secondary border">Hidden</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end">
                                        <div class="d-inline-flex gap-1">
                                            <button type="button"
                                                    class="btn btn-outline-secondary btn-sm rounded-pill px-3"
                                                    data-cat='<?= e(json_encode($cat)) ?>'
                                                    onclick="editCatFromBtn(this)">
                                                <i class="bi bi-pencil"></i> Edit
                                            </button>
                                            <form method="POST" class="d-inline">
                                                <?= csrfField() ?>
                                                <input type="hidden" name="action" value="toggle_category">
                                                <input type="hidden" name="category_id" value="<?= (int)$cat['id'] ?>">
                                                <button type="submit" class="btn btn-outline-dark btn-sm rounded-pill px-3">
                                                    <?= (int)$cat['is_active'] === 1 ? 'Hide' : 'Show' ?>
                                                </button>
                                            </form>
                                            <form method="POST" class="d-inline" onsubmit="return confirm('Delete or deactivate this category?');">
                                                <?= csrfField() ?>
                                                <input type="hidden" name="action" value="delete_category">
                                                <input type="hidden" name="category_id" value="<?= (int)$cat['id'] ?>">
                                                <button type="submit" class="btn btn-outline-danger btn-sm rounded-pill">
                                                    <i class="bi bi-trash3"></i>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="6" class="text-center py-4 text-muted">No categories found.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>
</div>

<!-- Add/Edit Category Modal -->
<div class="modal fade" id="categoryModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header border-bottom">
                <h5 class="modal-title fw-bold" id="catModalTitle">Add Service Category</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="save_category">
                <input type="hidden" name="category_id" id="catIdInput" value="0">

                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label fw-semibold small">Category Name *</label>
                        <input type="text" name="name" id="catNameInput" class="form-control" required placeholder="e.g. Pest Control">
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Icon</label>
                            <select name="icon" id="catIconInput" class="form-select">
                                <?php foreach ($iconOptions as $cls => $label): ?>
                                    <option value="<?= e($cls) ?>"><?= e($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Color Theme</label>
                            <select name="color_class" id="catColorInput" class="form-select">
                                <?php foreach ($colorClassOptions as $cCls): ?>
                                    <option value="<?= e($cCls) ?>"><?= e($cCls) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-md-8">
                            <label class="form-label fw-semibold small">Cover Image URL (Optional)</label>
                            <input type="url" name="image" id="catImageInput" class="form-control" placeholder="https://...">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold small">Sort Order</label>
                            <input type="number" name="sort_order" id="catSortInput" class="form-control" value="1" min="0">
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold small">Description</label>
                        <textarea name="description" id="catDescInput" rows="2" class="form-control" placeholder="Short summary shown on catalog & starter services..."></textarea>
                    </div>

                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="is_active" id="catActiveInput" checked>
                        <label class="form-check-label small fw-semibold" for="catActiveInput">Active on Marketplace</label>
                    </div>
                </div>

                <div class="modal-footer border-top">
                    <button type="button" class="btn btn-outline-secondary rounded-pill px-4" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-hs-primary rounded-pill px-4">Save Category</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function resetCatForm() {
    document.getElementById('catModalTitle').textContent = 'Add Service Category';
    document.getElementById('catIdInput').value = '0';
    document.getElementById('catNameInput').value = '';
    document.getElementById('catIconInput').value = 'bi-tools';
    document.getElementById('catColorInput').value = 'cat-electrician';
    document.getElementById('catImageInput').value = '';
    document.getElementById('catSortInput').value = '9';
    document.getElementById('catDescInput').value = '';
    document.getElementById('catActiveInput').checked = true;
}

function editCatFromBtn(btn) {
    const cat = JSON.parse(btn.getAttribute('data-cat'));
    document.getElementById('catModalTitle').textContent = 'Edit Service Category';
    document.getElementById('catIdInput').value = cat.id;
    document.getElementById('catNameInput').value = cat.name || '';
    document.getElementById('catIconInput').value = cat.icon || 'bi-tools';
    document.getElementById('catColorInput').value = cat.color_class || 'cat-electrician';
    document.getElementById('catImageInput').value = cat.image || '';
    document.getElementById('catSortInput').value = cat.sort_order ?? 1;
    document.getElementById('catDescInput').value = cat.description || '';
    document.getElementById('catActiveInput').checked = parseInt(cat.is_active, 10) === 1;
    bootstrap.Modal.getOrCreateInstance(document.getElementById('categoryModal')).show();
}
</script>

<?php require_once INCLUDES_PATH . '/footer.php'; ?>
