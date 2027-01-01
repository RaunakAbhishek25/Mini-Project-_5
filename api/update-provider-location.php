<?php
/**
 * Update Live Provider GPS Location API
 * HomeServices Booking Marketplace
 *
 * Called periodically via AJAX by the assigned provider while en route or working.
 */

if (!headers_sent()) {
    header('Content-Type: application/json; charset=UTF-8');
}

require_once __DIR__ . '/../config/config.php';
require_once INCLUDES_PATH . '/location_db_setup.php';

ensureLocationsTableExists();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

if (!isLoggedIn() || !hasRole(ROLE_PROVIDER)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Unauthorized provider access.']);
    exit;
}

$rawInput = file_get_contents('php://input');
$json = json_decode($rawInput, true);
$data = is_array($json) ? $json : $_POST;

$csrfToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($data['csrf_token'] ?? null);
if (!validateCsrfToken($csrfToken)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Invalid CSRF security token.']);
    exit;
}

$bookingId = (int)($data['booking_id'] ?? 0);
$activeFlag = isset($data['active']) ? (int)$data['active'] : 1;
$userId = currentUserId();

if ($bookingId <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid booking ID.']);
    exit;
}

try {
    $db = getDB();

    $stmtBk = $db->prepare("SELECT id, status FROM bookings WHERE id = ? AND provider_id = ? LIMIT 1");
    $stmtBk->execute([$bookingId, $userId]);
    $booking = $stmtBk->fetch();

    if (!$booking) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Booking not found for this provider.']);
        exit;
    }

    if ($activeFlag === 0) {
        $db->prepare("UPDATE bookings SET tracking_active = 0, updated_at = NOW() WHERE id = ?")
           ->execute([$bookingId]);

        echo json_encode([
            'success' => true,
            'tracking_active' => false,
            'message' => 'Live GPS sharing stopped.'
        ]);
        exit;
    }

    if (!in_array($booking['status'], ['accepted', 'on_the_way', 'in_progress'], true)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Live tracking is only active for accepted or ongoing bookings.']);
        exit;
    }

    $lat = isset($data['lat']) ? filter_var($data['lat'], FILTER_VALIDATE_FLOAT) : false;
    $lng = isset($data['lng']) ? filter_var($data['lng'], FILTER_VALIDATE_FLOAT) : false;

    if ($lat === false || $lng === false || $lat < -90.0 || $lat > 90.0 || $lng < -180.0 || $lng > 180.0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid GPS coordinates supplied.']);
        exit;
    }

    $stmtUpd = $db->prepare("
        UPDATE bookings
        SET provider_live_lat = ?,
            provider_live_lng = ?,
            provider_loc_updated_at = NOW(),
            tracking_active = 1,
            updated_at = NOW()
        WHERE id = ?
    ");
    $stmtUpd->execute([$lat, $lng, $bookingId]);

    // Sync latest provider coordinates on provider_profiles as well
    $db->prepare("UPDATE provider_profiles SET latitude = ?, longitude = ? WHERE user_id = ?")
       ->execute([$lat, $lng, $userId]);

    echo json_encode([
        'success' => true,
        'tracking_active' => true,
        'lat' => (float)$lat,
        'lng' => (float)$lng,
        'updated_at' => date('Y-m-d H:i:s'),
        'updated_ago' => 'Just now'
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Server error updating live location.']);
}
