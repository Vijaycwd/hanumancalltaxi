<?php
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/local_trip_settings.php';
requireAdminLogin();

$db = getDbConnection();
$admin = getCurrentAdmin();
$csrfToken = getCsrfToken();
$settings = hctDefaultLocalTripSettings();
$error = '';
$saved = isset($_GET['saved']);
$schemaReady = true;
$embedded = isset($_GET['embedded']) && (string)$_GET['embedded'] === '1';

try {
    $db->query('SELECT id FROM local_trip_service_settings WHERE id = 1')->free();
} catch (Throwable $exception) {
    $schemaReady = false;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $settings = [
        'branchName' => trim((string)($_POST['branch_name'] ?? '')),
        'branchAddress' => trim((string)($_POST['branch_address'] ?? '')),
        'latitude' => trim((string)($_POST['latitude'] ?? '')),
        'longitude' => trim((string)($_POST['longitude'] ?? '')),
        'maxRadiusKm' => trim((string)($_POST['max_radius_km'] ?? '')),
        'radiusEnabled' => isset($_POST['radius_enabled']),
        'callNumber' => trim((string)($_POST['call_number'] ?? '')),
        'whatsappNumber' => trim((string)($_POST['whatsapp_number'] ?? ''))
    ];

    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        $error = 'Security token validation failed. Refresh and try again.';
    } elseif (!$schemaReady) {
        $error = 'Apply database/migrations/20261129_local_trip_service_radius.sql before saving these settings.';
    } elseif ($settings['branchName'] === '' || strlen($settings['branchName']) > 120
        || $settings['branchAddress'] === '' || strlen($settings['branchAddress']) > 255) {
        $error = 'Enter a branch name and address within the allowed length.';
    } elseif (!is_numeric($settings['latitude']) || (float)$settings['latitude'] < -90 || (float)$settings['latitude'] > 90
        || !is_numeric($settings['longitude']) || (float)$settings['longitude'] < -180 || (float)$settings['longitude'] > 180) {
        $error = 'Enter valid latitude and longitude coordinates.';
    } elseif (!is_numeric($settings['maxRadiusKm']) || (float)$settings['maxRadiusKm'] <= 0 || (float)$settings['maxRadiusKm'] > 500) {
        $error = 'Maximum service radius must be greater than 0 and no more than 500 KM.';
    } elseif (!preg_match('/^\+?[0-9 ()-]{7,30}$/', $settings['callNumber'])
        || !preg_match('/^\+?[0-9 ()-]{7,30}$/', $settings['whatsappNumber'])) {
        $error = 'Enter valid call and WhatsApp numbers.';
    } else {
        try {
            $statement = $db->prepare('INSERT INTO local_trip_service_settings (id, branch_name, branch_address, latitude, longitude, max_radius_km, radius_enabled, call_number, whatsapp_number, updated_by) VALUES (1, ?, ?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE branch_name = VALUES(branch_name), branch_address = VALUES(branch_address), latitude = VALUES(latitude), longitude = VALUES(longitude), max_radius_km = VALUES(max_radius_km), radius_enabled = VALUES(radius_enabled), call_number = VALUES(call_number), whatsapp_number = VALUES(whatsapp_number), updated_by = VALUES(updated_by)');
            $branchName = $settings['branchName'];
            $branchAddress = $settings['branchAddress'];
            $latitude = (float)$settings['latitude'];
            $longitude = (float)$settings['longitude'];
            $radius = (float)$settings['maxRadiusKm'];
            $enabled = $settings['radiusEnabled'] ? 1 : 0;
            $callNumber = $settings['callNumber'];
            $whatsappNumber = $settings['whatsappNumber'];
            $updatedBy = $admin ? (string)$admin['username'] : 'admin';
            $statement->bind_param('ssdddisss', $branchName, $branchAddress, $latitude, $longitude, $radius, $enabled, $callNumber, $whatsappNumber, $updatedBy);
            $statement->execute();
            $statement->close();
            header('Location: local_trip_settings.php?saved=1' . ($embedded ? '&embedded=1' : ''));
            exit;
        } catch (Throwable $exception) {
            $error = 'Settings could not be saved. Please try again.';
        }
    }
}

if ($schemaReady && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    $settings = hctGetLocalTripSettings($db);
}

