<?php
/**
 * Real-Time Provider Availability & Smart Time-Slot API
 * HomeServices Booking Marketplace
 */

if (!headers_sent()) {
    header('Content-Type: application/json; charset=UTF-8');
}

require_once __DIR__ . '/../config/config.php';
require_once INCLUDES_PATH . '/location_db_setup.php';

ensureLocationsTableExists();

$providerId = (int)($_GET['provider_id'] ?? 0);
$dateStr = sanitizeInput($_GET['date'] ?? date('Y-m-d'));

if ($providerId <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Valid provider_id is required.']);
    exit;
}

try {
    $db = getDB();
    $schedule = getProviderSlotSchedule($db, $providerId, $dateStr);
    $nextAvailable = findNextAvailableSlot($db, $providerId, 7);

    echo json_encode([
        'success' => true,
        'date' => $dateStr,
        'available' => $schedule['available'],
        'reason' => $schedule['reason'],
        'first_available' => $schedule['first_available'],
        'slots' => $schedule['slots'],
        'next_available' => $nextAvailable,
    ]);
} catch (Throwable $e) {
    error_log('[CheckAvailabilityAPI] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Unable to check provider availability right now.'
    ]);
}
