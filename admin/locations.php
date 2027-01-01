<?php
/**
 * Master Admin - Serviceable Locations & PIN Code Directory
 * HomeServices Booking Marketplace
 */

require_once __DIR__ . '/../config/config.php';
require_once INCLUDES_PATH . '/location_db_setup.php';
requireLogin();
requireRole(ROLE_ADMIN);
ensureLocationsTableExists();

$pageTitle = 'Manage Locations - HomeServices Admin';
$activeAdminPage = 'locations.php';
$search = sanitizeInput($_GET['q'] ?? '');
$locations = [];

try {
    $db = getDB();

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
        verifyCsrfOrDie();
        $action = $_POST['action'];

        if ($action === 'add_location') {
            $area = sanitizeInput($_POST['area'] ?? '');
            $city = sanitizeInput($_POST['city'] ?? '');
            $state = sanitizeInput($_POST['state'] ?? '');
            $pincode = sanitizeInput($_POST['pincode'] ?? '');
            $lat = $_POST['latitude'] ?? '';
            $lng = $_POST['longitude'] ?? '';
            $isPopular = isset($_POST['is_popular']) ? 1 : 0;

            if (empty($area) || empty($city) || empty($state) || !preg_match('/^\d{6}$/', $pincode)) {
                setFlash('danger', 'Please provide valid area, city, state, and a 6-digit PIN code.');
            } else {
                $fLat = ($lat !== '' && isValidCoordinates($lat, $lng)) ? (float)$lat : null;
                $fLng = ($lng !== '' && isValidCoordinates($lat, $lng)) ? (float)$lng : null;

                if ($fLat === null || $fLng === null) {
                    $resolved = resolveProviderCoordinates($db, "{$area}, {$city}", $pincode);
                    $fLat = $resolved['lat'];
                    $fLng = $resolved['lng'];
                }

                $stmtIns = $db->prepare("
                    INSERT INTO locations (area, city, state, pincode, latitude, longitude, is_popular, created_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
                ");
                $stmtIns->execute([$area, $city, $state, $pincode, $fLat, $fLng, $isPopular]);
                setFlash('success', "Location '{$area}, {$city} ({$pincode})' added.");
            }
            redirect('admin/locations.php');
        } elseif ($action === 'toggle_popular') {
            $locId = (int)($_POST['location_id'] ?? 0);
            $db->prepare("UPDATE locations SET is_popular = NOT is_popular WHERE id = ?")->execute([$locId]);
            setFlash('info', 'Location popular status updated.');
            redirect('admin/locations.php' . (!empty($search) ? '?q=' . urlencode($search) : ''));
        } elseif ($action === 'delete_location') {
            $locId = (int)($_POST['location_id'] ?? 0);
            $db->prepare("DELETE FROM locations WHERE id = ?")->execute([$locId]);
            setFlash('info', 'Location removed from directory.');
            redirect('admin/locations.php' . (!empty($search) ? '?q=' . urlencode($search) : ''));
        }
    }

    $sql = "SELECT * FROM locations WHERE 1=1";
    $params = [];
    if (!empty($search)) {
        $sql .= " AND (area LIKE ? OR city LIKE ? OR state LIKE ? OR pincode LIKE ?)";
        $wc = "%{$search}%";
        array_push($params, $wc, $wc, $wc, $wc);
    }
    $sql .= " ORDER BY is_popular DESC, city ASC, area ASC LIMIT 120";
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $locations = $stmt->fetchAll();
} catch (Throwable $e) {
    setFlash('danger', safeExceptionMessage($e, 'AdminLocations', 'Unable to load locations directory right now.'));
}

require_once INCLUDES_PATH . '/header.php';
?>

<div class="dashboard-wrapper">
    <?php require __DIR__ . '/_sidebar.php'; ?>

    <main class="dashboard-main">
        <div class="dashboard-page-header d-flex justify-content-between align-items-center flex-wrap gap-3">
            <div class="d-flex align-items-center gap-3">
                <div class="admin-console-badge-icon">
                    <i class="bi bi-geo-alt-fill"></i>
                </div>
                <div>
                    <h3 class="fw-bold text-navy mb-0" style="font-size: 1.45rem;">Locations &amp; PIN Directory</h3>
                    <p class="text-muted small mb-0 mt-1">Manage autocomplete cities, localities, coordinates, and featured hubs.</p>
                </div>
            </div>
            <button type="button" class="btn btn-hs-primary rounded-pill px-4" data-bs-toggle="modal" data-bs-target="#addLocationModal">
                <i class="bi bi-plus-circle me-1"></i> Add Location
            </button>
        </div>

        <form method="GET" class="bg-white p-3 rounded-4 shadow-sm border mb-4 row g-2 align-items-center">
            <div class="col-md-10">
                <input type="text" name="q" class="form-control rounded-pill px-3" value="<?= e($search) ?>" placeholder="Search by area, city, state, or 6-digit PIN code...">
            </div>
            <div class="col-md-2 d-grid">
                <button type="submit" class="btn btn-hs-primary rounded-pill">Search</button>
            </div>
        </form>

        <div class="card border-0 shadow-sm rounded-4 overflow-hidden bg-white">
            <div class="table-responsive">
                <table class="table table-hs mb-0">
                    <thead>
                        <tr>
                            <th>Area / Locality</th>
                            <th>City</th>
                            <th>State</th>
                            <th>PIN Code</th>
                            <th>Coordinates</th>
                            <th>Popular</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($locations)): ?>
                            <?php foreach ($locations as $loc): ?>
                                <tr>
                                    <td class="fw-bold text-dark"><?= e($loc['area']) ?></td>
                                    <td class="small text-dark"><?= e($loc['city']) ?></td>
                                    <td class="small text-muted"><?= e($loc['state']) ?></td>
                                    <td><code><?= e($loc['pincode']) ?></code></td>
                                    <td class="small text-muted">
                                        <?= ($loc['latitude'] && $loc['longitude']) ? number_format((float)$loc['latitude'], 4) . ', ' . number_format((float)$loc['longitude'], 4) : 'Not set' ?>
                                    </td>
                                    <td>
                                        <?php if ((int)$loc['is_popular'] === 1): ?>
                                            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">Popular</span>
                                        <?php else: ?>
                                            <span class="badge bg-light text-muted border">Standard</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end">
                                        <div class="d-inline-flex gap-1">
                                            <form method="POST" class="d-inline">
                                                <?= csrfField() ?>
                                                <input type="hidden" name="action" value="toggle_popular">
                                                <input type="hidden" name="location_id" value="<?= (int)$loc['id'] ?>">
                                                <button type="submit" class="btn btn-sm rounded-pill <?= (int)$loc['is_popular'] === 1 ? 'btn-warning text-dark' : 'btn-outline-secondary' ?>">
                                                    <i class="bi bi-star-fill"></i>
                                                </button>
                                            </form>
                                            <form method="POST" class="d-inline" onsubmit="return confirm('Remove this location entry?');">
                                                <?= csrfField() ?>
                                                <input type="hidden" name="action" value="delete_location">
                                                <input type="hidden" name="location_id" value="<?= (int)$loc['id'] ?>">
                                                <button type="submit" class="btn btn-outline-danger btn-sm rounded-pill">
                                                    <i class="bi bi-trash3"></i>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="7" class="text-center py-4 text-muted">No locations matched.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>
