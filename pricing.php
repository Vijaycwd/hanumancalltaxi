<?php



header('Content-Type: application/json; charset=utf-8');

header('Cache-Control: no-store');



function hctRespond($status, $body)

{

    http_response_code($status);

    echo json_encode($body);

    exit;

}



$pricingPath = __DIR__ . DIRECTORY_SEPARATOR . 'fare-pricing.json';

$pricingJson = file_get_contents($pricingPath);

if ($pricingJson === false) {

    hctRespond(500, array('error' => 'Pricing configuration could not be read.'));

}



$pricing = json_decode($pricingJson, true);

if (!is_array($pricing) || json_last_error() !== JSON_ERROR_NONE) {

    hctRespond(500, array('error' => 'Pricing configuration is invalid.'));

}



require_once __DIR__ . DIRECTORY_SEPARATOR . 'fare-calculator.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'pricing_sync.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'local_trip_settings.php';
hctSyncPricingWithDb($pricing);

// Keep booking vehicle IDs aligned with the existing database-to-frontend map.

$pricing['cabAvailability'] = [];

try {

    $availabilityDb = getDbConnection();

    $frontendCabMap = hctGetDbToFrontendMap();

    $availabilityRows = $availabilityDb->query('SELECT trip_type, cab_key, is_available FROM trip_cab_availability');

    while ($availability = $availabilityRows->fetch_assoc()) {

        if (!isset($frontendCabMap[$availability['cab_key']])) continue;

        $tripKey = $availability['trip_type'];

        $pricing['cabAvailability'][$tripKey][$frontendCabMap[$availability['cab_key']]] = (bool)$availability['is_available'];

    }

} catch (Throwable $e) {

    // Before the optional migration is applied, preserve the existing all-cabs behavior.

}

try {

    hctValidatePricing($pricing);

} catch (InvalidArgumentException $exception) {

    error_log('Fare pricing configuration is invalid: ' . $exception->getMessage());

    hctRespond(500, array('error' => 'Pricing configuration is invalid. Please contact the site administrator.'));

}



