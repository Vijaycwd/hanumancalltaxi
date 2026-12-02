<?php

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'fare-calculator.php';

$pricing = json_decode(file_get_contents(dirname(__DIR__) . DIRECTORY_SEPARATOR . 'fare-pricing.json'), true);
$testsRun = 0;

function assertFare($description, $expected, $booking, $route, $tripType, $pricing, $trip = array())
{
    global $testsRun;
    $quote = hctCalculateFare($pricing, $booking, $route, $tripType, $trip);
    if ($quote['totalFare'] === null || abs($quote['totalFare'] - $expected) > 0.00001) {
        throw new RuntimeException($description . ': expected ' . $expected . ', got ' . var_export($quote['totalFare'], true));
    }
    $testsRun++;
}

function assertInvalid($description, $booking, $route, $tripType, $pricing)
{
    global $testsRun;
    try {
        hctCalculateFare($pricing, $booking, $route, $tripType);
    } catch (InvalidArgumentException $exception) {
        $testsRun++;
        return;
    }
    throw new RuntimeException($description . ': expected validation to fail.');
}

function assertInvalidTripFlag($description, $booking, $route, $tripType, $pricing, $trip)
{
    global $testsRun;
    try {
        hctCalculateFare($pricing, $booking, $route, $tripType, $trip);
    } catch (InvalidArgumentException $exception) {
        $testsRun++;
        return;
    }
    throw new RuntimeException($description . ': expected validation to fail.');
}

