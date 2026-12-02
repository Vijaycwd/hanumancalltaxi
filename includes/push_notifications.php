<?php

function hctPushPublicKey()
{
    return hctEnv('HCT_VAPID_PUBLIC_KEY');
}

function hctPushIsConfigured()
{
    return hctPushPublicKey() !== '' && hctEnv('HCT_VAPID_PRIVATE_KEY') !== '' && hctEnv('HCT_VAPID_SUBJECT') !== '';
}

function hctSendAdminPush($payload, $customerId = null)
{
    if (!hctPushIsConfigured()) {
        error_log('Admin push notification skipped: VAPID keys are not configured.');
        return 0;
    }

    $autoload = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';
    if (!is_file($autoload)) {
        error_log('Admin push notification skipped: run composer install to load the Web Push library.');
        return 0;
    }
    require_once $autoload;

    try {
        $adminMobiles = hctAdminMobiles();
        if (!$adminMobiles) return 0;
        $sql = 'SELECT s.id, s.customer_id, s.endpoint_hash, s.subscription_json FROM admin_push_subscriptions s JOIN customers c ON c.id = s.customer_id WHERE c.is_blocked = 0 AND c.mobile IN (' . implode(',', array_fill(0, count($adminMobiles), '?')) . ')';
        $parameters = $adminMobiles;
        if ($customerId !== null) {
            $sql .= ' AND s.customer_id = ?';
            $parameters[] = (int)$customerId;
        }
        $sql .= ' ORDER BY s.id';
        $statement = hctDb()->prepare($sql);
        $statement->execute($parameters);
        $subscriptions = $statement->fetchAll();
        if (!$subscriptions) return 0;

        $webPush = new \Minishlink\WebPush\WebPush(array(
            'VAPID' => array(
                'subject' => hctEnv('HCT_VAPID_SUBJECT'),
                'publicKey' => hctEnv('HCT_VAPID_PUBLIC_KEY'),
                'privateKey' => hctEnv('HCT_VAPID_PRIVATE_KEY')
            )
        ), array('TTL' => 86400, 'urgency' => 'high'));

        $subscriptionByEndpoint = array();
        foreach ($subscriptions as $row) {
            $subscriptionData = json_decode($row['subscription_json'], true);
            if (!is_array($subscriptionData) || empty($subscriptionData['endpoint'])) continue;
            $endpointHash = hash('sha256', $subscriptionData['endpoint']);
            $webPush->queueNotification(\Minishlink\WebPush\Subscription::create($subscriptionData), json_encode($payload));
            $subscriptionByEndpoint[$endpointHash] = $row;
        }

        $sent = 0;
        foreach ($webPush->flush() as $report) {
            $endpoint = $report->getEndpoint();
            $endpointHash = hash('sha256', $endpoint);
            if ($report->isSuccess()) {
                $sent++;
            } elseif ($report->isSubscriptionExpired() && isset($subscriptionByEndpoint[$endpointHash])) {
                $delete = hctDb()->prepare('DELETE FROM admin_push_subscriptions WHERE id = ?');
                $delete->execute(array((int)$subscriptionByEndpoint[$endpointHash]['id']));
            } else {
                error_log('Admin push delivery failed: ' . $report->getReason());
            }
        }
        return $sent;
    } catch (Throwable $exception) {
        error_log('Admin push notification failed: ' . $exception->getMessage());
        return 0;
    }
}

function hctNotifyAdminsOfBooking($bookingId, $quote, $request)
{
    $trip = isset($request['trip']) && is_array($request['trip']) ? $request['trip'] : array();
    $customer = isset($request['customer']) && is_array($request['customer']) ? $request['customer'] : array();
    $booking = isset($request['booking']) && is_array($request['booking']) ? $request['booking'] : array();
    $name = isset($customer['name']) && is_string($customer['name']) ? trim($customer['name']) : 'Customer';
    $pickup = isset($trip['pickup']) && is_string($trip['pickup']) ? trim($trip['pickup']) : '';
    $destination = isset($trip['destination']) && is_string($trip['destination']) ? trim($trip['destination']) : '';
    $vehicle = isset($quote['vehicleName']) && is_string($quote['vehicleName']) ? $quote['vehicleName'] : '';
    $departure = trim((isset($trip['departureDate']) ? $trip['departureDate'] : '') . ' ' . (isset($trip['departureTime']) ? $trip['departureTime'] : ''));
    $fare = isset($quote['totalFare']) && is_numeric($quote['totalFare']) ? '₹' . number_format((float)$quote['totalFare'], 0) : 'Fare pending';
    $body = $name . ': ' . $pickup . ' → ' . $destination;
    if ($vehicle !== '') $body .= ' · ' . $vehicle;
    if ($departure !== '') $body .= ' · ' . $departure;
    $body .= ' · ' . $fare;

    hctSendAdminPush(array(
        'title' => 'New cab booking ' . $bookingId,
        'body' => $body,
        'tag' => 'booking-' . preg_replace('/[^a-zA-Z0-9_-]/', '', $bookingId),
        'url' => 'admin.php'
    ));
}