try {
    $pricing['localTripServiceSettings'] = hctGetLocalTripSettings(getDbConnection());
} catch (Throwable $e) {
    $pricing['localTripServiceSettings'] = hctDefaultLocalTripSettings();
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {

    hctRespond(200, $pricing);

}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {

    header('Allow: GET, POST');

    hctRespond(405, array('error' => 'Use GET to load pricing or POST to calculate a fare.'));

}



require_once __DIR__ . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'account.php';

require_once __DIR__ . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'push_notifications.php';

hctStartSession();

try {

    hctRequireCsrf();

    $currentUser = hctCurrentUser();

} catch (HctApiException $exception) {

    hctRespond($exception->getStatus(), array('error' => $exception->getMessage()));

}



$requestJson = file_get_contents('php://input');

if ($requestJson === false || strlen($requestJson) > 32768) {

    hctRespond(413, array('error' => 'Booking request is too large.'));

}

$request = json_decode($requestJson, true);

if (!is_array($request) || json_last_error() !== JSON_ERROR_NONE) {

    hctRespond(400, array('error' => 'Send a valid JSON booking request.'));

}



$trip = isset($request['trip']) && is_array($request['trip']) ? $request['trip'] : array();

$booking = isset($request['booking']) && is_array($request['booking']) ? $request['booking'] : array();

$route = isset($request['route']) && is_array($request['route']) ? $request['route'] : array();

$customer = isset($request['customer']) && is_array($request['customer']) ? $request['customer'] : array();



foreach (array('pickup', 'destination') as $locationField) {

    if ($locationField === 'destination' && isset($booking['type']) && $booking['type'] === 'rental') {

        if (!isset($trip['destination']) || !is_string($trip['destination']) || trim($trip['destination']) === '') {

            $trip['destination'] = 'To be confirmed (rental)';

        }

        continue;

    }

    if (!isset($trip[$locationField]) || !is_string($trip[$locationField]) || trim($trip[$locationField]) === '' || strlen($trip[$locationField]) > 300) {

        hctRespond(422, array('error' => 'Enter valid pickup and destination locations.'));

    }

}

if ((!isset($booking['type']) || $booking['type'] !== 'rental') && strcasecmp(trim($trip['pickup']), trim($trip['destination'])) === 0) {

    hctRespond(422, array('error' => 'Pickup and destination must be different.'));

}

if (!isset($trip['serviceType']) || $trip['serviceType'] !== (isset($booking['type']) ? $booking['type'] : '')) {

    hctRespond(422, array('error' => 'Booking type details do not match.'));

}

$hasRoundTripFlag = array_key_exists('isRoundTrip', $trip);

if ($hasRoundTripFlag && !is_bool($trip['isRoundTrip'])) {

    hctRespond(422, array('error' => 'Round-trip selection must be a boolean value.'));

}

if ($hasRoundTripFlag) {

    $flagTripType = $trip['isRoundTrip'] ? 'round-trip' : 'one-way';

    if (isset($trip['tripType']) && $trip['tripType'] !== $flagTripType) {

        hctRespond(422, array('error' => 'Round-trip selection does not match the selected trip type.'));

    }

    $trip['tripType'] = $flagTripType;

}

if (!isset($trip['tripType']) || !in_array($trip['tripType'], array('one-way', 'round-trip'), true)) {

    hctRespond(422, array('error' => 'Choose a valid trip type.'));

}

if ($trip['serviceType'] === 'outstation') {

    $tripMode = isset($trip['tripMode']) && $trip['tripMode'] !== '' ? $trip['tripMode'] : ($trip['tripType'] === 'round-trip' ? 'up_down' : 'one_way');

    if (!in_array($tripMode, array('one_way', 'only_drop', 'up_down'), true)

        || ($trip['tripType'] === 'round-trip' && $tripMode !== 'up_down')

        || ($trip['tripType'] === 'one-way' && $tripMode === 'up_down')) {

        hctRespond(422, array('error' => 'Choose a valid outstation fare mode.'));

    }

    $trip['tripMode'] = $tripMode;

    if ((!isset($booking['acType']) || $booking['acType'] === '') && isset($trip['acType']) && is_string($trip['acType'])) {

        $booking['acType'] = $trip['acType'];

    }

}

$locationDetection = isset($trip['locationDetection']) && is_array($trip['locationDetection'])

    ? $trip['locationDetection']

    : array();

$detectedType = hctDetectTripType($locationDetection, $booking, $pricing, $route);

if ($trip['serviceType'] !== 'rental' && $detectedType !== null && $detectedType !== $trip['serviceType']) {

    hctRespond(422, array('error' => 'The selected trip type does not match the selected locations. Please review your locations and trip type.'));

}

if ($detectedType === null && (!isset($locationDetection['manualConfirmation']) || $locationDetection['manualConfirmation'] !== true)) {

    hctRespond(422, array('error' => 'Please choose locations from the suggestions or confirm the trip type.'));

}

if (!isset($trip['passengers']) || !is_scalar($trip['passengers']) || filter_var($trip['passengers'], FILTER_VALIDATE_INT) === false || (int) $trip['passengers'] < 1 || (int) $trip['passengers'] > 6) {

    hctRespond(422, array('error' => 'Choose a valid passenger count.'));

}

if (!isset($request['confirm']) || $request['confirm'] !== true) {

    hctRespond(422, array('error' => 'Confirm the booking details before requesting a fare.'));

}

if (!isset($booking['vehicleId']) || !is_string($booking['vehicleId']) || !array_key_exists($booking['vehicleId'], $pricing['vehicles'])) {

    hctRespond(422, array('error' => 'Choose a valid vehicle.'));

}

$vehicleId = $booking['vehicleId'];

if ($pricing['vehicleSeats'][$vehicleId] !== null && (int) $trip['passengers'] > (int) $pricing['vehicleSeats'][$vehicleId]) {

    hctRespond(422, array('error' => 'The selected vehicle does not have enough seats.'));

}



$indiaTimeZone = new DateTimeZone('Asia/Kolkata');

$bookingMode = isset($trip['bookingMode']) && is_string($trip['bookingMode']) ? $trip['bookingMode'] : 'later';

if (!in_array($bookingMode, array('now', 'later'), true)) {

    hctRespond(422, array('error' => 'Choose whether to book now or later.'));

}

if ($bookingMode === 'now') {

    $departureDateTime = new DateTime('now', $indiaTimeZone);

    $trip['departureDate'] = $departureDateTime->format('d-m-Y');

    $trip['departureTime'] = $departureDateTime->format('h:i A');

} else {

    $hasDeparture = isset($trip['departureDate'], $trip['departureTime']) && is_string($trip['departureDate']) && is_string($trip['departureTime']);

    $departureDateTime = $hasDeparture

        ? DateTime::createFromFormat('!d-m-Y h:i A', $trip['departureDate'] . ' ' . $trip['departureTime'], $indiaTimeZone)

        : false;

    $dateErrors = DateTime::getLastErrors();

    if (!$departureDateTime || ($dateErrors !== false && ($dateErrors['warning_count'] || $dateErrors['error_count']))) {

        hctRespond(422, array('error' => 'Choose a valid departure date and time.'));

    }

    if ($departureDateTime <= new DateTime('now', $indiaTimeZone)) {

        hctRespond(422, array('error' => 'Departure must be in the future.'));

    }

}

if ($trip['tripType'] === 'round-trip') {

    if (isset($trip['returnDateTime']) && !is_string($trip['returnDateTime'])) {

        hctRespond(422, array('error' => 'Choose a valid return date and time after departure.'));

    }

    $returnDateTimeValue = isset($trip['returnDateTime']) ? $trip['returnDateTime'] : '';

    if ($returnDateTimeValue !== '') {

        if (!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $returnDateTimeValue)) {

            hctRespond(422, array('error' => 'Choose a valid return date and time after departure.'));

        }

        $returnDateTimeInput = str_replace('T', ' ', $returnDateTimeValue);

    } elseif (isset($trip['returnDate'], $trip['returnTime'])

        && is_string($trip['returnDate'])

        && is_string($trip['returnTime'])

        && $trip['returnDate'] !== ''

        && $trip['returnTime'] !== '') {

        $returnDateTimeInput = $trip['returnDate'] . ' ' . $trip['returnTime'];

    } else {

        $returnDateTimeInput = '';

    }

    if ($returnDateTimeInput !== '') {

        $returnDateTime = DateTime::createFromFormat('!d-m-Y h:i A', $returnDateTimeInput, $indiaTimeZone);

        $returnErrors = DateTime::getLastErrors();

        if (!$returnDateTime || ($returnErrors !== false && ($returnErrors['warning_count'] || $returnErrors['error_count'])) || $returnDateTime <= $departureDateTime) {

            hctRespond(422, array('error' => 'Choose a valid return date and time after departure.'));

        }

        if (isset($trip['returnDate'], $trip['returnTime'])

            && ($trip['returnDate'] !== '' || $trip['returnTime'] !== '')

            && ($trip['returnDate'] !== $returnDateTime->format('d-m-Y')

                || $trip['returnTime'] !== $returnDateTime->format('h:i A'))) {

            hctRespond(422, array('error' => 'Return date and time values do not match.'));

        }

        $trip['returnDate'] = $returnDateTime->format('d-m-Y');

        $trip['returnTime'] = $returnDateTime->format('h:i A');

        $trip['returnDateTime'] = $returnDateTime->format('d-m-Y\Th:i A');

    } else {

        $trip['returnDate'] = '';

        $trip['returnTime'] = '';

        $trip['returnDateTime'] = '';

    }

} else {

    $trip['returnDate'] = '';

    $trip['returnTime'] = '';

    $trip['returnDateTime'] = '';

}

