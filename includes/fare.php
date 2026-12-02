<?php
/**
 * Hanuman Call Taxi - Fare Calculation Engine
 * 
 * Plain PHP + MySQLi with prepared statements.
 * Reads live rates from `cabs` and `tariffs`.
 */

require_once __DIR__ . '/db.php';

/**
 * Format money to 2 decimal places as a float.
 */
function hctRoundMoney($amount)
{
    return round((float)$amount, 2);
}

/**
 * Normalize cab keys across various legacy and API formats.
 */
function hctNormalizeCabKey($key)
{
    $map = [
        'swift' => 'swift_dzire',
        'dzire' => 'swift_dzire',
        'innova_standard' => 'innova',
        'crysta' => 'innova_crysta',
        'wagonr' => 'wagon_r',
    ];
    $clean = strtolower(trim((string)$key));
    return isset($map[$clean]) ? $map[$clean] : $clean;
}

/**
 * Calculate Local Trip Fare.
 * 
 * Rules:
 * - total_km = distance + return_distance
 * - extra_km = max(0, total_km - km_limit)
 * - fare = base_fare + extra_km * extra_km_rate + extra_hours * extra_hour_rate
 * - If extra_hour_rate is NULL, treat it as 0 and return a warning flag in the response.
 */
function calculateLocalFare(mysqli $db, $cabKey, $distanceKm, $returnKm = 0.0, $hoursOrMinutes = 0.0, $packageName = null, $ac = 1)
{
    $cabKey = hctNormalizeCabKey($cabKey);
    $distanceKm = max(0.0, (float)$distanceKm);
    $returnKm = max(0.0, (float)$returnKm);
    $totalKm = $distanceKm + $returnKm;
    $ac = (int)$ac === 0 ? 0 : 1;

    // Convert input duration to hours
    // If hoursOrMinutes is passed, check if > 24 it's likely minutes, or caller specifies
    $totalHours = (float)$hoursOrMinutes;
    if ($totalHours > 24) {
        $totalHours = $totalHours / 60.0;
    }

    $query = "SELECT t.*, c.name AS cab_name, c.category, c.seats 
              FROM tariffs t 
              JOIN cabs c ON c.id = t.cab_id 
              WHERE c.cab_key = ? AND t.trip_type = 'local' AND t.ac = ? ";
    if (!empty($packageName)) {
        $query .= "AND t.package_name = ? ";
    }
    $query .= "ORDER BY t.id ASC LIMIT 1";

    $stmt = $db->prepare($query);
    if (!empty($packageName)) {
        $stmt->bind_param('sis', $cabKey, $ac, $packageName);
    } else {
        $stmt->bind_param('si', $cabKey, $ac);
    }
    $stmt->execute();
    $tariff = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$tariff) {
        throw new InvalidArgumentException("No local tariff found for cab '{$cabKey}'.");
    }

    $kmLimit = (float)$tariff['km_limit'];
    $includedHours = (float)$tariff['hours'];
    $baseFare = (float)$tariff['base_fare'];
    $extraKmRate = (float)$tariff['extra_km_rate'];

    $returnDistanceKm = 0.0;
    $extraKm = max(0.0, $totalKm - $kmLimit);
    $extraKmCost = hctRoundMoney($extraKm * $extraKmRate);

    $extraHours = max(0.0, $totalHours - $includedHours);
    $extraHourRate = $tariff['extra_hour_rate'] !== null ? (float)$tariff['extra_hour_rate'] : 0.0;
    $extraHourCost = hctRoundMoney($extraHours * $extraHourRate);

    $warnings = [];
    if ($tariff['extra_hour_rate'] === null) {
        $warnings[] = 'Local extra hour rate is not set in tariff; charged 0.00 for extra hours.';
    }

    $total = hctRoundMoney($baseFare + $extraKmCost + $extraHourCost);

    $breakdown = [
        [
            'item' => 'Base fare',
            'amount' => hctRoundMoney($baseFare),
            'details' => "Included {$kmLimit} km, {$includedHours} hrs"
        ],
        [
            'item' => 'Extra distance charge',
            'amount' => $extraKmCost,
            'details' => sprintf('%.2f extra km @ ₹%.2f/km', $extraKm, $extraKmRate)
        ]
    ];

    if ($extraHours > 0 || $extraHourRate > 0) {
        $breakdown[] = [
            'item' => 'Extra hours charge',
            'amount' => $extraHourCost,
            'details' => sprintf('%.2f extra hrs @ ₹%.2f/hr', $extraHours, $extraHourRate)
        ];
    }

    return [
        'trip_type' => 'local',
        'cab_key' => $cabKey,
        'cab_name' => $tariff['cab_name'],
        'package_name' => $tariff['package_name'],
        'distance_km' => $distanceKm,
        'return_km' => $returnKm,
        'local_return_distance_km' => $returnDistanceKm,
        'total_km' => $totalKm,
        'extra_km' => $extraKm,
        'hours' => $totalHours,
        'extra_hours' => $extraHours,
        'is_verified' => (int)$tariff['is_verified'],
        'breakdown' => $breakdown,
        'total' => $total,
        'warnings' => $warnings
    ];
}

