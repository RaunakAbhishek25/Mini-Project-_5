<?php
/**
 * Core Helper Functions
 * HomeServices Booking Marketplace
 */

/**
 * Escape string for safe HTML output (XSS Prevention)
 * 
 * @param mixed $value
 * @return string
 */
function e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

/**
 * Generate a new CSRF token and save in session
 * 
 * @return string
 */
function generateCsrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Get current CSRF token
 * 
 * @return string
 */
function getCsrfToken(): string
{
    return generateCsrfToken();
}

/**
 * Render a hidden CSRF HTML input element
 * 
 * @return string
 */
function csrfField(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(getCsrfToken()) . '">';
}

/**
 * Validate submitted CSRF token
 * 
 * @param string|null $token
 * @return bool
 */
function validateCsrfToken(?string $token): bool
{
    if (empty($token) || empty($_SESSION['csrf_token'])) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Validate CSRF from POST request or exit with 403 Forbidden
 */
function verifyCsrfOrDie(): void
{
    $token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
    if (!validateCsrfToken($token)) {
        http_response_code(403);
        die("Security validation failed (Invalid CSRF Token). Please refresh the page and try again.");
    }
}

/**
 * Set a session flash message
 * 
 * @param string $type ('success', 'danger', 'warning', 'info')
 * @param string $message
 */
function setFlash(string $type, string $message): void
{
    if (!isset($_SESSION['flash_messages'])) {
        $_SESSION['flash_messages'] = [];
    }
    $_SESSION['flash_messages'][] = [
        'type' => $type,
        'message' => $message
    ];
}

/**
 * Retrieve and clear all flash messages
 * 
 * @return array
 */
function getFlashes(): array
{
    $flashes = $_SESSION['flash_messages'] ?? [];
    unset($_SESSION['flash_messages']);
    return $flashes;
}

/**
 * Render flash messages as modern Bootstrap alert banners
 * 
 * @return string
 */
function renderFlashes(): string
{
    $flashes = getFlashes();
    if (empty($flashes)) {
        return '';
    }

    $html = '<div class="flash-messages-container mb-4">';
    foreach ($flashes as $flash) {
        $type = e($flash['type']);
        $message = e($flash['message']);
        
        $icon = match($type) {
            'success' => 'bi-check-circle-fill',
            'danger' => 'bi-exclamation-triangle-fill',
            'warning' => 'bi-exclamation-circle-fill',
            default => 'bi-info-circle-fill',
        };

        $html .= "
        <div class=\"alert alert-{$type} alert-dismissible fade show shadow-sm d-flex align-items-center\" role=\"alert\">
            <i class=\"bi {$icon} fs-5 me-2 flex-shrink-0\"></i>
            <div class=\"flex-grow-1\">{$message}</div>
            <button type=\"button\" class=\"btn-close\" data-bs-dismiss=\"alert\" aria-label=\"Close\"></button>
        </div>";
    }
    $html .= '</div>';
    return $html;
}

/**
 * Safe redirect helper (prevents CRLF injection and open redirects)
 * 
 * @param string $path (relative to APP_URL or same-origin URL)
 * @param bool $allowExternal Allow off-site redirects only when explicitly intended
 */
function redirect(string $path, bool $allowExternal = false): void
{
    $cleanPath = str_replace(["\r", "\n", "\0"], '', trim($path));
    $appHost = parse_url(APP_URL, PHP_URL_HOST);

    // Block protocol-relative URLs like //evil.com
    if (str_starts_with($cleanPath, '//')) {
        $cleanPath = '';
    }

    if (preg_match('#^https?://#i', $cleanPath)) {
        $targetHost = parse_url($cleanPath, PHP_URL_HOST);
        if (!$allowExternal && (!$targetHost || strcasecmp((string)$targetHost, (string)$appHost) !== 0)) {
            $cleanPath = rtrim(APP_URL, '/') . '/';
        }
    } else {
        $cleanPath = rtrim(APP_URL, '/') . '/' . ltrim($cleanPath, '/');
    }

    header("Location: " . $cleanPath);
    exit;
}

/**
 * Resolve stored image path (supports both external URLs and local uploads/)
 */
function mediaUrl(?string $path, string $fallback = 'https://images.unsplash.com/photo-1581578731548-c64695cc6952?auto=format&fit=crop&w=600&q=80'): string
{
    $clean = trim((string)($path ?? ''));
    if ($clean === '') {
        return $fallback;
    }
    if (preg_match('#^https?://#i', $clean)) {
        return $clean;
    }
    return url(ltrim($clean, '/'));
}

/**
 * Enforce strict booking status state machine transitions
 */
function canTransitionBookingStatus(string $currentStatus, string $newStatus): bool
{
    $current = strtolower(trim($currentStatus));
    $next = strtolower(trim($newStatus));
    $transitions = [
        'pending'     => ['accepted', 'rejected'],
        'accepted'    => ['on_the_way', 'in_progress', 'rejected'],
        'on_the_way'  => ['in_progress'],
        'in_progress' => ['completed'],
        'completed'   => [],
        'cancelled'   => [],
        'rejected'    => [],
    ];
    return isset($transitions[$current]) && in_array($next, $transitions[$current], true);
}

/**
 * Validate latitude/longitude coordinate pair
 */
function isValidCoordinates($lat, $lng): bool
{
    if (!is_numeric($lat) || !is_numeric($lng)) {
        return false;
    }
    $fLat = (float)$lat;
    $fLng = (float)$lng;
    return is_finite($fLat) && is_finite($fLng)
        && $fLat >= -90.0 && $fLat <= 90.0
        && $fLng >= -180.0 && $fLng <= 180.0;
}

/**
 * Log internal exception details and return a safe user-facing message
 */
function safeExceptionMessage(Throwable $e, string $context = 'App', string $publicMsg = 'An unexpected error occurred. Please try again.'): string
{
    error_log("[{$context}] " . $e->getMessage());
    return $publicMsg;
}

/**
 * Generate full URL path
 * 
 * @param string $path
 * @return string
 */
function url(string $path = ''): string
{
    return rtrim(APP_URL, '/') . '/' . ltrim($path, '/');
}

/**
 * Generate asset URL
 * 
 * @param string $path
 * @return string
 */
function asset(string $path): string
{
    $cleanPath = ltrim($path, '/\\');
    $fullPath = defined('ASSETS_PATH') ? rtrim(ASSETS_PATH, '/\\') . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $cleanPath) : null;
    $v = ($fullPath && file_exists($fullPath)) ? filemtime($fullPath) : '1.0';
    return rtrim(ASSETS_URL, '/') . '/' . $cleanPath . '?v=' . $v;
}

