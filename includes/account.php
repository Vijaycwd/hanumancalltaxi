<?php

class HctApiException extends RuntimeException
{
    private $status;
    private $details;

    public function __construct($status, $message, $details = array())
    {
        parent::__construct($message);
        $this->status = $status;
        $this->details = $details;
    }

    public function getStatus()
    {
        return $this->status;
    }

    public function getDetails()
    {
        return $this->details;
    }
}

function hctEnv($name, $required = false)
{
    $value = getenv($name);
    if ($value === false || $value === '') {
        if ($required) {
            throw new RuntimeException($name . ' is not configured.');
        }
        return '';
    }
    return $value;
}

function hctDb()
{
    static $db;
    if ($db instanceof PDO) {
        return $db;
    }

    require_once __DIR__ . DIRECTORY_SEPARATOR . 'config.php';
    $configuredDsn = getenv('HCT_DB_DSN');
    $dsn = $configuredDsn !== false && $configuredDsn !== ''
        ? $configuredDsn
        : 'mysql:host=' . HCT_DB_HOST . ';port=' . HCT_DB_PORT . ';dbname=' . HCT_DB_NAME . ';charset=' . HCT_DB_CHARSET;
    $configuredUser = getenv('HCT_DB_USER');
    $user = $configuredUser !== false && $configuredUser !== '' ? $configuredUser : HCT_DB_USER;
    $configuredPassword = getenv('HCT_DB_PASSWORD');
    $password = $configuredPassword !== false ? $configuredPassword : HCT_DB_PASS;
    $db = new PDO($dsn, $user, $password, array(
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
    ));
    return $db;
}

function hctStartSession()
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        if (!isset($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return;
    }

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_set_cookie_params(array(
        'lifetime' => 0,
        'path' => '/',
        'secure' => (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off') || (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443),
        'httponly' => true,
        'samesite' => 'Strict'
    ));
    session_start();
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
}

function hctJsonResponse($status, $body)
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, private');
    echo json_encode($body);
    exit;
}

function hctRequestJson()
{
    $raw = file_get_contents('php://input');
    if ($raw === false || strlen($raw) > 32768) {
        throw new HctApiException(413, 'The request is too large.');
    }
    $request = json_decode($raw, true);
    if (!is_array($request) || json_last_error() !== JSON_ERROR_NONE) {
        throw new HctApiException(400, 'Send a valid JSON request.');
    }
    return $request;
}

function hctRequireCsrf()
{
    $token = isset($_SERVER['HTTP_X_CSRF_TOKEN']) ? $_SERVER['HTTP_X_CSRF_TOKEN'] : '';
    if (!isset($_SESSION['csrf_token']) || $token === '' || !hash_equals($_SESSION['csrf_token'], $token)) {
        throw new HctApiException(403, 'Your session expired. Refresh the page and try again.');
    }
}

function hctCsrfToken()
{
    return $_SESSION['csrf_token'];
}

function hctCurrentUser($required = true)
{
    if (!isset($_SESSION['user_id'])) {
        if ($required) {
            throw new HctApiException(401, 'Please sign in to continue.');
        }
        return null;
    }

    $statement = hctDb()->prepare('SELECT id, name, mobile, email, is_blocked FROM customers WHERE id = ?');
    $statement->execute(array((int) $_SESSION['user_id']));
    $user = $statement->fetch();
    if (!$user || (int) $user['is_blocked'] === 1) {
        $_SESSION = array();
        session_regenerate_id(true);
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        if ($required) {
            throw new HctApiException(403, 'This account is unavailable. Contact the taxi service for help.');
        }
        return null;
    }
    return $user;
}

function hctAdminMobiles()
{
    $value = hctEnv('HCT_ADMIN_MOBILES');
    if ($value === '') {
        return array();
    }
    $mobiles = array_map('trim', explode(',', $value));
    return array_values(array_filter($mobiles, 'hctValidMobile'));
}

function hctValidMobile($mobile)
{
    return is_string($mobile) && preg_match('/^\+[1-9][0-9]{6,14}$/', $mobile) === 1;
}

function hctIsAdmin($user)
{
    return in_array($user['mobile'], hctAdminMobiles(), true);
}

function hctRequireAdmin($user)
{
    if (!hctIsAdmin($user)) {
        throw new HctApiException(403, 'Administrator access is required.');
    }
}

function hctBookingId()
{
    return 'HCT-' . gmdate('Ymd') . '-' . strtoupper(bin2hex(random_bytes(4)));
}

function hctBookingStatusTransitionAllowed($currentStatus, $nextStatus)
{
    if ($currentStatus === $nextStatus) {
        return true;
    }

    $transitions = array(
        'pending' => array('confirmed', 'in_progress', 'cancelled'),
        'confirmed' => array('in_progress', 'cancelled'),
        'in_progress' => array('completed'),
        'completed' => array(),
        'cancelled' => array()
    );
    return isset($transitions[$currentStatus]) && in_array($nextStatus, $transitions[$currentStatus], true);
}