/**
 * Calculate Rental Trip Fare.
 * 
 * Rules:
 * - base_fare from the matching package and AC/non-AC row
 * - extra_km = max(0, total_km - km_limit)
 * - extra_hours = max(0, hours - tariff.hours)
 * - fare = base_fare + extra_km * extra_km_rate + extra_hours * extra_hour_rate
 */
function calculateRentalFare(mysqli $db, $cabKey, $packageName, $ac = 1, $distanceKm = 0.0, $hours = 0.0)
{
    $cabKey = hctNormalizeCabKey($cabKey);
    $packageName = trim((string)$packageName);
    $ac = (int)$ac === 0 ? 0 : 1;
    $distanceKm = max(0.0, (float)$distanceKm);
    $hours = max(0.0, (float)$hours);

    $stmt = $db->prepare("SELECT t.*, c.name AS cab_name, c.category, c.seats 
                          FROM tariffs t 
                          JOIN cabs c ON c.id = t.cab_id 
                          WHERE c.cab_key = ? AND t.trip_type = 'rental' AND t.package_name = ? AND t.ac = ? 
                          LIMIT 1");
    $stmt->bind_param('ssi', $cabKey, $packageName, $ac);
    $stmt->execute();
    $tariff = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$tariff) {
        // Fallback to AC=1 if non-AC requested but not found
        $stmt = $db->prepare("SELECT t.*, c.name AS cab_name, c.category, c.seats 
                              FROM tariffs t 
                              JOIN cabs c ON c.id = t.cab_id 
                              WHERE c.cab_key = ? AND t.trip_type = 'rental' AND t.package_name = ? 
                              ORDER BY t.ac DESC LIMIT 1");
        $stmt->bind_param('ss', $cabKey, $packageName);
        $stmt->execute();
        $tariff = $stmt->get_result()->fetch_assoc();
        $stmt->close();
    }

    if (!$tariff) {
        throw new InvalidArgumentException("No rental tariff found for cab '{$cabKey}' and package '{$packageName}'.");
    }

    $kmLimit = (float)$tariff['km_limit'];
    $includedHours = (float)$tariff['hours'];
    $baseFare = (float)$tariff['base_fare'];
    $extraKmRate = (float)$tariff['extra_km_rate'];

    $extraKm = max(0.0, $distanceKm - $kmLimit);
    $extraKmCost = hctRoundMoney($extraKm * $extraKmRate);

    $extraHours = max(0.0, $hours - $includedHours);
    $extraHourRate = $tariff['extra_hour_rate'] !== null ? (float)$tariff['extra_hour_rate'] : 0.0;
    $extraHourCost = hctRoundMoney($extraHours * $extraHourRate);

    $warnings = [];
    if ($tariff['extra_hour_rate'] === null && $extraHours > 0) {
        $warnings[] = 'Rental extra hour rate is not set in tariff; charged 0.00 for extra hours.';
    }

    $total = hctRoundMoney($baseFare + $extraKmCost + $extraHourCost);

    $breakdown = [
        [
            'item' => 'Rental base package',
            'amount' => hctRoundMoney($baseFare),
            'details' => "{$tariff['package_name']} (" . ($tariff['ac'] ? 'AC' : 'Non-AC') . ") included {$kmLimit} km, {$includedHours} hrs"
        ],
        [
            'item' => 'Extra distance charge',
            'amount' => $extraKmCost,
            'details' => sprintf('%.2f extra km @ ₹%.2f/km', $extraKm, $extraKmRate)
        ]
    ];

    if ($extraHours > 0 || $extraHourRate > 0) {
        $breakdown[] = [
            'item' => 'Extra hours charge',
            'amount' => $extraHourCost,
            'details' => sprintf('%.2f extra hrs @ ₹%.2f/hr', $extraHours, $extraHourRate)
        ];
    }

    return [
        'trip_type' => 'rental',
        'cab_key' => $cabKey,
        'cab_name' => $tariff['cab_name'],
        'package_name' => $tariff['package_name'],
        'ac' => (int)$tariff['ac'],
        'distance_km' => $distanceKm,
        'extra_km' => $extraKm,
        'hours' => $hours,
        'extra_hours' => $extraHours,
        'is_verified' => (int)$tariff['is_verified'],
        'breakdown' => $breakdown,
        'total' => $total,
        'warnings' => $warnings
    ];
}

/**
 * Calculate Outstation Trip Fare.
 * 
 * Rules:
 * - for round trip, billable_km = max(actual_km, days * min_km_per_day)
 * - for one way, billable_km = actual_km (apply min_km_per_day if set)
 * - fare = billable_km * rate_per_km + days * driver_bata_per_day + night_charge (only if night is true)
 * - Toll and parking are extra and not included.
 */
function calculateOutstationFare(mysqli $db, $cabKey, $tripMode = 'round', $distanceKm = 0.0, $days = 1, $isNight = false, $ac = 1)
{
    $cabKey = hctNormalizeCabKey($cabKey);
    $distanceKm = max(0.0, (float)$distanceKm);
    $days = max(1, (int)$days);
    $isNight = (bool)$isNight;
    $ac = (int)$ac === 0 ? 0 : 1;

    $isRoundTrip = in_array(strtolower($tripMode), ['round', 'outstation_round', 'round_trip', 'up_down', 'roundtrip'], true);
    $tripType = $isRoundTrip ? 'outstation_round' : 'outstation_oneway';

    $stmt = $db->prepare("SELECT t.*, c.name AS cab_name, c.category, c.seats 
                          FROM tariffs t 
                          JOIN cabs c ON c.id = t.cab_id 
                          WHERE c.cab_key = ? AND t.trip_type = ? AND t.ac = ? 
                          LIMIT 1");
    $stmt->bind_param('ssi', $cabKey, $tripType, $ac);
    $stmt->execute();
    $tariff = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$tariff) {
        // Fallback without ac filter
        $stmt = $db->prepare("SELECT t.*, c.name AS cab_name, c.category, c.seats 
                              FROM tariffs t 
                              JOIN cabs c ON c.id = t.cab_id 
                              WHERE c.cab_key = ? AND t.trip_type = ? 
                              ORDER BY t.ac DESC LIMIT 1");
        $stmt->bind_param('ss', $cabKey, $tripType);
        $stmt->execute();
        $tariff = $stmt->get_result()->fetch_assoc();
        $stmt->close();
    }

    if (!$tariff) {
        throw new InvalidArgumentException("No outstation tariff found for cab '{$cabKey}' and type '{$tripType}'.");
    }

    $ratePerKm = (float)$tariff['rate_per_km'];
    $minKmPerDay = $tariff['min_km_per_day'] !== null ? (float)$tariff['min_km_per_day'] : 0.0;
    $driverBataPerDay = $tariff['driver_bata_per_day'] !== null ? (float)$tariff['driver_bata_per_day'] : 0.0;
    $nightCharge = ($isNight && $tariff['night_charge'] !== null) ? (float)$tariff['night_charge'] : 0.0;

    if ($isRoundTrip) {
        $minKmTotal = $days * $minKmPerDay;
        $billableKm = max($distanceKm, $minKmTotal);
    } else {
        $billableKm = $distanceKm;
        // One-way rates are configured per cab and AC type in Admin > Pricing.
        $driverBataPerDay = 0.0;
        $nightCharge = 0.0;
    }

    $kmCost = hctRoundMoney($billableKm * $ratePerKm);
    $driverBataCost = hctRoundMoney($days * $driverBataPerDay);
    $nightCost = hctRoundMoney($nightCharge);

    $total = hctRoundMoney($kmCost + $driverBataCost + $nightCost);

    $warnings = [];
    $warnings[] = 'Toll, state permit, and parking charges are extra and not included in this estimate.';

    $breakdown = [
        [
            'item' => 'Distance fare',
            'amount' => $kmCost,
            'details' => sprintf('%.2f billable km (actual: %.2f km) @ ₹%.2f/km', $billableKm, $distanceKm, $ratePerKm)
        ],
        [
            'item' => 'Driver bata',
            'amount' => $driverBataCost,
            'details' => sprintf('%d day(s) @ ₹%.2f/day', $days, $driverBataPerDay)
        ]
    ];

    if ($nightCost > 0) {
        $breakdown[] = [
            'item' => 'Night charge',
            'amount' => $nightCost,
            'details' => 'Night driving allowance'
        ];
    }

    return [
        'trip_type' => $tripType,
        'cab_key' => $cabKey,
        'cab_name' => $tariff['cab_name'],
        'package_name' => $tariff['package_name'],
        'distance_km' => $distanceKm,
        'billable_km' => $billableKm,
        'days' => $days,
        'is_night' => $isNight,
        'is_verified' => (int)$tariff['is_verified'],
        'breakdown' => $breakdown,
        'total' => $total,
        'warnings' => $warnings
    ];
}

/**
 * Calculate Airport Trip Fare.
 * 
 * Rules:
 * - Pick fixed-fare row by distance band (km_limit 30, 60, 100)
 * - Waiting charge: add waiting_charge per 30 minutes after 45 free minutes
 */
function calculateAirportFare(mysqli $db, $cabKey, $distanceKm, $waitingMinutes = 0.0, $ac = 1)
{
    $cabKey = hctNormalizeCabKey($cabKey);
    $distanceKm = max(0.0, (float)$distanceKm);
    $waitingMinutes = max(0.0, (float)$waitingMinutes);
    $ac = (int)$ac === 0 ? 0 : 1;
    if ($distanceKm <= 30.0) $targetBand = 30;
    elseif ($distanceKm <= 60.0) $targetBand = 60;
    else $targetBand = 100;
    $stmt = $db->prepare("SELECT t.*, c.name AS cab_name, c.category, c.seats FROM tariffs t JOIN cabs c ON c.id = t.cab_id WHERE c.cab_key = ? AND t.trip_type = 'airport' AND t.km_limit = ? AND t.ac = ? LIMIT 1");
    $stmt->bind_param('sii', $cabKey, $targetBand, $ac);
    $stmt->execute(); $tariff = $stmt->get_result()->fetch_assoc(); $stmt->close();
    if (!$tariff) {
        $stmt = $db->prepare("SELECT t.*, c.name AS cab_name, c.category, c.seats FROM tariffs t JOIN cabs c ON c.id = t.cab_id WHERE c.cab_key = ? AND t.trip_type = 'airport' AND t.km_limit = ? ORDER BY t.ac DESC LIMIT 1");
        $stmt->bind_param('si', $cabKey, $targetBand); $stmt->execute(); $tariff = $stmt->get_result()->fetch_assoc(); $stmt->close();
    }
    if (!$tariff) throw new InvalidArgumentException("No airport tariff band ({$targetBand} km) found for cab '{$cabKey}'.");
    $baseFare = (float)$tariff['base_fare'];
    $extraKmRate = $tariff['extra_km_rate'] !== null ? (float)$tariff['extra_km_rate'] : 0.0;
    $waitingRate = $tariff['waiting_charge'] !== null ? (float)$tariff['waiting_charge'] : 0.0;
    $extraKm = max(0.0, $distanceKm - 100.0); $extraKmCost = hctRoundMoney($extraKm * $extraKmRate);
    $billableWaitingMinutes = max(0.0, $waitingMinutes - 45.0);
    $waitingBlocks = $billableWaitingMinutes > 0 ? (int)ceil($billableWaitingMinutes / 30.0) : 0;
    $waitingCost = hctRoundMoney($waitingBlocks * $waitingRate);
    $total = hctRoundMoney($baseFare + $extraKmCost + $waitingCost);
    $breakdown = [['item'=>'Airport transfer base','amount'=>hctRoundMoney($baseFare),'details'=>"{$tariff['package_name']} (up to {$targetBand} km)"]];
    if ($extraKm > 0) $breakdown[] = ['item'=>'Extra distance charge (> 100 km)','amount'=>$extraKmCost,'details'=>sprintf('%.2f extra km @ ₹%.2f/km',$extraKm,$extraKmRate)];
    if ($waitingCost > 0) $breakdown[] = ['item'=>'Waiting charge','amount'=>$waitingCost,'details'=>sprintf('%d block(s) of 30 min (after 45 min free) @ ₹%.2f/30min',$waitingBlocks,$waitingRate)];
    $warnings = ['Airport parking and toll charges are extra and not included in this estimate.'];
    return ['trip_type'=>'airport','cab_key'=>$cabKey,'cab_name'=>$tariff['cab_name'],'package_name'=>$tariff['package_name'],'distance_km'=>$distanceKm,'extra_km'=>$extraKm,'waiting_minutes'=>$waitingMinutes,'waiting_blocks'=>$waitingBlocks,'is_verified'=>(int)$tariff['is_verified'],'breakdown'=>$breakdown,'total'=>$total,'warnings'=>$warnings];
}
function calculateFare(mysqli $db, array $params)
{
    $tripType = isset($params['trip_type']) ? trim((string)$params['trip_type']) : '';
    $cabKey = isset($params['cab_key']) ? trim((string)$params['cab_key']) : '';
    $ac = isset($params['ac']) ? (int)$params['ac'] : 1;
    $package = isset($params['package']) ? trim((string)$params['package']) : null;
    $distanceKm = isset($params['distance_km']) ? (float)$params['distance_km'] : 0.0;
    $returnKm = isset($params['return_km']) ? (float)$params['return_km'] : 0.0;
    $hours = isset($params['hours']) ? (float)$params['hours'] : 0.0;
    $days = isset($params['days']) ? (int)$params['days'] : 1;
    $night = !empty($params['night']);
    $waitingMinutes = isset($params['waiting_minutes']) ? (float)$params['waiting_minutes'] : 0.0;

    switch (strtolower($tripType)) {
        case 'local':
            return calculateLocalFare($db, $cabKey, $distanceKm, $returnKm, $hours, $package, $ac);

        case 'rental':
            if (empty($package)) {
                $package = '4 Hrs / 40 Km';
            }
            return calculateRentalFare($db, $cabKey, $package, $ac, $distanceKm, $hours);

        case 'outstation':
        case 'outstation_round':
        case 'outstation_oneway':
            return calculateOutstationFare($db, $cabKey, $tripType, $distanceKm, $days, $night, $ac);

        case 'airport':
            return calculateAirportFare($db, $cabKey, $distanceKm, $waitingMinutes, $ac);

        default:
            throw new InvalidArgumentException("Unknown trip type: '{$tripType}'.");
    }
}
