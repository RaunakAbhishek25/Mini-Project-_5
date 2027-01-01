<?php
/**
 * Services Catalog & Search
 * HomeServices Booking Marketplace
 */

require_once __DIR__ . '/config/config.php';
require_once INCLUDES_PATH . '/location_db_setup.php';

ensureLocationsTableExists();

$pageTitle = 'Explore Home Services - HomeServices';

$searchQuery = sanitizeInput($_GET['q'] ?? '');
$categorySlug = sanitizeInput($_GET['category'] ?? '');
$sortBy = sanitizeInput($_GET['sort'] ?? 'popular');

// Smart Location Detection & Filtering
$userLoc = getUserLocation();
$rawLat = $userLoc['lat'] ?? null;
$rawLng = $userLoc['lng'] ?? null;
$hasGps = isValidCoordinates($rawLat, $rawLng);
$userLat = $hasGps ? (float)$rawLat : null;
$userLng = $hasGps ? (float)$rawLng : null;

$locationParam = isset($_GET['location']) ? sanitizeInput($_GET['location']) : ($userLoc['city'] ?? '');
$pinParam = sanitizeInput($_GET['pin'] ?? ($userLoc['pincode'] ?? ''));

$displayLocation = (!empty($locationParam) && $locationParam !== 'All') ? $locationParam : 'All India';
if (!empty($userLoc['formatted']) && (!isset($_GET['location']) || $_GET['location'] === $userLoc['city'])) {
    $displayLocation = $userLoc['formatted'];
}

$services = [];
$categories = [];
$selectedCategory = null;
$activeServiceCities = [];

