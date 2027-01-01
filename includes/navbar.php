<?php
/**
 * Master Navigation Bar Component
 * HomeServices Booking Marketplace
 */

if (!defined('ROOT_PATH')) {
    require_once __DIR__ . '/../config/config.php';
}

$currentPage = basename($_SERVER['PHP_SELF'] ?? 'index.php');
$currentUser = currentUser();
?>
<header class="navbar-top-ref sticky-top">
    <div class="container d-flex justify-content-between align-items-center">
        <!-- Logo matching image -->
        <a href="<?= url('') ?>" class="brand-logo-container text-decoration-none">
            <div class="brand-house-icon">
                <i class="bi bi-house-door-fill"></i>
            </div>
            <div class="brand-text-block">
                <span class="brand-main-name">HomeServices</span>
                <span class="brand-main-tagline">Book &bull; Relax &bull; Get It Done</span>
            </div>
        </a>

        <!-- Center Menu Links -->
        <nav class="d-none d-lg-flex align-items-center gap-1" aria-label="Primary Navigation">
            <a href="<?= url('') ?>" class="nav-link-item <?= ($currentPage === 'index.php') ? 'nav-link-pill-active' : '' ?>" <?= ($currentPage === 'index.php') ? 'aria-current="page"' : '' ?>>Home</a>
            
            <!-- Services Dropdown -->
            <div class="dropdown">
                <a href="#" class="nav-link-item dropdown-toggle <?= ($currentPage === 'services.php') ? 'nav-link-pill-active' : '' ?>" data-bs-toggle="dropdown" aria-expanded="false" <?= ($currentPage === 'services.php') ? 'aria-current="page"' : '' ?>>
                    Services
                </a>
                <ul class="dropdown-menu shadow-sm border-0 p-2 mt-2 hs-dropdown-menu">
                    <li><a class="dropdown-item py-2 fw-semibold" href="<?= url('services.php') ?>">Browse All Services</a></li>
                    <li><hr class="dropdown-divider my-1"></li>
                    <li><a class="dropdown-item py-1" href="<?= url('services.php?category=electrician') ?>"><i class="bi bi-lightning-charge-fill hs-gold-ink me-2"></i> Electrician</a></li>
                    <li><a class="dropdown-item py-1" href="<?= url('services.php?category=plumber') ?>"><i class="bi bi-water hs-gold-ink me-2"></i> Plumber</a></li>
                    <li><a class="dropdown-item py-1" href="<?= url('services.php?category=ac-repair') ?>"><i class="bi bi-snow hs-gold-ink me-2"></i> AC Repair</a></li>
                    <li><a class="dropdown-item py-1" href="<?= url('services.php?category=cleaner') ?>"><i class="bi bi-stars hs-gold-ink me-2"></i> Cleaner</a></li>
                    <li><a class="dropdown-item py-1" href="<?= url('services.php?category=carpenter') ?>"><i class="bi bi-wrench hs-muted-ink me-2"></i> Carpenter</a></li>
                    <li><a class="dropdown-item py-1" href="<?= url('services.php?category=painter') ?>"><i class="bi bi-paint-bucket hs-gold-ink me-2"></i> Painter</a></li>
                    <li><a class="dropdown-item py-1" href="<?= url('services.php?category=appliance-repair') ?>"><i class="bi bi-tv hs-muted-ink me-2"></i> Appliance Repair</a></li>
                    <li><a class="dropdown-item py-1" href="<?= url('services.php?category=tutor') ?>"><i class="bi bi-mortarboard-fill hs-gold-ink me-2"></i> Tutor</a></li>
                </ul>
            </div>

            <!-- For Professionals Dropdown -->
            <div class="dropdown">
                <a href="#" class="nav-link-item dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
                    For Professionals
                </a>
                <ul class="dropdown-menu shadow-sm border-0 p-2 mt-2 hs-dropdown-menu">
                    <li><a class="dropdown-item py-2" href="<?= url('register.php?role=provider') ?>"><i class="bi bi-briefcase-fill hs-gold-ink me-2"></i> Join as a Service Partner</a></li>
                    <li><a class="dropdown-item py-2" href="<?= url('login.php') ?>"><i class="bi bi-box-arrow-in-right me-2"></i> Partner Portal Sign In</a></li>
                </ul>
            </div>

            <a href="<?= url('#how-it-works') ?>" class="nav-link-item">About</a>
            <a href="<?= url('#footer-contact') ?>" class="nav-link-item">Contact</a>
        </nav>

        <!-- Right Side Location & Buttons -->
        <div class="d-flex align-items-center gap-2">
            <!-- Smart Location Selector Trigger -->
            <?php $navLoc = getUserLocation(); ?>
            <button class="location-btn-pill d-none d-md-flex text-decoration-none" type="button" data-bs-toggle="modal" data-bs-target="#smartLocationModal" id="navbarLocationBtn" title="Click to change your location">
                <i class="bi bi-geo-alt-fill" style="color: var(--hs-ink);" aria-hidden="true"></i> 
                <span id="selectedLocationDisplay"><?= e($navLoc['formatted'] ?? $navLoc['city'] ?? 'Delhi, NCR') ?></span>
                <i class="bi bi-chevron-down ms-1" style="font-size: var(--fs-xs); color: var(--hs-ink-muted);" aria-hidden="true"></i>
            </button>

            <?php if ($currentUser): ?>
                <!-- User Logged In Profile Menu -->
                <div class="dropdown">
                    <button class="location-btn-pill d-flex align-items-center gap-2" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <span class="nav-user-avatar"><?= strtoupper(substr($currentUser['name'] ?? 'U', 0, 1)) ?></span>
                        <span class="fw-semibold hs-main-ink"><?= e($currentUser['name']) ?></span>
                        <i class="bi bi-chevron-down hs-muted-ink hs-icon-xs" aria-hidden="true"></i>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end shadow border-0 p-2 mt-2 hs-dropdown-menu" style="min-width: 210px;">
                        <li class="px-3 py-2 border-bottom mb-1">
                            <div class="fw-bold hs-main-ink"><?= e($currentUser['name']) ?></div>
                            <span class="hs-text-xs hs-muted-ink"><?= ucfirst(e($currentUser['role'])) ?></span>
                        </li>
                        <?php if ($currentUser['role'] === ROLE_ADMIN): ?>
                            <li><a class="dropdown-item py-2" href="<?= url('admin/dashboard.php') ?>"><i class="bi bi-speedometer2 hs-gold-ink me-2"></i> Admin Console</a></li>
                            <li><a class="dropdown-item py-2" href="<?= url('admin/providers.php') ?>"><i class="bi bi-person-check hs-gold-ink me-2"></i> Providers &amp; KYC</a></li>
                            <li><a class="dropdown-item py-2" href="<?= url('admin/bookings.php') ?>"><i class="bi bi-calendar-check hs-gold-ink me-2"></i> Bookings Ledger</a></li>
                            <li><a class="dropdown-item py-2" href="<?= url('admin/services.php') ?>"><i class="bi bi-tools hs-muted-ink me-2"></i> Services &amp; Categories</a></li>
                        <?php elseif ($currentUser['role'] === ROLE_PROVIDER): ?>
                            <li><a class="dropdown-item py-2" href="<?= url('provider/dashboard.php') ?>"><i class="bi bi-grid hs-gold-ink me-2"></i> Provider Dashboard</a></li>
                            <li><a class="dropdown-item py-2" href="<?= url('provider/bookings.php') ?>"><i class="bi bi-calendar-check hs-gold-ink me-2"></i> Orders</a></li>
                        <?php else: ?>
                            <li><a class="dropdown-item py-2" href="<?= url('customer/dashboard.php') ?>"><i class="bi bi-speedometer2 hs-gold-ink me-2"></i> My Dashboard</a></li>
                            <li><a class="dropdown-item py-2" href="<?= url('customer/bookings.php') ?>"><i class="bi bi-receipt hs-gold-ink me-2"></i> My Bookings</a></li>
                        <?php endif; ?>
                        <li><hr class="dropdown-divider my-1"></li>
                        <li><a class="dropdown-item py-2 hs-gold-ink fw-semibold" href="<?= url('logout.php') ?>"><i class="bi bi-box-arrow-right me-2"></i> Sign Out</a></li>
                    </ul>
                </div>
            <?php else: ?>
                <!-- Login Button with user & lock icon -->
                <a href="<?= url('login.php') ?>" class="btn-nav-login text-decoration-none">
                    <i class="bi bi-person" aria-hidden="true"></i>
                    <span>Login</span>
                </a>
                <!-- Register Button (Primary Solid Brand CTA with Icon) -->
                <a href="<?= url('register.php') ?>" class="btn-nav-register text-decoration-none">
                    <i class="bi bi-person-plus-fill" aria-hidden="true"></i>
                    <span>Register</span>
                </a>
            <?php endif; ?>
        </div>
    </div>
</header>