assertFare('Generic local AC fare 3 km', 125, array('type' => 'local', 'vehicleId' => 'wagon_r', 'acType' => 'ac'), array('outboundKm' => 3, 'returnKm' => 0), 'one-way', $pricing);
assertFare('Generic local AC fare 10 km', 293, array('type' => 'local', 'vehicleId' => 'wagon_r', 'acType' => 'ac'), array('outboundKm' => 10, 'returnKm' => 0), 'one-way', $pricing);
assertFare('Local one-way Non-AC fare 10 km', 279, array('type' => 'local', 'vehicleId' => 'wagon_r', 'acType' => 'non_ac'), array('outboundKm' => 10, 'returnKm' => 0), 'one-way', $pricing);
assertFare('Generic local Non-AC fare round trip', 279, array('type' => 'local', 'vehicleId' => 'wagon_r', 'acType' => 'non_ac'), array('outboundKm' => 5, 'returnKm' => 5), 'round-trip', $pricing);
assertFare('Tavera local AC fare 5 km', 173, array('type' => 'local', 'vehicleId' => 'tavera', 'acType' => 'ac'), array('outboundKm' => 5, 'returnKm' => 0), 'one-way', $pricing);
assertFare('Tavera local one-way Non-AC fare 5 km', 169, array('type' => 'local', 'vehicleId' => 'tavera', 'acType' => 'non_ac'), array('outboundKm' => 5, 'returnKm' => 0), 'one-way', $pricing);
assertFare('Tavera local Non-AC fare round trip', 169, array('type' => 'local', 'vehicleId' => 'tavera', 'acType' => 'non_ac'), array('outboundKm' => 2.5, 'returnKm' => 2.5), 'round-trip', $pricing);
assertFare('Swift Dzire local AC fare at 31 km', 125, array('type' => 'local', 'vehicleId' => 'swift', 'acType' => 'ac'), array('outboundKm' => 31, 'returnKm' => 0), 'one-way', $pricing);
assertFare('Swift Dzire local one-way Non-AC within included distance', 125, array('type' => 'local', 'vehicleId' => 'swift', 'acType' => 'non_ac'), array('outboundKm' => 31, 'returnKm' => 0), 'one-way', $pricing);
assertFare('Swift Dzire local AC fare after 31 km', 221, array('type' => 'local', 'vehicleId' => 'swift', 'acType' => 'ac'), array('outboundKm' => 35, 'returnKm' => 0), 'one-way', $pricing);
assertFare('Swift Dzire local one-way Non-AC after included distance', 213, array('type' => 'local', 'vehicleId' => 'swift', 'acType' => 'non_ac'), array('outboundKm' => 35, 'returnKm' => 0), 'one-way', $pricing);
$fixedRoute = $pricing['local']['fixedRoutes'][0];
assertFare(
    'VIT to Katpadi Station fixed fare',
    220,
    array('type' => 'local', 'vehicleId' => 'wagon_r', 'acType' => 'ac'),
    array('outboundKm' => 5.2, 'returnKm' => 0),
    'one-way',
    $pricing,
    array('pickup' => 'VIT University Main Subway, Vellore, Tamil Nadu', 'destination' => 'Katpadi Railway Station, Katpadi Junction, KRS Nagar, Katpadi, Vellore, Tamil Nadu')
);
assertFare(
    'Katpadi Station to VIT reverse fixed fare',
    220,
    array('type' => 'local', 'vehicleId' => 'wagon_r'),
    array('outboundKm' => 5.2, 'returnKm' => 0),
    'one-way',
    $pricing,
    array('pickup' => $fixedRoute['destination'], 'destination' => $fixedRoute['pickup'])
);
assertFare(
    'VIT to Katpadi Station round-trip fixed fare',
    440,
    array('type' => 'local', 'vehicleId' => 'wagon_r'),
    array('outboundKm' => 5.2, 'returnKm' => 5.2),
    'round-trip',
    $pricing,
    array('pickup' => $fixedRoute['pickup'], 'destination' => $fixedRoute['destination'])
);
assertFare(
    'Unmatched route retains local distance fare',
    293,
    array('type' => 'local', 'vehicleId' => 'wagon_r', 'acType' => 'ac'),
    array('outboundKm' => 10, 'returnKm' => 0),
    'one-way',
    $pricing,
    array('pickup' => 'Vellore', 'destination' => 'Katpadi')
);
foreach ($pricing['rental']['priceOptions'][0]['packages'] as $package) {
    foreach ($pricing['vehicles'] as $rentalVehicleId => $rentalVehicleName) {
        foreach ($pricing['vehicleAcOptions'][$rentalVehicleId] as $acType) {
            $rentalQuote = hctCalculateFare(
                $pricing,
                array(
                    'type' => 'rental',
                    'vehicleId' => $rentalVehicleId,
                    'acType' => $acType,
                    'rentalOption' => 'wagon_r',
                    'rentalHours' => $package['hours']
                ),
                array('outboundKm' => $package['includedKm'] / 2, 'returnKm' => $package['includedKm'] / 2),
                'round-trip'
            );
            $expectedVehicleName = $rentalVehicleName . ($acType === 'ac' ? ' A/c' : ' Non A/c');
            if (abs($rentalQuote['totalFare'] - $package['priceByAcType'][$acType]) > 0.00001
                || abs($rentalQuote['includedKm'] - $package['includedKm']) > 0.00001
                || $rentalQuote['rentalHours'] !== $package['hours']
                || $rentalQuote['acType'] !== $acType
                || $rentalQuote['vehicleName'] !== $expectedVehicleName) {
                throw new RuntimeException('Rental package fare is incorrect for ' . $rentalVehicleName . ', '
                    . $package['hours'] . ' hours (' . $acType . ').');
            }
            $testsRun++;
        }
    }
}
assertFare('Rental one-way Non-AC', 330, array('type' => 'rental', 'vehicleId' => 'wagon_r', 'acType' => 'non_ac', 'rentalOption' => 'wagon_r', 'rentalHours' => 1), array('outboundKm' => 10, 'returnKm' => 0), 'one-way', $pricing);
assertFare('Swift Dzire One Way uses Only Drop fare at 20 km', 560, array('type' => 'outstation', 'vehicleId' => 'swift', 'acType' => 'ac'), array('outboundKm' => 20, 'returnKm' => 0), 'one-way', $pricing);
assertFare('Swift Dzire One Way doubles distance using Only Drop fare', 560.26, array('type' => 'outstation', 'vehicleId' => 'swift', 'acType' => 'ac'), array('outboundKm' => 20.01, 'returnKm' => 0), 'one-way', $pricing);
$swiftUpDownNonAc = hctCalculateFare($pricing, array('type' => 'outstation', 'vehicleId' => 'swift', 'acType' => 'non_ac'), array('outboundKm' => 10, 'returnKm' => 10), 'round-trip');
if (abs($swiftUpDownNonAc['totalFare'] - 415) > 0.00001 || $swiftUpDownNonAc['tripMode'] !== 'up_down') {
    throw new RuntimeException('Swift Dzire Up & Down Non-AC fare is incorrect.');
}
$testsRun++;
$swiftUpDownAc = hctCalculateFare($pricing, array('type' => 'outstation', 'vehicleId' => 'swift', 'acType' => 'ac'), array('outboundKm' => 10, 'returnKm' => 10), 'round-trip');
if (abs($swiftUpDownAc['totalFare'] - 435) > 0.00001 || $swiftUpDownAc['tripMode'] !== 'up_down' || $swiftUpDownAc['calculationMode'] !== 'base_plus_per_km') {
    throw new RuntimeException('Swift Dzire Up & Down AC fare or calculation mode is incorrect.');
}
$testsRun++;
assertFare('Wagon R one-way Only Drop Non-AC base fare', 390, array('type' => 'outstation', 'vehicleId' => 'wagon_r', 'acType' => 'non_ac'), array('outboundKm' => 10, 'returnKm' => 0), 'one-way', $pricing);
$wagonOnlyDropAc = hctCalculateFare($pricing, array('type' => 'outstation', 'vehicleId' => 'wagon_r', 'acType' => 'ac'), array('outboundKm' => 20, 'returnKm' => 0), 'one-way');
if (abs($wagonOnlyDropAc['totalFare'] - 490) > 0.00001 || abs($wagonOnlyDropAc['distanceKm'] - 40) > 0.00001 || abs($wagonOnlyDropAc['additionalKm'] - 20) > 0.00001 || $wagonOnlyDropAc['tripMode'] !== 'only_drop') {
    throw new RuntimeException('Wagon R One Way AC must use twice the route distance and its Only Drop rate.');
}
$testsRun++;
assertFare('Wagon R One Way 15 km Non-AC', 500, array('type' => 'outstation', 'vehicleId' => 'wagon_r', 'acType' => 'non_ac'), array('outboundKm' => 15, 'returnKm' => 0), 'one-way', $pricing);
assertFare('Wagon R One Way AC 15 km', 370, array('type' => 'outstation', 'vehicleId' => 'wagon_r', 'acType' => 'ac'), array('outboundKm' => 15, 'returnKm' => 0), 'one-way', $pricing);
assertFare('Wagon R One Way 5 km Non-AC', 390, array('type' => 'outstation', 'vehicleId' => 'wagon_r', 'acType' => 'non_ac'), array('outboundKm' => 5, 'returnKm' => 0), 'one-way', $pricing);
$wagonUpDownNonAc = hctCalculateFare($pricing, array('type' => 'outstation', 'vehicleId' => 'wagon_r', 'acType' => 'non_ac'), array('outboundKm' => 10, 'returnKm' => 10), 'round-trip');
if (abs($wagonUpDownNonAc['totalFare'] - 415) > 0.00001) {
    throw new RuntimeException('Wagon R Up & Down Non-AC fare is incorrect.');
}
$testsRun++;
$wagonUpDownAc = hctCalculateFare($pricing, array('type' => 'outstation', 'vehicleId' => 'wagon_r', 'acType' => 'ac'), array('outboundKm' => 10, 'returnKm' => 10), 'round-trip');
if (abs($wagonUpDownAc['totalFare'] - 405) > 0.00001) {
    throw new RuntimeException('Wagon R Up & Down AC fare is incorrect.');
}
$testsRun++;
$longWagonRoundTrip = hctCalculateFare(
    $pricing,
    array('type' => 'outstation', 'vehicleId' => 'wagon_r', 'acType' => 'ac'),
    array('outboundKm' => 126.14, 'returnKm' => 124.633),
    'round-trip'
);
$expectedLongWagonFare = round(
    $pricing['outstation']['vehicles']['wagon_r']['up_down']['baseFare']['ac']
        + max(0, round(126.14 + 124.633, 2) - $pricing['outstation']['vehicles']['wagon_r']['up_down']['includedKm'])
            * $pricing['outstation']['vehicles']['wagon_r']['up_down']['additionalKmRate']['ac'],
    2
);
if ($longWagonRoundTrip['farePending']
    || abs($longWagonRoundTrip['routeDistanceKm'] - 250.77) > 0.00001
    || abs($longWagonRoundTrip['totalFare'] - $expectedLongWagonFare) > 0.00001) {
    throw new RuntimeException('Wagon R Up & Down must charge the base fare plus the rate beyond the included 20 km.');
}
$testsRun++;
$wagonLongRoute = hctCalculateFare(
    $pricing,
    array('type' => 'outstation', 'vehicleId' => 'wagon_r', 'acType' => 'ac'),
    array('outboundKm' => 139.55, 'returnKm' => 139.55),
    'round-trip'
);
if ($wagonLongRoute['farePending'] || abs($wagonLongRoute['totalFare'] - 3643.75) > 0.00001) {
    throw new RuntimeException('Wagon R Up & Down AC fare for 279.1 km must charge each additional kilometre at ₹12.50.');
}
$testsRun++;
assertFare('Tavera confirmed One Way Only Drop fare', 950, array('type' => 'outstation', 'vehicleId' => 'tavera', 'acType' => 'ac'), array('outboundKm' => 10, 'returnKm' => 0), 'one-way', $pricing);
$outstationRoundTrip = hctCalculateFare(
    $pricing,
    array('type' => 'outstation', 'vehicleId' => 'swift', 'acType' => 'non_ac'),
    array('outboundKm' => 15, 'returnKm' => 12),
    'round-trip',
    array('isRoundTrip' => true, 'returnDateTime' => '2026-11-04T10:00')
);
if (abs($outstationRoundTrip['routeDistanceKm'] - 27) > 0.00001
    || abs($outstationRoundTrip['distanceKm'] - 27) > 0.00001
    || abs($outstationRoundTrip['totalFare'] - 502.5) > 0.00001
    || $outstationRoundTrip['farePending']) {
    throw new RuntimeException('Outstation Up & Down fare must price the full combined route.');
}
$testsRun++;
assertInvalidTripFlag(
    'Round-trip flag mismatch',
    array('type' => 'outstation', 'vehicleId' => 'swift', 'acType' => 'non_ac'),
    array('outboundKm' => 15, 'returnKm' => 12),
    'one-way',
    $pricing,
    array('isRoundTrip' => true)
);

