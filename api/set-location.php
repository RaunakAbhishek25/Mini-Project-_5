<?php
/**
 * Set Selected Location in Session API
 * HomeServices Booking Marketplace
 */

if (!headers_sent()) {
    header('Content-Type: application/json; charset=UTF-8');
}
require_once __DIR__ . '/../config/config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

$rawInput = file_get_contents('php://input');
$jsonData = json_decode($rawInput, true);

$data = is_array($jsonData) ? $jsonData : $_POST;

$csrfToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($data['csrf_token'] ?? null);
if (!validateCsrfToken($csrfToken)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Invalid security token. Please refresh the page.']);
    exit;
}

$city = trim(strip_tags((string)($data['city'] ?? '')));
$area = trim(strip_tags((string)($data['area'] ?? '')));
$state = trim(strip_tags((string)($data['state'] ?? '')));
$pincode = trim(strip_tags((string)($data['pincode'] ?? '')));
$rawLat = $data['lat'] ?? null;
$rawLng = $data['lng'] ?? null;
$lat = null;
$lng = null;

if ($rawLat !== null && $rawLat !== '' && $rawLng !== null && $rawLng !== '') {
    if (!isValidCoordinates($rawLat, $rawLng)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid geographic coordinates provided.']);
        exit;
    }
    $lat = (float)$rawLat;
    $lng = (float)$rawLng;
}

if (empty($city) && empty($area) && empty($pincode)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Please provide a valid city, area, or PIN code.']);
    exit;
}

$location = setUserLocation([
    'city' => $city ?: 'Delhi',
    'area' => $area,
    'state' => $state,
    'pincode' => $pincode,
    'lat' => $lat,
    'lng' => $lng
]);

echo json_encode([
    'success' => true,
    'message' => 'Location updated successfully',
    'location' => $location
]);