try {
    $db = getDB();

    // Fetch all active categories with accurate counts of approved, active services
    $stmtCats = $db->query("
        SELECT c.*, COUNT(approved_srv.id) as service_count 
        FROM categories c
        LEFT JOIN (
            SELECT s.id, s.category_id
            FROM services s
            JOIN users u ON u.id = s.provider_id
            JOIN provider_profiles p ON p.user_id = u.id
            WHERE s.is_active = 1 AND p.is_approved = 1 AND u.status = 'active'
        ) AS approved_srv ON approved_srv.category_id = c.id
        WHERE c.is_active = 1
        GROUP BY c.id
        ORDER BY c.sort_order ASC
    ");
    $categories = $stmtCats->fetchAll();

    // Fetch real cities that currently have live approved services
    $activeServiceCities = $db->query("
        SELECT p.city, COUNT(s.id) as total_services
        FROM services s
        JOIN users u ON u.id = s.provider_id
        JOIN provider_profiles p ON p.user_id = u.id
        WHERE s.is_active = 1 AND p.is_approved = 1 AND u.status = 'active' AND p.city IS NOT NULL AND p.city != ''
        GROUP BY p.city
        ORDER BY total_services DESC
        LIMIT 6
    ")->fetchAll();

    // Distance calculation snippet if GPS is available (bound parameters)
    $params = [];
    if ($hasGps) {
        $distanceSelect = ", (6371 * acos(
            least(1.0, greatest(-1.0, 
                cos(radians(?)) * cos(radians(p.latitude)) * 
                cos(radians(p.longitude) - radians(?)) + 
                sin(radians(?)) * sin(radians(p.latitude))
            ))
        )) AS distance_km";
        $params[] = $userLat;
        $params[] = $userLng;
        $params[] = $userLat;
    } else {
        $distanceSelect = ", NULL AS distance_km";
    }

    // Build dynamic query for services
    $sql = "
        SELECT 
            s.*, 
            c.name as category_name, 
            c.slug as category_slug,
            c.icon as category_icon,
            u.name as provider_name,
            p.business_name,
            p.experience_years,
            p.city as provider_city,
            p.service_areas,
            p.postal_code as provider_pincode,
            p.latitude as provider_lat,
            p.longitude as provider_lng,
            p.rating_avg,
            p.rating_count,
            COALESCE(p.is_available, 1) as provider_available,
            (SELECT COUNT(*) FROM bookings b WHERE b.service_id = s.id AND b.status NOT IN ('cancelled', 'rejected')) AS booking_count
            {$distanceSelect}
        FROM services s
        JOIN categories c ON c.id = s.category_id
        JOIN users u ON u.id = s.provider_id
        JOIN provider_profiles p ON p.user_id = u.id
        WHERE s.is_active = 1 AND p.is_approved = 1 AND u.status = 'active'
    ";

    // Filter by Search Keyword
    if (!empty($searchQuery)) {
        $sql .= " AND (s.title LIKE ? OR s.description LIKE ? OR c.name LIKE ?)";
        $wildcard = "%{$searchQuery}%";
        $params[] = $wildcard;
        $params[] = $wildcard;
        $params[] = $wildcard;
    }

    // Filter by Category Slug
    if (!empty($categorySlug)) {
        $sql .= " AND c.slug = ?";
        $params[] = $categorySlug;

        // Find selected category details
        foreach ($categories as $cat) {
            if ($cat['slug'] === $categorySlug) {
                $selectedCategory = $cat;
                break;
            }
        }
    }

    // Filter by Location if specified
    if (!empty($locationParam) && $locationParam !== 'All' && strcasecmp($locationParam, 'All India') !== 0) {
        $locWildcard = "%{$locationParam}%";
        $areaWildcard = !empty($userLoc['area']) ? "%{$userLoc['area']}%" : $locWildcard;
        $pinExact = !empty($pinParam) ? $pinParam : $locationParam;
        
        $sql .= " AND (
            p.city LIKE ? 
            OR p.city LIKE ?
            OR p.address LIKE ? 
            OR p.address LIKE ?
            OR p.postal_code = ? 
            OR (p.service_areas IS NOT NULL AND (
                p.service_areas LIKE ? 
                OR p.service_areas LIKE ?
                OR p.service_areas LIKE ?
            ))
        ";
        $params[] = $locWildcard;
        $params[] = $areaWildcard;
        $params[] = $locWildcard;
        $params[] = $areaWildcard;
        $params[] = $pinExact;
        $params[] = $locWildcard;
        $params[] = $areaWildcard;
        $params[] = "%{$pinExact}%";

        // If GPS is active, also match any provider within 35km radius!
        if ($hasGps) {
            $sql .= " OR (
                p.latitude IS NOT NULL AND p.longitude IS NOT NULL AND
                (6371 * acos(
                    least(1.0, greatest(-1.0, 
                        cos(radians(?)) * cos(radians(p.latitude)) * 
                        cos(radians(p.longitude) - radians(?)) + 
                        sin(radians(?)) * sin(radians(p.latitude))
                    ))
                )) <= 35
            )";
            $params[] = $userLat;
            $params[] = $userLng;
            $params[] = $userLat;
        }

        $sql .= " )";
    }

    // Sort Order
    $sql .= match ($sortBy) {
        'price_low' => " ORDER BY s.price ASC",
        'price_high' => " ORDER BY s.price DESC",
        'rating' => " ORDER BY p.rating_avg DESC",
        default => ($hasGps ? " ORDER BY CASE WHEN distance_km IS NOT NULL THEN distance_km ELSE 9999 END ASC, s.is_popular DESC, s.id DESC" : " ORDER BY s.is_popular DESC, s.id DESC")
    };

    $stmtServices = $db->prepare($sql);
    $stmtServices->execute($params);
    $services = $stmtServices->fetchAll();

} catch (Throwable $e) {
    $services = [];
    $error = safeExceptionMessage($e, 'ServicesCatalog', 'Unable to load services right now.');
}

require_once INCLUDES_PATH . '/header.php';
?>

