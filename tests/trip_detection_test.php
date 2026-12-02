<?php

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'fare-calculator.php';

$pricing = json_decode(file_get_contents(dirname(__DIR__) . DIRECTORY_SEPARATOR . 'fare-pricing.json'), true);
$testsRun = 0;

function assertDetectedTripType($description, $expected, $locations, $booking, $pricing, $route = array())
{
    global $testsRun;
    $actual = hctDetectTripType($locations, $booking, $pricing, $route);
    if ($actual !== $expected) {
        throw new RuntimeException($description . ': expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
    $testsRun++;
}

$chennaiPickup = array('placeId' => 'chennai-pickup', 'city' => 'Chennai', 'isAirport' => false);
$chennaiDrop = array('placeId' => 'chennai-drop', 'city' => 'Chennai', 'isAirport' => false);
$bangaloreDrop = array('placeId' => 'bangalore-drop', 'city' => 'Bengaluru', 'isAirport' => false);
$airportPickup = array('placeId' => 'airport-pickup', 'city' => 'Chennai', 'isAirport' => true);
$locations = array('pickup' => $chennaiPickup, 'destination' => $chennaiDrop);

assertDetectedTripType('Same-city locations', 'local', $locations, array('type' => 'local'), $pricing);
assertDetectedTripType(
    'Same-city route at the 20 km threshold stays local',
    'local',
    $locations,
    array('type' => 'local'),
    $pricing,
    array('outboundKm' => 20, 'returnKm' => 0)
);
assertDetectedTripType(
    'Same-city route over 20 km is outstation',
    'outstation',
    $locations,
    array('type' => 'outstation'),
    $pricing,
    array('outboundKm' => 20.01, 'returnKm' => 0)
);
assertDetectedTripType(
    'Different-city route at the 20 km threshold is local',
    'local',
    array('pickup' => $chennaiPickup, 'destination' => $bangaloreDrop),
    array('type' => 'local'),
    $pricing,
    array('outboundKm' => 20, 'returnKm' => 0)
);
assertDetectedTripType(
    'Different-city route under 20 km is local',
    'local',
    array('pickup' => $chennaiPickup, 'destination' => $bangaloreDrop),
    array('type' => 'outstation'),
    $pricing,
    array('outboundKm' => 19.99, 'returnKm' => 0)
);
assertDetectedTripType(
    'Round trip threshold uses outbound leg only',
    'local',
    $locations,
    array('type' => 'local'),
    $pricing,
    array('outboundKm' => 19.9, 'returnKm' => 30)
);
assertDetectedTripType(
    'Long route is outstation when location city metadata is incomplete',
    'outstation',
    array('pickup' => $chennaiPickup),
    array('type' => 'outstation'),
    $pricing,
    array('outboundKm' => 25, 'returnKm' => 0)
);
assertDetectedTripType(
    'Different-city locations',
    'outstation',
    array('pickup' => $chennaiPickup, 'destination' => $bangaloreDrop),
    array('type' => 'outstation'),
    $pricing
);
assertDetectedTripType(
    'Airport detected from a single resolved location',
    'airport',
    array('pickup' => $airportPickup),
    array('type' => 'airport'),
    $pricing
);
assertDetectedTripType(
    'Airport takes priority over a rental package',
    'airport',
    array('pickup' => $airportPickup, 'destination' => $chennaiDrop),
    array('type' => 'rental', 'rentalOption' => 'wagon_r', 'rentalHours' => 6),
    $pricing,
    array('outboundKm' => 30, 'returnKm' => 0)
);
assertDetectedTripType(
    'Airport booking is not reclassified by the distance threshold',
    null,
    array('pickup' => $chennaiPickup),
    array('type' => 'airport'),
    $pricing,
    array('outboundKm' => 30, 'returnKm' => 0)
);
assertDetectedTripType(
    'Airport route at or below 20 km is local',
    'local',
    array('pickup' => $airportPickup, 'destination' => $chennaiDrop),
    array('type' => 'local'),
    $pricing,
    array('outboundKm' => 20, 'returnKm' => 0)
);
assertDetectedTripType(
    'Airport route over 20 km stays airport',
    'airport',
    array('pickup' => $airportPickup, 'destination' => $chennaiDrop),
    array('type' => 'airport'),
    $pricing,
    array('outboundKm' => 20.01, 'returnKm' => 0)
);
assertDetectedTripType(
    'Selected rental package',
    'rental',
    array(),
    array('type' => 'rental', 'rentalOption' => 'wagon_r', 'rentalHours' => 6),
    $pricing
);
assertDetectedTripType(
    'Rental package takes priority over same-city locations',
    'rental',
    $locations,
    array('type' => 'rental', 'rentalOption' => 'wagon_r', 'rentalHours' => 6),
    $pricing
);
assertDetectedTripType(
    'Incomplete location metadata',
    null,
    array('pickup' => $chennaiPickup),
    array('type' => 'local'),
    $pricing
);
assertDetectedTripType(
    'Unverified metadata is ambiguous',
    null,
    array('pickup' => array('city' => 'Chennai', 'isAirport' => false)),
    array('type' => 'local'),
    $pricing
);

echo $testsRun . " trip detection tests passed.\n";
