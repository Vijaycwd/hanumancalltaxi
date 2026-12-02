<?php
require_once dirname(__DIR__) . '/includes/auth.php';
requireAdminLogin();

$db = getDbConnection();
$cabs = [];
$cabResult = $db->query('SELECT cab_key, name FROM cabs ORDER BY id');
while ($cab = $cabResult->fetch_assoc()) $cabs[$cab['cab_key']] = $cab['name'];
$selectedCabKey = isset($_GET['cab']) && isset($cabs[$_GET['cab']]) ? (string)$_GET['cab'] : (string)array_key_first($cabs);
$admin = getCurrentAdmin();
$adminUser = $admin ? (string)$admin['username'] : 'admin';
$csrfToken = getCsrfToken();
$schemaReady = false;
try {
    $columnResult = $db->query('SHOW COLUMNS FROM outstation_packages');
    $columnNames = [];
    while ($column = $columnResult->fetch_assoc()) $columnNames[] = $column['Field'];
    $vehiclePriceResult = $db->query('SHOW COLUMNS FROM outstation_package_vehicle_prices');
    $vehiclePriceColumns = [];
    while ($column = $vehiclePriceResult->fetch_assoc()) $vehiclePriceColumns[] = $column['Field'];
    $schemaReady = count(array_diff(['one_way_ac', 'one_way_non_ac', 'drop_ac', 'drop_non_ac', 'round_trip_ac', 'round_trip_non_ac', 'extra_km_rate_ac', 'extra_km_rate_non_ac', 'extra_hour_rate', 'night_charge', 'is_enabled'], $columnNames)) === 0
        && count(array_diff(['one_way_ac', 'one_way_non_ac', 'drop_ac', 'drop_non_ac', 'round_trip_ac', 'round_trip_non_ac', 'extra_km_rate_ac', 'extra_km_rate_non_ac', 'extra_hour_rate', 'night_charge', 'is_enabled'], $vehiclePriceColumns)) === 0;
} catch (Throwable $exception) {
    $schemaReady = false;
}
$message = isset($_GET['saved']) ? ((string)$_GET['saved'] === 'all' ? 'All outstation package changes saved.' : 'Outstation package pricing saved.') : (isset($_GET['added']) ? 'Package added.' : (isset($_GET['deleted']) ? 'Package deleted.' : ''));
$error = $schemaReady ? '' : 'Apply the outstation package migrations, including database/migrations/20261121_outstation_package_drop_prices.sql and 20261122_outstation_night_charge.sql, before editing package prices.';