$request['trip'] = $trip;

$request['booking'] = $booking;



try {

    $fare = null;

    $hasRoute = isset($route['outboundKm']) && is_numeric($route['outboundKm']) && (float) $route['outboundKm'] > 0;

    if ($hasRoute) {

        $fare = hctCalculateFare(

            $pricing,

            $booking,

            $route,

            isset($trip['tripType']) ? $trip['tripType'] : '',

            $trip

        );

    } else {

        hctCalculateFare(

            $pricing,

            $booking,

            array(

                'outboundKm' => 1,

                'returnKm' => isset($trip['tripType']) && $trip['tripType'] === 'round-trip' ? 1 : 0

            ),

            isset($trip['tripType']) ? $trip['tripType'] : '',

            $trip

        );

    }

    $storedQuote = $fare;

    if ($storedQuote === null) {

        $storedQuote = array(

            'totalFare' => null,

            'vehicleName' => $booking['type'] === 'rental'

                ? $pricing['rental']['vehicleCategory']

                : $pricing['vehicles'][$booking['vehicleId']]

        );

    }

    $savedBooking = hctStoreBooking($currentUser, $request, $storedQuote, $pricing);

    hctNotifyAdminsOfBooking($savedBooking['bookingId'], $storedQuote, $request);

    hctRespond(200, array(

        'quote' => $fare,

        'bookingId' => $savedBooking['bookingId'],

        'trip' => $trip,

        'customer' => array(

            'name' => $currentUser['name'],

            'mobile' => $currentUser['mobile'],

            'email' => $currentUser['email']

        )

    ));

} catch (InvalidArgumentException $exception) {

    hctRespond(422, array('error' => $exception->getMessage()));

} catch (HctApiException $exception) {

    hctRespond($exception->getStatus(), array('error' => $exception->getMessage()));

} catch (PDOException $exception) {

    error_log('Booking could not be saved: ' . $exception->getMessage());

    hctRespond(500, array('error' => 'We could not save your booking. Please try again or contact us.'));

} catch (Throwable $exception) {

    error_log('Fare calculation or booking save failed: ' . $exception->getMessage());

    hctRespond(500, array('error' => 'We could not complete your booking. Please try again or contact us.'));

}

