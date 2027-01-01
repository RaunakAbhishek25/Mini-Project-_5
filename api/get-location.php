<?php
/**
 * Get Current Active Location API
 * HomeServices Booking Marketplace
 */

if (!headers_sent()) {
    header('Content-Type: application/json; charset=UTF-8');
}
require_once __DIR__ . '/../config/config.php';

$location = getUserLocation();

echo json_encode([
    'success' => true,
    'location' => $location
]);