</div>

<!-- Add Location Modal -->
<div class="modal fade" id="addLocationModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header border-bottom">
                <h5 class="modal-title fw-bold">Add Service Location</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="add_location">
                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label fw-semibold small">Area / Sector / Locality *</label>
                        <input type="text" name="area" class="form-control" required placeholder="e.g. Boring Road">
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">City *</label>
                            <input type="text" name="city" class="form-control" required placeholder="e.g. Patna">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">State *</label>
                            <input type="text" name="state" class="form-control" required placeholder="e.g. Bihar">
                        </div>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-md-4">
                            <label class="form-label fw-semibold small">PIN Code *</label>
                            <input type="text" name="pincode" class="form-control" required pattern="\d{6}" maxlength="6" placeholder="800001">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold small">Latitude</label>
                            <input type="text" name="latitude" class="form-control" placeholder="Auto if empty">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold small">Longitude</label>
                            <input type="text" name="longitude" class="form-control" placeholder="Auto if empty">
                        </div>
                    </div>
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="is_popular" id="locPopChk">
                        <label class="form-check-label small fw-semibold" for="locPopChk">Highlight as Popular City</label>
                    </div>
                </div>
                <div class="modal-footer border-top">
                    <button type="button" class="btn btn-outline-secondary rounded-pill px-4" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-hs-primary rounded-pill px-4">Add Location</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require_once INCLUDES_PATH . '/footer.php'; ?>