function hctPackageNumber($value, $label, $integer = false, $minimum = 0)
{
    if (!is_numeric($value)) throw new InvalidArgumentException($label . ' must be a number.');
    $number = $integer ? (int)$value : (float)$value;
    if ($number < $minimum || ($integer && (string)$number !== (string)$value)) {
        throw new InvalidArgumentException($label . ' is outside the allowed range.');
    }
    return $number;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $schemaReady) {
    if (!verifyCsrfToken(isset($_POST['csrf_token']) ? (string)$_POST['csrf_token'] : '')) {
        $error = 'Security token validation failed. Refresh and try again.';
    } else {
        $action = isset($_POST['action']) ? (string)$_POST['action'] : '';
        try {
            if ($action === 'save_all') {
                $cabKey = isset($_POST['cab_key'], $cabs[$_POST['cab_key']]) ? (string)$_POST['cab_key'] : '';
                $submittedPackages = isset($_POST['packages']) && is_array($_POST['packages']) ? $_POST['packages'] : [];
                if ($cabKey === '' || !$submittedPackages) throw new InvalidArgumentException('No package changes were submitted.');

                $validatedPackages = [];
                foreach ($submittedPackages as $packageId => $row) {
                    $id = filter_var($packageId, FILTER_VALIDATE_INT);
                    if (!$id || $id < 1 || !is_array($row)) throw new InvalidArgumentException('Choose valid package rows.');
                    $package = [
                        'id' => $id,
                        'hours' => hctPackageNumber($row['hours'] ?? '', 'Duration', true, 1),
                        'kmLimit' => hctPackageNumber($row['km_limit'] ?? '', 'Included kilometres', true, 1),
                        'oneWayAc' => hctPackageNumber($row['one_way_ac'] ?? '', 'One-way AC price'),
                        'oneWayNonAc' => hctPackageNumber($row['one_way_non_ac'] ?? '', 'One-way Non-AC price'),
                        'dropAc' => hctPackageNumber($row['drop_ac'] ?? '', 'Drop AC price'),
                        'dropNonAc' => hctPackageNumber($row['drop_non_ac'] ?? '', 'Drop Non-AC price'),
                        'roundTripAc' => hctPackageNumber($row['round_trip_ac'] ?? '', 'Round-trip AC price'),
                        'roundTripNonAc' => hctPackageNumber($row['round_trip_non_ac'] ?? '', 'Round-trip Non-AC price'),
                        'extraKmRateAc' => hctPackageNumber($row['extra_km_rate_ac'] ?? '', 'AC extra kilometre rate'),
                        'extraKmRateNonAc' => hctPackageNumber($row['extra_km_rate_non_ac'] ?? '', 'Non-AC extra kilometre rate'),
                        'extraHourRate' => hctPackageNumber($row['extra_hour_rate'] ?? '', 'Extra hour rate'),
                        'nightCharge' => hctPackageNumber($row['night_charge'] ?? '', 'Night charge'),
                        'isEnabled' => isset($row['is_enabled']) && (string)$row['is_enabled'] === '1' ? 1 : 0
                    ];
                    if ($package['isEnabled'] && min($package['oneWayAc'], $package['oneWayNonAc'], $package['dropAc'], $package['dropNonAc'], $package['roundTripAc'], $package['roundTripNonAc']) <= 0) {
                        throw new InvalidArgumentException('Enter all six trip mode and AC prices before enabling the ' . $package['kmLimit'] . ' km package.');
                    }
                    $validatedPackages[] = $package;
                }

                $db->begin_transaction();
                try {
                    $packageStatement = $db->prepare('UPDATE outstation_packages SET hours = ?, km_limit = ?, is_enabled = 1, updated_by = ? WHERE id = ?');
                    $priceStatement = $db->prepare('UPDATE outstation_package_vehicle_prices SET one_way_ac = ?, one_way_non_ac = ?, drop_ac = ?, drop_non_ac = ?, round_trip_ac = ?, round_trip_non_ac = ?, extra_km_rate_ac = ?, extra_km_rate_non_ac = ?, extra_hour_rate = ?, night_charge = ?, is_enabled = ?, updated_by = ? WHERE package_id = ? AND cab_key = ?');
                    foreach ($validatedPackages as $package) {
                        $hours = $package['hours'];
                        $kmLimit = $package['kmLimit'];
                        $id = $package['id'];
                        $packageStatement->bind_param('iisi', $hours, $kmLimit, $adminUser, $id);
                        $packageStatement->execute();

                        $oneWayAc = $package['oneWayAc'];
                        $oneWayNonAc = $package['oneWayNonAc'];
                        $dropAc = $package['dropAc'];
                        $dropNonAc = $package['dropNonAc'];
                        $roundTripAc = $package['roundTripAc'];
                        $roundTripNonAc = $package['roundTripNonAc'];
                        $extraKmRateAc = $package['extraKmRateAc'];
                        $extraKmRateNonAc = $package['extraKmRateNonAc'];
                        $extraHourRate = $package['extraHourRate'];
                        $nightCharge = $package['nightCharge'];
                        $isEnabled = $package['isEnabled'];
                        $priceStatement->bind_param('ddddddddddisis', $oneWayAc, $oneWayNonAc, $dropAc, $dropNonAc, $roundTripAc, $roundTripNonAc, $extraKmRateAc, $extraKmRateNonAc, $extraHourRate, $nightCharge, $isEnabled, $adminUser, $id, $cabKey);
                        $priceStatement->execute();
                    }
                    $packageStatement->close();
                    $priceStatement->close();
                    $db->commit();
                } catch (Throwable $exception) {
                    $db->rollback();
                    throw $exception;
                }
                header('Location: outstation_packages.php?cab=' . rawurlencode($cabKey) . '&saved=all');
                exit;
            }

            if ($action === 'delete') {
                $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
                if (!$id || $id < 1) throw new InvalidArgumentException('Choose a valid package.');
                $statement = $db->prepare('DELETE FROM outstation_packages WHERE id = ?');
                $statement->bind_param('i', $id);
                $statement->execute();
                $statement->close();
                header('Location: outstation_packages.php?cab=' . rawurlencode($selectedCabKey) . '&deleted=1');
                exit;
            }

            $hours = hctPackageNumber($_POST['hours'] ?? '', 'Duration', true, 1);

            if ($action === 'add') {
                $kmLimit = hctPackageNumber($_POST['km_limit'] ?? '', 'Included kilometres', true, 1);
                $statement = $db->prepare('INSERT INTO outstation_packages (hours, km_limit, is_enabled, updated_by) VALUES (?, ?, 0, ?)');
                $statement->bind_param('iis', $hours, $kmLimit, $adminUser);
                $statement->execute();
                $packageId = $db->insert_id;
                $statement->close();
                $seed = $db->prepare('INSERT INTO outstation_package_vehicle_prices (package_id, cab_key, one_way_ac, one_way_non_ac, drop_ac, drop_non_ac, round_trip_ac, round_trip_non_ac, extra_km_rate_ac, extra_km_rate_non_ac, extra_hour_rate, night_charge, is_enabled, updated_by) SELECT ?, cab_key, 0, 0, 0, 0, 0, 0, 13, 13, 100, 150, 0, ? FROM cabs');
                $seed->bind_param('is', $packageId, $adminUser);
                $seed->execute();
                $seed->close();
                header('Location: outstation_packages.php?cab=' . rawurlencode($selectedCabKey) . '&added=1');
                exit;
            }

            if ($action !== 'save') throw new InvalidArgumentException('Invalid action.');
            $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
            if (!$id || $id < 1) throw new InvalidArgumentException('Choose a valid package.');
            $includedKm = hctPackageNumber($_POST['km_limit'] ?? '', 'Included kilometres', true, 1);
            $oneWayAc = hctPackageNumber($_POST['one_way_ac'] ?? '', 'One-way AC price');
            $oneWayNonAc = hctPackageNumber($_POST['one_way_non_ac'] ?? '', 'One-way Non-AC price');
            $dropAc = hctPackageNumber($_POST['drop_ac'] ?? '', 'Drop AC price');
            $dropNonAc = hctPackageNumber($_POST['drop_non_ac'] ?? '', 'Drop Non-AC price');
            $roundTripAc = hctPackageNumber($_POST['round_trip_ac'] ?? '', 'Round-trip AC price');
            $roundTripNonAc = hctPackageNumber($_POST['round_trip_non_ac'] ?? '', 'Round-trip Non-AC price');
            $extraKmRateAc = hctPackageNumber($_POST['extra_km_rate_ac'] ?? '', 'AC extra kilometre rate');
            $extraKmRateNonAc = hctPackageNumber($_POST['extra_km_rate_non_ac'] ?? '', 'Non-AC extra kilometre rate');
            $extraHourRate = hctPackageNumber($_POST['extra_hour_rate'] ?? '', 'Extra hour rate');
            $nightCharge = hctPackageNumber($_POST['night_charge'] ?? '', 'Night charge');
            $cabKey = isset($_POST['cab_key'], $cabs[$_POST['cab_key']]) ? (string)$_POST['cab_key'] : '';
            if ($cabKey === '') throw new InvalidArgumentException('Choose a valid cab.');
            $isEnabled = isset($_POST['is_enabled']) && (string)$_POST['is_enabled'] === '1' ? 1 : 0;
            if ($isEnabled && min($oneWayAc, $oneWayNonAc, $dropAc, $dropNonAc, $roundTripAc, $roundTripNonAc) <= 0) {
                throw new InvalidArgumentException('Enter all six trip mode and AC prices before enabling this package.');
            }

            $statement = $db->prepare('UPDATE outstation_packages SET hours = ?, km_limit = ?, is_enabled = 1, updated_by = ? WHERE id = ?');
            $statement->bind_param('iisi', $hours, $includedKm, $adminUser, $id);
            $statement->execute();
            $statement->close();
            $statement = $db->prepare('UPDATE outstation_package_vehicle_prices SET one_way_ac = ?, one_way_non_ac = ?, drop_ac = ?, drop_non_ac = ?, round_trip_ac = ?, round_trip_non_ac = ?, extra_km_rate_ac = ?, extra_km_rate_non_ac = ?, extra_hour_rate = ?, night_charge = ?, is_enabled = ?, updated_by = ? WHERE package_id = ? AND cab_key = ?');
            $statement->bind_param('ddddddddddisis', $oneWayAc, $oneWayNonAc, $dropAc, $dropNonAc, $roundTripAc, $roundTripNonAc, $extraKmRateAc, $extraKmRateNonAc, $extraHourRate, $nightCharge, $isEnabled, $adminUser, $id, $cabKey);
            $statement->execute();
            $statement->close();
            header('Location: outstation_packages.php?cab=' . rawurlencode($cabKey) . '&saved=1');
            exit;
        } catch (Throwable $exception) {
            $error = $exception instanceof mysqli_sql_exception && (int)$exception->getCode() === 1062
                ? 'A package with that included kilometre limit already exists.'
                : $exception->getMessage();
        }
    }
}

