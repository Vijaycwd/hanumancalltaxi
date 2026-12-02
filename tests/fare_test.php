<?php
/**
 * Hanuman Call Taxi - Fare Calculation CLI Tests
 * 
 * Run via:
 *   php tests/fare_test.php
 */

require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/fare.php';

$db = getDbConnection();
$passed = 0;
$failed = 0;

function assertFare($name, $actual, $expected) {
    global $passed, $failed;
    $diff = abs((float)$actual - (float)$expected);
    if ($diff < 0.005) {
        echo "[PASS] {$name} => Expected: {$expected}, Got: {$actual}\n";
        $passed++;
    } else {
        echo "[FAIL] {$name} => Expected: {$expected}, Got: {$actual}\n";
        $failed++;
    }
}

function assertTrue($name, $condition, $message = '') {
    global $passed, $failed;
    if ($condition) {
        echo "[PASS] {$name}\n";
        $passed++;
    } else {
        echo "[FAIL] {$name}: {$message}\n";
        $failed++;
    }
}

echo "=== Running Hanuman Call Taxi Fare Tests ===\n\n";

// Test 1: Wagon R Local
// distance 28.23 km + return 28.00 km, 41 minutes -> 920 + 6.23 * 13 = 1000.99
$res1 = calculateLocalFare($db, 'wagon_r', 28.23, 28.00, 41 / 60.0);
assertFare('Test 1: Wagon R Local (28.23km + 28km, 41min)', $res1['total'], 1000.99);
assertTrue('Test 1: Warning flag for missing extra hour rate', count($res1['warnings']) > 0);

// Test 2: Wagon R Rental 4 Hrs / 40 Km, AC, 47 km total -> 885 + 7 * 14 = 983.00
$res2 = calculateRentalFare($db, 'wagon_r', '4 Hrs / 40 Km', 1, 47.0, 4.0);
assertFare('Test 2: Wagon R Rental (4 Hrs / 40 Km, AC, 47km)', $res2['total'], 983.00);

// Test 3: Swift Dzire Outstation round trip, 2 days, 420 km, no night -> max(420, 500) = 500 km * 14 + 2 * 350 = 7700.00
$res3 = calculateOutstationFare($db, 'swift_dzire', 'outstation_round', 420.0, 2, false);
assertFare('Test 3: Swift Dzire Outstation Round (2 days, 420km)', $res3['total'], 7700.00);

// Test 4: Universal calculateFare dispatcher with JSON-like params
$resUniversal = calculateFare($db, [
    'trip_type' => 'local',
    'cab_key' => 'wagon_r',
    'distance_km' => 28.23,
    'return_km' => 28.00,
    'hours' => 41 / 60.0
]);
assertFare('Test 4: Universal calculateFare() Local', $resUniversal['total'], 1000.99);

// Test 5: Airport Band <= 30 Km (Wagon R base: 800)
$resAirport1 = calculateAirportFare($db, 'wagon_r', 25.0, 0);
assertFare('Test 5: Airport Band Up to 30 Km (25km)', $resAirport1['total'], 800.00);

// Test 6: Airport Band 31-60 Km (Wagon R base: 1300)
$resAirport2 = calculateAirportFare($db, 'wagon_r', 45.0, 0);
assertFare('Test 6: Airport Band 31 to 60 Km (45km)', $resAirport2['total'], 1300.00);

// Test 7: Airport Band > 60 Km with extra km and waiting charge:
// 115 km on Wagon R: band 100 (1900) + 15 extra km * 14 (210) + 75 min waiting (45 free + 30 min chargeable = 1 * 100) = 2210.00
$resAirport3 = calculateAirportFare($db, 'wagon_r', 115.0, 75.0);
assertFare('Test 7: Airport Band 115 Km with 75 min waiting', $resAirport3['total'], 2210.00);

// Test 8: Outstation One Way (Swift Dzire 280 km)
// rate 16/km, min 250 km => 280 * 16 + 1 * 350 = 4480 + 350 = 4830.00
$resOutstationOneWay = calculateOutstationFare($db, 'swift_dzire', 'outstation_oneway', 280.0, 1, false);
assertFare('Test 8: Swift Dzire Outstation One Way (280km, 1 day)', $resOutstationOneWay['total'], 4830.00);

echo "\n============================================\n";
echo "Summary: {$passed} passed, {$failed} failed.\n";
echo "============================================\n";

if ($failed > 0) {
    exit(1);
}
exit(0);
