<?php
/**
 * Live Booking Tracking & ETA API
 * HomeServices Booking Marketplace
 *
 * Returns real-time provider coordinates, customer destination coordinates,
 * driving ETA (Google Maps Distance Matrix or free OSRM/Haversine fallback),
 * route polyline coordinates, and booking progress milestones.
 */

if (!headers_sent()) {
    header('Content-Type: application/json; charset=UTF-8');
}

require_once __DIR__ . '/../config/config.php';
require_once INCLUDES_PATH . '/location_db_setup.php';

ensureLocationsTableExists();

if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Authentication required.']);
    exit;
}

$bookingId = (int)($_GET['booking_id'] ?? 0);
if ($bookingId <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Valid booking ID is required.']);
    exit;
}

$currentUserId = currentUserId();
$currentRole = currentUserRole();

try {
    $db = getDB();

    $stmt = $db->prepare("
        SELECT
            b.*,
            s.title AS service_title,
            s.duration_mins,
            s.image AS service_image,
            pu.name AS provider_name,
            pu.phone AS provider_phone,
            pp.business_name,
            pp.rating_avg,
            pp.rating_count,
            pp.city AS provider_city,
            pp.latitude AS provider_base_lat,
            pp.longitude AS provider_base_lng,
            a.address_line1,
            a.address_line2,
            a.city AS customer_city,
            a.postal_code AS customer_pincode,
            a.latitude AS addr_lat,
            a.longitude AS addr_lng
        FROM bookings b
        JOIN services s ON s.id = b.service_id
        JOIN users pu ON pu.id = b.provider_id
        LEFT JOIN provider_profiles pp ON pp.user_id = pu.id
        LEFT JOIN addresses a ON a.id = b.address_id
        WHERE b.id = ?
        LIMIT 1
    ");
    $stmt->execute([$bookingId]);
    $bk = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$bk) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Booking not found.']);
        exit;
    }

    $isAuthorized = ($currentRole === ROLE_ADMIN)
        || ((int)$bk['customer_id'] === $currentUserId)
        || ((int)$bk['provider_id'] === $currentUserId);

    if (!$isAuthorized) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'You are not authorized to track this booking.']);
        exit;
    }

    // Resolve Customer Destination Coordinates
    $custLat = !empty($bk['customer_lat']) ? (float)$bk['customer_lat'] : (!empty($bk['addr_lat']) ? (float)$bk['addr_lat'] : null);
    $custLng = !empty($bk['customer_lng']) ? (float)$bk['customer_lng'] : (!empty($bk['addr_lng']) ? (float)$bk['addr_lng'] : null);

    if ((!$custLat || !$custLng) && !empty($bk['customer_city'])) {
        $resolvedCust = resolveProviderCoordinates($db, $bk['customer_city'], $bk['customer_pincode'] ?? '');
        if ($resolvedCust['lat'] && $resolvedCust['lng']) {
            $custLat = $resolvedCust['lat'];
            $custLng = $resolvedCust['lng'];
            // Persist resolved coordinates on booking for subsequent polls
            $db->prepare("UPDATE bookings SET customer_lat = ?, customer_lng = ? WHERE id = ?")
               ->execute([$custLat, $custLng, $bookingId]);
        }
    }

    // Resolve Provider Coordinates (Prefer live shared GPS, fallback to base coordinates)
    $hasLiveGps = !empty($bk['provider_live_lat']) && !empty($bk['provider_live_lng']);
    $provLat = $hasLiveGps ? (float)$bk['provider_live_lat'] : (!empty($bk['provider_base_lat']) ? (float)$bk['provider_base_lat'] : null);
    $provLng = $hasLiveGps ? (float)$bk['provider_live_lng'] : (!empty($bk['provider_base_lng']) ? (float)$bk['provider_base_lng'] : null);

    $trackingActive = (bool)($bk['tracking_active'] ?? 0);
    $isLiveFresh = false;
    if ($hasLiveGps && !empty($bk['provider_loc_updated_at'])) {
        $isLiveFresh = (time() - strtotime($bk['provider_loc_updated_at'])) <= 180; // Fresh within 3 mins
    }

    // Calculate Distance, ETA & Route
    $routeInfo = null;
    if ($custLat && $custLng && $provLat && $provLng) {
        if ($bk['status'] === 'in_progress') {
            $routeInfo = [
                'distance_km' => 0.0,
                'distance_text' => 'On Site',
                'eta_mins' => 0,
                'eta_text' => 'Technician has arrived',
                'route_coords' => null,
                'source' => 'status'
            ];
        } elseif ($bk['status'] === 'completed') {
            $routeInfo = [
                'distance_km' => 0.0,
                'distance_text' => 'Completed',
                'eta_mins' => 0,
                'eta_text' => 'Service Completed',
                'route_coords' => null,
                'source' => 'status'
            ];
        } else {
            $routeInfo = calculateRouteEtaAndDistance($provLat, $provLng, $custLat, $custLng);
        }
    }

    echo json_encode([
        'success' => true,
        'booking' => [
            'id' => (int)$bk['id'],
            'booking_number' => $bk['booking_number'],
            'status' => $bk['status'],
            'service_title' => $bk['service_title'],
            'booking_date' => formatDate($bk['booking_date'], 'd M Y'),
            'booking_time' => date('h:i A', strtotime($bk['booking_time'])),
            'created_at' => $bk['created_at'],
            'accepted_at' => $bk['accepted_at'],
            'on_the_way_at' => $bk['on_the_way_at'],
            'started_at' => $bk['started_at'],
            'completed_at' => $bk['completed_at']
        ],
        'provider' => [
            'name' => $bk['provider_name'],
            'business_name' => $bk['business_name'] ?: $bk['provider_name'],
            'phone' => $bk['provider_phone'],
            'rating_avg' => number_format((float)($bk['rating_avg'] ?? 4.8), 1),
            'lat' => $provLat,
            'lng' => $provLng,
            'is_live_gps' => $trackingActive && $isLiveFresh,
            'has_live_coords' => $hasLiveGps,
            'updated_at' => $bk['provider_loc_updated_at'],
            'updated_ago' => !empty($bk['provider_loc_updated_at']) ? timeAgo($bk['provider_loc_updated_at']) : null
        ],
        'customer' => [
            'address' => trim(($bk['address_line1'] ?? '') . (!empty($bk['customer_city']) ? ', ' . $bk['customer_city'] : '') . (!empty($bk['customer_pincode']) ? ' - ' . $bk['customer_pincode'] : '')),
            'lat' => $custLat,
            'lng' => $custLng
        ],
        'eta' => $routeInfo
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Failed to load tracking telemetry.']);
}