$packages = [];
if ($schemaReady) {
    $statement = $db->prepare('SELECT p.id, p.hours, p.km_limit, v.one_way_ac, v.one_way_non_ac, v.drop_ac, v.drop_non_ac, v.round_trip_ac, v.round_trip_non_ac, v.extra_km_rate_ac, v.extra_km_rate_non_ac, v.extra_hour_rate, v.night_charge, v.is_enabled FROM outstation_packages p JOIN outstation_package_vehicle_prices v ON v.package_id = p.id WHERE v.cab_key = ? ORDER BY p.km_limit');
    $statement->bind_param('s', $selectedCabKey);
    $statement->execute();
    $result = $statement->get_result();
    while ($row = $result->fetch_assoc()) $packages[] = $row;
    $statement->close();
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Outstation Package Pricing | Hanuman Call Taxi</title>
    <style>
        :root{color-scheme:dark;--bg:#0f172a;--panel:#1e293b;--line:#334155;--text:#e2e8f0;--muted:#94a3b8;--orange:#f59e0b}
        *{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--text);font:15px/1.5 Arial,sans-serif;padding:28px}
        main{max-width:1500px;margin:auto}.top{display:flex;justify-content:space-between;align-items:center;gap:18px;margin-bottom:20px}h1{margin:0;font-size:26px}p{color:var(--muted)}a{color:#fbbf24}
        .panel{background:var(--panel);border:1px solid var(--line);border-radius:12px;padding:20px;margin:16px 0}.notice{padding:12px 14px;border-radius:8px;background:#064e3b;color:#a7f3d0;margin-bottom:14px}.error{background:#7f1d1d;color:#fecaca}
        .table-wrap{overflow:auto}table{border-collapse:collapse;width:100%;min-width:1300px}th,td{padding:10px;border-bottom:1px solid var(--line);text-align:left}th{color:#93c5fd;background:#111827;position:sticky;top:0}
        input{width:100%;min-width:82px;background:#0f172a;border:1px solid #475569;border-radius:6px;color:#fff;padding:9px}input[type=checkbox]{width:auto;min-width:0;transform:scale(1.2)}
        button,.button{border:0;border-radius:7px;padding:10px 14px;background:var(--orange);color:#111827;font-weight:bold;cursor:pointer;text-decoration:none;display:inline-block}button.delete{background:#7f1d1d;color:#fee2e2}.actions{display:flex;gap:8px;align-items:center}.add{display:flex;gap:12px;align-items:end;flex-wrap:wrap}.add label{color:var(--muted)}.add input{display:block;margin-top:4px}.hint{font-size:13px;color:var(--muted)}
        .package-toolbar{display:flex;justify-content:space-between;align-items:end;gap:14px;flex-wrap:wrap;padding:10px 0;background:var(--panel);position:sticky;top:0;z-index:4}.package-toolbar .hint{margin:0 0 5px}
    </style>
</head>
<body>
<main>
        <div class="top"><div><h1>Outstation Package Pricing</h1><p>Manage One Way, Drop, and Round Trip prices, plus extra-kilometre rates for AC and Non-AC rides.</p></div><a href="pricing.php" target="_top">Back to Tariff Manager</a></div>
    <?php if ($message !== ''): ?><div class="notice"><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
    <?php if ($error !== ''): ?><div class="notice error"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
    <?php if ($schemaReady): ?><section class="panel">
        <h2>Add package</h2>
        <form method="post" class="add">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>"><input type="hidden" name="action" value="add">
            <label>Duration (hours)<input type="number" name="hours" min="1" step="1" required></label>
            <label>Included KM<input type="number" name="km_limit" min="1" step="1" required></label>
            <button type="submit">Add package</button>
        </form>
        <p class="hint">New packages start disabled for every cab. Enter a cab-specific price set, then enable that cab.</p>
    </section><?php endif; ?>
    <form id="saveAllForm" method="post" hidden><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>"><input type="hidden" name="action" value="save_all"><input type="hidden" name="cab_key" value="<?= htmlspecialchars($selectedCabKey, ENT_QUOTES, 'UTF-8') ?>"></form>
    <section class="panel table-wrap">
        <div class="package-toolbar">
            <form method="get" class="add"><label>Cab<select name="cab" onchange="this.form.submit()" style="display:block;margin-top:4px;padding:10px;background:#0f172a;color:#fff;border:1px solid #475569;border-radius:6px"><?php foreach ($cabs as $cabKey => $cabName): ?><option value="<?= htmlspecialchars($cabKey, ENT_QUOTES, 'UTF-8') ?>" <?= $cabKey === $selectedCabKey ? 'selected' : '' ?>><?= htmlspecialchars($cabName, ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?></select></label></form>
            <div class="add"><p class="hint">Save every visible package for this cab.</p><button type="button" onclick="saveAllPackages()">Save Changes</button></div>
        </div>
        <h2>Packages for <?= htmlspecialchars($cabs[$selectedCabKey] ?? 'selected cab', ENT_QUOTES, 'UTF-8') ?> (<?= count($packages) ?>)</h2>
        <table>
            <thead><tr><th>Hours</th><th>Included KM</th><th>One-Way AC</th><th>One-Way Non-AC</th><th>Drop AC</th><th>Drop Non-AC</th><th>Round-Trip AC</th><th>Round-Trip Non-AC</th><th>Extra KM AC (₹/km)</th><th>Extra KM Non-AC (₹/km)</th><th>Extra Hour</th><th>Night charge (10 PM–6 AM) (₹)</th><th>Enabled</th><th>Actions</th></tr></thead>
            <tbody>
            <?php foreach ($packages as $package): ?>
                <?php $formId = 'outstation-package-' . (int)$package['id']; ?>
                <tr>
                    <td><input form="<?= $formId ?>" aria-label="Duration hours" type="number" name="hours" min="1" step="1" value="<?= (int)$package['hours'] ?>" required></td>
                    <td><input form="<?= $formId ?>" aria-label="Included kilometres" type="number" name="km_limit" min="1" step="1" value="<?= htmlspecialchars((string)$package['km_limit'], ENT_QUOTES, 'UTF-8') ?>" required></td>
                    <td><input form="<?= $formId ?>" aria-label="One-way AC price" type="number" name="one_way_ac" min="0" step="0.01" value="<?= htmlspecialchars((string)$package['one_way_ac'], ENT_QUOTES, 'UTF-8') ?>" required></td>
                    <td><input form="<?= $formId ?>" aria-label="One-way Non-AC price" type="number" name="one_way_non_ac" min="0" step="0.01" value="<?= htmlspecialchars((string)$package['one_way_non_ac'], ENT_QUOTES, 'UTF-8') ?>" required></td>
                    <td><input form="<?= $formId ?>" aria-label="Drop AC price" type="number" name="drop_ac" min="0" step="0.01" value="<?= htmlspecialchars((string)$package['drop_ac'], ENT_QUOTES, 'UTF-8') ?>" required></td>
                    <td><input form="<?= $formId ?>" aria-label="Drop Non-AC price" type="number" name="drop_non_ac" min="0" step="0.01" value="<?= htmlspecialchars((string)$package['drop_non_ac'], ENT_QUOTES, 'UTF-8') ?>" required></td>
                    <td><input form="<?= $formId ?>" aria-label="Round-trip AC price" type="number" name="round_trip_ac" min="0" step="0.01" value="<?= htmlspecialchars((string)$package['round_trip_ac'], ENT_QUOTES, 'UTF-8') ?>" required></td>
                    <td><input form="<?= $formId ?>" aria-label="Round-trip Non-AC price" type="number" name="round_trip_non_ac" min="0" step="0.01" value="<?= htmlspecialchars((string)$package['round_trip_non_ac'], ENT_QUOTES, 'UTF-8') ?>" required></td>
                    <td><input form="<?= $formId ?>" aria-label="AC extra kilometre rate" type="number" name="extra_km_rate_ac" min="0" step="0.01" value="<?= htmlspecialchars((string)$package['extra_km_rate_ac'], ENT_QUOTES, 'UTF-8') ?>" required></td>
                    <td><input form="<?= $formId ?>" aria-label="Non-AC extra kilometre rate" type="number" name="extra_km_rate_non_ac" min="0" step="0.01" value="<?= htmlspecialchars((string)$package['extra_km_rate_non_ac'], ENT_QUOTES, 'UTF-8') ?>" required></td>
                    <td><input form="<?= $formId ?>" aria-label="Extra hour rate" type="number" name="extra_hour_rate" min="0" step="0.01" value="<?= htmlspecialchars((string)$package['extra_hour_rate'], ENT_QUOTES, 'UTF-8') ?>" required></td>
                    <td><input form="<?= $formId ?>" aria-label="Night charge from 10 PM to 6 AM" type="number" name="night_charge" min="0" step="0.01" value="<?= htmlspecialchars((string)$package['night_charge'], ENT_QUOTES, 'UTF-8') ?>" required></td>
                    <td><input form="<?= $formId ?>" type="hidden" name="is_enabled" value="0"><label><input form="<?= $formId ?>" aria-label="Enable package" type="checkbox" name="is_enabled" value="1" <?= (int)$package['is_enabled'] === 1 ? 'checked' : '' ?>></label></td>
                    <td class="actions">
                        <form id="<?= $formId ?>" method="post"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>"><input type="hidden" name="id" value="<?= (int)$package['id'] ?>"><input type="hidden" name="cab_key" value="<?= htmlspecialchars($selectedCabKey, ENT_QUOTES, 'UTF-8') ?>"></form>
                        <button form="<?= $formId ?>" type="submit" name="action" value="save">Save</button>
                        <button form="<?= $formId ?>" class="delete" type="submit" name="action" value="delete" formnovalidate onclick="return confirm('Delete this package?')">Delete</button>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </section>
</main>
<script>
function saveAllPackages() {
    var saveForm = document.getElementById('saveAllForm');
    var rows = document.querySelectorAll('tbody tr');
    if (!rows.length) return;
    var invalidField = null;
    rows.forEach(function (row) {
        row.querySelectorAll('input[required]').forEach(function (input) {
            if (!invalidField && !input.checkValidity()) invalidField = input;
        });
    });
    if (invalidField) {
        invalidField.reportValidity();
        invalidField.focus();
        return;
    }
    saveForm.querySelectorAll('.bulk-payload').forEach(function (input) { input.remove(); });
    rows.forEach(function (row) {
        var rowForm = row.querySelector('.actions form');
        if (!rowForm) return;
        var packageId = rowForm.querySelector('input[name="id"]').value;
        var packageFields = row.querySelectorAll('input[name]');
        packageFields.forEach(function (input) {
            if (input.name === 'is_enabled' || input.type === 'hidden' || input.type === 'checkbox') return;
            var field = document.createElement('input');
            field.type = 'hidden';
            field.name = 'packages[' + packageId + '][' + input.name + ']';
            field.value = input.value;
            field.className = 'bulk-payload';
            saveForm.appendChild(field);
        });
        var enabled = row.querySelector('input[type="checkbox"][name="is_enabled"]');
        var enabledField = document.createElement('input');
        enabledField.type = 'hidden';
        enabledField.name = 'packages[' + packageId + '][is_enabled]';
        enabledField.value = enabled && enabled.checked ? '1' : '0';
        enabledField.className = 'bulk-payload';
        saveForm.appendChild(enabledField);
    });
    saveForm.submit();
}
</script>
</body>
</html>