<?php
// Helper to preserve active location & search params across filter links
$buildFilterUrl = function (?string $catSlug = null) use ($searchQuery, $locationParam, $sortBy): string {
    $qParams = [];
    if (!empty($catSlug)) $qParams['category'] = $catSlug;
    if (!empty($searchQuery)) $qParams['q'] = $searchQuery;
    if (!empty($locationParam)) $qParams['location'] = $locationParam;
    if (!empty($sortBy) && $sortBy !== 'popular') $qParams['sort'] = $sortBy;
    return url('services.php' . (!empty($qParams) ? '?' . http_build_query($qParams) : ''));
};
?>

<!-- Premium Services Catalog Header Banner -->
<section class="services-catalog-hero">
    <div class="container">
        <div class="row align-items-center g-4">
            <div class="col-lg-7">
                <nav aria-label="breadcrumb" class="mb-2">
                    <ol class="breadcrumb mb-0 small">
                        <li class="breadcrumb-item"><a href="<?= url('') ?>" class="text-muted text-decoration-none">Home</a></li>
                        <li class="breadcrumb-item active text-dark fw-semibold" aria-current="page">Services</li>
                        <?php if ($selectedCategory): ?>
                            <li class="breadcrumb-item active text-teal fw-bold"><?= e($selectedCategory['name']) ?></li>
                        <?php endif; ?>
                    </ol>
                </nav>

                <div class="d-flex align-items-center gap-2 flex-wrap mb-1">
                    <h2 class="services-catalog-title mb-0">
                        <?= $selectedCategory ? e($selectedCategory['name']) . ' Services' : 'Explore Home Services' ?>
                    </h2>
                    <span class="services-count-pill">
                        <?= count($services) ?> available
                    </span>
                </div>

                <p class="text-muted small mb-3">
                    <?= $selectedCategory && !empty($selectedCategory['description'])
                        ? e($selectedCategory['description'])
                        : 'Background-verified technicians, transparent pricing, and 30-day service warranty at your doorstep.' ?>
                </p>

                <div class="d-flex flex-wrap align-items-center gap-2">
                    <!-- Location Filter Badge Trigger -->
                    <button type="button" class="services-location-chip" data-bs-toggle="modal" data-bs-target="#smartLocationModal" title="Change Location">
                        <i class="bi bi-geo-alt-fill text-teal"></i>
                        <span>Serving: <strong><?= e($displayLocation) ?></strong></span>
                        <?php if ($hasGps): ?>
                            <span class="badge bg-success-subtle text-success rounded-pill px-2 py-0" style="font-size: 0.7rem;">
                                <i class="bi bi-broadcast"></i> GPS
                            </span>
                        <?php endif; ?>
                        <span class="services-loc-change-tag">Change</span>
                    </button>

                    <?php if (!empty($locationParam) && $locationParam !== 'All'): ?>
                        <a href="<?= url('services.php?' . http_build_query(array_filter(['category' => $categorySlug ?: null, 'q' => $searchQuery ?: null, 'location' => 'All']))) ?>"
                           class="services-clear-loc-pill" title="Clear location filter">
                            <i class="bi bi-globe2"></i> View All India
                        </a>
                    <?php endif; ?>
                </div>
            </div>

            <div class="col-lg-5">
                <form action="<?= url('services.php') ?>" method="GET" class="services-search-pill-form">
                    <?php if (!empty($categorySlug)): ?>
                        <input type="hidden" name="category" value="<?= e($categorySlug) ?>">
                    <?php endif; ?>
                    <?php if (!empty($locationParam) && $locationParam !== 'All'): ?>
                        <input type="hidden" name="location" value="<?= e($locationParam) ?>">
                    <?php endif; ?>
                    <i class="bi bi-search text-muted fs-5 ms-2"></i>
                    <input type="text" name="q" class="services-search-input"
                           placeholder="Search AC service, wiring, tap leak..."
                           value="<?= e($searchQuery) ?>">
                    <?php if (!empty($searchQuery)): ?>
                        <a href="<?= url('services.php' . (($categorySlug || $locationParam) ? '?' . http_build_query(array_filter(['category' => $categorySlug ?: null, 'location' => $locationParam ?: null, 'sort' => ($sortBy !== 'popular' ? $sortBy : null)])) : '')) ?>" class="text-muted me-1" title="Clear search">
                            <i class="bi bi-x-circle-fill"></i>
                        </a>
                    <?php endif; ?>
                    <button type="submit" class="btn btn-hs-primary rounded-pill px-4 py-2 fw-bold">
                        Search
                    </button>
                </form>
            </div>
        </div>

        <!-- Quick Category Scroll Bar (Great on Mobile & Desktop) -->
        <div class="services-quick-cats-scroll mt-4">
            <a href="<?= $buildFilterUrl(null) ?>" class="quick-cat-pill <?= empty($categorySlug) ? 'active' : '' ?>">
                <i class="bi bi-grid-fill"></i> All Services
                <span class="quick-cat-count"><?= array_sum(array_column($categories, 'service_count')) ?></span>
            </a>
            <?php foreach ($categories as $cat): ?>
                <a href="<?= $buildFilterUrl($cat['slug']) ?>" class="quick-cat-pill <?= ($categorySlug === $cat['slug']) ? 'active' : '' ?>">
                    <i class="bi <?= e($cat['icon']) ?>"></i> <?= e($cat['name']) ?>
                    <span class="quick-cat-count"><?= (int)$cat['service_count'] ?></span>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<div class="services-catalog-body py-4 py-lg-5">
    <div class="container">
        <div class="row g-4">
            <!-- Sidebar Filter (Desktop) -->
            <div class="col-lg-3 d-none d-lg-block">
                <div class="services-filter-sidebar sticky-top" style="top: 90px; z-index: 10;">
                    <div class="card border-0 shadow-sm rounded-4 p-3 bg-white mb-3">
                        <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
                            <h6 class="fw-bold mb-0 text-navy"><i class="bi bi-sliders2 text-teal me-2"></i>Categories</h6>
                            <?php if ($categorySlug || $searchQuery): ?>
                                <a href="<?= url('services.php' . (!empty($locationParam) ? '?location=' . urlencode($locationParam) : '')) ?>" class="small text-danger fw-semibold text-decoration-none">Reset</a>
                            <?php endif; ?>
                        </div>

                        <div class="d-flex flex-column gap-1">
                            <a href="<?= $buildFilterUrl(null) ?>"
                               class="sidebar-cat-item <?= empty($categorySlug) ? 'active' : '' ?>">
                                <span class="d-flex align-items-center gap-2">
                                    <span class="sidebar-cat-icon"><i class="bi bi-grid-fill"></i></span>
                                    <span>All Categories</span>
                                </span>
                                <span class="sidebar-cat-badge"><?= array_sum(array_column($categories, 'service_count')) ?></span>
                            </a>
                            <?php foreach ($categories as $cat): ?>
                                <a href="<?= $buildFilterUrl($cat['slug']) ?>"
                                   class="sidebar-cat-item <?= ($categorySlug === $cat['slug']) ? 'active' : '' ?>">
                                    <span class="d-flex align-items-center gap-2">
                                        <span class="sidebar-cat-icon"><i class="bi <?= e($cat['icon']) ?>"></i></span>
                                        <span><?= e($cat['name']) ?></span>
                                    </span>
                                    <span class="sidebar-cat-badge"><?= (int)$cat['service_count'] ?></span>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- Sorting Filter -->
                    <div class="card border-0 shadow-sm rounded-4 p-3 bg-white mb-3">
                        <h6 class="fw-bold mb-3 text-navy"><i class="bi bi-arrow-down-up text-teal me-2"></i>Sort Results</h6>
                        <form action="<?= url('services.php') ?>" method="GET">
                            <?php if ($categorySlug): ?><input type="hidden" name="category" value="<?= e($categorySlug) ?>"><?php endif; ?>
                            <?php if ($searchQuery): ?><input type="hidden" name="q" value="<?= e($searchQuery) ?>"><?php endif; ?>
                            <?php if (!empty($locationParam)): ?><input type="hidden" name="location" value="<?= e($locationParam) ?>"><?php endif; ?>

                            <select name="sort" class="form-select rounded-3 small fw-semibold" onchange="this.form.submit()">
                                <option value="popular" <?= ($sortBy === 'popular') ? 'selected' : '' ?>>Most Popular</option>
                                <option value="rating" <?= ($sortBy === 'rating') ? 'selected' : '' ?>>Highest Rated</option>
                                <option value="price_low" <?= ($sortBy === 'price_low') ? 'selected' : '' ?>>Price: Low to High</option>
                                <option value="price_high" <?= ($sortBy === 'price_high') ? 'selected' : '' ?>>Price: High to Low</option>
                            </select>
                        </form>
                    </div>

                    <!-- Service Assurance Mini Card -->
                    <div class="services-guarantee-card">
                        <div class="d-flex align-items-center gap-2 mb-2">
                            <span class="guarantee-shield-icon"><i class="bi bi-shield-fill-check"></i></span>
                            <h6 class="fw-bold mb-0 text-navy small">HomeServices Promise</h6>
                        </div>
                        <ul class="list-unstyled small text-muted mb-0 d-flex flex-column gap-1">
                            <li><i class="bi bi-check2 text-teal me-1 fw-bold"></i> Background-verified pros</li>
                            <li><i class="bi bi-check2 text-teal me-1 fw-bold"></i> Upfront transparent pricing</li>
                            <li><i class="bi bi-check2 text-teal me-1 fw-bold"></i> 30-day service warranty</li>
                        </ul>
                    </div>
                </div>
            </div>

            <!-- Mobile Sort Bar -->
            <div class="col-12 d-lg-none">
                <div class="d-flex align-items-center justify-content-between bg-white p-2 px-3 rounded-4 border shadow-sm">
                    <span class="small fw-bold text-navy"><i class="bi bi-funnel text-teal me-1"></i> <?= count($services) ?> Services</span>
                    <form action="<?= url('services.php') ?>" method="GET" class="d-flex align-items-center gap-2">
                        <?php if ($categorySlug): ?><input type="hidden" name="category" value="<?= e($categorySlug) ?>"><?php endif; ?>
                        <?php if ($searchQuery): ?><input type="hidden" name="q" value="<?= e($searchQuery) ?>"><?php endif; ?>
                        <?php if (!empty($locationParam)): ?><input type="hidden" name="location" value="<?= e($locationParam) ?>"><?php endif; ?>
                        <select name="sort" class="form-select form-select-sm border-0 bg-light rounded-pill fw-semibold" onchange="this.form.submit()">
                            <option value="popular" <?= ($sortBy === 'popular') ? 'selected' : '' ?>>Sort: Popular</option>
                            <option value="rating" <?= ($sortBy === 'rating') ? 'selected' : '' ?>>Sort: Top Rated</option>
                            <option value="price_low" <?= ($sortBy === 'price_low') ? 'selected' : '' ?>>Price: Low-High</option>
                            <option value="price_high" <?= ($sortBy === 'price_high') ? 'selected' : '' ?>>Price: High-Low</option>
                        </select>
                    </form>
                </div>
            </div>

            <!-- Service Listings Grid -->
            <div class="col-lg-9">
                <?php if (!empty($services)): ?>
                    <div class="row g-4">
                        <?php foreach ($services as $service): ?>
                            <?php
                                $ratingAvg = number_format((float)($service['rating_avg'] ?? 4.8), 1);
                                $ratingCount = (int)($service['rating_count'] ?? 0);
                                $formattedCount = ($ratingCount >= 1000) ? round($ratingCount / 1000, 1) . 'k+' : $ratingCount;
                                $detailUrl = url('service-details.php?id=' . $service['id']);
                            ?>
                            <div class="col-md-6 col-xl-4">
                                <article class="service-card">
                                    <a href="<?= $detailUrl ?>" class="service-img-wrapper d-block">
                                        <img src="<?= e(mediaUrl($service['image'])) ?>"
                                             alt="<?= e($service['title']) ?>">
                                        <div class="service-img-gradient"></div>

                                        <span class="service-category-badge">
                                            <?php if (!empty($service['category_icon'])): ?>
                                                <i class="bi <?= e($service['category_icon']) ?> me-1"></i>
                                            <?php endif; ?>
                                            <?= e($service['category_name']) ?>
                                        </span>

                                        <?php
                                            $isReallyPopular = !empty($service['is_popular'])
                                                || ((int)($service['booking_count'] ?? 0) >= 3)
                                                || ((int)($service['rating_count'] ?? 0) >= 5);
                                        ?>
                                        <?php if ($isReallyPopular): ?>
                                            <span class="service-popular-pill">
                                                <i class="bi bi-fire"></i> Popular
                                            </span>
                                        <?php endif; ?>

                                        <span class="service-duration-badge">
                                            <i class="bi bi-clock"></i> <?= (int)$service['duration_mins'] ?> mins
                                        </span>
                                    </a>

                                    <div class="service-card-body">
                                        <div class="d-flex justify-content-between align-items-center mb-2 gap-2">
                                            <div class="service-rating-chip">
                                                <i class="bi bi-star-fill"></i>
                                                <span><?= e($ratingAvg) ?></span>
                                                <span class="cnt">(<?= e($formattedCount) ?>)</span>
                                            </div>

                                            <?php if (isset($service['provider_available']) && (int)$service['provider_available'] !== 1): ?>
                                                <span class="badge bg-secondary-subtle text-secondary rounded-pill" style="font-size: 0.7rem;">
                                                    <i class="bi bi-pause-circle"></i> Paused
                                                </span>
                                            <?php elseif (isset($service['distance_km']) && $service['distance_km'] !== null): ?>
                                                <span class="service-distance-badge" title="Distance from current GPS position">
                                                    <i class="bi bi-geo-alt-fill"></i> ~<?= round((float)$service['distance_km'], 1) ?> km
                                                </span>
                                            <?php else: ?>
                                                <span class="service-verified-badge">
                                                    <i class="bi bi-patch-check-fill"></i> Verified
                                                </span>
                                            <?php endif; ?>
                                        </div>

                                        <h5 class="service-card-title">
                                            <a href="<?= $detailUrl ?>" class="text-reset text-decoration-none">
                                                <?= e($service['title']) ?>
                                            </a>
                                        </h5>
                                        <p class="service-card-desc"><?= e($service['description']) ?></p>

                                        <div class="service-provider-row mb-3">
                                            <div class="provider-mini-avatar">
                                                <i class="bi bi-person-check-fill"></i>
                                            </div>
                                            <div class="min-w-0 flex-grow-1">
                                                <div class="provider-biz-name text-truncate">
                                                    <?= e($service['business_name'] ?: $service['provider_name']) ?>
                                                </div>
                                                <div class="provider-meta-sub text-truncate">
                                                    <?= !empty($service['experience_years']) ? (int)$service['experience_years'] . '+ yrs exp' : 'Certified Expert' ?>
                                                    <?php if (!empty($service['provider_city'])): ?>
                                                        &bull; <?= e($service['provider_city']) ?>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="service-card-footer mt-auto pt-3 border-top d-flex align-items-center justify-content-between">
                                            <div>
                                                <span class="d-block text-muted" style="font-size: 0.7rem; font-weight: 600; line-height: 1;">Starts at</span>
                                                <span class="service-price-tag"><?= formatCurrency($service['price']) ?></span>
                                            </div>
                                            <a href="<?= $detailUrl ?>" class="btn-catalog-book-now">
                                                <span>Book Now</span> <i class="bi bi-arrow-right"></i>
                                            </a>
                                        </div>
                                    </div>
                                </article>
                            </div>
                        <?php endforeach; ?>
                    </div>
            <?php else: ?>
                <?php if (!empty($locationParam) && $locationParam !== 'All' && strcasecmp($locationParam, 'All India') !== 0): ?>
                    <!-- Services Coming Soon UI for this Location -->
                    <div class="services-coming-soon-card">
                        <div class="mb-3">
                            <span class="coming-soon-badge-pill mb-0">
                                <i class="bi bi-clock-history"></i> Expanding Fast
                            </span>
                        </div>
                        <div class="coming-soon-icon-ring">
                            <i class="bi bi-geo-alt-fill"></i>
                        </div>
                        <h3 class="coming-soon-title">
                            Services Coming Soon to <span class="text-teal"><?= e($displayLocation) ?></span>!
                        </h3>
                        <p class="coming-soon-subtitle">
                            We are currently onboarding and certifying top-rated, background-verified professionals in <strong><?= e($displayLocation) ?></strong>. Our doorstep services will be live in your locality very soon!
                        </p>

                        <div class="d-flex flex-wrap gap-2 justify-content-center mb-4">
                            <button type="button" class="btn btn-hs-primary px-4 py-2 rounded-pill" data-bs-toggle="modal" data-bs-target="#smartLocationModal">
                                <i class="bi bi-geo-alt me-1"></i> Change Location
                            </button>
                            <a href="<?= url('services.php?location=All' . (!empty($categorySlug) ? '&category=' . urlencode($categorySlug) : '')) ?>" class="btn btn-outline-secondary px-4 py-2 rounded-pill">
                                <i class="bi bi-globe me-1"></i> View All Services
                            </a>
                        </div>

                        <?php if (!empty($activeServiceCities)): ?>
                            <!-- Live Cities Switcher from Database -->
                            <div class="p-3 bg-light rounded-4 border text-center">
                                <div class="small fw-bold text-dark mb-2">Services are currently live in:</div>
                                <div class="d-flex flex-wrap gap-2 justify-content-center">
                                    <?php foreach ($activeServiceCities as $cityRow): ?>
                                        <a href="<?= url('services.php?location=' . urlencode($cityRow['city']) . (!empty($categorySlug) ? '&category=' . urlencode($categorySlug) : '')) ?>" class="btn btn-sm border rounded-pill px-3 shadow-sm bg-white text-dark text-decoration-none fw-semibold">
                                            <i class="bi bi-geo-alt-fill text-teal me-1"></i><?= e($cityRow['city']) ?> (<?= (int)$cityRow['total_services'] ?>)
                                        </a>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="p-3 bg-light rounded-4 border text-center">
                                <div class="small text-muted mb-2">Are you a technician or local service expert in <strong><?= e($displayLocation) ?></strong>?</div>
                                <a href="<?= url('register.php?role=provider') ?>" class="btn btn-sm btn-outline-teal rounded-pill px-3">
                                    <i class="bi bi-briefcase-fill me-1"></i> Join as a Service Partner
                                </a>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <!-- Standard No services found -->
                    <div class="card border-0 shadow-sm rounded-4 p-5 text-center bg-white">
                        <div class="rounded-circle bg-light text-muted d-inline-flex p-4 mx-auto mb-3" style="width: 80px; height: 80px;">
                            <i class="bi bi-search fs-1"></i>
                        </div>
                        <h5 class="fw-bold text-dark">No Services Found</h5>
                        <p class="text-muted small">We couldn't find any services matching your criteria.</p>
                        <div>
                            <a href="<?= url('services.php') ?>" class="btn btn-hs-primary py-2 px-4 rounded-pill">View All Services</a>
                        </div>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php require_once INCLUDES_PATH . '/footer.php'; ?>
