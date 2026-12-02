<?php
/**
 * Hanuman Call Taxi - Save Tariff Rates (Single or Batch)
 * 
 * Verifies session and CSRF.
 * Server-side validation: numeric, >= 0, required fields per trip type.
 * Prepared statement update inside a transaction.
 * Writes old and new values (as JSON) to tariff_audit_log.
 * Sets tariffs.updated_by to admin username.
 */

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/pricing_sync.php';

startAdminSession();

$isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
    || (isset($_SERVER['CONTENT_TYPE']) && strpos($_SERVER['CONTENT_TYPE'], 'application/json') !== false)
    || (isset($_GET['format']) && $_GET['format'] === 'json');

function returnResponse($success, $message, $tab = 'local', $data = []) {
    global $isAjax;
    if ($isAjax) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(array_merge([
            'success' => $success,
            'message' => $message
        ], $data));
        exit;
    }

    if ($success) {
        $_SESSION['flash_success'] = $message;
    } else {
        $_SESSION['flash_error'] = $message;
    }

    $tabParam = urlencode($tab);
    $acParam = isset($_POST['active_ac']) && $_POST['active_ac'] === 'non_ac' ? '&ac=non_ac' : '';
    header("Location: pricing.php?tab={$tabParam}{$acParam}");
    exit;
}

if (!isAdminLoggedIn()) {
    returnResponse(false, 'Your session has expired. Please log in again.');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    returnResponse(false, 'Invalid request method.');
}

$csrfToken = isset($_POST['csrf_token']) ? (string)$_POST['csrf_token'] : '';
if (!verifyCsrfToken($csrfToken)) {
    returnResponse(false, 'Security token validation failed. Please refresh the page and try again.');
}

$currentAdmin = getCurrentAdmin();
$adminUser = $currentAdmin ? $currentAdmin['username'] : 'admin';
$db = getDbConnection();
$activeTab = isset($_POST['active_tab']) ? trim((string)$_POST['active_tab']) : 'local';

/**
 * Validate and clean a numeric tariff field
 */
function parseTariffNumber($value, $fieldName, $isRequired = false, $isInteger = false) {
    if ($value === null || $value === '') {
        if ($isRequired) {
            throw new InvalidArgumentException("Field '{$fieldName}' is required.");
        }
        return null;
    }

    if (!is_numeric($value)) {
        throw new InvalidArgumentException("Field '{$fieldName}' must be a valid number.");
    }

    $num = $isInteger ? (int)$value : (float)$value;
    if ($num < 0) {
        throw new InvalidArgumentException("Field '{$fieldName}' cannot be negative.");
    }

    return $num;
}

/**
 * Update a single tariff row inside transaction
 */
