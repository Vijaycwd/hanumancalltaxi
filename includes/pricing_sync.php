<?php
/**
 * Hanuman Call Taxi - Database-to-Frontend Pricing Synchronizer
 * 
 * Synchronizes tariffs from the hanuman_call_taxi database into $pricing array
 * so frontend immediately reflects backend rate changes.
 */

require_once __DIR__ . '/db.php';

function hctGetDbToFrontendMap()
{
    return [
        'wagon_r' => 'wagon_r',
        'swift_dzire' => 'swift',
        'tavera' => 'tavera',
        'ertiga' => 'ertiga',
        'innova' => 'innova_standard',
        'innova_crysta' => 'innova'
    ];
}

function hctSyncPricingWithDb(&$pricing)
{
    try {
        $db = getDbConnection();
    } catch (Throwable $e) {
        error_log('Database unavailable in hctSyncPricingWithDb: ' . $e->getMessage());
        return;
    }

    $dbToFrontendMap = hctGetDbToFrontendMap();

    $res = $db->query("SELECT t.*, c.cab_key, c.name as cab_name
                       FROM tariffs t
                       JOIN cabs c ON c.id = t.cab_id
                       ORDER BY c.id, t.trip_type, t.hours, t.km_limit, t.ac");
    if (!$res) {
        return;
    }

    $rentalByVehicle = [];
    $localByVehicle = [];
    $outstationByVehicle = [];
    $airportByVehicle = [];

    try {
        $packageRes = $db->query('SELECT p.hours, p.km_limit, p.one_way_ac, p.one_way_non_ac, p.drop_ac, p.drop_non_ac, p.round_trip_ac, p.round_trip_non_ac, p.extra_km_rate_ac, p.extra_km_rate_non_ac, p.extra_hour_rate, p.night_charge, v.cab_key, v.one_way_ac AS cab_one_way_ac, v.one_way_non_ac AS cab_one_way_non_ac, v.drop_ac AS cab_drop_ac, v.drop_non_ac AS cab_drop_non_ac, v.round_trip_ac AS cab_round_trip_ac, v.round_trip_non_ac AS cab_round_trip_non_ac, v.extra_km_rate_ac AS cab_extra_km_rate_ac, v.extra_km_rate_non_ac AS cab_extra_km_rate_non_ac, v.extra_hour_rate AS cab_extra_hour_rate, v.night_charge AS cab_night_charge, v.is_enabled AS cab_enabled FROM outstation_packages p LEFT JOIN outstation_package_vehicle_prices v ON v.package_id = p.id WHERE p.is_enabled = 1 ORDER BY p.km_limit, p.hours, v.cab_key');
    } catch (Throwable $e) {
        error_log('Outstation package pricing schema is not migrated: ' . $e->getMessage());
        $packageRes = false;
    }
    if ($packageRes) {
        $packageOptions = [];
        while ($package = $packageRes->fetch_assoc()) {
            // Several distance tiers can share the same estimated duration.
            // Key packages by included distance so those tiers remain distinct.
            $key = (int)$package['km_limit'];
            if (!isset($packageOptions[$key])) {
                $packageOptions[$key] = [
                    'hours' => (int)$package['hours'],
                    'kmLimit' => (int)$package['km_limit'],
                    'oneWayPrice' => ['ac' => (float)$package['one_way_ac'], 'non_ac' => (float)$package['one_way_non_ac']],
                    'dropPrice' => ['ac' => (float)$package['drop_ac'], 'non_ac' => (float)$package['drop_non_ac']],
                    'roundTripPrice' => ['ac' => (float)$package['round_trip_ac'], 'non_ac' => (float)$package['round_trip_non_ac']],
                    'extraKmRate' => ['ac' => (float)$package['extra_km_rate_ac'], 'non_ac' => (float)$package['extra_km_rate_non_ac']],
                    'extraHourRate' => (float)$package['extra_hour_rate'],
                    'nightCharge' => (float)$package['night_charge'],
                    'pricesByVehicle' => []
                ];
            }
            if (!empty($package['cab_key'])) {
                $vehicleKey = $dbToFrontendMap[$package['cab_key']] ?? $package['cab_key'];
                $packageOptions[$key]['pricesByVehicle'][$vehicleKey] = [
                    'oneWayPrice' => ['ac' => (float)$package['cab_one_way_ac'], 'non_ac' => (float)$package['cab_one_way_non_ac']],
                    'dropPrice' => ['ac' => (float)$package['cab_drop_ac'], 'non_ac' => (float)$package['cab_drop_non_ac']],
                    'roundTripPrice' => ['ac' => (float)$package['cab_round_trip_ac'], 'non_ac' => (float)$package['cab_round_trip_non_ac']],
                    'extraKmRate' => ['ac' => (float)$package['cab_extra_km_rate_ac'], 'non_ac' => (float)$package['cab_extra_km_rate_non_ac']],
                    'extraHourRate' => (float)$package['cab_extra_hour_rate'],
                    'nightCharge' => (float)$package['cab_night_charge'],
                    'enabled' => (int)$package['cab_enabled'] === 1
                ];
            }
        }
        $pricing['outstation']['packageOptions'] = array_values($packageOptions);
    }

    while ($r = $res->fetch_assoc()) {
        $vId = isset($dbToFrontendMap[$r['cab_key']]) ? $dbToFrontendMap[$r['cab_key']] : $r['cab_key'];
        $acKey = ((int)$r['ac'] === 1) ? 'ac' : 'non_ac';

        if ($r['trip_type'] === 'rental') {
            $h = (int)$r['hours'];

            if (!isset($rentalByVehicle[$vId])) {
                $rentalByVehicle[$vId] = [
                    'id' => $vId,
                    'label' => $r['cab_name'],
                    'packages' => []
                ];
            }
            if (!isset($rentalByVehicle[$vId]['packages'][$h])) {
                $rentalByVehicle[$vId]['packages'][$h] = [
                    'hours' => $h,
                    'includedKm' => (int)$r['km_limit'],
                    'priceByAcType' => []
                ];
            }
            $rentalByVehicle[$vId]['packages'][$h]['priceByAcType'][$acKey] = (float)$r['base_fare'];
            continue;
        }

        if ($r['trip_type'] === 'local') {
            // The booking UI uses one base fare and per-km rate per vehicle.
            // Select the smallest configured local package as its base tier.
            if (!isset($localByVehicle[$vId]) || (int)$r['hours'] < $localByVehicle[$vId]['hours']) {
                $localByVehicle[$vId] = [
                    'hours' => (int)$r['hours'],
                    // The local allowance is stored separately from the hourly
                    // package's km_limit.
                    'includedKm' => $r['included_km'] !== null
                        ? (int)$r['included_km']
                        : (isset($pricing['local']['vehicleRates'][$vId]['includedKm'])
                            ? (float)$pricing['local']['vehicleRates'][$vId]['includedKm']
                            : (int)$r['km_limit']),
                    'baseFareByAcType' => [],
                    'additionalKmRate' => [],
                    'oneWayFare' => isset($r['local_one_way_fare']) ? (float)$r['local_one_way_fare'] : (float)($pricing['local']['oneWayFare'] ?? 200)
                ];
            }
            if ((int)$r['hours'] === $localByVehicle[$vId]['hours']) {
                // The Local Fares editor edits the AC row. When the AC and
                // Non-AC rows share the base tier, let that edited allowance
                // win regardless of the database's AC sort order.
                if ($acKey === 'ac' && $r['included_km'] !== null) {
                    $localByVehicle[$vId]['includedKm'] = (int)$r['included_km'];
                }
                if ($acKey === 'ac') {
                    $localByVehicle[$vId]['oneWayFare'] = isset($r['local_one_way_fare']) ? (float)$r['local_one_way_fare'] : (float)($pricing['local']['oneWayFare'] ?? 200);
                }
                $localByVehicle[$vId]['baseFareByAcType'][$acKey] = (float)$r['base_fare'];
                $localByVehicle[$vId]['additionalKmRate'][$acKey] = (float)$r['extra_km_rate'];
            }
            continue;
        }

        if ($r['trip_type'] === 'outstation_oneway' || $r['trip_type'] === 'outstation_round') {
            $mode = $r['trip_type'] === 'outstation_oneway' ? 'only_drop' : 'up_down';
            if (!isset($outstationByVehicle[$vId][$mode])) {
                $outstationByVehicle[$vId][$mode] = [
                    'perKmRate' => [],
                    'maximumDistanceKm' => $r['min_km_per_day'] !== null ? (int)$r['min_km_per_day'] : 0
                ];
            }
            $outstationByVehicle[$vId][$mode]['perKmRate'][$acKey] = (float)$r['rate_per_km'];
            continue;
        }

        if ($r['trip_type'] === 'airport') {
            $airportByVehicle[$vId][] = [
                'maximumKm' => (int)$r['km_limit'],
                'baseFare' => (float)$r['base_fare'],
                'additionalKmRate' => $r['extra_km_rate'] !== null ? (float)$r['extra_km_rate'] : 0
            ];
        }
    }

    foreach ($localByVehicle as $vId => &$localRates) {
        if (!isset($localRates['baseFareByAcType']['ac']) && isset($localRates['baseFareByAcType']['non_ac'])) {
            $localRates['baseFareByAcType']['ac'] = $localRates['baseFareByAcType']['non_ac'];
        }
        if (!isset($localRates['baseFareByAcType']['non_ac']) && isset($localRates['baseFareByAcType']['ac'])) {
            $localRates['baseFareByAcType']['non_ac'] = $localRates['baseFareByAcType']['ac'];
        }
        $localRates['baseFare'] = $localRates['baseFareByAcType']['ac'] ?? reset($localRates['baseFareByAcType']);
        if (!isset($localRates['additionalKmRate']['ac']) && isset($localRates['additionalKmRate']['non_ac'])) {
            $localRates['additionalKmRate']['ac'] = $localRates['additionalKmRate']['non_ac'];
        }
        if (!isset($localRates['additionalKmRate']['non_ac']) && isset($localRates['additionalKmRate']['ac'])) {
            $localRates['additionalKmRate']['non_ac'] = $localRates['additionalKmRate']['ac'];
        }
        unset($localRates['hours']);
    }
    unset($localRates);
    if (!empty($localByVehicle)) {
        $pricing['local']['vehicleRates'] = array_replace($pricing['local']['vehicleRates'] ?? [], $localByVehicle);
    }

    foreach ($outstationByVehicle as $vId => $modes) {
        foreach ($modes as $mode => $modeRates) {
            $existing = $pricing['outstation']['vehicles'][$vId][$mode] ?? null;
            if (!is_array($existing)) continue;
            $rates = $modeRates['perKmRate'];
            if (!isset($rates['ac']) && isset($rates['non_ac'])) $rates['ac'] = $rates['non_ac'];
            if (!isset($rates['non_ac']) && isset($rates['ac'])) $rates['non_ac'] = $rates['ac'];
            $pricing['outstation']['vehicles'][$vId][$mode] = array_merge($existing, [
                'status' => 'confirmed',
                'calculationMode' => 'per_km',
                'perKmRate' => $rates
            ]);
            if ($mode === 'only_drop' && $modeRates['maximumDistanceKm'] > 0) {
                $pricing['outstation']['vehicles'][$vId][$mode]['maximumDistanceKm'] = $modeRates['maximumDistanceKm'];
            }
        }
    }

    if (!empty($airportByVehicle)) {
        foreach ($airportByVehicle as $vId => $bands) {
            usort($bands, function ($a, $b) { return $a['maximumKm'] <=> $b['maximumKm']; });
            $pricing['airport']['vehicleBands'][$vId] = $bands;
        }
    }

    // Synchronize Rental price options for all vehicles
    if (!empty($rentalByVehicle)) {
        $priceOptions = [];
        // Maintain exact order matching $pricing['vehicles']
        foreach (array_keys($pricing['vehicles']) as $vKey) {
            if (isset($rentalByVehicle[$vKey])) {
                $packages = array_values($rentalByVehicle[$vKey]['packages']);
                foreach ($packages as &$pkg) {
                    if (!isset($pkg['priceByAcType']['ac']) && isset($pkg['priceByAcType']['non_ac'])) {
                        $pkg['priceByAcType']['ac'] = $pkg['priceByAcType']['non_ac'];
                    }
                    if (!isset($pkg['priceByAcType']['non_ac']) && isset($pkg['priceByAcType']['ac'])) {
                        $pkg['priceByAcType']['non_ac'] = $pkg['priceByAcType']['ac'];
                    }
                }
                unset($pkg);
                $priceOptions[] = [
                    'id' => $vKey,
                    'label' => $rentalByVehicle[$vKey]['label'],
                    'packages' => $packages
                ];
            }
        }
        $pricing['rental']['priceOptions'] = $priceOptions;
    }
}

function hctPersistPricingJsonFile()
{
    $jsonPath = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'fare-pricing.json';
    $raw = file_get_contents($jsonPath);
    if ($raw === false) return false;
    $pricing = json_decode($raw, true);
    if (!is_array($pricing)) return false;

    hctSyncPricingWithDb($pricing);

    $encoded = json_encode($pricing, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if ($encoded) {
        file_put_contents($jsonPath, $encoded);
        return true;
    }
    return false;
}
