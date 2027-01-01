<?php
/**
 * Shared Admin Console Sidebar Partial
 * HomeServices Booking Marketplace
 */
$activeAdminPage = $activeAdminPage ?? basename($_SERVER['PHP_SELF'] ?? 'dashboard.php');
$adminUser = currentUser();

$sbCounts = [
    'pending_providers' => 0,
    'total_bookings' => 0,
    'open_complaints' => 0,
];

try {
    $sbDb = $db ?? getDB();
    $sbCounts['pending_providers'] = (int)$sbDb->query("SELECT COUNT(*) FROM provider_profiles WHERE is_approved = 0")->fetchColumn();
    $sbCounts['total_bookings'] = (int)$sbDb->query("SELECT COUNT(*) FROM bookings")->fetchColumn();
    $sbCounts['open_complaints'] = (int)$sbDb->query("SELECT COUNT(*) FROM complaints WHERE status IN ('open', 'in_review')")->fetchColumn();
} catch (Throwable $ignored) {
    // Sidebar badge counts are optional
}
?>
<aside class="dashboard-sidebar">
    <div class="sidebar-role-card">
        <div class="sidebar-role-avatar">
            <i class="bi bi-shield-lock-fill"></i>
        </div>
        <div class="min-w-0">
            <div class="fw-bold text-navy small text-truncate"><?= e($adminUser['name'] ?? 'Super Admin') ?></div>
            <div class="fw-semibold" style="font-size: 0.72rem; color: var(--hs-gold-ink);">Root Administrator</div>
        </div>
    </div>

    <div class="sidebar-nav-title">Core Console</div>
    <a href="<?= url('admin/dashboard.php') ?>" class="sidebar-link <?= $activeAdminPage === 'dashboard.php' ? 'active' : '' ?>">
        <span class="sidebar-link-main"><i class="bi bi-speedometer2"></i> Overview</span>
    </a>
    <a href="<?= url('admin/bookings.php') ?>" class="sidebar-link <?= $activeAdminPage === 'bookings.php' ? 'active' : '' ?>">
        <span class="sidebar-link-main"><i class="bi bi-calendar-check-fill"></i> All Bookings</span>
        <?php if ($sbCounts['total_bookings'] > 0): ?>
            <span class="badge bg-light text-dark border rounded-pill" style="font-size: 0.7rem;"><?= $sbCounts['total_bookings'] ?></span>
        <?php endif; ?>
    </a>
    <a href="<?= url('admin/providers.php') ?>" class="sidebar-link <?= $activeAdminPage === 'providers.php' ? 'active' : '' ?>">
        <span class="sidebar-link-main"><i class="bi bi-person-check-fill"></i> Providers &amp; KYC</span>
        <?php if ($sbCounts['pending_providers'] > 0): ?>
            <span class="badge bg-warning text-dark rounded-pill" style="font-size: 0.7rem;"><?= $sbCounts['pending_providers'] ?></span>
        <?php endif; ?>
    </a>
    <a href="<?= url('admin/customers.php') ?>" class="sidebar-link <?= $activeAdminPage === 'customers.php' ? 'active' : '' ?>">
        <span class="sidebar-link-main"><i class="bi bi-people-fill"></i> Customers</span>
    </a>

    <div class="sidebar-nav-title mt-3">Marketplace</div>
    <a href="<?= url('admin/services.php') ?>" class="sidebar-link <?= $activeAdminPage === 'services.php' ? 'active' : '' ?>">
        <span class="sidebar-link-main"><i class="bi bi-tools"></i> Services Catalog</span>
    </a>
    <a href="<?= url('admin/categories.php') ?>" class="sidebar-link <?= $activeAdminPage === 'categories.php' ? 'active' : '' ?>">
        <span class="sidebar-link-main"><i class="bi bi-grid-3x3-gap-fill"></i> Categories</span>
    </a>
    <a href="<?= url('admin/locations.php') ?>" class="sidebar-link <?= $activeAdminPage === 'locations.php' ? 'active' : '' ?>">
        <span class="sidebar-link-main"><i class="bi bi-geo-alt-fill"></i> Locations &amp; PINs</span>
    </a>
    <a href="<?= url('admin/reviews.php') ?>" class="sidebar-link <?= $activeAdminPage === 'reviews.php' ? 'active' : '' ?>">
        <span class="sidebar-link-main"><i class="bi bi-chat-square-heart-fill"></i> Reviews &amp; Support</span>
        <?php if ($sbCounts['open_complaints'] > 0): ?>
            <span class="badge bg-danger rounded-pill" style="font-size: 0.7rem;"><?= $sbCounts['open_complaints'] ?></span>
        <?php endif; ?>
    </a>
    <a href="<?= url('services.php') ?>" class="sidebar-link">
        <span class="sidebar-link-main"><i class="bi bi-box-arrow-up-right"></i> Live Marketplace</span>
    </a>

    <div class="sidebar-nav-title mt-3">Account</div>
    <a href="<?= url('logout.php') ?>" class="sidebar-link text-danger">
        <span class="sidebar-link-main"><i class="bi bi-box-arrow-right"></i> Sign Out</span>
    </a>
</aside>