/**
 * Format currency amount with currency symbol
 * 
 * @param float|int|string|null $amount
 * @return string
 */
function formatCurrency($amount): string
{
    $num = is_numeric($amount) ? (float)$amount : 0.00;
    return CURRENCY_SYMBOL . number_format($num, 2);
}

/**
 * Format date/time
 * 
 * @param string|null $datetime
 * @param string $format
 * @return string
 */
function formatDate(?string $datetime, string $format = 'd M Y, h:i A'): string
{
    if (empty($datetime)) {
        return 'N/A';
    }
    $ts = strtotime($datetime);
    return $ts ? date($format, $ts) : 'N/A';
}

/**
 * Generate friendly human time ago (e.g., 2 hours ago)
 * 
 * @param string|null $datetime
 * @return string
 */
function timeAgo(?string $datetime): string
{
    if (empty($datetime)) return 'N/A';
    $time = strtotime($datetime);
    $diff = time() - $time;

    if ($diff < 60) return 'Just now';
    if ($diff < 3600) return floor($diff / 60) . ' mins ago';
    if ($diff < 86400) return floor($diff / 3600) . ' hours ago';
    if ($diff < 604800) return floor($diff / 86400) . ' days ago';
    return date('d M Y', $time);
}

/**
 * Generate status badge HTML
 * 
 * @param string $status
 * @return string
 */
function getStatusBadge(string $status): string
{
    return match (strtolower(trim($status))) {
        'pending' => '<span class="badge badge-status badge-pending"><i class="bi bi-hourglass-split me-1"></i> Pending</span>',
        'accepted' => '<span class="badge badge-status badge-accepted"><i class="bi bi-hand-thumbs-up me-1"></i> Accepted</span>',
        'on_the_way' => '<span class="badge badge-status badge-on-the-way"><i class="bi bi-scooter me-1"></i> On the Way</span>',
        'in_progress' => '<span class="badge badge-status badge-in-progress"><i class="bi bi-gear-wide-connected me-1"></i> In Progress</span>',
        'completed' => '<span class="badge badge-status badge-completed"><i class="bi bi-check-circle-fill me-1"></i> Completed</span>',
        'cancelled' => '<span class="badge badge-status badge-cancelled"><i class="bi bi-x-circle-fill me-1"></i> Cancelled</span>',
        'rejected' => '<span class="badge badge-status badge-rejected"><i class="bi bi-slash-circle me-1"></i> Rejected</span>',
        'active' => '<span class="badge bg-success"><i class="bi bi-check-circle me-1"></i> Active</span>',
        'suspended' => '<span class="badge bg-danger"><i class="bi bi-dash-circle me-1"></i> Suspended</span>',
        default => '<span class="badge bg-secondary">' . e(ucfirst($status)) . '</span>',
    };
}

/**
 * Generate payment status badge HTML
 * 
 * @param string $status
 * @return string
 */
