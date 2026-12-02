<?php
/**
 * Hanuman Call Taxi - Fare Estimate API
 * 
 * Endpoint: POST /api/fare_estimate.php
 * Accepts: JSON payload {trip_type, cab_key, ac, package, distance_km, return_km, hours, days, night, waiting_minutes}
 * Returns: JSON {breakdown: [...], total: float, warnings: [...]}
 */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'error' => 'Method Not Allowed. Send a POST request with JSON payload.'
    ]);
    exit;
}

require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/fare.php';

$raw = file_get_contents('php://input');
if ($raw === false || strlen($raw) === 0) {
    http_response_code(400);
    echo json_encode(['error' => 'Empty request body. Send a valid JSON payload.']);
    exit;
}

$input = json_decode($raw, true);
if (!is_array($input) || json_last_error() !== JSON_ERROR_NONE) {
    http_response_code(400);
    echo json_encode(['error' => 'Malformed JSON request: ' . json_last_error_msg()]);
    exit;
}

if (empty($input['trip_type'])) {
    http_response_code(422);
    echo json_encode(['error' => 'Field `trip_type` is required (local, rental, outstation_oneway, outstation_round, airport).']);
    exit;
}

if (empty($input['cab_key'])) {
    http_response_code(422);
    echo json_encode(['error' => 'Field `cab_key` is required (e.g. wagon_r, swift_dzire).']);
    exit;
}

try {
    $db = getDbConnection();
    $result = calculateFare($db, $input);

    http_response_code(200);
    echo json_encode([
        'status' => 'success',
        'trip_type' => $result['trip_type'],
        'cab_key' => $result['cab_key'],
        'cab_name' => $result['cab_name'],
        'breakdown' => $result['breakdown'],
        'total' => $result['total'],
        'warnings' => $result['warnings']
    ]);
} catch (InvalidArgumentException $e) {
    http_response_code(422);
    echo json_encode(['error' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log('Fare estimate API error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'An unexpected error occurred while calculating the fare estimate.']);
}
