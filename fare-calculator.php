<?php

function hctMoneyRound($amount)
{
    return round($amount, 2);
}

function hctIsNightDeparture($departureTime)
{
    if (!is_string($departureTime) || trim($departureTime) === '') return false;
    $time = DateTime::createFromFormat('!h:i A', strtoupper(trim($departureTime)));
    if (!$time) $time = DateTime::createFromFormat('!H:i', trim($departureTime));
    if (!$time) return false;
    $hour = (int)$time->format('G');
    return $hour >= 22 || $hour < 6;
}

function hctAddOutstationNightCharge($fare, $pricing, $trip, $configuredCharge = null)
{
    $nightCharge = 0.0;
    if (hctIsNightDeparture(isset($trip['departureTime']) ? $trip['departureTime'] : '')) {
        if ($configuredCharge === null) {
            $configuredCharge = isset($pricing['outstation']['nightCharge']) ? $pricing['outstation']['nightCharge'] : 150;
        }
        $nightCharge = max(0, (float)$configuredCharge);
    }
    $fare['nightCharge'] = hctMoneyRound($nightCharge);
    $fare['totalFare'] = hctMoneyRound((float)$fare['totalFare'] + $fare['nightCharge']);
    return $fare;
}

function hctValidatePricing($pricing)
{
    $enabledTypes = array('outstation', 'airport', 'local', 'rental');
    if (!isset($pricing['bookingTypes'], $pricing['vehicles'], $pricing['vehicleSeats'], $pricing['vehicleAcOptions'], $pricing['outstation']['vehicles'], $pricing['airport'], $pricing['local'], $pricing['rental']) || !is_array($pricing['bookingTypes']) || !is_array($pricing['vehicles']) || !is_array($pricing['vehicleSeats']) || !is_array($pricing['vehicleAcOptions']) || !is_array($pricing['outstation']['vehicles']) || !is_array($pricing['airport']) || !is_array($pricing['local']) || !is_array($pricing['rental'])) {
        throw new InvalidArgumentException('Pricing configuration is incomplete.');
    }
    foreach ($enabledTypes as $type) {
        if (!isset($pricing['bookingTypes'][$type]) || !is_bool($pricing['bookingTypes'][$type])) {
            throw new InvalidArgumentException('Booking type configuration is invalid.');
        }
    }
    if (count($pricing['vehicles']) === 0 || count($pricing['vehicles']) !== count($pricing['vehicleSeats']) || count($pricing['vehicles']) !== count($pricing['vehicleAcOptions'])) {
        throw new InvalidArgumentException('Vehicle configuration is invalid.');
    }
    if (isset($pricing['outstation']['packageOptions'])) {
        if (!is_array($pricing['outstation']['packageOptions'])) {
            throw new InvalidArgumentException('Outstation package configuration is invalid.');
        }
        foreach ($pricing['outstation']['packageOptions'] as $package) {
            $hasVehiclePrices = is_array($package) && isset($package['pricesByVehicle']) && is_array($package['pricesByVehicle']) && count($package['pricesByVehicle']) > 0;
            if (!is_array($package) || !isset($package['hours'], $package['kmLimit'], $package['extraKmRate'], $package['extraHourRate'])
                || !is_numeric($package['hours']) || (int)$package['hours'] < 1
                || !is_numeric($package['kmLimit']) || (float)$package['kmLimit'] <= 0
                || (isset($package['nightCharge']) && (!is_numeric($package['nightCharge']) || (float)$package['nightCharge'] < 0))
                || (!$hasVehiclePrices && (!isset($package['oneWayPrice'], $package['roundTripPrice']) || !is_array($package['oneWayPrice']) || !is_array($package['roundTripPrice'])))
                || !(is_numeric($package['extraKmRate']) && (float)$package['extraKmRate'] >= 0 || is_array($package['extraKmRate']) && isset($package['extraKmRate']['ac'], $package['extraKmRate']['non_ac']) && is_numeric($package['extraKmRate']['ac']) && (float)$package['extraKmRate']['ac'] >= 0 && is_numeric($package['extraKmRate']['non_ac']) && (float)$package['extraKmRate']['non_ac'] >= 0)
                || !is_numeric($package['extraHourRate']) || (float)$package['extraHourRate'] < 0) {
                throw new InvalidArgumentException('Outstation package configuration is invalid.');
            }
            if ($hasVehiclePrices) {
                foreach ($package['pricesByVehicle'] as $vehiclePrices) {
                    if (!is_array($vehiclePrices) || !isset($vehiclePrices['oneWayPrice'], $vehiclePrices['roundTripPrice'], $vehiclePrices['extraKmRate'], $vehiclePrices['extraHourRate'], $vehiclePrices['enabled'])
                        || !is_array($vehiclePrices['oneWayPrice']) || !is_array($vehiclePrices['roundTripPrice'])
                        || (isset($vehiclePrices['nightCharge']) && (!is_numeric($vehiclePrices['nightCharge']) || (float)$vehiclePrices['nightCharge'] < 0))
                        || !(is_numeric($vehiclePrices['extraKmRate']) && (float)$vehiclePrices['extraKmRate'] >= 0 || is_array($vehiclePrices['extraKmRate']) && isset($vehiclePrices['extraKmRate']['ac'], $vehiclePrices['extraKmRate']['non_ac']) && is_numeric($vehiclePrices['extraKmRate']['ac']) && (float)$vehiclePrices['extraKmRate']['ac'] >= 0 && is_numeric($vehiclePrices['extraKmRate']['non_ac']) && (float)$vehiclePrices['extraKmRate']['non_ac'] >= 0)
                        || !is_numeric($vehiclePrices['extraHourRate']) || (float)$vehiclePrices['extraHourRate'] < 0
                        || !is_bool($vehiclePrices['enabled'])) {
                        throw new InvalidArgumentException('Outstation cab package prices are invalid.');
                    }
                    foreach (array('ac', 'non_ac') as $acType) {
                        if (!isset($vehiclePrices['oneWayPrice'][$acType], $vehiclePrices['roundTripPrice'][$acType])
                            || !is_numeric($vehiclePrices['oneWayPrice'][$acType]) || !is_numeric($vehiclePrices['roundTripPrice'][$acType])
                            || ($vehiclePrices['enabled'] && ((float)$vehiclePrices['oneWayPrice'][$acType] <= 0 || (float)$vehiclePrices['roundTripPrice'][$acType] <= 0))) {
                            throw new InvalidArgumentException('Outstation cab AC/Non-AC package prices are invalid.');
                        }
                        if (isset($vehiclePrices['dropPrice']) && (!isset($vehiclePrices['dropPrice'][$acType]) || !is_numeric($vehiclePrices['dropPrice'][$acType]) || ($vehiclePrices['enabled'] && (float)$vehiclePrices['dropPrice'][$acType] <= 0))) {
                            throw new InvalidArgumentException('Outstation cab Drop package prices are invalid.');
                        }
                    }
                }
            } else {
                foreach (array('ac', 'non_ac') as $acType) {
                    if (!isset($package['oneWayPrice'][$acType], $package['roundTripPrice'][$acType])
                        || !is_numeric($package['oneWayPrice'][$acType]) || (float)$package['oneWayPrice'][$acType] <= 0
                        || !is_numeric($package['roundTripPrice'][$acType]) || (float)$package['roundTripPrice'][$acType] <= 0) {
                        throw new InvalidArgumentException('Outstation AC/Non-AC package prices are invalid.');
                    }
                }
            }
        }
    }
    foreach ($pricing['vehicles'] as $vehicleId => $vehicleName) {
        $seats = isset($pricing['vehicleSeats'][$vehicleId]) ? $pricing['vehicleSeats'][$vehicleId] : null;
        if (!is_string($vehicleId) || !is_string($vehicleName) || trim($vehicleName) === '' || !array_key_exists($vehicleId, $pricing['vehicleSeats']) || ($seats !== null && (filter_var($seats, FILTER_VALIDATE_INT) === false || (int) $seats < 1)) || !isset($pricing['vehicleAcOptions'][$vehicleId]) || !is_array($pricing['vehicleAcOptions'][$vehicleId])) {
            throw new InvalidArgumentException('Vehicle configuration is invalid.');
        }
        foreach ($pricing['vehicleAcOptions'][$vehicleId] as $acOption) {
            if (!in_array($acOption, array('ac', 'non_ac'), true)) {
                throw new InvalidArgumentException('Vehicle AC options are invalid.');
            }
        }
    }
    foreach ($pricing['outstation']['vehicles'] as $vehicleId => $vehiclePricing) {
        if (!array_key_exists($vehicleId, $pricing['vehicles']) || !is_array($vehiclePricing)) {
            throw new InvalidArgumentException('Outstation vehicle pricing configuration is invalid.');
        }
        if (isset($vehiclePricing['status'])) {
            if ($vehiclePricing['status'] !== 'pending' || !isset($vehiclePricing['reason']) || !is_string($vehiclePricing['reason'])) {
                throw new InvalidArgumentException('Pending outstation pricing needs a reason.');
            }
            continue;
        }
        foreach (array('only_drop', 'up_down') as $mode) {
            if (!isset($vehiclePricing[$mode]) || !is_array($vehiclePricing[$mode]) || !isset($vehiclePricing[$mode]['status'])) {
                throw new InvalidArgumentException('Outstation trip-mode pricing is incomplete.');
            }
            $modePricing = $vehiclePricing[$mode];
            if ($modePricing['status'] === 'pending') {
                if (!isset($modePricing['reason']) || !is_string($modePricing['reason'])) {
                    throw new InvalidArgumentException('Pending outstation pricing needs a reason.');
                }
                continue;
            }
            if ($modePricing['status'] !== 'confirmed') {
                throw new InvalidArgumentException('Confirmed outstation pricing is invalid.');
            }
            $calculationMode = isset($modePricing['calculationMode']) ? $modePricing['calculationMode'] : '';
            if ($calculationMode === 'base_plus_per_km') {
                if (!isset($modePricing['includedKm'], $modePricing['baseFare'], $modePricing['additionalKmRate']) || !is_numeric($modePricing['includedKm']) || (float) $modePricing['includedKm'] <= 0 || !is_array($modePricing['baseFare']) || !is_array($modePricing['additionalKmRate'])) {
                    throw new InvalidArgumentException('Outstation base-plus-per-kilometre pricing is invalid.');
                }
                foreach ($pricing['vehicleAcOptions'][$vehicleId] as $acType) {
                    if (!isset($modePricing['baseFare'][$acType], $modePricing['additionalKmRate'][$acType]) || !is_numeric($modePricing['baseFare'][$acType]) || (float) $modePricing['baseFare'][$acType] < 0 || !is_numeric($modePricing['additionalKmRate'][$acType]) || (float) $modePricing['additionalKmRate'][$acType] <= 0) {
                        throw new InvalidArgumentException('Outstation AC/Non-AC base pricing is invalid.');
                    }
                }
                continue;
            }
            $hasValidMaximumDistance = $mode === 'up_down'
                || (isset($modePricing['maximumDistanceKm'])
                    && is_numeric($modePricing['maximumDistanceKm'])
                    && (float) $modePricing['maximumDistanceKm'] > 0);
            if (!in_array($calculationMode, array('per_km', 'round_trip_per_km'), true)
                || !$hasValidMaximumDistance
                || !isset($modePricing['perKmRate'])
                || !is_array($modePricing['perKmRate'])) {
                throw new InvalidArgumentException('Confirmed outstation per-kilometre pricing is invalid.');
            }
            foreach ($pricing['vehicleAcOptions'][$vehicleId] as $acType) {
                $rate = isset($modePricing['perKmRate'][$acType]) ? $modePricing['perKmRate'][$acType] : null;
                if (!in_array($acType, array('ac', 'non_ac'), true) || !is_numeric($rate) || (float) $rate <= 0) {
                    throw new InvalidArgumentException('Outstation per-kilometre pricing is invalid.');
                }
            }
        }
    }
    if (!isset($pricing['airport']['ratePerKm']) || !is_numeric($pricing['airport']['ratePerKm']) || (float) $pricing['airport']['ratePerKm'] < 0) {
        throw new InvalidArgumentException('Airport pricing configuration is invalid.');
    }
    if (isset($pricing['airport']['ratePerKmByVehicle'])) {
        if (!is_array($pricing['airport']['ratePerKmByVehicle'])) {
            throw new InvalidArgumentException('Airport vehicle pricing configuration is invalid.');
        }
        foreach ($pricing['airport']['ratePerKmByVehicle'] as $vehicleId => $rate) {
            if (!array_key_exists($vehicleId, $pricing['vehicles']) || !is_numeric($rate) || (float) $rate < 0) {
                throw new InvalidArgumentException('Airport vehicle pricing configuration is invalid.');
            }
        }
    }
    if (isset($pricing['airport']['vehicleBands'])) {
        if (!is_array($pricing['airport']['vehicleBands'])) {
            throw new InvalidArgumentException('Airport vehicle bands are invalid.');
        }
        foreach ($pricing['airport']['vehicleBands'] as $vehicleId => $bands) {
            if (!array_key_exists($vehicleId, $pricing['vehicles']) || !is_array($bands) || count($bands) === 0) {
                throw new InvalidArgumentException('Airport vehicle bands are invalid.');
            }
            foreach ($bands as $band) {
                if (!is_array($band) || !isset($band['maximumKm'], $band['baseFare'], $band['additionalKmRate'])
                    || !is_numeric($band['maximumKm']) || (float) $band['maximumKm'] <= 0
                    || !is_numeric($band['baseFare']) || (float) $band['baseFare'] < 0
                    || !is_numeric($band['additionalKmRate']) || (float) $band['additionalKmRate'] < 0) {
                    throw new InvalidArgumentException('Airport vehicle bands are invalid.');
                }
            }
        }
    }
    if (!isset($pricing['local']['includedKm'], $pricing['local']['baseFare'], $pricing['local']['additionalKmRate']) || !is_numeric($pricing['local']['includedKm']) || !is_numeric($pricing['local']['baseFare']) || !is_numeric($pricing['local']['additionalKmRate']) || (float) $pricing['local']['includedKm'] <= 0 || (float) $pricing['local']['baseFare'] < 0 || (float) $pricing['local']['additionalKmRate'] < 0 || (isset($pricing['local']['fixedRoutes']) && !is_array($pricing['local']['fixedRoutes']))) {
        throw new InvalidArgumentException('Local pricing configuration is invalid.');
    }
    if (isset($pricing['local']['vehicleRates'])) {
        if (!is_array($pricing['local']['vehicleRates'])) {
            throw new InvalidArgumentException('Local vehicle pricing configuration is invalid.');
        }
        foreach ($pricing['local']['vehicleRates'] as $vehicleId => $vehicleRate) {
            if (!array_key_exists($vehicleId, $pricing['vehicles']) || !is_array($vehicleRate) || !isset($vehicleRate['includedKm'], $vehicleRate['baseFare'], $vehicleRate['additionalKmRate']) || !is_numeric($vehicleRate['includedKm']) || (float) $vehicleRate['includedKm'] <= 0 || !is_numeric($vehicleRate['baseFare']) || (float) $vehicleRate['baseFare'] < 0 || !is_array($vehicleRate['additionalKmRate'])) {
                throw new InvalidArgumentException('Local vehicle pricing configuration is invalid.');
            }
            foreach (array('ac', 'non_ac') as $acType) {
                if (!isset($vehicleRate['additionalKmRate'][$acType]) || !is_numeric($vehicleRate['additionalKmRate'][$acType]) || (float) $vehicleRate['additionalKmRate'][$acType] < 0) {
                    throw new InvalidArgumentException('Local vehicle AC/Non-AC rates are invalid.');
                }
            }
        }
    }
    if (isset($pricing['local']['fixedRoutes'])) {
        foreach ($pricing['local']['fixedRoutes'] as $fixedRoute) {
            if (!is_array($fixedRoute) || !isset($fixedRoute['id'], $fixedRoute['pickup'], $fixedRoute['destination'], $fixedRoute['oneWayFare'], $fixedRoute['roundTripFare'], $fixedRoute['bidirectional']) || !is_string($fixedRoute['id']) || trim($fixedRoute['id']) === '' || !is_string($fixedRoute['pickup']) || trim($fixedRoute['pickup']) === '' || !is_string($fixedRoute['destination']) || trim($fixedRoute['destination']) === '' || !is_numeric($fixedRoute['oneWayFare']) || (float) $fixedRoute['oneWayFare'] < 0 || !is_numeric($fixedRoute['roundTripFare']) || (float) $fixedRoute['roundTripFare'] < 0 || !is_bool($fixedRoute['bidirectional'])) {
                throw new InvalidArgumentException('Local fixed-route pricing configuration is invalid.');
            }
        }
    }
    if (!isset($pricing['rental']['vehicleId'], $pricing['rental']['vehicleCategory'], $pricing['rental']['priceOptions']) || !is_string($pricing['rental']['vehicleId']) || !array_key_exists($pricing['rental']['vehicleId'], $pricing['vehicles']) || !is_string($pricing['rental']['vehicleCategory']) || (isset($pricing['rental']['additionalKmRate']) && $pricing['rental']['additionalKmRate'] !== null && (!is_numeric($pricing['rental']['additionalKmRate']) || (float) $pricing['rental']['additionalKmRate'] < 0)) || !is_array($pricing['rental']['priceOptions']) || count($pricing['rental']['priceOptions']) === 0) {
        throw new InvalidArgumentException('Rental pricing configuration is invalid.');
    }
    foreach ($pricing['rental']['priceOptions'] as $option) {
        if (!is_array($option) || !isset($option['id'], $option['label'], $option['packages']) || !is_string($option['id']) || trim($option['id']) === '' || !is_string($option['label']) || !is_array($option['packages'])) {
            throw new InvalidArgumentException('Rental price option configuration is invalid.');
        }
        foreach ($option['packages'] as $package) {
            if (!is_array($package) || !isset($package['hours'], $package['includedKm']) || !is_scalar($package['hours']) || filter_var($package['hours'], FILTER_VALIDATE_INT) === false || (int) $package['hours'] < 1 || (int) $package['hours'] > 24 || !is_numeric($package['includedKm']) || (float) $package['includedKm'] <= 0) {
                throw new InvalidArgumentException('Rental package configuration is invalid.');
            }
            if (isset($package['priceByAcType'])) {
                if (!is_array($package['priceByAcType'])) {
                    throw new InvalidArgumentException('Rental AC/Non-AC package pricing is invalid.');
                }
                foreach (array('ac', 'non_ac') as $packageAcType) {
                    if (!isset($package['priceByAcType'][$packageAcType]) || !is_numeric($package['priceByAcType'][$packageAcType]) || (float) $package['priceByAcType'][$packageAcType] < 0) {
                        throw new InvalidArgumentException('Rental AC/Non-AC package pricing is incomplete.');
                    }
                }
            } elseif (!isset($package['price']) || !is_numeric($package['price']) || (float) $package['price'] < 0) {
                throw new InvalidArgumentException('Rental package price is invalid.');
            }
        }
    }
}

