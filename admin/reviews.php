<?php
/**
 * Master Admin - Reviews & Support Complaints Moderation
 * HomeServices Booking Marketplace
 */

require_once __DIR__ . '/../config/config.php';
requireLogin();
requireRole(ROLE_ADMIN);

$pageTitle = 'Reviews & Support - HomeServices Admin';
$activeAdminPage = 'reviews.php';
$tab = ($_GET['tab'] ?? 'reviews') === 'complaints' ? 'complaints' : 'reviews';

$reviews = [];
$complaints = [];

try {
    $db = getDB();

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
        verifyCsrfOrDie();
        $action = $_POST['action'];

        if ($action === 'delete_review') {
            $reviewId = (int)($_POST['review_id'] ?? 0);
            $stmtGet = $db->prepare("SELECT provider_id FROM reviews WHERE id = ? LIMIT 1");
            $stmtGet->execute([$reviewId]);
            $rev = $stmtGet->fetch();

            if ($rev) {
                $db->beginTransaction();
                $db->prepare("DELETE FROM reviews WHERE id = ?")->execute([$reviewId]);

                $stmtAvg = $db->prepare("SELECT COALESCE(AVG(rating), 4.8) AS avg_r, COUNT(*) AS cnt FROM reviews WHERE provider_id = ?");
                $stmtAvg->execute([$rev['provider_id']]);
                $stats = $stmtAvg->fetch();
                $newAvg = ((int)$stats['cnt'] > 0) ? round((float)$stats['avg_r'], 2) : 4.80;

                $db->prepare("UPDATE provider_profiles SET rating_avg = ?, rating_count = ? WHERE user_id = ?")
                   ->execute([$newAvg, (int)$stats['cnt'], $rev['provider_id']]);
                $db->commit();
                setFlash('info', 'Review deleted and provider rating recalculated.');
            }
            redirect('admin/reviews.php?tab=reviews');
        } elseif ($action === 'update_complaint') {
            $complaintId = (int)($_POST['complaint_id'] ?? 0);
            $newStatus = sanitizeInput($_POST['status'] ?? 'in_review');
            $adminNotes = sanitizeInput($_POST['admin_notes'] ?? '');
            if (in_array($newStatus, ['open', 'in_review', 'resolved', 'closed'], true)) {
                $db->prepare("UPDATE complaints SET status = ?, admin_notes = ?, updated_at = NOW() WHERE id = ?")
                   ->execute([$newStatus, $adminNotes, $complaintId]);
                setFlash('success', 'Support complaint updated.');
            }
            redirect('admin/reviews.php?tab=complaints');
        }
    }

    $reviews = $db->query("
        SELECT r.*,
               s.title AS service_title,
               cu.name AS customer_name,
               pu.name AS provider_name,
               pp.business_name
        FROM reviews r
        JOIN services s ON s.id = r.service_id
        JOIN users cu ON cu.id = r.customer_id
        JOIN users pu ON pu.id = r.provider_id
        LEFT JOIN provider_profiles pp ON pp.user_id = pu.id
        ORDER BY r.id DESC
    ")->fetchAll();

    $complaints = $db->query("
        SELECT c.*,
               b.booking_number,
               cu.name AS customer_name,
               cu.email AS customer_email
        FROM complaints c
        JOIN bookings b ON b.id = c.booking_id
        JOIN users cu ON cu.id = c.customer_id
        ORDER BY FIELD(c.status, 'open', 'in_review', 'resolved', 'closed'), c.id DESC
    ")->fetchAll();
} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }
    setFlash('danger', safeExceptionMessage($e, 'AdminReviews', 'Unable to load reviews & complaints right now.'));
}

require_once INCLUDES_PATH . '/header.php';
?>