if ((float) $pricing['outstation']['vehicles']['wagon_r']['up_down']['additionalKmRate']['ac'] !== 12.5) {
    throw new RuntimeException('Wagon R Up & Down AC additional distance must be charged at ₹12.50 per kilometre.');
}
$testsRun++;
foreach ($pricing['outstation']['vehicles'] as $vehicleId => $vehiclePricing) {
    $onlyDropPricing = $pricing['outstation']['vehicles'][$vehicleId]['only_drop'];
    $upDownPricing = $pricing['outstation']['vehicles'][$vehicleId]['up_down'];
    foreach (array('only_drop' => $onlyDropPricing, 'up_down' => $upDownPricing) as $mode => $modePricing) {
        if ($modePricing['calculationMode'] !== 'base_plus_per_km' || (float) $modePricing['includedKm'] !== 20.0) {
            throw new RuntimeException($vehicleId . ' ' . $mode . ' must use its configured 20 km base fare.');
        }
    }
}
if ($pricing['vehicleAcOptions']['innova'] !== array('ac')) {
    throw new RuntimeException('Innova Crysta must be configured as AC-only.');
}
$testsRun++;

foreach ($pricing['vehicles'] as $vehicleId => $vehicleName) {
    foreach ($pricing['vehicleAcOptions'][$vehicleId] as $acType) {
        $onlyDropQuote = hctCalculateFare(
            $pricing,
            array('type' => 'outstation', 'vehicleId' => $vehicleId, 'acType' => $acType),
            array('outboundKm' => 15, 'returnKm' => 0),
            'one-way'
        );
        $oneWayPricing = $pricing['outstation']['vehicles'][$vehicleId]['only_drop'];
        $oneWayFareDistanceKm = 30;
        $oneWayAdditionalKm = max(0, $oneWayFareDistanceKm - (float) $oneWayPricing['includedKm']);
        $expectedOneWayFare = (float) $oneWayPricing['baseFare'][$acType]
            + $oneWayAdditionalKm * (float) $oneWayPricing['additionalKmRate'][$acType];
        if ($onlyDropQuote['farePending']
            || abs($onlyDropQuote['totalFare'] - $expectedOneWayFare) > 0.00001
            || abs($onlyDropQuote['routeDistanceKm'] - 15) > 0.00001
            || abs($onlyDropQuote['distanceKm'] - $oneWayFareDistanceKm) > 0.00001
            || $onlyDropQuote['tripMode'] !== 'only_drop'
            || $onlyDropQuote['vehicleName'] !== $vehicleName . ($acType === 'ac' ? ' A/c' : ' Non A/c')
            || $onlyDropQuote['acType'] !== $acType) {
            throw new RuntimeException('One-way Only Drop ' . $acType . ' fare is incorrect for ' . $vehicleName . '.');
        }

        $upDownQuote = hctCalculateFare(
            $pricing,
            array('type' => 'outstation', 'vehicleId' => $vehicleId, 'acType' => $acType),
            array('outboundKm' => 15, 'returnKm' => 12),
            'round-trip'
        );
        $upDownPricing = $pricing['outstation']['vehicles'][$vehicleId]['up_down'];
        $upDownAdditionalKm = max(0, 27 - (float) $upDownPricing['includedKm']);
        $expectedUpDownFare = (float) $upDownPricing['baseFare'][$acType]
            + $upDownAdditionalKm * (float) $upDownPricing['additionalKmRate'][$acType];
        if ($upDownQuote['farePending']
            || abs($upDownQuote['totalFare'] - $expectedUpDownFare) > 0.00001
            || abs($upDownQuote['routeDistanceKm'] - 27) > 0.00001
            || $upDownQuote['vehicleName'] !== $vehicleName . ($acType === 'ac' ? ' A/c' : ' Non A/c')
            || $upDownQuote['acType'] !== $acType) {
            throw new RuntimeException('Round-trip ' . $acType . ' fare is incorrect for ' . $vehicleName . '.');
        }

        $longUpDownQuote = hctCalculateFare(
            $pricing,
            array('type' => 'outstation', 'vehicleId' => $vehicleId, 'acType' => $acType),
            array('outboundKm' => 126.14, 'returnKm' => 124.633),
            'round-trip'
        );
        $longDistanceKm = 250.77;
        $longAdditionalKm = max(0, $longDistanceKm - (float) $upDownPricing['includedKm']);
        $expectedLongUpDownFare = (float) $upDownPricing['baseFare'][$acType]
            + $longAdditionalKm * (float) $upDownPricing['additionalKmRate'][$acType];
        $expectedLongUpDownFare = round($expectedLongUpDownFare, 2);
        if ($longUpDownQuote['farePending']
            || abs($longUpDownQuote['totalFare'] - $expectedLongUpDownFare) > 0.00001
            || abs($longUpDownQuote['routeDistanceKm'] - $longDistanceKm) > 0.00001
            || $longUpDownQuote['acType'] !== $acType) {
            throw new RuntimeException('Long round-trip ' . $acType . ' fare is incorrect for ' . $vehicleName . '.');
        }

        $localRoundTripQuote = hctCalculateFare(
            $pricing,
            array('type' => 'local', 'vehicleId' => $vehicleId, 'acType' => $acType),
            array('outboundKm' => 15, 'returnKm' => 12),
            'round-trip',
            array('pickup' => 'Test pickup', 'destination' => 'Test destination')
        );
        $localPricing = $pricing['local']['vehicleRates'][$vehicleId];
        $expectedLocalFare = (float) $localPricing['baseFare']
            + max(0, 27 - (float) $localPricing['includedKm'])
                * (float) $localPricing['additionalKmRate'][$acType];
        if ($localRoundTripQuote['farePending']
            || abs($localRoundTripQuote['totalFare'] - $expectedLocalFare) > 0.00001
            || $localRoundTripQuote['acType'] !== $acType) {
            throw new RuntimeException('Local round-trip ' . $acType . ' fare is incorrect for ' . $vehicleName . '.');
        }
        $testsRun += 4;
    }
}
$rentalPackage = hctCalculateFare($pricing, array('type' => 'rental', 'vehicleId' => 'wagon_r', 'acType' => 'ac', 'rentalOption' => 'wagon_r', 'rentalHours' => 8), array('outboundKm' => 90, 'returnKm' => 0), 'one-way');
if (abs($rentalPackage['totalFare'] - 2200) > 0.00001 || abs($rentalPackage['includedKm'] - 80) > 0.00001 || abs($rentalPackage['additionalKmCharge']) > 0.00001) {
    throw new RuntimeException('Rental package fare must use its fixed price without inventing an additional-kilometre charge.');
}
$testsRun++;

