<?php
require_once dirname(__DIR__) . '/includes/auth.php';
requireAdminLogin();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
$trips = ['local', 'rental', 'outstation_oneway', 'outstation_round', 'airport'];
$db = getDbConnection();

try {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $cabResult = $db->query('SELECT cab_key, name, category FROM cabs ORDER BY id');
        $cabs = [];
        while ($cab = $cabResult->fetch_assoc()) $cabs[] = $cab;
        $saved = [];
        $result = $db->query('SELECT trip_type, cab_key, is_available FROM trip_cab_availability');
        while ($row = $result->fetch_assoc()) $saved[$row['trip_type']][$row['cab_key']] = (bool)$row['is_available'];
        $mapping = [];
        foreach ($trips as $trip) {
            foreach ($cabs as $cab) $mapping[$trip][$cab['cab_key']] = $saved[$trip][$cab['cab_key']] ?? true;
        }
        echo json_encode(['trips' => $trips, 'cabs' => $cabs, 'availability' => $mapping]);
        exit;
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'PUT' && $_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405); echo json_encode(['error' => 'Use GET or POST.']); exit;
    }
    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input) || !verifyCsrfToken($input['csrf_token'] ?? '')) {
        http_response_code(403); echo json_encode(['error' => 'Invalid security token. Refresh and try again.']); exit;
    }
    if (!isset($input['availability']) || !is_array($input['availability'])) {
        http_response_code(422); echo json_encode(['error' => 'Availability data is required.']); exit;
    }
    $cabResult = $db->query('SELECT cab_key FROM cabs');
    $cabKeys = [];
    while ($cab = $cabResult->fetch_assoc()) $cabKeys[] = $cab['cab_key'];
    foreach ($trips as $trip) {
        if (!isset($input['availability'][$trip]) || !is_array($input['availability'][$trip])) throw new InvalidArgumentException('Missing trip type: ' . $trip);
        $enabled = 0;
        foreach ($cabKeys as $key) if (!empty($input['availability'][$trip][$key])) $enabled++;
        if ($enabled < 1) throw new InvalidArgumentException('At least one cab must remain enabled for each trip type.');
    }
    $db->begin_transaction();
    $stmt = $db->prepare('INSERT INTO trip_cab_availability (trip_type, cab_key, is_available) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE is_available = VALUES(is_available)');
    foreach ($trips as $trip) foreach ($cabKeys as $key) {
        $available = !empty($input['availability'][$trip][$key]) ? 1 : 0;
        $stmt->bind_param('ssi', $trip, $key, $available); $stmt->execute();
    }
    $db->commit();
    echo json_encode(['success' => true, 'message' => 'Cab availability saved.']);
} catch (InvalidArgumentException $e) {
    if ($db->errno) $db->rollback();
    http_response_code(422); echo json_encode(['error' => $e->getMessage()]);
} catch (Throwable $e) {
    $db->rollback(); error_log('Cab availability error: ' . $e->getMessage());
    http_response_code(500); echo json_encode(['error' => 'Could not load or save cab availability.']);
}