function hctNormalizeLocation($location)
{
    return strtolower(preg_replace('/[^a-z0-9]+/i', '', trim($location)));
}

function hctNormalizeCity($city)
{
    return strtolower(preg_replace('/[\s.,]+/u', ' ', trim($city)));
}

function hctFindLocalFixedRoute($pricing, $pickup, $destination)
{
    if (!isset($pricing['local']['fixedRoutes']) || !is_array($pricing['local']['fixedRoutes'])) {
        return null;
    }

    $normalizedPickup = hctNormalizeLocation($pickup);
    $normalizedDestination = hctNormalizeLocation($destination);
    foreach ($pricing['local']['fixedRoutes'] as $fixedRoute) {
        $configuredPickup = hctNormalizeLocation($fixedRoute['pickup']);
        $configuredDestination = hctNormalizeLocation($fixedRoute['destination']);
        $matchesForward = $normalizedPickup === $configuredPickup && $normalizedDestination === $configuredDestination;
        $matchesReverse = !empty($fixedRoute['bidirectional']) && $normalizedPickup === $configuredDestination && $normalizedDestination === $configuredPickup;
        if ($matchesForward || $matchesReverse) {
            return $fixedRoute;
        }
    }
    return null;
}

function hctDetectTripType($locations, $booking, $pricing, $route = array())
{
    $hasRentalPackage = false;
    if (isset($booking['type']) && $booking['type'] === 'rental') {
        $optionId = isset($booking['rentalOption']) ? $booking['rentalOption'] : '';
        $hours = isset($booking['rentalHours']) ? filter_var($booking['rentalHours'], FILTER_VALIDATE_INT) : false;
        if (is_string($optionId) && $hours !== false) {
            foreach ($pricing['rental']['priceOptions'] as $option) {
                if ($option['id'] !== $optionId) {
                    continue;
                }
                foreach ($option['packages'] as $package) {
                    if ((int) $package['hours'] === (int) $hours) {
                        $hasRentalPackage = true;
                        break 2;
                    }
                }
            }
        }
    }

    $places = array();
    if (is_array($locations)) {
        foreach (array('pickup', 'destination') as $key) {
            if (!isset($locations[$key]) || !is_array($locations[$key])) {
                continue;
            }
            $place = $locations[$key];
            $placeId = isset($place['placeId']) && is_string($place['placeId']) ? trim($place['placeId']) : '';
            $city = isset($place['city']) && is_string($place['city']) ? trim($place['city']) : '';
            $isAirport = isset($place['isAirport']) && is_bool($place['isAirport']) ? $place['isAirport'] : false;
            if ($placeId === '' || strlen($placeId) > 255 || strlen($city) > 120 || (!$isAirport && $city === '')) {
                continue;
            }
            $places[$key] = array('city' => $city, 'isAirport' => $isAirport);
        }
    }

    if ((isset($places['pickup']) && $places['pickup']['isAirport']) ||
        (isset($places['destination']) && $places['destination']['isAirport'])) {
        return 'airport';
    }
    if ($hasRentalPackage) {
        return 'rental';
    }
    if ((!isset($booking['type']) || $booking['type'] !== 'airport') &&
        isset($route['outboundKm']) &&
        is_numeric($route['outboundKm']) &&
        is_finite((float) $route['outboundKm'])) {
        return (float) $route['outboundKm'] > 20
            ? 'outstation'
            : 'local';
    }
    if (!isset($places['pickup'], $places['destination']) ||
        $places['pickup']['city'] === '' || $places['destination']['city'] === '') {
        return null;
    }
    $pickupCity = hctNormalizeCity($places['pickup']['city']);
    $destinationCity = hctNormalizeCity($places['destination']['city']);
    if ($pickupCity === '' || $destinationCity === '') {
        return null;
    }
    return $pickupCity === $destinationCity
        ? 'local'
        : 'outstation';
}