$airportSwift = hctCalculateFare($pricing, array('type' => 'airport', 'vehicleId' => 'swift', 'vehicleName' => 'Swift Dzire'), array('outboundKm' => 100, 'returnKm' => 0), 'one-way');
if ($airportSwift['farePending'] || abs($airportSwift['distanceKm'] - 200) > 0.00001
    || abs($airportSwift['additionalKmRate'] - 13.1) > 0.00001
    || abs($airportSwift['totalFare'] - 2620) > 0.00001) {
    throw new RuntimeException('Swift Dzire airport fare must charge 200 km at ₹13.10/km for a 100 km route.');
}
$testsRun++;

$airportWagon = hctCalculateFare($pricing, array('type' => 'airport', 'vehicleId' => 'wagon_r'), array('outboundKm' => 100, 'returnKm' => 0), 'one-way');
if ($airportWagon['farePending'] || abs($airportWagon['distanceKm'] - 200) > 0.00001
    || abs($airportWagon['additionalKmRate'] - 12.5) > 0.00001
    || abs($airportWagon['totalFare'] - 2500) > 0.00001) {
    throw new RuntimeException('Wagon R airport fare must charge 200 km at ₹12.50/km for a 100 km route.');
}
$testsRun++;

$airportOtherVehicle = hctCalculateFare($pricing, array('type' => 'airport', 'vehicleId' => 'tavera'), array('outboundKm' => 10, 'returnKm' => 0), 'one-way');
if (abs($airportOtherVehicle['distanceKm'] - 20) > 0.00001
    || abs($airportOtherVehicle['additionalKmRate'] - 12) > 0.00001
    || abs($airportOtherVehicle['totalFare'] - 240) > 0.00001) {
    throw new RuntimeException('Airport fare for other vehicles must retain the configured default rate.');
}
$testsRun++;