function getPaymentBadge(string $status): string
{
    return match (strtolower(trim($status))) {
        'paid', 'completed' => '<span class="badge rounded-pill bg-success-subtle text-success border border-success-subtle px-2 py-1"><i class="bi bi-check-circle-fill me-1"></i> Paid</span>',
        'pending' => '<span class="badge rounded-pill bg-light text-secondary border px-2 py-1"><i class="bi bi-cash-coin me-1"></i> Payment Pending</span>',
        'failed' => '<span class="badge rounded-pill bg-danger-subtle text-danger border border-danger-subtle px-2 py-1"><i class="bi bi-exclamation-octagon me-1"></i> Payment Failed</span>',
        'refunded' => '<span class="badge rounded-pill bg-info-subtle text-info-emphasis border border-info-subtle px-2 py-1"><i class="bi bi-arrow-counterclockwise me-1"></i> Refunded</span>',
        default => '<span class="badge rounded-pill bg-secondary">' . e(ucfirst($status)) . '</span>',
    };
}

/**
 * Convert string into a URL-friendly slug
 * 
 * @param string $text
 * @return string
 */
function slugify(string $text): string
{
    // Replace non-letter or non-digits by -
    $text = preg_replace('~[^\pL\d]+~u', '-', $text);
    // Transliterate
    $text = iconv('utf-8', 'us-ascii//TRANSLIT', $text);
    // Remove unwanted characters
    $text = preg_replace('~[^-\w]+~', '', $text);
    // Trim
    $text = trim($text, '-');
    // Remove duplicate -
    $text = preg_replace('~-+~', '-', $text);
    // Lowercase
    $text = strtolower($text);

    return empty($text) ? 'item-' . time() : $text;
}

/**
 * Generate a unique booking number (e.g. HS-2026-9842)
 * 
 * @return string
 */
function generateBookingNumber(): string
{
    $year = date('Y');
    $random = strtoupper(bin2hex(random_bytes(2)));
    $millis = substr((string)time(), -4);
    return "HS-{$year}-{$millis}{$random}";
}

/**
 * Sanitize generic form input
 * 
 * @param mixed $data
 * @return string
 */
function sanitizeInput($data): string
{
    if (is_array($data)) {
        return '';
    }
    return trim(strip_tags((string)$data));
}

/**
 * Securely handle and validate image uploads
 * 
 * @param array $file $_FILES['input_name']
 * @param string $subfolder Subfolder inside uploads/ ('services', 'avatars', 'id_proofs')
 * @param int $maxBytes Default 3MB
 * @return array ['success' => bool, 'filename' => string|null, 'error' => string|null]
 */
function uploadImage(array $file, string $subfolder = 'services', int $maxBytes = 3145728): array
{
    if (!isset($file['error']) || is_array($file['error'])) {
        return ['success' => false, 'filename' => null, 'error' => 'Invalid file parameter.'];
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        $errors = [
            UPLOAD_ERR_INI_SIZE   => 'File exceeds system maximum size.',
            UPLOAD_ERR_FORM_SIZE  => 'File exceeds form maximum size.',
            UPLOAD_ERR_PARTIAL    => 'File was only partially uploaded.',
            UPLOAD_ERR_NO_FILE    => 'No file was uploaded.',
            UPLOAD_ERR_NO_TMP_DIR => 'Missing temporary upload directory.',
            UPLOAD_ERR_CANT_WRITE => 'Failed to write file to disk.',
            UPLOAD_ERR_EXTENSION  => 'A PHP extension stopped the file upload.'
        ];
        return ['success' => false, 'filename' => null, 'error' => $errors[$file['error']] ?? 'Upload error.'];
    }

    if ($file['size'] > $maxBytes) {
        return ['success' => false, 'filename' => null, 'error' => 'File size exceeds limit of ' . ($maxBytes / 1048576) . 'MB.'];
    }

    // Verify MIME Type using Fileinfo extension
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mimeType = $finfo->file($file['tmp_name']);

    $allowedMimes = [
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png'  => 'image/png',
        'webp' => 'image/webp'
    ];

    $ext = array_search($mimeType, $allowedMimes, true);
    if ($ext === false) {
        return ['success' => false, 'filename' => null, 'error' => 'Only JPG, PNG and WebP images are allowed.'];
    }

    // Ensure target directory exists
    $targetDir = UPLOADS_PATH . DIRECTORY_SEPARATOR . trim($subfolder, '/\\');
    if (!is_dir($targetDir)) {
        mkdir($targetDir, 0755, true);
    }

    // Generate unique unguessable filename
    $filename = sprintf('%s_%s.%s', $subfolder, bin2hex(random_bytes(10)), $ext);
    $targetPath = $targetDir . DIRECTORY_SEPARATOR . $filename;

    if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
        return ['success' => false, 'filename' => null, 'error' => 'Failed to save uploaded file.'];
    }

    // Return relative path from uploads directory
    $relativePath = 'uploads/' . trim($subfolder, '/') . '/' . $filename;
    return ['success' => true, 'filename' => $relativePath, 'error' => null];
}

