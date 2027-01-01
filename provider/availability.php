<?php
/**
 * Provider Smart Availability & Working Schedule Settings
 * HomeServices Booking Marketplace
 */

require_once __DIR__ . '/../config/config.php';
require_once INCLUDES_PATH . '/location_db_setup.php';
requireLogin();
requireRole(ROLE_PROVIDER);
ensureLocationsTableExists();

$pageTitle = 'Availability & Schedule - HomeServices';
$userId = currentUserId();
$currentUser = currentUser();

$profile = null;
$blockedDates = [];

try {
    $db = getDB();

    $stmtProf = $db->prepare("SELECT * FROM provider_profiles WHERE user_id = ? LIMIT 1");
    $stmtProf->execute([$userId]);
    $profile = $stmtProf->fetch() ?: null;
    $partnerDisplayName = !empty($profile['business_name']) ? $profile['business_name'] : ($currentUser['name'] ?? 'Partner');

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
        verifyCsrfOrDie();

        if (!$profile) {
            setFlash('warning', 'Please create your partner business profile first.');
            redirect('provider/dashboard.php');
        }

        $action = $_POST['action'];

        if ($action === 'save_schedule') {
            $isAvailable = isset($_POST['is_available']) ? 1 : 0;
            $rawDays = is_array($_POST['work_days'] ?? null) ? $_POST['work_days'] : [];
            $validDays = [];
            foreach ($rawDays as $d) {
                if (in_array((string)$d, ['0', '1', '2', '3', '4', '5', '6'], true)) {
                    $validDays[] = (string)$d;
                }
            }
            if (empty($validDays)) {
                $validDays = ['1', '2', '3', '4', '5', '6', '0'];
            }

            $workStart = sanitizeInput($_POST['work_start'] ?? '09:00:00');
            $workEnd = sanitizeInput($_POST['work_end'] ?? '20:30:00');
            if (!preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $workStart)) $workStart = '09:00:00';
            if (!preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $workEnd)) $workEnd = '20:30:00';
            if (strlen($workStart) === 5) $workStart .= ':00';
            if (strlen($workEnd) === 5) $workEnd .= ':00';

            $maxCap = max(1, min(5, (int)($_POST['max_bookings_per_slot'] ?? 1)));

            $stmtUpd = $db->prepare("
                UPDATE provider_profiles
                SET is_available = ?, work_days = ?, work_start = ?, work_end = ?, max_bookings_per_slot = ?
                WHERE user_id = ?
            ");
            $stmtUpd->execute([
                $isAvailable,
                implode(',', array_unique($validDays)),
                $workStart,
                $workEnd,
                $maxCap,
                $userId
            ]);

            setFlash('success', 'Your working hours & booking availability have been updated.');
            redirect('provider/availability.php');
        } elseif ($action === 'block_date') {
            $blockDate = sanitizeInput($_POST['blocked_date'] ?? '');
            $reason = sanitizeInput($_POST['reason'] ?? 'Day Off');
            $parsed = DateTime::createFromFormat('Y-m-d', $blockDate);

            if ($parsed && $parsed->format('Y-m-d') === $blockDate && $blockDate >= date('Y-m-d')) {
                $stmtInsBlk = $db->prepare("
                    INSERT INTO provider_blocked_dates (provider_id, blocked_date, reason)
                    VALUES (?, ?, ?)
                    ON DUPLICATE KEY UPDATE reason = VALUES(reason)
                ");
                $stmtInsBlk->execute([$userId, $blockDate, $reason]);
                setFlash('info', 'Marked ' . formatDate($blockDate, 'd M Y') . ' as unavailable.');
            } else {
                setFlash('warning', 'Please select a valid upcoming date to block.');
            }
            redirect('provider/availability.php');
        } elseif ($action === 'unblock_date') {
            $blockId = (int)($_POST['block_id'] ?? 0);
            $db->prepare("DELETE FROM provider_blocked_dates WHERE id = ? AND provider_id = ?")->execute([$blockId, $userId]);
            setFlash('success', 'Date reopened for customer bookings.');
            redirect('provider/availability.php');
        }
    }

    // Refresh blocked dates
    $stmtBlkList = $db->prepare("
        SELECT * FROM provider_blocked_dates
        WHERE provider_id = ? AND blocked_date >= CURDATE()
        ORDER BY blocked_date ASC
    ");
    $stmtBlkList->execute([$userId]);
    $blockedDates = $stmtBlkList->fetchAll();

} catch (Throwable $e) {
    setFlash('danger', safeExceptionMessage($e, 'ProviderAvailability', 'Unable to load availability settings right now.'));
}