function updateSingleTariff(mysqli $db, $adminUser, $tariffId, array $inputRow) {
    $tariffId = (int)$tariffId;
    if ($tariffId <= 0) {
        throw new InvalidArgumentException('Invalid tariff ID.');
    }

    // Lock and get existing row
    $stmt = $db->prepare('SELECT * FROM tariffs WHERE id = ? FOR UPDATE');
    $stmt->bind_param('i', $tariffId);
    $stmt->execute();
    $existing = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$existing) {
        throw new InvalidArgumentException("Tariff ID {$tariffId} not found.");
    }

    $tripType = $existing['trip_type'];

    // Extract & validate inputs based on trip type
    $baseFare = array_key_exists('base_fare', $inputRow) 
        ? parseTariffNumber($inputRow['base_fare'], 'Base Fare', in_array($tripType, ['local', 'rental', 'airport'])) 
        : $existing['base_fare'];

    $extraKmRate = array_key_exists('extra_km_rate', $inputRow) 
        ? parseTariffNumber($inputRow['extra_km_rate'], 'Extra Km Rate', in_array($tripType, ['local', 'rental', 'airport'])) 
        : $existing['extra_km_rate'];

    $extraHourRate = array_key_exists('extra_hour_rate', $inputRow) 
        ? parseTariffNumber($inputRow['extra_hour_rate'], 'Extra Hour Rate', false) 
        : $existing['extra_hour_rate'];

    $ratePerKm = array_key_exists('rate_per_km', $inputRow) 
        ? parseTariffNumber($inputRow['rate_per_km'], 'Rate Per Km', in_array($tripType, ['outstation_oneway', 'outstation_round'])) 
        : $existing['rate_per_km'];

    $minKmPerDay = array_key_exists('min_km_per_day', $inputRow) 
        ? parseTariffNumber($inputRow['min_km_per_day'], 'Min Km Per Day', false, true) 
        : $existing['min_km_per_day'];

    $includedKm = array_key_exists('included_km', $inputRow)
        ? parseTariffNumber($inputRow['included_km'], 'Included Km', $tripType === 'local', true)
        : $existing['included_km'];

    $localReturnKm = $tripType === 'local' && array_key_exists('local_return_km', $inputRow)
        ? parseTariffNumber($inputRow['local_return_km'], 'Local Return Km', $tripType === 'local')
        : ($tripType === 'local' ? (isset($existing['local_return_km']) ? $existing['local_return_km'] : 10) : null);
    $localOneWayFare = $tripType === 'local' && array_key_exists('local_one_way_fare', $inputRow)
        ? parseTariffNumber($inputRow['local_one_way_fare'], 'One Way Fare', true)
        : ($tripType === 'local' ? (isset($existing['local_one_way_fare']) ? $existing['local_one_way_fare'] : 200) : null);

    $driverBataPerDay = array_key_exists('driver_bata_per_day', $inputRow) 
        ? parseTariffNumber($inputRow['driver_bata_per_day'], 'Driver Bata', in_array($tripType, ['outstation_oneway', 'outstation_round'])) 
        : $existing['driver_bata_per_day'];

    $nightCharge = array_key_exists('night_charge', $inputRow) 
        ? parseTariffNumber($inputRow['night_charge'], 'Night Charge', false) 
        : $existing['night_charge'];

    $waitingCharge = array_key_exists('waiting_charge', $inputRow) 
        ? parseTariffNumber($inputRow['waiting_charge'], 'Waiting Charge', ($tripType === 'airport')) 
        : $existing['waiting_charge'];

    $isVerified = isset($inputRow['is_verified']) && (int)$inputRow['is_verified'] === 1 ? 1 : 0;

    $newValues = [
        'base_fare' => $baseFare !== null ? (float)$baseFare : null,
        'extra_km_rate' => $extraKmRate !== null ? (float)$extraKmRate : null,
        'extra_hour_rate' => $extraHourRate !== null ? (float)$extraHourRate : null,
        'rate_per_km' => $ratePerKm !== null ? (float)$ratePerKm : null,
        'min_km_per_day' => $minKmPerDay !== null ? (int)$minKmPerDay : null,
        'included_km' => $includedKm !== null ? (int)$includedKm : null,
        'local_return_km' => $tripType === 'local' ? (float)$localReturnKm : (isset($existing['local_return_km']) ? $existing['local_return_km'] : null),
        'local_one_way_fare' => $tripType === 'local' ? (float)$localOneWayFare : (isset($existing['local_one_way_fare']) ? $existing['local_one_way_fare'] : null),
        'driver_bata_per_day' => $driverBataPerDay !== null ? (float)$driverBataPerDay : null,
        'night_charge' => $nightCharge !== null ? (float)$nightCharge : null,
        'waiting_charge' => $waitingCharge !== null ? (float)$waitingCharge : null,
        'is_verified' => $isVerified,
        'updated_by' => $adminUser
    ];

    $updateStmt = $db->prepare("UPDATE tariffs SET 
        base_fare = ?, 
        extra_km_rate = ?, 
        extra_hour_rate = ?, 
        rate_per_km = ?, 
        min_km_per_day = ?, 
        included_km = ?,
        local_return_km = ?,
        local_one_way_fare = ?,
        driver_bata_per_day = ?, 
        night_charge = ?, 
        waiting_charge = ?, 
        is_verified = ?, 
        updated_by = ? 
        WHERE id = ?");

    $updateStmt->bind_param(
        'ddddiidddddisi',
        $baseFare,
        $extraKmRate,
        $extraHourRate,
        $ratePerKm,
        $minKmPerDay,
        $includedKm,
        $localReturnKm,
        $localOneWayFare,
        $driverBataPerDay,
        $nightCharge,
        $waitingCharge,
        $isVerified,
        $adminUser,
        $tariffId
    );
    $updateStmt->execute();
    $updateStmt->close();

    // Audit log
    $oldValuesJson = json_encode($existing, JSON_UNESCAPED_SLASHES);
    $newValuesJson = json_encode($newValues, JSON_UNESCAPED_SLASHES);

    $auditStmt = $db->prepare("INSERT INTO tariff_audit_log (tariff_id, old_values, new_values, changed_by, changed_at) VALUES (?, ?, ?, ?, NOW())");
    $auditStmt->bind_param('isss', $tariffId, $oldValuesJson, $newValuesJson, $adminUser);
    $auditStmt->execute();
    $auditStmt->close();

    return $newValues;
}

try {
    $db->begin_transaction();

    $updatedCount = 0;

    // Check if batch update
    if (isset($_POST['tariffs']) && is_array($_POST['tariffs'])) {
        foreach ($_POST['tariffs'] as $tariffId => $rowValues) {
            if (is_array($rowValues)) {
                updateSingleTariff($db, $adminUser, $tariffId, $rowValues);
                $updatedCount++;
            }
        }
        $db->commit();
        hctPersistPricingJsonFile();
        returnResponse(true, "Successfully updated {$updatedCount} tariff(s).", $activeTab, ['updated_count' => $updatedCount]);
    }

    // Single row update
    if (isset($_POST['tariff_id'])) {
        $tariffId = (int)$_POST['tariff_id'];
        $newValues = updateSingleTariff($db, $adminUser, $tariffId, $_POST);
        $db->commit();
        hctPersistPricingJsonFile();
        returnResponse(true, 'Tariff updated and verified successfully.', $activeTab, ['tariff' => $newValues]);
    }

    $db->rollback();
    returnResponse(false, 'No tariff data provided for update.', $activeTab);

} catch (InvalidArgumentException $e) {
    $db->rollback();
    returnResponse(false, $e->getMessage(), $activeTab);
} catch (Throwable $e) {
    $db->rollback();
    error_log('Error saving tariff: ' . $e->getMessage());
    returnResponse(false, 'Failed to save tariff updates: ' . $e->getMessage(), $activeTab);
}