function hctLocalSettingsEscape($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Local Trip Radius Settings | Hanuman Call Taxi</title>
    <style>
        :root{color-scheme:dark;--bg:#0f172a;--panel:#1e293b;--line:#334155;--text:#e2e8f0;--muted:#94a3b8;--orange:#f59e0b}
        *{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--text);font:15px/1.5 Arial,sans-serif;padding:24px}
        main{max-width:920px;margin:auto}.top{display:flex;justify-content:space-between;align-items:center;gap:16px;flex-wrap:wrap}h1{font-size:26px;margin:0}p{color:var(--muted)}a{color:#fbbf24}
        .panel{background:var(--panel);border:1px solid var(--line);border-radius:12px;padding:22px;margin-top:18px}.grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px}
        label{display:block;color:var(--muted);font-weight:600}input{display:block;width:100%;margin-top:6px;padding:11px;border:1px solid #475569;border-radius:7px;background:#0f172a;color:#fff;font:inherit}
        .toggle{display:flex;align-items:center;gap:10px;min-height:48px}.toggle input{width:auto;margin:0;transform:scale(1.2)}
        button{margin-top:20px;border:0;border-radius:7px;padding:11px 16px;background:var(--orange);color:#111827;font-weight:bold;cursor:pointer}
        .notice{padding:12px 14px;border-radius:8px;background:#064e3b;color:#a7f3d0;margin:14px 0}.error{background:#7f1d1d;color:#fecaca}.warning{background:#78350f;color:#fde68a}
        @media(max-width:640px){body{padding:14px}.panel{padding:16px}.grid{grid-template-columns:1fr}.top{align-items:flex-start}h1{font-size:22px}}
    </style>
</head>
<body>
<main>
    <div class="top"><div><h1>Local Trip Service Radius Settings</h1><p>Trips beyond this driving distance will be directed to manual confirmation.</p></div><?php if (!$embedded): ?><a href="pricing.php">Back to Tariff Manager</a><?php endif; ?></div>
    <?php if ($saved): ?><div class="notice" role="status">Local Trip radius settings saved.</div><?php endif; ?>
    <?php if (!$schemaReady): ?><div class="notice warning" role="alert">Apply <strong>database/migrations/20261129_local_trip_service_radius.sql</strong> to enable editable settings.</div><?php endif; ?>
    <?php if ($error !== ''): ?><div class="notice error" role="alert"><?= hctLocalSettingsEscape($error) ?></div><?php endif; ?>
    <form class="panel" method="post">
        <input type="hidden" name="csrf_token" value="<?= hctLocalSettingsEscape($csrfToken) ?>">
        <div class="grid">
            <label>Main Branch Name<input name="branch_name" maxlength="120" required value="<?= hctLocalSettingsEscape($settings['branchName']) ?>"></label>
            <label>Branch Address<input name="branch_address" maxlength="255" required value="<?= hctLocalSettingsEscape($settings['branchAddress']) ?>"></label>
            <label>Latitude<input name="latitude" type="number" min="-90" max="90" step="0.0000001" required value="<?= hctLocalSettingsEscape($settings['latitude']) ?>"></label>
            <label>Longitude<input name="longitude" type="number" min="-180" max="180" step="0.0000001" required value="<?= hctLocalSettingsEscape($settings['longitude']) ?>"></label>
            <label>Maximum Service Radius (KM)<input name="max_radius_km" type="number" min="0.01" max="500" step="0.01" required value="<?= hctLocalSettingsEscape($settings['maxRadiusKm']) ?>"></label>
            <label>Call Number<input name="call_number" maxlength="30" required value="<?= hctLocalSettingsEscape($settings['callNumber']) ?>"></label>
            <label>WhatsApp Number<input name="whatsapp_number" maxlength="30" required value="<?= hctLocalSettingsEscape($settings['whatsappNumber']) ?>"></label>
            <label class="toggle"><input type="checkbox" name="radius_enabled" value="1" <?= $settings['radiusEnabled'] ? 'checked' : '' ?>> Enable radius restriction</label>
        </div>
        <button type="submit" <?= !$schemaReady ? 'disabled' : '' ?>>Save Settings</button>
    </form>
</main>
</body>
</html>