$activeWorkDays = array_map('trim', explode(',', $profile['work_days'] ?? '1,2,3,4,5,6,0'));
$weekdayLabels = [
    '1' => 'Mon',
    '2' => 'Tue',
    '3' => 'Wed',
    '4' => 'Thu',
    '5' => 'Fri',
    '6' => 'Sat',
    '0' => 'Sun',
];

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
        <a href="<?= url('provider/services.php') ?>" class="sidebar-link">
            <i class="bi bi-tools"></i> My Services
        </a>
        <a href="<?= url('provider/availability.php') ?>" class="sidebar-link active">
            <i class="bi bi-clock-history"></i> Availability
        </a>

        <div class="sidebar-nav-title mt-4">Account</div>
        <a href="<?= url('logout.php') ?>" class="sidebar-link text-danger">
            <i class="bi bi-box-arrow-right"></i> Sign Out
        </a>
    </aside>

    <main class="dashboard-main">
        <div class="dashboard-page-header d-flex justify-content-between align-items-center flex-wrap gap-3">
            <div class="d-flex align-items-center gap-3">
                <div class="admin-console-badge-icon">
                    <i class="bi bi-clock-history"></i>
                </div>
                <div>
                    <h3 class="fw-bold text-navy mb-0" style="font-size: 1.45rem;">Smart Availability &amp; Working Hours</h3>
                    <p class="text-muted small mb-0 mt-1">Control when customers can book time slots and mark off-days in real time.</p>
                </div>
            </div>
            <?php $isAvailNow = !isset($profile['is_available']) || (int)$profile['is_available'] === 1; ?>
            <span class="badge rounded-pill px-3 py-2 fw-bold <?= $isAvailNow ? 'bg-success-subtle text-success border border-success-subtle' : 'bg-danger-subtle text-danger border border-danger-subtle' ?>">
                <i class="bi <?= $isAvailNow ? 'bi-check-circle-fill' : 'bi-pause-circle-fill' ?> me-1"></i>
                <?= $isAvailNow ? 'Accepting Bookings' : 'Bookings Paused' ?>
            </span>
        </div>

        <div class="row g-4">
            <!-- Working Schedule Card -->
            <div class="col-lg-7">
                <div class="card border-0 shadow-sm rounded-4 p-4 bg-white h-100">
                    <h5 class="fw-bold text-navy mb-3"><i class="bi bi-sliders me-2 text-teal"></i> Weekly Schedule &amp; Slot Capacity</h5>
                    <form method="POST">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="save_schedule">

                        <div class="form-check form-switch p-3 rounded-3 bg-light border mb-4 ps-5">
                            <input class="form-check-input" type="checkbox" name="is_available" id="chkAcceptBookings" value="1" <?= $isAvailNow ? 'checked' : '' ?>>
                            <label class="form-check-label fw-bold text-dark" for="chkAcceptBookings">
                                Online &amp; Accepting New Bookings
                            </label>
                            <div class="small text-muted">Turn off temporarily if you are busy or on vacation without deleting your listings.</div>
                        </div>

                        <div class="mb-4">
                            <label class="form-label fw-bold small text-dark d-block mb-2">Active Working Days</label>
                            <div class="d-flex flex-wrap gap-2">
                                <?php foreach ($weekdayLabels as $dVal => $dLabel):
                                    $checked = in_array((string)$dVal, $activeWorkDays, true);
                                ?>
                                    <label class="btn btn-sm rounded-pill px-3 <?= $checked ? 'btn-hs-primary' : 'btn-outline-secondary' ?> cursor-pointer">
                                        <input type="checkbox" name="work_days[]" value="<?= $dVal ?>" class="d-none work-day-chk" <?= $checked ? 'checked' : '' ?>>
                                        <?= $dLabel ?>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <div class="row g-3 mb-4">
                            <div class="col-md-4">
                                <label class="form-label fw-bold small text-dark">Start Time</label>
                                <select name="work_start" class="form-select">
                                    <?php foreach (['09:00:00' => '09:00 AM', '11:30:00' => '11:30 AM', '14:00:00' => '02:00 PM'] as $tVal => $tLbl): ?>
                                        <option value="<?= $tVal ?>" <?= ($profile['work_start'] ?? '09:00:00') === $tVal ? 'selected' : '' ?>><?= $tLbl ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label fw-bold small text-dark">End Time</label>
                                <select name="work_end" class="form-select">
                                    <?php foreach (['16:00:00' => '04:00 PM', '18:30:00' => '06:30 PM', '20:30:00' => '08:30 PM'] as $tVal => $tLbl): ?>
                                        <option value="<?= $tVal ?>" <?= ($profile['work_end'] ?? '20:30:00') === $tVal ? 'selected' : '' ?>><?= $tLbl ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label fw-bold small text-dark">Max Orders / Slot</label>
                                <select name="max_bookings_per_slot" class="form-select">
                                    <?php for ($cap = 1; $cap <= 5; $cap++): ?>
                                        <option value="<?= $cap ?>" <?= (int)($profile['max_bookings_per_slot'] ?? 1) === $cap ? 'selected' : '' ?>>
                                            <?= $cap ?> booking<?= $cap > 1 ? 's' : '' ?>
                                        </option>
                                    <?php endfor; ?>
                                </select>
                            </div>
                        </div>

                        <button type="submit" class="btn btn-hs-primary rounded-pill px-4 py-2">
                            <i class="bi bi-check2-circle me-1"></i> Save Availability Settings
                        </button>
                    </form>
                </div>
            </div>

            <!-- Leave / Blocked Dates Manager -->
            <div class="col-lg-5">
                <div class="card border-0 shadow-sm rounded-4 p-4 bg-white h-100">
                    <h5 class="fw-bold text-navy mb-3"><i class="bi bi-calendar-x me-2 text-danger"></i> Block Holidays / Off-Days</h5>
                    <form method="POST" class="row g-2 mb-4">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="block_date">
                        <div class="col-12">
                            <label class="form-label small fw-semibold">Select Date to Block *</label>
                            <input type="date" name="blocked_date" class="form-control" min="<?= date('Y-m-d') ?>" required>
                        </div>
                        <div class="col-8">
                            <input type="text" name="reason" class="form-control" placeholder="Reason (e.g. Festival, Leave)">
                        </div>
                        <div class="col-4 d-grid">
                            <button type="submit" class="btn btn-outline-danger rounded-pill">Block</button>
                        </div>
                    </form>

                    <h6 class="fw-bold small text-uppercase text-muted mb-2">Upcoming Blocked Dates</h6>
                    <?php if (!empty($blockedDates)): ?>
                        <div class="d-flex flex-column gap-2">
                            <?php foreach ($blockedDates as $bd): ?>
                                <div class="d-flex justify-content-between align-items-center p-2 px-3 rounded-3 bg-light border">
                                    <div>
                                        <div class="fw-bold small text-dark"><?= formatDate($bd['blocked_date'], 'D, d M Y') ?></div>
                                        <div class="text-muted" style="font-size: 0.72rem;"><?= e($bd['reason'] ?: 'Unavailable') ?></div>
                                    </div>
                                    <form method="POST" class="d-inline">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="action" value="unblock_date">
                                        <input type="hidden" name="block_id" value="<?= (int)$bd['id'] ?>">
                                        <button type="submit" class="btn btn-outline-success btn-sm rounded-pill px-3">Reopen</button>
                                    </form>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="p-3 rounded-3 bg-light border text-center small text-muted">
                            No upcoming blocked dates. All working days are open.
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </main>
</div>

<script>
document.querySelectorAll('.work-day-chk').forEach(chk => {
    chk.addEventListener('change', function() {
        const lbl = this.closest('label');
        if (!lbl) return;
        lbl.classList.toggle('btn-hs-primary', this.checked);
        lbl.classList.toggle('btn-outline-secondary', !this.checked);
    });
});
</script>

<?php require_once INCLUDES_PATH . '/footer.php'; ?>
