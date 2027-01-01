<?php
/**
 * HomeServices – Premium Marketplace Homepage
 * Pixel-Perfect Implementation matching Reference Image
 * 
 * Technology: Core PHP (PDO), MySQL, HTML5, CSS3, Bootstrap 5, Vanilla JS
 */

require_once __DIR__ . '/config/config.php';

$pageTitle = 'HomeServices - Your One-Stop Solution for Home Services';

$dbConnected = false;
$categories = [];
$popularServices = [];

try {
    $db = getDB();
    $dbConnected = true;

    // Fetch active categories dynamically from MySQL
    $stmtCats = $db->query("
        SELECT id, name, slug, icon, color_class 
        FROM categories 
        WHERE is_active = 1 
        ORDER BY sort_order ASC 
        LIMIT 8
    ");
    $categories = $stmtCats->fetchAll();

    // Fetch popular services dynamically with provider rating, reviews & real booking count
    $stmtServices = $db->query("
        SELECT 
            s.*,
            c.name as category_name,
            c.slug as category_slug,
            u.name as provider_name,
            p.business_name,
            p.rating_avg,
            p.rating_count,
            (SELECT COUNT(*) FROM bookings b WHERE b.service_id = s.id AND b.status NOT IN ('cancelled', 'rejected')) AS booking_count
        FROM services s
        JOIN categories c ON c.id = s.category_id
        JOIN users u ON u.id = s.provider_id
        JOIN provider_profiles p ON p.user_id = u.id
        WHERE s.is_active = 1 AND p.is_approved = 1 AND u.status = 'active'
        ORDER BY s.is_popular DESC, booking_count DESC, p.rating_count DESC, s.id DESC
        LIMIT 5
    ");
    $popularServices = $stmtServices->fetchAll();

} catch (Throwable $e) {
    $dbConnected = false;
}

// Fallback seed data if database is not yet initialized
if (empty($categories)) {
    $categories = [
        ['name' => 'Electrician', 'slug' => 'electrician', 'icon' => 'bi-lightning-charge-fill', 'color_class' => 'cat-electrician'],
        ['name' => 'Plumber', 'slug' => 'plumber', 'icon' => 'bi-water', 'color_class' => 'cat-plumber'],
        ['name' => 'AC Repair', 'slug' => 'ac-repair', 'icon' => 'bi-snow', 'color_class' => 'cat-ac'],
        ['name' => 'Cleaner', 'slug' => 'cleaner', 'icon' => 'bi-stars', 'color_class' => 'cat-cleaner'],
        ['name' => 'Carpenter', 'slug' => 'carpenter', 'icon' => 'bi-wrench', 'color_class' => 'cat-carpenter'],
        ['name' => 'Painter', 'slug' => 'painter', 'icon' => 'bi-paint-bucket', 'color_class' => 'cat-painter'],
        ['name' => 'Appliance Repair', 'slug' => 'appliance-repair', 'icon' => 'bi-tv', 'color_class' => 'cat-appliance'],
        ['name' => 'Tutor', 'slug' => 'tutor', 'icon' => 'bi-mortarboard-fill', 'color_class' => 'cat-tutor']
    ];
}

if (empty($popularServices)) {
    $popularServices = [
        [
            'id' => 1,
            'title' => 'Electrician',
            'category_slug' => 'electrician',
            'price' => 299.00,
            'rating_avg' => 4.8,
            'rating_count' => 12400,
            'image' => 'https://images.unsplash.com/photo-1558494949-ef010cbdcc31?auto=format&fit=crop&w=500&q=80'
        ],
        [
            'id' => 2,
            'title' => 'Plumber',
            'category_slug' => 'plumber',
            'price' => 299.00,
            'rating_avg' => 4.8,
            'rating_count' => 10200,
            'image' => 'https://images.unsplash.com/photo-1585704032915-c3400ca199e7?auto=format&fit=crop&w=500&q=80'
        ],
        [
            'id' => 3,
            'title' => 'AC Repair',
            'category_slug' => 'ac-repair',
            'price' => 399.00,
            'rating_avg' => 4.8,
            'rating_count' => 8500,
            'image' => 'https://images.unsplash.com/photo-1621905252507-b35492cc74b4?auto=format&fit=crop&w=500&q=80'
        ],
        [
            'id' => 4,
            'title' => 'Cleaner',
            'category_slug' => 'cleaner',
            'price' => 199.00,
            'rating_avg' => 4.7,
            'rating_count' => 7100,
            'image' => 'https://images.unsplash.com/photo-1581578731548-c64695cc6952?auto=format&fit=crop&w=500&q=80'
        ],
        [
            'id' => 5,
            'title' => 'Carpenter',
            'category_slug' => 'carpenter',
            'price' => 349.00,
            'rating_avg' => 4.8,
            'rating_count' => 6300,
            'image' => 'https://images.unsplash.com/photo-1538688525198-9b88f6f53126?auto=format&fit=crop&w=500&q=80'
        ]
    ];
}

require_once INCLUDES_PATH . '/header.php';
require_once INCLUDES_PATH . '/logo_intro.php';
?>

<!-- Setup Alert if Database Needs Initialization -->
<?php if (!$dbConnected): ?>
    <div class="container my-3">
        <div class="alert alert-warning shadow-sm border-warning d-flex align-items-center justify-content-between flex-wrap gap-2 p-3 rounded-4">
            <div class="d-flex align-items-center gap-3">
                <div class="p-2 bg-warning-subtle text-warning-emphasis rounded-3 fs-3">
                    <i class="bi bi-database-exclamation"></i>
                </div>
                <div>
                    <h2 class="h6 fw-bold mb-1">Database Ready to Initialize</h2>
                    <p class="mb-0 small" style="color: var(--hs-ink-muted);">
                        Click below to set up tables and demo accounts in 1-click.
                    </p>
                </div>
            </div>
            <a href="<?= url('database/install.php') ?>" class="btn btn-warning fw-bold px-4 rounded-pill">
                <i class="bi bi-gear-wide-connected me-1"></i> Run Database Installer
            </a>
        </div>
    </div>
<?php endif; ?>

<!-- ====================================================================
     1. HERO SECTION (Matching Image Exactly)
     ==================================================================== -->
<section class="hero-wrapper-ref">
    <div class="container">
        <div class="row align-items-center g-4">
            <!-- Left Side -->
            <div class="col-lg-7">
                <!-- Top Trust Pill -->
                <div class="hero-badge-pill">
                    <i class="bi bi-award-fill"></i> Curated Local Home Concierge
                </div>

                <!-- Main Heading -->
                <h1 class="hero-main-title">
                    Your One-Stop Solution<br>
                    for <span class="text-teal-highlight">Home Services</span>
                </h1>

                <!-- Subtitle & Doorstep Tagline -->
                <p class="hero-sub-description mb-2">
                    Find skilled professionals for all your home needs &mdash; from repairs to cleaning, at your convenience.
                </p>
                <p class="hero-editorial-callout mb-4">
                    <span class="hs-gold-ink fw-semibold hero-script-sub">Professional Services &mdash; Right at Your Doorstep!</span>
                </p>

                <!-- Search Bar Pill (Aligned Flush with Hero Left Edge) -->
                <form action="<?= url('services.php') ?>" method="GET" class="hero-search-card-pill">
                    <?php $userLoc = getUserLocation(); ?>
                    <input type="hidden" name="location" id="heroSearchLocationInput" value="<?= e($userLoc['city'] ?? 'Delhi') ?>">
                    <input type="text" name="q" class="hero-search-input-field" placeholder="Search for services (e.g. electrician, plumber...)" aria-label="Search services">
                    <button type="submit" class="btn-hero-search-submit">
                        <span>Search</span>
                        <i class="bi bi-arrow-right" aria-hidden="true"></i>
                    </button>
                </form>

                <!-- 3 Trust Badges matching image -->
                <div class="hero-trust-row">
                    <div class="trust-item">
                        <i class="bi bi-check-circle-fill" aria-hidden="true"></i> Verified Professionals
                    </div>
                    <div class="trust-item">
                        <i class="bi bi-lightning-charge-fill" aria-hidden="true"></i> Instant Booking
                    </div>
                    <div class="trust-item">
                        <i class="bi bi-check-circle-fill" aria-hidden="true"></i> Secure Payments
                    </div>
                </div>
            </div>

            <!-- Right Visual Column (Clean Unobstructed Technician Photo) -->
            <div class="col-lg-5 hero-technician-visual-box">
                <img src="https://images.unsplash.com/photo-1621905251189-08b45d6a269e?auto=format&fit=crop&w=750&q=80" 
                     alt="Professional Home Service Technician" 
                     class="img-fluid hero-technician-photo shadow-sm">
            </div>
        </div>
    </div>
</section>

<!-- ====================================================================
     2. FLOATING 9 CATEGORY PILL BAR (Matching Image Exactly)
     ==================================================================== -->
<div class="container" id="categories">
    <div class="category-pill-box-container">
        <div class="category-grid-container">
            <!-- 8 Categories from DB / Seed -->
            <?php foreach ($categories as $cat): ?>
                <div class="category-item-col">
                    <a href="<?= url('services.php?category=' . urlencode($cat['slug'])) ?>" class="cat-item-link">
                        <div class="cat-circle-wrapper <?= e($cat['color_class'] ?? 'cat-electrician') ?>">
                            <?php if ($cat['slug'] === 'plumber'): ?>
                                <svg viewBox="0 0 24 24" width="28" height="28" fill="currentColor">
                                    <path d="M18 7V4c0-.55-.45-1-1-1H7c-.55 0-1 .45-1 1v3H4c-.55 0-1 .45-1 1v1c0 .55.45 1 1 1h2v3c0 2.76 2.24 5 5 5h1.17c.41 1.16 1.52 2 2.83 2s2.42-.84 2.83-2H18c.55 0 1-.45 1-1v-4h1c.55 0 1-.45 1-1V8c0-.55-.45-1-1-1h-2zM8 5h8v2H8V5zm8 8c0 1.66-1.34 3-3 3s-3-1.34-3-3v-3h6v3zm-1 6.5a1.5 1.5 0 1 1-3 0c0-.83 1.5-2 1.5-2s1.5 1.17 1.5 2z"/>
                                </svg>
                            <?php elseif ($cat['slug'] === 'cleaner'): ?>
                                <svg viewBox="0 0 24 24" width="28" height="28" fill="currentColor">
                                    <path d="M19.4 3.3a1.5 1.5 0 0 0-2.1 0l-7.2 7.2-1.4-1.4a1 1 0 0 0-1.4 0l-1.4 1.4a1 1 0 0 0 0 1.4l1.4 1.4-4.4 4.4a2.5 2.5 0 0 0 0 3.5 2.5 2.5 0 0 0 3.5 0l4.4-4.4 1.4 1.4a1 1 0 0 0 1.4 0l1.4-1.4a1 1 0 0 0 0-1.4l-1.4-1.4 7.2-7.2a1.5 1.5 0 0 0 0-2.1l-1.4-1.4zm-14 17.1c-.6.6-1.5.6-2.1 0s-.6-1.5 0-2.1l4-4 2.1 2.1-4 4z"/>
                                </svg>
                            <?php elseif ($cat['slug'] === 'painter'): ?>
                                <svg viewBox="0 0 24 24" width="28" height="28" fill="currentColor">
                                    <path d="M19 3H5c-1.1 0-2 .9-2 2v4c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2V5c0-1.1-.9-2-2-2zm0 6H5V5h14v4zM6 12v3c0 .55.45 1 1 1h4v5c0 .55.45 1 1 1s1-.45 1-1v-5h4c.55 0 1-.45 1-1v-3h-2v2H8v-2H6z"/>
                                </svg>
                            <?php else: ?>
                                <i class="bi <?= e($cat['icon']) ?>"></i>
                            <?php endif; ?>
                        </div>
                        <span class="cat-item-label"><?= e($cat['name']) ?></span>
                    </a>
                </div>
            <?php endforeach; ?>

            <!-- 9. More Category -->
            <div class="category-item-col">
                <a href="<?= url('services.php') ?>" class="cat-item-link">
                    <div class="cat-circle-wrapper cat-more">
                        <i class="bi bi-three-dots"></i>
                    </div>
                    <span class="cat-item-label">More</span>
                </a>
            </div>
        </div>
    </div>
</div>

<!-- ====================================================================
     3. HOW HOMESERVICES WORKS (Matching Image Exactly)
     ==================================================================== -->
<section id="how-it-works" class="how-section-wrapper">
    <div class="container">
        <h2 class="how-main-heading">How <span class="hs-gold-ink">HomeServices</span> Works?</h2>
        <p class="how-sub-heading">Book your service in just 4 simple steps</p>

        <div class="row g-4 align-items-start justify-content-center">
            <!-- Step 1 -->
            <div class="col-6 col-lg-2">
                <div class="step-box-item">
                    <img src="https://images.unsplash.com/photo-1560518883-ce09059eeffa?auto=format&fit=crop&w=350&q=80" 
                         alt="Customer Searches" class="step-photo-circle">
                    <div class="step-badge-row">
                        <span class="step-num-badge">1</span>
                        <h3 class="step-label-title">Customer Searches</h3>
                    </div>
                    <p class="step-label-desc">Find local professionals near you.</p>
                </div>
            </div>

            <!-- Arrow 1 -->
            <div class="col-lg-1 d-none d-lg-block text-center">
                <div class="step-arrow-icon" aria-hidden="true"><i class="bi bi-arrow-right"></i></div>
            </div>

            <!-- Step 2 -->
            <div class="col-6 col-lg-2">
                <div class="step-box-item">
                    <img src="https://images.unsplash.com/photo-1506784983877-45594efa4cbe?auto=format&fit=crop&w=350&q=80" 
                         alt="Book a Service" class="step-photo-circle">
                    <div class="step-badge-row">
                        <span class="step-num-badge">2</span>
                        <h3 class="step-label-title">Book a Service</h3>
                    </div>
                    <p class="step-label-desc">Select provider, choose date &amp; time.</p>
                </div>
            </div>

            <!-- Arrow 2 -->
            <div class="col-lg-1 d-none d-lg-block text-center">
                <div class="step-arrow-icon" aria-hidden="true"><i class="bi bi-arrow-right"></i></div>
            </div>

            <!-- Step 3 -->
            <div class="col-6 col-lg-2">
                <div class="step-box-item">
                    <img src="https://images.unsplash.com/photo-1581092160607-ee22621dd758?auto=format&fit=crop&w=350&q=80" 
                         alt="Provider Responds" class="step-photo-circle">
                    <div class="step-badge-row">
                        <span class="step-num-badge">3</span>
                        <h3 class="step-label-title">Provider Responds</h3>
                    </div>
                    <p class="step-label-desc">Get confirmation and track progress.</p>
                </div>
            </div>

            <!-- Arrow 3 -->
            <div class="col-lg-1 d-none d-lg-block text-center">
                <div class="step-arrow-icon" aria-hidden="true"><i class="bi bi-arrow-right"></i></div>
            </div>

            <!-- Step 4 -->
            <div class="col-6 col-lg-2">
                <div class="step-box-item">
                    <img src="https://images.unsplash.com/photo-1573496359142-b8d87734a5a2?auto=format&fit=crop&w=350&q=80" 
                         alt="Complete & Review" class="step-photo-circle">
                    <div class="step-badge-row">
                        <span class="step-num-badge">4</span>
                        <h3 class="step-label-title">Complete &amp; Review</h3>
                    </div>
                    <p class="step-label-desc">Confirm service and share your feedback.</p>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- ====================================================================
     4. POPULAR SERVICES (Enhanced Premium SaaS Cards)
     ==================================================================== -->
<section class="popular-section-wrapper" id="popular-services">
    <div class="container">
        <!-- Section Header Row (Vertically Centered Alignment) -->
        <div class="d-flex justify-content-between align-items-center mb-4 pb-1 flex-wrap gap-3">
            <div>
                <span class="pop-eyebrow-badge">
                    <i class="bi bi-stars" aria-hidden="true"></i> Most Booked Near You
                </span>
                <h2 class="pop-title-heading">Popular <span class="text-teal-highlight">Services</span></h2>
                <p class="pop-sub-text mb-0">Top-rated doorstep services with transparent pricing &amp; verified experts</p>
            </div>
            <a href="<?= url('services.php') ?>" class="btn-view-all-green-pill">
                <span>View All Services</span> <i class="bi bi-arrow-right" aria-hidden="true"></i>
            </a>
        </div>

        <!-- 5 Clean, Low-Density Service Cards -->
        <div class="row row-cols-1 row-cols-sm-2 row-cols-md-3 row-cols-lg-5 g-3 g-xl-4">
            <?php foreach ($popularServices as $idx => $service): ?>
                <?php 
                    $ratingAvg = number_format((float)($service['rating_avg'] ?? 4.8), 1);
                    $ratingCount = (int)($service['rating_count'] ?? 0);
                    $formattedCount = ($ratingCount >= 1000) ? round($ratingCount / 1000, 1) . 'k+' : $ratingCount;
                    $detailUrl = !empty($service['id']) ? url('service-details.php?id=' . $service['id']) : url('services.php?category=' . urlencode($service['category_slug'] ?? ''));
                    $catName = $service['category_name'] ?? $service['title'];
                    $duration = (int)($service['duration_mins'] ?? 45);
                    $providerLabel = $service['business_name'] ?? $service['provider_name'] ?? 'Verified Partner';
                ?>
                <div class="col">
                    <div class="service-card-item-box">
                        <a href="<?= $detailUrl ?>" class="service-card-media-box d-block" aria-label="View <?= e($service['title']) ?>">
                            <img src="<?= e(mediaUrl($service['image'])) ?>" alt="<?= e($service['title']) ?>" class="service-card-top-img">
                            <div class="service-card-media-overlay"></div>

                            <?php
                                $isReallyPopular = !empty($service['is_popular'])
                                    || ((int)($service['booking_count'] ?? 0) >= 3)
                                    || ((int)($service['rating_count'] ?? 0) >= 5);
                            ?>
                            <?php if ($isReallyPopular): ?>
                                <span class="service-media-pop-pill">
                                    <i class="bi bi-fire" aria-hidden="true"></i> Popular
                                </span>
                            <?php endif; ?>
                        </a>

                        <div class="service-card-details-body">
                            <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                                <div class="service-rating-badge-row mb-0">
                                    <span class="rating-star-pill">
                                        <i class="bi bi-star-fill" aria-hidden="true"></i> <?= e($ratingAvg) ?>
                                    </span>
                                    <span class="cnt">(<?= e($formattedCount) ?>)</span>
                                </div>
                                <span class="service-duration-inline">
                                    <i class="bi bi-clock me-1" aria-hidden="true"></i><?= $duration ?> mins
                                </span>
                            </div>

                            <h3 class="service-card-item-name">
                                <a href="<?= $detailUrl ?>" class="text-reset text-decoration-none">
                                    <?= e($service['title']) ?>
                                </a>
                            </h3>

                            <p class="service-card-provider-line">
                                <i class="bi bi-patch-check-fill me-1" style="color: var(--hs-gold-ink);" aria-hidden="true"></i><?= e($providerLabel) ?> &bull; <?= e($catName) ?>
                            </p>

                            <div class="service-card-price-action mt-auto">
                                <div class="service-price-row d-flex align-items-baseline justify-content-between">
                                    <span class="service-price-label">Starting at</span>
                                    <div class="service-card-starting-price mb-0">
                                        <?= formatCurrency($service['price']) ?><span class="price-unit">/visit</span>
                                    </div>
                                </div>
                                <a href="<?= $detailUrl ?>" class="btn-service-book-now">
                                    <span>Book Now</span> <i class="bi bi-arrow-right" aria-hidden="true"></i>
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- ====================================================================
     5. BOTTOM FULL-WIDTH TRUST BAR (Matching Image Exactly)
     ==================================================================== -->
<section class="full-trust-bar-green">
    <div class="container">
        <div class="row align-items-center text-center g-2">
            <!-- 1. 100% Secure & Safe -->
            <div class="col-md-3 col-6 trust-vdivider">
                <div class="trust-col-block">
                    <i class="bi bi-shield-check" aria-hidden="true"></i>
                    <span>100% Secure &amp; Safe</span>
                </div>
            </div>

            <!-- 2. 24/7 Customer Support -->
            <div class="col-md-3 col-6 trust-vdivider">
                <div class="trust-col-block">
                    <i class="bi bi-headset" aria-hidden="true"></i>
                    <span>24/7 Customer Support</span>
                </div>
            </div>

            <!-- 3. Verified Professionals -->
            <div class="col-md-3 col-6 trust-vdivider">
                <div class="trust-col-block">
                    <i class="bi bi-patch-check-fill" aria-hidden="true"></i>
                    <span>Verified Professionals</span>
                </div>
            </div>

            <!-- 4. 4.7/5 Customer Rating -->
            <div class="col-md-3 col-6">
                <div class="trust-col-block">
                    <i class="bi bi-star-fill" aria-hidden="true"></i>
                    <span>4.7/5 Customer Rating</span>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- ====================================================================
     6. TESTIMONIAL & BECOME A SERVICE PARTNER (Matching Image Exactly)
     ==================================================================== -->
<section class="testimonials-partner-section">
    <div class="container">
        <div class="row g-4 align-items-stretch">
            <!-- Left Side: What Our Customers Say -->
            <div class="col-lg-6">
                <div class="testimonial-preview-card">
                    <div>
                        <h2 class="hs-card-heading mb-1">What Our Customers Say</h2>
                        <p class="hs-card-sub mb-3">Real reviews from verified customers</p>
                    </div>

                    <div class="d-flex align-items-center gap-3">
                        <img src="https://images.unsplash.com/photo-1573496359142-b8d87734a5a2?auto=format&fit=crop&w=120&q=80" 
                             alt="Priya Sharma" 
                             class="rounded-circle object-fit-cover shadow-sm flex-shrink-0 hs-avatar-58">
                        
                        <div class="flex-grow-1">
                            <p class="hs-text-sm mb-1 fst-italic fw-medium hs-main-ink">
                                &ldquo;Excellent service! The electrician was professional and finished the work on time.&rdquo;
                            </p>
                            <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
                                <span class="hs-text-xs fw-semibold hs-muted-ink">&mdash; Priya Sharma, Delhi</span>
                                <div class="hs-text-xs hs-gold-ink" aria-label="5 out of 5 stars">
                                    <i class="bi bi-star-fill" aria-hidden="true"></i>
                                    <i class="bi bi-star-fill" aria-hidden="true"></i>
                                    <i class="bi bi-star-fill" aria-hidden="true"></i>
                                    <i class="bi bi-star-fill" aria-hidden="true"></i>
                                    <i class="bi bi-star-fill" aria-hidden="true"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Right Side: Become a Service Partner (Equal-Height & Balanced Light Weight) -->
            <div class="col-lg-6">
                <div class="partner-cta-card-mint">
                    <div class="d-flex align-items-center justify-content-between gap-3">
                        <div>
                            <h2 class="hs-card-heading mb-1">Become a Service Partner</h2>
                            <p class="hs-card-sub mb-0">Join trusted experts &amp; grow your bookings</p>
                        </div>
                        <div class="partner-icon-medallion flex-shrink-0" aria-hidden="true">
                            <i class="bi bi-people-fill"></i>
                        </div>
                    </div>

                    <div class="partner-cta-actions pt-2">
                        <a href="<?= url('register.php?role=provider') ?>" class="btn-join-partner-pill flex-shrink-0">
                            <span>Join Now</span> <i class="bi bi-arrow-right" aria-hidden="true"></i>
                        </a>
                        <span class="partner-payout-note hs-text-xs fw-semibold hs-muted-ink">
                            <i class="bi bi-patch-check-fill hs-gold-ink" aria-hidden="true"></i>
                            <span>Instant leads &amp; verified payouts</span>
                        </span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<?php require_once INCLUDES_PATH . '/footer.php'; ?>
