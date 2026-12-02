<?php
/**
 * Hanuman Call Taxi - Populate 1 to 12 Hours Packages for All Cabs
 * 
 * Based on verified rate card:
 * 1 Hr / 10 Km to 12 Hrs / 120 Km
 * 
 * Populates both 'rental' and 'local' tariffs.
 */

require_once dirname(__DIR__) . '/includes/db.php';

$db = getDbConnection();

// Package definitions: 1 to 12 hours with 10 km per hour
$hoursKm = [
    1 => 10,
    2 => 20,
    3 => 30,
    4 => 40,
    5 => 50,
    6 => 60,
    7 => 70,
    8 => 80,
    9 => 90,
    10 => 100,
    11 => 110,
    12 => 120
];

// Verified real rates for Wagon R from handwritten rate sheet
$wagonRealRates = [
    1 => ['non_ac' => 330.00, 'ac' => 345.00],
    2 => ['non_ac' => 490.00, 'ac' => 515.00],
    3 => ['non_ac' => 700.00, 'ac' => 740.00],
    4 => ['non_ac' => 815.00, 'ac' => 885.00],
    5 => ['non_ac' => 995.00, 'ac' => 1100.00],
    6 => ['non_ac' => 1450.00, 'ac' => 1450.00],
    7 => ['non_ac' => 1850.00, 'ac' => 1850.00],
    8 => ['non_ac' => 2200.00, 'ac' => 2200.00],
    9 => ['non_ac' => 2450.00, 'ac' => 2450.00],
    10 => ['non_ac' => 2800.00, 'ac' => 2800.00],
    11 => ['non_ac' => 2950.00, 'ac' => 2950.00],
    12 => ['non_ac' => 3100.00, 'ac' => 3100.00],
];

// Fleet configurations with proportional ratios from 4 Hr base fares
$cabConfigs = [
    'wagon_r' => [
        'ratio' => 1.0,
        'extra_km' => 14.00,
        'local_extra_km' => 13.00,
        'is_real' => true,
        'has_non_ac' => true
    ],
    'swift_dzire' => [
        'ratio' => 1020.00 / 885.00, // ~1.1525
        'extra_km' => 16.00,
        'local_extra_km' => 15.00,
        'is_real' => false,
        'has_non_ac' => true
    ],
    'tavera' => [
        'ratio' => 1250.00 / 885.00, // ~1.4124
        'extra_km' => 19.00,
        'local_extra_km' => 18.00,
        'is_real' => false,
        'has_non_ac' => true
    ],
    'ertiga' => [
        'ratio' => 1350.00 / 885.00, // ~1.5254
        'extra_km' => 20.00,
        'local_extra_km' => 19.00,
        'is_real' => false,
        'has_non_ac' => true
    ],
    'innova' => [
        'ratio' => 1450.00 / 885.00, // ~1.6384
        'extra_km' => 21.00,
        'local_extra_km' => 20.00,
        'is_real' => false,
        'has_non_ac' => true
    ],
    'innova_crysta' => [
        'ratio' => 1650.00 / 885.00, // ~1.8644
        'extra_km' => 24.00,
        'local_extra_km' => 23.00,
        'is_real' => false,
        'has_non_ac' => false // AC-only
    ],
];

$stmt = $db->prepare("INSERT INTO tariffs (
    cab_id, 
    trip_type, 
    package_name, 
    hours, 
    km_limit, 
    ac, 
    base_fare, 
    extra_km_rate, 
    is_verified
) VALUES (
    (SELECT id FROM cabs WHERE cab_key = ?),
    ?,
    ?,
    ?,
    ?,
    ?,
    ?,
    ?,
    ?
) ON DUPLICATE KEY UPDATE 
    base_fare = VALUES(base_fare), 
    extra_km_rate = VALUES(extra_km_rate), 
    is_verified = VALUES(is_verified)");

$rentalInserted = 0;
$localInserted = 0;

// 1. Populate Rental packages (1 to 12 Hours for all 6 cabs)
foreach ($cabConfigs as $cabKey => $cabInfo) {
    foreach ($hoursKm as $h => $km) {
        $pkgName = sprintf('%d %s / %d Km', $h, ($h === 1 ? 'Hr' : 'Hrs'), $km);
        $acOptions = $cabInfo['has_non_ac'] ? [0, 1] : [1];

        foreach ($acOptions as $ac) {
            if ($cabInfo['is_real']) {
                $baseFare = ($ac === 1) ? $wagonRealRates[$h]['ac'] : $wagonRealRates[$h]['non_ac'];
                $isVerified = 1;
            } else {
                $refWagonFare = ($ac === 1) ? $wagonRealRates[$h]['ac'] : $wagonRealRates[$h]['non_ac'];
                $baseFare = round(($refWagonFare * $cabInfo['ratio']) / 10.0) * 10.0;
                if ($h === 4 && $ac === 1) {
                    if ($cabKey === 'swift_dzire') $baseFare = 1020.00;
                    if ($cabKey === 'tavera') $baseFare = 1250.00;
                    if ($cabKey === 'ertiga') $baseFare = 1350.00;
                    if ($cabKey === 'innova') $baseFare = 1450.00;
                    if ($cabKey === 'innova_crysta') $baseFare = 1650.00;
                }
                $isVerified = 0;
            }

            $extraKm = $cabInfo['extra_km'];
            $tripType = 'rental';

            $stmt->bind_param(
                'sssiiiddi',
                $cabKey,
                $tripType,
                $pkgName,
                $h,
                $km,
                $ac,
                $baseFare,
                $extraKm,
                $isVerified
            );
            $stmt->execute();
            $rentalInserted++;
        }
    }
}

// 2. Also populate Local hourly packages (1 to 12 Hours) while preserving existing 4 Hrs / 50 Km
foreach ($cabConfigs as $cabKey => $cabInfo) {
    foreach ($hoursKm as $h => $km) {
        $pkgName = sprintf('%d %s / %d Km', $h, ($h === 1 ? 'Hr' : 'Hrs'), $km);
        $acOptions = [1]; // Local standard AC

        foreach ($acOptions as $ac) {
            if ($cabInfo['is_real']) {
                $baseFare = $wagonRealRates[$h]['ac'];
                $isVerified = 1;
            } else {
                $refWagonFare = $wagonRealRates[$h]['ac'];
                $baseFare = round(($refWagonFare * $cabInfo['ratio']) / 10.0) * 10.0;
                $isVerified = 0;
            }

            $extraKm = $cabInfo['local_extra_km'];
            $tripType = 'local';

            $stmt->bind_param(
                'sssiiiddi',
                $cabKey,
                $tripType,
                $pkgName,
                $h,
                $km,
                $ac,
                $baseFare,
                $extraKm,
                $isVerified
            );
            $stmt->execute();
            $localInserted++;
        }
    }
}

echo "Seeding completed successfully:\n";
echo "- {$rentalInserted} rental packages populated across all cabs (1 to 12 Hours, AC/Non-AC).\n";
echo "- {$localInserted} local packages populated across all cabs (1 to 12 Hours).\n";