<div class="dashboard-wrapper">
    <?php require __DIR__ . '/_sidebar.php'; ?>

    <main class="dashboard-main">
        <div class="dashboard-page-header d-flex justify-content-between align-items-center flex-wrap gap-3">
            <div class="d-flex align-items-center gap-3">
                <div class="admin-console-badge-icon">
                    <i class="bi bi-chat-square-heart-fill"></i>
                </div>
                <div>
                    <h3 class="fw-bold text-navy mb-0" style="font-size: 1.45rem;">Reviews &amp; Support Desk</h3>
                    <p class="text-muted small mb-0 mt-1">Moderate verified customer feedback and resolve support complaints.</p>
                </div>
            </div>
        </div>

        <div class="bg-white p-2 rounded-4 shadow-sm border mb-4 d-inline-flex gap-2">
            <a href="<?= url('admin/reviews.php?tab=reviews') ?>" class="btn btn-sm rounded-3 fw-semibold <?= $tab === 'reviews' ? 'btn-hs-primary' : 'btn-light text-muted' ?>">
                Customer Reviews (<?= count($reviews) ?>)
            </a>
            <a href="<?= url('admin/reviews.php?tab=complaints') ?>" class="btn btn-sm rounded-3 fw-semibold <?= $tab === 'complaints' ? 'btn-hs-primary' : 'btn-light text-muted' ?>">
                Support Complaints (<?= count($complaints) ?>)
            </a>
        </div>

        <?php if ($tab === 'reviews'): ?>
            <div class="card border-0 shadow-sm rounded-4 overflow-hidden bg-white">
                <div class="table-responsive">
                    <table class="table table-hs mb-0">
                        <thead>
                            <tr>
                                <th>Rating</th>
                                <th>Comment</th>
                                <th>Service &amp; Provider</th>
                                <th>Customer</th>
                                <th>Date</th>
                                <th class="text-end">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($reviews)): ?>
                                <?php foreach ($reviews as $r): ?>
                                    <tr>
                                        <td>
                                            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle px-2 py-1 fw-bold">
                                                ★ <?= number_format((float)$r['rating'], 1) ?>
                                            </span>
                                        </td>
                                        <td style="max-width: 340px;">
                                            <div class="small text-dark"><?= e($r['comment']) ?></div>
                                        </td>
                                        <td>
                                            <div class="fw-semibold small text-dark"><?= e($r['service_title']) ?></div>
                                            <div class="text-muted" style="font-size: 0.72rem;"><?= e($r['business_name'] ?: $r['provider_name']) ?></div>
                                        </td>
                                        <td class="small"><?= e($r['customer_name']) ?></td>
                                        <td class="small text-muted"><?= formatDate($r['created_at'], 'd M Y') ?></td>
                                        <td class="text-end">
                                            <form method="POST" class="d-inline" onsubmit="return confirm('Delete this review and recalculate provider rating?');">
                                                <?= csrfField() ?>
                                                <input type="hidden" name="action" value="delete_review">
                                                <input type="hidden" name="review_id" value="<?= (int)$r['id'] ?>">
                                                <button type="submit" class="btn btn-outline-danger btn-sm rounded-pill">
                                                    <i class="bi bi-trash3"></i> Remove
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr><td colspan="6" class="text-center py-4 text-muted">No customer reviews submitted yet.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php else: ?>
            <div class="d-flex flex-column gap-3">
                <?php if (!empty($complaints)): ?>
                    <?php foreach ($complaints as $cp): ?>
                        <div class="card border-0 shadow-sm rounded-4 p-4 bg-white">
                            <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-2">
                                <div>
                                    <span class="badge bg-light text-dark border me-2">#<?= e($cp['booking_number']) ?></span>
                                    <span class="fw-bold text-dark"><?= e($cp['subject']) ?></span>
                                </div>
                                <span class="badge bg-secondary-subtle text-dark"><?= e(ucfirst(str_replace('_', ' ', $cp['status']))) ?></span>
                            </div>
                            <p class="small text-secondary mb-3"><?= e($cp['description']) ?></p>
                            <div class="text-muted small mb-3">
                                Reported by <strong><?= e($cp['customer_name']) ?></strong> (<?= e($cp['customer_email']) ?>) on <?= formatDate($cp['created_at']) ?>
                            </div>
                            <form method="POST" class="row g-2 align-items-end">
                                <?= csrfField() ?>
                                <input type="hidden" name="action" value="update_complaint">
                                <input type="hidden" name="complaint_id" value="<?= (int)$cp['id'] ?>">
                                <div class="col-md-3">
                                    <label class="form-label small fw-semibold mb-1">Status</label>
                                    <select name="status" class="form-select form-select-sm">
                                        <?php foreach (['open', 'in_review', 'resolved', 'closed'] as $stOpt): ?>
                                            <option value="<?= $stOpt ?>" <?= $cp['status'] === $stOpt ? 'selected' : '' ?>><?= ucfirst(str_replace('_', ' ', $stOpt)) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-7">
                                    <label class="form-label small fw-semibold mb-1">Admin Resolution Notes</label>
                                    <input type="text" name="admin_notes" class="form-control form-control-sm" value="<?= e($cp['admin_notes'] ?? '') ?>" placeholder="Resolution notes...">
                                </div>
                                <div class="col-md-2 d-grid">
                                    <button type="submit" class="btn btn-hs-primary btn-sm rounded-pill">Update</button>
                                </div>
                            </form>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="card border-0 shadow-sm rounded-4 p-5 text-center bg-white text-muted">
                        No support complaints filed yet.
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </main>
</div>

<?php require_once INCLUDES_PATH . '/footer.php'; ?>