function hctCalculateFare($pricing, $booking, $route, $tripType, $trip = array())
{
    hctValidatePricing($pricing);
    if (array_key_exists('isRoundTrip', $trip)) {
        if (!is_bool($trip['isRoundTrip'])) {
            throw new InvalidArgumentException('Round-trip selection must be a boolean value.');
        }
        $flagTripType = $trip['isRoundTrip'] ? 'round-trip' : 'one-way';
        if ($tripType !== $flagTripType) {
            throw new InvalidArgumentException('Round-trip selection does not match the selected trip type.');
        }
        $tripType = $flagTripType;
    }
    $validTypes = array('outstation', 'airport', 'local', 'rental');
    $type = isset($booking['type']) ? $booking['type'] : '';
    if (!in_array($type, $validTypes, true) || empty($pricing['bookingTypes'][$type])) {
        throw new InvalidArgumentException('Choose an enabled booking type.');
    }

    $outboundKm = isset($route['outboundKm']) ? $route['outboundKm'] : null;
    $returnKm = isset($route['returnKm']) ? $route['returnKm'] : 0;
    if (!is_numeric($outboundKm) || !is_numeric($returnKm)) {
        throw new InvalidArgumentException('A valid driving route is required.');
    }
    $outboundKm = (float) $outboundKm;
    $returnKm = (float) $returnKm;
    if (!is_finite($outboundKm) || !is_finite($returnKm) || $outboundKm <= 0 || $returnKm < 0) {
        throw new InvalidArgumentException('Route distance must be a positive number.');
    }
    if ($tripType === 'round-trip' && $returnKm <= 0) {
        throw new InvalidArgumentException('A return route is required for a round trip.');
    }
    if ($tripType !== 'one-way' && $tripType !== 'round-trip') {
        throw new InvalidArgumentException('Choose a valid trip type.');
    }

    $routeDistanceKm = $outboundKm + ($tripType === 'round-trip' ? $returnKm : 0);
    $tripMode = $tripType === 'round-trip' ? 'up_down' : 'one_way';
    if ($type === 'outstation' && isset($trip['tripMode'])) {
        $tripMode = $trip['tripMode'];
        if (!in_array($tripMode, array('one_way', 'only_drop', 'up_down'), true)
            || ($tripType === 'round-trip' && $tripMode !== 'up_down')
            || ($tripType === 'one-way' && $tripMode === 'up_down')) {
            throw new InvalidArgumentException('Outstation fare mode does not match the selected trip type.');
        }
    }
    $distanceKm = $type === 'outstation' && $tripType === 'one-way' && $tripMode === 'only_drop'
        ? $outboundKm * 2
        : $routeDistanceKm;
    $fare = array(
        'bookingType' => $type,
        'tripType' => $tripType,
        'tripMode' => $type === 'outstation' ? $tripMode : null,
        'routeDistanceKm' => round($routeDistanceKm, 2),
        'distanceKm' => round($distanceKm, 2),
        'includedKm' => 0,
        'additionalKm' => 0,
        'baseFare' => 0,
        'additionalKmRate' => 0,
        'additionalKmCharge' => 0,
        'totalFare' => null,
        'farePending' => false,
        'confirmationNotes' => array()
    );

    $vehicleId = isset($booking['vehicleId']) && is_string($booking['vehicleId']) ? $booking['vehicleId'] : '';
    if ($vehicleId === '' || !array_key_exists($vehicleId, $pricing['vehicles'])) {
        throw new InvalidArgumentException('Choose a valid vehicle.');
    }
    $vehicleName = $pricing['vehicles'][$vehicleId];
    $acOptions = $pricing['vehicleAcOptions'][$vehicleId];
    $acType = isset($booking['acType']) && is_string($booking['acType']) && $booking['acType'] !== ''
        ? $booking['acType']
        : (isset($trip['acType']) && is_string($trip['acType']) ? $trip['acType'] : '');
    if ($acType !== '' && !in_array($acType, $acOptions, true)) {
        throw new InvalidArgumentException('The selected AC option is not available for this vehicle.');
    }
    if ($type === 'outstation' && $acOptions && $acType === '') {
        throw new InvalidArgumentException('Choose AC or Non-AC for this vehicle.');
    }
    $fare['vehicleName'] = $vehicleName;
    $fare['acType'] = $acType !== '' ? $acType : null;
    if ($acType !== '') {
        $fare['vehicleName'] .= $acType === 'ac' ? ' A/c' : ' Non A/c';
    }

    if ($type === 'outstation') {
        $vehiclePricing = isset($pricing['outstation']['vehicles'][$vehicleId])
            ? $pricing['outstation']['vehicles'][$vehicleId]
            : null;
        if (!is_array($vehiclePricing)) {
            $fare['farePending'] = true;
            $fare['confirmationNotes'][] = 'Outstation pricing is not configured for ' . $vehicleName . '.';
            return $fare;
        }
        if (isset($vehiclePricing['status']) && $vehiclePricing['status'] === 'pending') {
            $fare['farePending'] = true;
            $fare['confirmationNotes'][] = $vehiclePricing['reason'];
            return $fare;
        }
        $pricingMode = $tripMode === 'one_way' ? 'only_drop' : $tripMode;
        $modePricing = isset($vehiclePricing[$pricingMode]) ? $vehiclePricing[$pricingMode] : null;
        if (!is_array($modePricing)) {
            $fare['farePending'] = true;
            $fare['confirmationNotes'][] = 'Outstation pricing is not configured for this trip mode.';
            return $fare;
        }
        if (isset($modePricing['status']) && $modePricing['status'] === 'pending') {
            $fare['farePending'] = true;
            $fare['confirmationNotes'][] = $modePricing['reason'];
            return $fare;
        }
        $outstationPackages = isset($pricing['outstation']['packageOptions'])
            ? $pricing['outstation']['packageOptions']
            : array();
        if (count($outstationPackages) > 0 && $acType !== '') {
            $selectedPackage = null;
            foreach ($outstationPackages as $packageOption) {
                if (isset($packageOption['pricesByVehicle'][$vehicleId]['enabled']) && !$packageOption['pricesByVehicle'][$vehicleId]['enabled']) {
                    continue;
                }
                if ($selectedPackage === null) {
                    $selectedPackage = $packageOption;
                    continue;
                }
                if ((float) $packageOption['kmLimit'] <= $distanceKm) {
                    $selectedPackage = $packageOption;
                }
            }
            if ($selectedPackage === null) {
                $fare['farePending'] = true;
                $fare['confirmationNotes'][] = 'Outstation package pricing is disabled for ' . $vehicleName . '.';
                return $fare;
            }
            $fare['calculationMode'] = 'outstation_package';
            $fare['packageHours'] = (int) $selectedPackage['hours'];
            $fare['packageKmLimit'] = (float) $selectedPackage['kmLimit'];
            $fare['includedKm'] = $fare['packageKmLimit'];
            $priceKey = $tripMode === 'up_down' ? 'roundTripPrice' : ($tripMode === 'only_drop' ? 'dropPrice' : 'oneWayPrice');
            $vehiclePackagePrices = isset($selectedPackage['pricesByVehicle'][$vehicleId])
                ? $selectedPackage['pricesByVehicle'][$vehicleId]
                : null;
            if (is_array($vehiclePackagePrices) && isset($vehiclePackagePrices['enabled']) && !$vehiclePackagePrices['enabled']) {
                $fare['farePending'] = true;
                $fare['confirmationNotes'][] = 'Outstation package pricing is disabled for ' . $vehicleName . '.';
                return $fare;
            }
            $selectedPackagePrices = is_array($vehiclePackagePrices) ? $vehiclePackagePrices : $selectedPackage;
            if ($priceKey === 'dropPrice' && !isset($selectedPackagePrices['dropPrice'])) $priceKey = 'oneWayPrice';
            $fare['baseFare'] = (float) $selectedPackagePrices[$priceKey][$acType];
            $packageExtraKmRate = $selectedPackagePrices['extraKmRate'];
            $fare['additionalKmRate'] = is_array($packageExtraKmRate)
                ? (float) $packageExtraKmRate[$acType]
                : (float) $packageExtraKmRate;
            $durationMinutes = isset($route['durationMinutes']) && is_numeric($route['durationMinutes'])
                ? max(0, (float)$route['durationMinutes'])
                : 0;
            $fare['additionalHours'] = max(0, (int)ceil($durationMinutes / 60) - $fare['packageHours']);
            $fare['additionalHourRate'] = (float)$selectedPackagePrices['extraHourRate'];
            $fare['additionalHourCharge'] = hctMoneyRound($fare['additionalHours'] * $fare['additionalHourRate']);
            $fare['additionalKm'] = round(max(0, $distanceKm - $fare['includedKm']), 3);
            $fare['additionalKmCharge'] = hctMoneyRound($fare['additionalKm'] * $fare['additionalKmRate']);
            $nightChargeRate = isset($selectedPackagePrices['nightCharge']) ? $selectedPackagePrices['nightCharge'] : null;
            $fare['totalFare'] = hctMoneyRound($fare['baseFare'] + $fare['additionalKmCharge'] + $fare['additionalHourCharge']);
            return hctAddOutstationNightCharge($fare, $pricing, $trip, $nightChargeRate);
        }
        if ($tripMode === 'up_down' && isset($modePricing['calculationMode']) && $modePricing['calculationMode'] === 'base_plus_per_km') {
            if ($acType === '' || !isset($modePricing['baseFare'][$acType], $modePricing['additionalKmRate'][$acType])) {
                $fare['farePending'] = true;
                $fare['confirmationNotes'][] = $acType === ''
                    ? 'AC/Non-AC availability and pricing are not confirmed for ' . $vehicleName . '.'
                    : 'The selected AC option has no confirmed Outstation rate.';
                return $fare;
            }
            $fare['calculationMode'] = 'base_plus_per_km';
            $fare['includedKm'] = (float) $modePricing['includedKm'];
            $fare['baseFare'] = (float) $modePricing['baseFare'][$acType];
            $fare['additionalKmRate'] = (float) $modePricing['additionalKmRate'][$acType];
            $fare['additionalKm'] = round(max(0, $distanceKm - $fare['includedKm']), 2);
            $fare['additionalKmCharge'] = hctMoneyRound($fare['additionalKm'] * $fare['additionalKmRate']);
            $fare['totalFare'] = $fare['additionalKmCharge'];
            return hctAddOutstationNightCharge($fare, $pricing, $trip);
        }
        if ($acType === '' || !isset($modePricing['perKmRate'][$acType])) {
            $fare['farePending'] = true;
            $fare['confirmationNotes'][] = $acType === ''
                ? 'AC/Non-AC availability and pricing are not confirmed for ' . $vehicleName . '.'
                : 'The selected AC option has no confirmed Outstation rate.';
            return $fare;
        }
        $fare['calculationMode'] = 'per_km';
        $fare['additionalKmRate'] = (float) $modePricing['perKmRate'][$acType];
        $fare['additionalKm'] = round($distanceKm, 2);
        $fare['additionalKmCharge'] = hctMoneyRound($fare['additionalKm'] * $fare['additionalKmRate']);
        $fare['totalFare'] = $fare['additionalKmCharge'];
        return hctAddOutstationNightCharge($fare, $pricing, $trip);
    } elseif ($type === 'local') {
        $fixedRoute = isset($trip['pickup'], $trip['destination']) && is_string($trip['pickup']) && is_string($trip['destination'])
            ? hctFindLocalFixedRoute($pricing, $trip['pickup'], $trip['destination'])
            : null;
        if ($fixedRoute !== null) {
            $fixedFare = $tripType === 'round-trip' ? (float) $fixedRoute['roundTripFare'] : (float) $fixedRoute['oneWayFare'];
            $fare['fixedRouteFare'] = true;
            $fare['fixedRouteId'] = $fixedRoute['id'];
            $fare['fixedRouteLabel'] = $fixedRoute['pickup'] . ' to ' . $fixedRoute['destination'];
            $fare['includedKm'] = $fare['distanceKm'];
            $fare['baseFare'] = $fixedFare;
            $fare['totalFare'] = hctMoneyRound($fixedFare);
            return $fare;
        }
        $vehicleRates = isset($pricing['local']['vehicleRates'][$vehicleId])
            ? $pricing['local']['vehicleRates'][$vehicleId]
            : null;
        if (is_array($vehicleRates)) {
            if ($acType === '' || !isset($vehicleRates['additionalKmRate'][$acType])) {
                $fare['farePending'] = true;
                $fare['confirmationNotes'][] = $acType === ''
                    ? 'Choose AC or Non-AC for this Local vehicle.'
                    : 'Local pricing is not configured for the selected AC option.';
                return $fare;
            }
            $fare['includedKm'] = (float) $vehicleRates['includedKm'];
            $baseFareByAcType = isset($vehicleRates['baseFareByAcType']) && is_array($vehicleRates['baseFareByAcType'])
                ? $vehicleRates['baseFareByAcType']
                : array();
            $fare['baseFare'] = isset($baseFareByAcType[$acType])
                ? (float) $baseFareByAcType[$acType]
                : (float) $vehicleRates['baseFare'];
            $fare['additionalKmRate'] = (float) $vehicleRates['additionalKmRate'][$acType];
            $fare['additionalKm'] = round(max(0, $fare['distanceKm'] - $fare['includedKm']), 2);
            $fare['additionalKmCharge'] = hctMoneyRound($fare['additionalKm'] * $fare['additionalKmRate']);
            $fare['oneWayFare'] = $tripType === 'round-trip' || $fare['distanceKm'] < 14.0 || $fare['distanceKm'] >= 20.0
                ? 0
                : (float) (isset($vehicleRates['oneWayFare']) ? $vehicleRates['oneWayFare'] : (isset($pricing['local']['oneWayFare']) ? $pricing['local']['oneWayFare'] : 0));
            $fare['totalFare'] = hctMoneyRound($fare['baseFare'] + $fare['additionalKmCharge'] + $fare['oneWayFare']);
            return $fare;
        }
        $fare['includedKm'] = (float) $pricing['local']['includedKm'];
        $fare['baseFare'] = (float) $pricing['local']['baseFare'];
        $fare['additionalKmRate'] = (float) $pricing['local']['additionalKmRate'];
    } elseif ($type === 'airport') {
        $fare['distanceKm'] = round($outboundKm * 2, 2);
        $airportBandsByVehicle = isset($pricing['airport']['vehicleBands'])
            ? $pricing['airport']['vehicleBands']
            : array();
        $airportBands = isset($airportBandsByVehicle[$vehicleId]) ? $airportBandsByVehicle[$vehicleId] : array();
        if (count($airportBands) > 0) {
            $targetBandKm = $fare['distanceKm'] <= 30 ? 30 : ($fare['distanceKm'] <= 60 ? 60 : 100);
            $airportBand = null;
            foreach ($airportBands as $band) {
                if ((int) $band['maximumKm'] === $targetBandKm) {
                    $airportBand = $band;
                    break;
                }
            }
            if ($airportBand === null) $airportBand = $airportBands[count($airportBands) - 1];
            $fare['includedKm'] = 0;
            $fare['baseFare'] = 0;
            $fare['additionalKmRate'] = (float) $airportBand['additionalKmRate'];
            $fare['additionalKm'] = $fare['distanceKm'];
            $fare['additionalKmCharge'] = hctMoneyRound($fare['additionalKm'] * $fare['additionalKmRate']);
            $fare['totalFare'] = $fare['additionalKmCharge'];
            return $fare;
        }
        $airportVehicleRates = isset($pricing['airport']['ratePerKmByVehicle'])
            ? $pricing['airport']['ratePerKmByVehicle']
            : array();
        $fare['additionalKmRate'] = isset($airportVehicleRates[$vehicleId])
            ? (float) $airportVehicleRates[$vehicleId]
            : (float) $pricing['airport']['ratePerKm'];
        $fare['additionalKm'] = $fare['distanceKm'];
        $fare['additionalKmCharge'] = hctMoneyRound($fare['distanceKm'] * $fare['additionalKmRate']);
        $fare['totalFare'] = $fare['additionalKmCharge'];
        return $fare;    } else {
        $optionId = isset($booking['rentalOption']) ? $booking['rentalOption'] : '';
        $hoursValue = isset($booking['rentalHours']) ? $booking['rentalHours'] : null;
        $hours = is_scalar($hoursValue) ? filter_var($hoursValue, FILTER_VALIDATE_INT) : false;
        if (!is_string($optionId) || trim($optionId) === '') {
            throw new InvalidArgumentException('Choose a rental price option.');
        }
        if ($hours === false || $hours < 1 || $hours > 24) {
            throw new InvalidArgumentException('Choose a valid rental package duration.');
        }
        $selectedOption = null;
        foreach ($pricing['rental']['priceOptions'] as $option) {
            if ($option['id'] === $optionId) {
                $selectedOption = $option;
                break;
            }
        }
        if ($selectedOption === null) {
            throw new InvalidArgumentException('The selected rental price option is unavailable.');
        }
        $package = null;
        foreach ($selectedOption['packages'] as $candidate) {
            if ((int) $candidate['hours'] === $hours) {
                $package = $candidate;
                break;
            }
        }
        if ($package === null) {
            throw new InvalidArgumentException('The selected rental package is unavailable.');
        }
        $rentalAcType = $acType !== '' ? $acType : 'ac';
        $packagePrice = isset($package['priceByAcType'][$rentalAcType])
            ? $package['priceByAcType'][$rentalAcType]
            : (isset($package['price']) ? $package['price'] : null);
        if (!is_numeric($packagePrice)) {
            throw new InvalidArgumentException('The selected rental AC/Non-AC price is unavailable.');
        }
        $fare['vehicleName'] = $vehicleName . ($rentalAcType === 'ac' ? ' A/c' : ' Non A/c');
        $fare['rentalOption'] = $optionId;
        $fare['rentalHours'] = $hours;
        $fare['includedKm'] = (float) $package['includedKm'];
        $fare['acType'] = $rentalAcType;
        $fare['baseFare'] = (float) $packagePrice;
        $fare['additionalKm'] = round(max(0, $fare['distanceKm'] - $fare['includedKm']), 2);
        if (isset($pricing['rental']['additionalKmRate']) && is_numeric($pricing['rental']['additionalKmRate'])) {
            $fare['additionalKmRate'] = (float) $pricing['rental']['additionalKmRate'];
            $fare['additionalKmCharge'] = hctMoneyRound($fare['additionalKm'] * $fare['additionalKmRate']);
        }
        $fare['totalFare'] = $fare['additionalKmCharge'];
        return $fare;
    }

    $fare['additionalKm'] = round(max(0, $fare['distanceKm'] - $fare['includedKm']), 2);
    $fare['additionalKmCharge'] = hctMoneyRound($fare['additionalKm'] * $fare['additionalKmRate']);
    if ($type === 'local') {
        $fare['oneWayFare'] = $tripType === 'round-trip' || $fare['distanceKm'] < 14.0 || $fare['distanceKm'] >= 20.0 ? 0 : (float) (isset($pricing['local']['oneWayFare']) ? $pricing['local']['oneWayFare'] : 0);
    }
    $fare['totalFare'] = hctMoneyRound($fare['baseFare'] + $fare['additionalKmCharge'] + (isset($fare['oneWayFare']) ? $fare['oneWayFare'] : 0));
    return $fare;
}