/**
 * Send an in-app notification to a user
 * 
 * @param PDO $db
 * @param int $userId
 * @param string $title
 * @param string $message
 * @param string|null $link
 * @return bool
 */
function createNotification(PDO $db, int $userId, string $title, string $message, ?string $link = null): bool
{
    try {
        $stmt = $db->prepare("
            INSERT INTO notifications (user_id, title, message, link, is_read, created_at)
            VALUES (?, ?, ?, ?, 0, NOW())
        ");
        return $stmt->execute([$userId, $title, $message, $link]);
    } catch (PDOException $e) {
        error_log("Failed to create notification: " . $e->getMessage());
        return false;
    }
}

/**
 * Get count of unread notifications for a user
 * 
 * @param PDO $db
 * @param int $userId
 * @return int
 */
function getUnreadNotificationsCount(PDO $db, int $userId): int
{
    try {
        $stmt = $db->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
        $stmt->execute([$userId]);
        return (int)$stmt->fetchColumn();
    } catch (PDOException $e) {
        return 0;
    }
}

// ====================================================================
// SMART LOCATION MANAGEMENT FUNCTIONS
// ====================================================================

/**
 * Get current user location saved in session or fallback default
 * 
 * @return array
 */
function getUserLocation(): array
{
    if (!empty($_SESSION['user_location']) && is_array($_SESSION['user_location'])) {
        return $_SESSION['user_location'];
    }

    // Default fallback location (Delhi NCR)
    return [
        'area' => 'Central Delhi',
        'city' => 'Delhi',
        'state' => 'Delhi NCR',
        'pincode' => '110001',
        'formatted' => 'Delhi, NCR',
        'display' => 'Delhi, NCR',
        'lat' => 28.6315,
        'lng' => 77.2167,
        'is_default' => true
    ];
}

/**
 * Store user location in session
 * 
 * @param array $locData
 * @return array
 */
function setUserLocation(array $locData): array
{
    $city = trim(strip_tags($locData['city'] ?? 'Delhi'));
    $area = trim(strip_tags($locData['area'] ?? ''));
    $state = trim(strip_tags($locData['state'] ?? ''));
    $pincode = trim(strip_tags($locData['pincode'] ?? ''));
    $lat = (isset($locData['lat']) && $locData['lat'] !== null && $locData['lat'] !== '') ? (float)$locData['lat'] : ((isset($locData['latitude']) && $locData['latitude'] !== null && $locData['latitude'] !== '') ? (float)$locData['latitude'] : null);
    $lng = (isset($locData['lng']) && $locData['lng'] !== null && $locData['lng'] !== '') ? (float)$locData['lng'] : ((isset($locData['longitude']) && $locData['longitude'] !== null && $locData['longitude'] !== '') ? (float)$locData['longitude'] : null);

    // Construct clean formatted name
    $formatted = $city;
    if (!empty($area) && strcasecmp($area, $city) !== 0) {
        $formatted = "{$area}, {$city}";
    } elseif (!empty($state) && strcasecmp($state, $city) !== 0) {
        $formatted = "{$city}, {$state}";
    }

    $location = [
        'area' => $area,
        'city' => $city,
        'state' => $state,
        'pincode' => $pincode,
        'formatted' => $formatted,
        'display' => !empty($pincode) ? "{$formatted} ({$pincode})" : $formatted,
        'lat' => $lat,
        'lng' => $lng,
        'latitude' => $lat,
        'longitude' => $lng,
        'updated_at' => time(),
        'is_default' => false
    ];

    $_SESSION['user_location'] = $location;
    return $location;
}

/**
 * Clear user location from session
 */
function clearUserLocation(): void
{
    unset($_SESSION['user_location']);
}

/**
 * Check if a service provider serves a specific customer location
 * 
 * @param array $provider
 * @param array $customerLoc
 * @return bool
 */
function isProviderServingLocation(array $provider, array $customerLoc): bool
{
    $provCity = strtolower($provider['city'] ?? '');
    $provAreas = strtolower($provider['service_areas'] ?? '');
    $provPin = trim($provider['postal_code'] ?? '');

    $custCity = strtolower($customerLoc['city'] ?? '');
    $custArea = strtolower($customerLoc['area'] ?? '');
    $custPin = trim($customerLoc['pincode'] ?? '');

    // 1. Direct city match
    if (!empty($custCity) && !empty($provCity) && (str_contains($provCity, $custCity) || str_contains($custCity, $provCity))) {
        return true;
    }

    // 2. Direct pincode match
    if (!empty($custPin) && !empty($provPin) && $provPin === $custPin) {
        return true;
    }

    // 3. Service areas keyword search
    if (!empty($provAreas)) {
        if (!empty($custPin) && str_contains($provAreas, $custPin)) {
            return true;
        }
        if (!empty($custArea) && str_contains($provAreas, $custArea)) {
            return true;
        }
        if (!empty($custCity) && str_contains($provAreas, $custCity)) {
            return true;
        }
    }

    return false;
}

/**
 * Resolve latitude, longitude, and optional PIN code for a provider's city/areas
 *
 * @param PDO $db
 * @param string $city
 * @param string $serviceAreas
 * @return array ['lat' => ?float, 'lng' => ?float, 'pincode' => ?string]
 */
function resolveProviderCoordinates(PDO $db, string $city, string $serviceAreas = ''): array
{
    $lat = null;
    $lng = null;
    $pincode = null;

    // Extract 6-digit Indian PIN code if supplied in service_areas
    if (!empty($serviceAreas) && preg_match('/\b(\d{6})\b/', $serviceAreas, $m)) {
        $pincode = $m[1];
    }

    try {
        // 1. Try matching by PIN code first
        if ($pincode) {
            $stmt = $db->prepare("SELECT latitude, longitude, pincode FROM locations WHERE pincode = ? AND latitude IS NOT NULL AND longitude IS NOT NULL LIMIT 1");
            $stmt->execute([$pincode]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                return [
                    'lat' => (float)$row['latitude'],
                    'lng' => (float)$row['longitude'],
                    'pincode' => $row['pincode']
                ];
            }
        }

        // 2. Try matching by city or area in local locations table
        $cleanCity = trim($city);
        if (!empty($cleanCity)) {
            $stmt = $db->prepare("SELECT latitude, longitude, pincode FROM locations WHERE (city LIKE ? OR area LIKE ?) AND latitude IS NOT NULL AND longitude IS NOT NULL ORDER BY is_popular DESC LIMIT 1");
            $stmt->execute(["%{$cleanCity}%", "%{$cleanCity}%"]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                return [
                    'lat' => (float)$row['latitude'],
                    'lng' => (float)$row['longitude'],
                    'pincode' => $pincode ?: $row['pincode']
                ];
            }
        }
    } catch (Throwable $e) {
        // Ignore DB lookup errors and try Nominatim
    }

    // 3. Quick Nominatim lookup fallback (2s timeout so it never hangs)
    if (!empty($city)) {
        $q = trim($city) . ', India';
        $url = 'https://nominatim.openstreetmap.org/search?q=' . urlencode($q) . '&format=json&countrycodes=in&limit=1';
        $ctx = stream_context_create([
            'http' => [
                'timeout' => 2.0,
                'header' => "User-Agent: HomeServicesMarketplace/2.0\r\n"
            ]
        ]);
        $json = @file_get_contents($url, false, $ctx);
        if ($json) {
            $items = json_decode($json, true);
            if (!empty($items[0]['lat']) && !empty($items[0]['lon'])) {
                $lat = (float)$items[0]['lat'];
                $lng = (float)$items[0]['lon'];
            }
        }
    }

    return [
        'lat' => $lat,
        'lng' => $lng,
        'pincode' => $pincode
    ];
}

/**
 * Ensure a newly registered or approved provider has coordinates and at least one active starter service
 *
 * @param PDO $db
 * @param int $providerUserId
 * @return bool
 */
function ensureProviderStarterService(PDO $db, int $providerUserId): bool
{
    try {
        // Fetch provider profile
        $stmtProf = $db->prepare("SELECT * FROM provider_profiles WHERE user_id = ? LIMIT 1");
        $stmtProf->execute([$providerUserId]);
        $profile = $stmtProf->fetch(PDO::FETCH_ASSOC);

        if (!$profile) {
            return false;
        }

        // Backfill coordinates if missing
        if (empty($profile['latitude']) || empty($profile['longitude'])) {
            $coords = resolveProviderCoordinates($db, $profile['city'] ?? 'Delhi', $profile['service_areas'] ?? '');
            if ($coords['lat'] && $coords['lng']) {
                $db->prepare("UPDATE provider_profiles SET latitude = ?, longitude = ?, postal_code = COALESCE(NULLIF(postal_code, ''), ?) WHERE user_id = ?")
                   ->execute([$coords['lat'], $coords['lng'], $coords['pincode'], $providerUserId]);
            }
        }

        // Check if provider already has at least one service
        $stmtCount = $db->prepare("SELECT COUNT(*) FROM services WHERE provider_id = ?");
        $stmtCount->execute([$providerUserId]);
        if ((int)$stmtCount->fetchColumn() > 0) {
            return true;
        }

        // Resolve category details
        $catId = !empty($profile['category_id']) ? (int)$profile['category_id'] : 0;
        $category = null;
        if ($catId > 0) {
            $stmtCat = $db->prepare("SELECT * FROM categories WHERE id = ? LIMIT 1");
            $stmtCat->execute([$catId]);
            $category = $stmtCat->fetch(PDO::FETCH_ASSOC);
        }
        if (!$category) {
            $category = $db->query("SELECT * FROM categories WHERE is_active = 1 ORDER BY sort_order ASC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        }
        if (!$category) {
            return false;
        }

        $slugKey = strtolower($category['slug'] ?? '');
        $defaultPrices = [
            'electrician' => 299.00,
            'plumber' => 299.00,
            'ac-repair' => 399.00,
            'cleaner' => 199.00,
            'carpenter' => 349.00,
            'painter' => 499.00,
            'appliance-repair' => 349.00,
            'tutor' => 499.00
        ];
        $defaultPrice = $defaultPrices[$slugKey] ?? 299.00;

        $businessName = trim($profile['business_name'] ?? 'Verified Partner');
        $serviceTitle = $category['name'] . ' Service - ' . $businessName;
        if (mb_strlen($serviceTitle) > 190) {
            $serviceTitle = mb_substr($serviceTitle, 0, 190);
        }
        $serviceDesc = !empty($category['description'])
            ? $category['description'] . ' Delivered by ' . $businessName . ' with ' . ((int)($profile['experience_years'] ?? 2)) . '+ years of experience.'
            : 'Professional ' . $category['name'] . ' doorstep service by ' . $businessName . '.';

        $serviceImage = $category['image'] ?: 'https://images.unsplash.com/photo-1581578731548-c64695cc6952?auto=format&fit=crop&w=600&q=80';
        $serviceSlug = slugify($serviceTitle) . '-' . $providerUserId . '-' . time();

        $stmtInsert = $db->prepare("
            INSERT INTO services (provider_id, category_id, title, slug, description, price, duration_mins, image, is_active, is_popular, created_at)
            VALUES (?, ?, ?, ?, ?, ?, 60, ?, 1, 0, NOW())
        ");
        $stmtInsert->execute([
            $providerUserId,
            (int)$category['id'],
            $serviceTitle,
            $serviceSlug,
            $serviceDesc,
            $defaultPrice,
            $serviceImage
        ]);

        return true;
    } catch (Throwable $e) {
        error_log('Starter service creation error: ' . $e->getMessage());
        return false;
    }
}

/**
 * Format ETA duration in minutes into a human-friendly string
 *
 * @param int $mins
 * @return string
 */
function formatEtaMinutes(int $mins): string
{
    if ($mins <= 1) {
        return 'Arriving in ~1 min';
    }
    if ($mins < 60) {
        return $mins . ' mins';
    }
    $hrs = intdiv($mins, 60);
    $rem = $mins % 60;
    return $rem > 0 ? "{$hrs} hr {$rem} mins" : "{$hrs} hr";
}

/**
 * Calculate live road distance, ETA, and route path between provider and customer
 * Uses Google Maps Distance Matrix API when GOOGLE_MAPS_API_KEY is configured,
 * falling back to free OSRM routing and Haversine formula if offline/unconfigured.
 *
 * @param float $fromLat
 * @param float $fromLng
 * @param float $toLat
 * @param float $toLng
 * @return array
 */
function calculateRouteEtaAndDistance(float $fromLat, float $fromLng, float $toLat, float $toLng): array
{
    $googleKey = defined('GOOGLE_MAPS_API_KEY') ? trim((string)GOOGLE_MAPS_API_KEY) : '';

    // 1. Google Maps Distance Matrix API (when API key is configured)
    if (!empty($googleKey)) {
        $dmUrl = sprintf(
            'https://maps.googleapis.com/maps/api/distancematrix/json?origins=%F,%F&destinations=%F,%F&mode=driving&departure_time=now&key=%s',
            $fromLat,
            $fromLng,
            $toLat,
            $toLng,
            urlencode($googleKey)
        );
        $ctx = stream_context_create(['http' => ['timeout' => 3.0]]);
        $raw = @file_get_contents($dmUrl, false, $ctx);
        if ($raw) {
            $data = json_decode($raw, true);
            $element = $data['rows'][0]['elements'][0] ?? null;
            if ($element && ($element['status'] ?? '') === 'OK') {
                $meters = (int)($element['distance']['value'] ?? 0);
                $seconds = (int)($element['duration_in_traffic']['value'] ?? $element['duration']['value'] ?? 60);
                $distKm = round($meters / 1000, 2);
                $etaMins = max(1, (int)ceil($seconds / 60));

                return [
                    'distance_km' => $distKm,
                    'distance_text' => $element['distance']['text'] ?? ($distKm . ' km'),
                    'eta_mins' => $etaMins,
                    'eta_text' => $element['duration_in_traffic']['text'] ?? $element['duration']['text'] ?? formatEtaMinutes($etaMins),
                    'route_coords' => null, // Google Maps JS DirectionsService renders the route on client
                    'source' => 'google'
                ];
            }
        }
    }

    // 2. Free OSRM Public Driving Route API
    $osrmUrl = sprintf(
        'https://router.project-osrm.org/route/v1/driving/%F,%F;%F,%F?overview=full&geometries=geojson',
        $fromLng,
        $fromLat,
        $toLng,
        $toLat
    );
    $ctxOsrm = stream_context_create([
        'http' => [
            'timeout' => 2.5,
            'header' => "User-Agent: HomeServicesMarketplace/2.0\r\n"
        ]
    ]);
    $rawOsrm = @file_get_contents($osrmUrl, false, $ctxOsrm);
    if ($rawOsrm) {
        $osrm = json_decode($rawOsrm, true);
        if (!empty($osrm['routes'][0])) {
            $route = $osrm['routes'][0];
            $meters = (float)($route['distance'] ?? 0);
            $seconds = (float)($route['duration'] ?? 60);
            $distKm = round($meters / 1000, 2);
            $etaMins = max(1, (int)ceil($seconds / 60));

            $routeCoords = [];
            if (!empty($route['geometry']['coordinates']) && is_array($route['geometry']['coordinates'])) {
                foreach ($route['geometry']['coordinates'] as $pt) {
                    if (count($pt) >= 2) {
                        $routeCoords[] = [(float)$pt[1], (float)$pt[0]]; // [lat, lng] for Leaflet
                    }
                }
            }

            return [
                'distance_km' => $distKm,
                'distance_text' => ($distKm < 1.0) ? round($meters) . ' m' : number_format($distKm, 1) . ' km',
                'eta_mins' => $etaMins,
                'eta_text' => formatEtaMinutes($etaMins),
                'route_coords' => $routeCoords,
                'source' => 'osrm'
            ];
        }
    }

    // 3. Offline / Haversine fallback with 1.3x urban road factor @ 25 km/h average speed
    $earthRadiusKm = 6371.0;
    $dLat = deg2rad($toLat - $fromLat);
    $dLng = deg2rad($toLng - $fromLng);
    $a = sin($dLat / 2) * sin($dLat / 2)
       + cos(deg2rad($fromLat)) * cos(deg2rad($toLat)) * sin($dLng / 2) * sin($dLng / 2);
    $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
    $straightKm = $earthRadiusKm * $c;
    $roadKm = round($straightKm * 1.3, 2);
    $etaMins = max(1, (int)ceil(($roadKm / 25.0) * 60));

    return [
        'distance_km' => $roadKm,
        'distance_text' => ($roadKm < 1.0) ? round($roadKm * 1000) . ' m' : number_format($roadKm, 1) . ' km',
        'eta_mins' => $etaMins,
        'eta_text' => formatEtaMinutes($etaMins),
        'route_coords' => [[$fromLat, $fromLng], [$toLat, $toLng]],
        'source' => 'haversine'
    ];
}

// ====================================================================
// SMART BOOKING & PROVIDER AVAILABILITY ENGINE
// ====================================================================

/**
 * Generate real-time booking slots and remaining capacity for a provider on a given date
 */
function getProviderSlotSchedule(PDO $db, int $providerUserId, string $dateStr): array
{
    $parsedDate = DateTime::createFromFormat('Y-m-d', $dateStr);
    if (!$parsedDate || $parsedDate->format('Y-m-d') !== $dateStr) {
        return ['available' => false, 'reason' => 'Invalid date format.', 'slots' => [], 'first_available' => null];
    }

    $todayStr = date('Y-m-d');
    if ($dateStr < $todayStr) {
        return ['available' => false, 'reason' => 'Past dates cannot be booked.', 'slots' => [], 'first_available' => null];
    }

    $stmtProf = $db->prepare("
        SELECT p.is_approved, p.is_available, p.work_days, p.work_start, p.work_end, p.max_bookings_per_slot, u.status AS user_status
        FROM provider_profiles p
        JOIN users u ON u.id = p.user_id
        WHERE p.user_id = ?
        LIMIT 1
    ");
    $stmtProf->execute([$providerUserId]);
    $prof = $stmtProf->fetch(PDO::FETCH_ASSOC);

    if (!$prof || (int)$prof['is_approved'] !== 1 || ($prof['user_status'] ?? '') !== 'active') {
        return ['available' => false, 'reason' => 'This professional is not accepting bookings right now.', 'slots' => [], 'first_available' => null];
    }

    if (isset($prof['is_available']) && (int)$prof['is_available'] !== 1) {
        return ['available' => false, 'reason' => 'Provider is temporarily paused from taking new bookings.', 'slots' => [], 'first_available' => null];
    }

    // Check blocked off-days / holidays
    try {
        $stmtBlk = $db->prepare("SELECT reason FROM provider_blocked_dates WHERE provider_id = ? AND blocked_date = ? LIMIT 1");
        $stmtBlk->execute([$providerUserId, $dateStr]);
        $blk = $stmtBlk->fetch(PDO::FETCH_ASSOC);
        if ($blk) {
            $reason = !empty($blk['reason']) ? 'Off day: ' . $blk['reason'] : 'Provider is unavailable on this date.';
            return ['available' => false, 'reason' => $reason, 'slots' => [], 'first_available' => null];
        }
    } catch (Throwable $ignored) {}

    // Check working weekday (0=Sun .. 6=Sat)
    $workDaysRaw = trim((string)($prof['work_days'] ?? '1,2,3,4,5,6,0'));
    $workDays = array_filter(array_map('trim', explode(',', $workDaysRaw)), fn($v) => $v !== '');
    $dayOfWeek = $parsedDate->format('w');
    if (!empty($workDays) && !in_array($dayOfWeek, $workDays, true)) {
        return ['available' => false, 'reason' => 'Provider does not operate on ' . $parsedDate->format('l') . 's.', 'slots' => [], 'first_available' => null];
    }

    $workStartSec = strtotime('1970-01-01 ' . ($prof['work_start'] ?? '09:00:00'));
    $workEndSec = strtotime('1970-01-01 ' . ($prof['work_end'] ?? '20:30:00'));
    $maxCap = max(1, (int)($prof['max_bookings_per_slot'] ?? 1));

    // Fetch existing non-cancelled bookings on that date grouped by booking_time
    $stmtBooked = $db->prepare("
        SELECT booking_time, COUNT(*) AS cnt
        FROM bookings
        WHERE provider_id = ? AND booking_date = ? AND status NOT IN ('cancelled', 'rejected')
        GROUP BY booking_time
    ");
    $stmtBooked->execute([$providerUserId, $dateStr]);
    $bookedMap = [];
    foreach ($stmtBooked->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $bookedMap[$row['booking_time']] = (int)$row['cnt'];
    }

    // Standard 2-hour smart arrival windows
    $baseSlots = [
        ['time' => '09:00:00', 'end' => '11:00:00', 'period' => 'Morning'],
        ['time' => '11:30:00', 'end' => '13:30:00', 'period' => 'Midday'],
        ['time' => '14:00:00', 'end' => '16:00:00', 'period' => 'Afternoon'],
        ['time' => '16:30:00', 'end' => '18:30:00', 'period' => 'Evening'],
        ['time' => '18:30:00', 'end' => '20:30:00', 'period' => 'Late Evening'],
    ];

    $nowWithBuffer = time() + (30 * 60); // Require at least 30 minutes lead time for same-day bookings
    $slots = [];
    $firstAvailable = null;

    foreach ($baseSlots as $slot) {
        $slotStartSec = strtotime('1970-01-01 ' . $slot['time']);
        $slotEndSec = strtotime('1970-01-01 ' . $slot['end']);

        // Respect provider working hours
        if ($slotStartSec < $workStartSec || $slotEndSec > $workEndSec + 1800) {
            continue;
        }

        $bookedCnt = $bookedMap[$slot['time']] ?? 0;
        $spotsLeft = max(0, $maxCap - $bookedCnt);
        $slotTimestamp = strtotime($dateStr . ' ' . $slot['time']);
        $isPast = ($dateStr === $todayStr) && ($slotTimestamp <= $nowWithBuffer);
        $isFull = ($spotsLeft === 0);

        $status = $isPast ? 'past' : ($isFull ? 'full' : 'available');
        if ($status === 'available' && $firstAvailable === null) {
            $firstAvailable = $slot['time'];
        }

        $slots[] = [
            'time' => $slot['time'],
            'label' => date('h:i A', $slotStartSec) . ' - ' . date('h:i A', $slotEndSec),
            'short_label' => date('g:i A', $slotStartSec),
            'period' => $slot['period'],
            'status' => $status,
            'booked_count' => $bookedCnt,
            'max_capacity' => $maxCap,
            'spots_left' => $spotsLeft,
            'recommended' => ($status === 'available' && $firstAvailable === $slot['time']),
        ];
    }

    $hasOpen = $firstAvailable !== null;
    return [
        'available' => $hasOpen,
        'reason' => $hasOpen ? 'Open slots available' : 'All slots are booked or passed for this date.',
        'date' => $dateStr,
        'slots' => $slots,
        'first_available' => $firstAvailable,
    ];
}

/**
 * Find the earliest available booking date & slot over the next N days
 */
function findNextAvailableSlot(PDO $db, int $providerUserId, int $daysAhead = 7): ?array
{
    for ($i = 0; $i < $daysAhead; $i++) {
        $d = date('Y-m-d', strtotime("+{$i} days"));
        $sched = getProviderSlotSchedule($db, $providerUserId, $d);
        if (!empty($sched['available']) && !empty($sched['first_available'])) {
            foreach ($sched['slots'] as $sl) {
                if ($sl['time'] === $sched['first_available']) {
                    $dayLabel = ($i === 0) ? 'Today' : (($i === 1) ? 'Tomorrow' : date('D, d M', strtotime($d)));
                    return [
                        'date' => $d,
                        'day_label' => $dayLabel,
                        'time' => $sl['time'],
                        'short_label' => $sl['short_label'],
                        'label' => $sl['label'],
                    ];
                }
            }
        }
    }
    return null;
}
