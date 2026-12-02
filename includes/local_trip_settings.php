<?php

function hctDefaultLocalTripSettings()
{
    return [
        'branchName' => 'Katpadi Branch',
        'branchAddress' => 'Katpadi, Vellore, Tamil Nadu, India',
        'latitude' => 12.9698,
        'longitude' => 79.1455,
        'maxRadiusKm' => 6.0,
        'radiusEnabled' => true,
        'callNumber' => '0416 2999 669',
        'whatsappNumber' => '919113052636'
    ];
}

function hctGetLocalTripSettings($db)
{
    $settings = hctDefaultLocalTripSettings();
    try {
        $result = $db->query('SELECT branch_name, branch_address, latitude, longitude, max_radius_km, radius_enabled, call_number, whatsapp_number FROM local_trip_service_settings WHERE id = 1');
        $row = $result->fetch_assoc();
        if ($row) {
            $settings = [
                'branchName' => (string)$row['branch_name'],
                'branchAddress' => (string)$row['branch_address'],
                'latitude' => (float)$row['latitude'],
                'longitude' => (float)$row['longitude'],
                'maxRadiusKm' => (float)$row['max_radius_km'],
                'radiusEnabled' => (bool)$row['radius_enabled'],
                'callNumber' => (string)$row['call_number'],
                'whatsappNumber' => (string)$row['whatsapp_number']
            ];
        }
    } catch (Throwable $exception) {
        // Use the Katpadi defaults until the settings migration is applied.
    }
    return $settings;
}