assertFare('Decimal distance', 142.76, array('type' => 'local', 'vehicleId' => 'wagon_r', 'acType' => 'ac'), array('outboundKm' => 3.74, 'returnKm' => 0), 'one-way', $pricing);
assertInvalid('Zero distance', array('type' => 'local', 'vehicleId' => 'swift', 'vehicleName' => 'Swift Dzire'), array('outboundKm' => 0, 'returnKm' => 0), 'one-way', $pricing);
assertInvalid('Negative distance', array('type' => 'local', 'vehicleId' => 'swift', 'vehicleName' => 'Swift Dzire'), array('outboundKm' => -2, 'returnKm' => 0), 'one-way', $pricing);
assertInvalid('Missing vehicle', array('type' => 'local'), array('outboundKm' => 10, 'returnKm' => 0), 'one-way', $pricing);
assertInvalid('Missing rental package', array('type' => 'rental', 'rentalOption' => 'price_a'), array('outboundKm' => 10, 'returnKm' => 0), 'one-way', $pricing);
assertInvalid('Missing AC type', array('type' => 'outstation', 'vehicleId' => 'swift'), array('outboundKm' => 10, 'returnKm' => 0), 'one-way', $pricing);
assertInvalid('Missing return route', array('type' => 'local', 'vehicleId' => 'swift', 'vehicleName' => 'Swift Dzire'), array('outboundKm' => 10, 'returnKm' => 0), 'round-trip', $pricing);
assertInvalid('Invalid booking type', array('type' => 'unknown'), array('outboundKm' => 10, 'returnKm' => 0), 'one-way', $pricing);

echo $testsRun . " pricing tests passed.\n";