function hctStoreBooking($user, $request, $quote, $pricing)
{
    $trip = $request['trip'];
    $booking = $request['booking'];
    $route = isset($request['route']) && is_array($request['route']) ? $request['route'] : array();
    $customer = isset($request['customer']) && is_array($request['customer']) ? $request['customer'] : array();
    $notes = isset($customer['notes']) && is_string($customer['notes']) ? trim($customer['notes']) : '';
    $whatsapp = isset($customer['whatsapp']) && is_string($customer['whatsapp']) ? trim($customer['whatsapp']) : '';
    if (strlen($notes) > 1000 || strlen($whatsapp) > 30) {
        throw new HctApiException(422, 'The special request or WhatsApp number is too long.');
    }
    if ($whatsapp !== '' && !preg_match('/^\+?[0-9 ()-]{7,30}$/', $whatsapp)) {
        throw new HctApiException(422, 'Enter a valid WhatsApp number.');
    }

    $timezone = new DateTimeZone('Asia/Kolkata');
    $departure = DateTime::createFromFormat('!d-m-Y h:i A', $trip['departureDate'] . ' ' . $trip['departureTime'], $timezone);
    $return = null;
    if (isset($trip['tripType']) && $trip['tripType'] === 'round-trip') {
        $returnDate = isset($trip['returnDate']) && is_string($trip['returnDate']) ? $trip['returnDate'] : '';
        $returnTime = isset($trip['returnTime']) && is_string($trip['returnTime']) ? $trip['returnTime'] : '';
        if ($returnDate !== '' && $returnTime !== '') {
            $return = DateTime::createFromFormat('!d-m-Y h:i A', $returnDate . ' ' . $returnTime, $timezone);
        } elseif ($returnDate !== '' || $returnTime !== '') {
            $return = false;
        }
    }
    if (!$departure || ($return === false)) {
        throw new HctApiException(422, 'Choose a valid trip date and time.');
    }
    $departure->setTimezone(new DateTimeZone('UTC'));
    if ($return instanceof DateTime) {
        $return->setTimezone(new DateTimeZone('UTC'));
    }

    $routeDistance = isset($route['distanceKm']) && is_numeric($route['distanceKm']) ? (float) $route['distanceKm'] : null;
    $outboundKm = isset($route['outboundKm']) && is_numeric($route['outboundKm']) ? (float) $route['outboundKm'] : null;
    $returnKm = isset($route['returnKm']) && is_numeric($route['returnKm']) ? (float) $route['returnKm'] : null;
    $fare = is_array($quote) && isset($quote['totalFare']) && is_numeric($quote['totalFare']) ? $quote['totalFare'] : null;
    $vehicleId = isset($booking['vehicleId']) && is_string($booking['vehicleId']) ? $booking['vehicleId'] : '';
    $vehicleName = is_array($quote) && isset($quote['vehicleName']) ? $quote['vehicleName'] : '';
    $rentalHours = isset($booking['rentalHours']) && is_numeric($booking['rentalHours']) ? (int) $booking['rentalHours'] : null;
    $outstationPackageHours = isset($quote['packageHours']) && isset($booking['type']) && $booking['type'] === 'outstation'
        ? (int) $quote['packageHours']
        : null;
    if (isset($booking['type']) && $booking['type'] === 'rental'
        && ($vehicleId === '' || !array_key_exists($vehicleId, $pricing['vehicles']))) {
        throw new HctApiException(422, 'Choose a valid rental cab.');
    }

    $db = hctDb();
    $db->beginTransaction();
    try {
        $check = $db->prepare('SELECT is_blocked FROM customers WHERE id = ? FOR UPDATE');
        $check->execute(array((int) $user['id']));
        $account = $check->fetch();
        if (!$account || (int) $account['is_blocked'] === 1) {
            throw new HctApiException(403, 'This account is unavailable. Contact the taxi service for help.');
        }

        $bookingId = hctBookingId();
        // The live pricing database stores cab models, not individual available vehicles.
        // Save the selected model on the booking and leave cab_id empty until dispatch assigns one.
        $cabId = null;

        $statement = $db->prepare(
            'INSERT INTO bookings (booking_id, customer_id, cab_id, pickup, destination, departure_at, return_at, service_type, trip_type, trip_mode, passengers, vehicle_id, vehicle_name, ac_type, rental_hours, outstation_package_hours, route_distance_km, outbound_km, return_km, fare, fare_pending, status, whatsapp, notes, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP())'
        );
        $statement->execute(array(
            $bookingId,
            (int) $user['id'],
            $cabId,
            trim($trip['pickup']),
            trim($trip['destination']),
            $departure->format('Y-m-d H:i:s'),
            $return instanceof DateTime ? $return->format('Y-m-d H:i:s') : null,
            $booking['type'],
            isset($trip['tripType']) ? $trip['tripType'] : 'one-way',
            isset($trip['tripMode']) && is_string($trip['tripMode']) && $trip['tripMode'] !== '' ? $trip['tripMode'] : null,
            (int) $trip['passengers'],
            $vehicleId,
            $vehicleName,
            isset($booking['acType']) && $booking['acType'] !== '' ? $booking['acType'] : null,
            $rentalHours,
            $outstationPackageHours,
            $routeDistance,
            $outboundKm,
            $returnKm,
            $fare,
            $fare === null ? 1 : 0,
            'pending',
            $whatsapp === '' ? null : $whatsapp,
            $notes === '' ? null : $notes
        ));
        $db->commit();
        return array('bookingId' => $bookingId);
    } catch (Throwable $exception) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $exception;
    }
}
