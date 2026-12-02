<?php

/**

 * Hanuman Call Taxi - Tariff & Pricing Administration

 */



require_once dirname(__DIR__) . '/includes/auth.php';

requireAdminLogin();



$admin = getCurrentAdmin();

$csrfToken = getCsrfToken();

$db = getDbConnection();



// Fetch flash messages

$flashSuccess = isset($_SESSION['flash_success']) ? $_SESSION['flash_success'] : null;

$flashError = isset($_SESSION['flash_error']) ? $_SESSION['flash_error'] : null;

unset($_SESSION['flash_success'], $_SESSION['flash_error']);



// Selected tab

$activeTab = isset($_GET['tab']) && in_array(strtolower($_GET['tab']), ['local', 'rental', 'outstation_packages', 'airport', 'available_cab_by_trip', 'local_trip_settings'], true)

    ? strtolower($_GET['tab'])

    : 'rental';

$activeLocalAc = 1;



// Fetch all tariffs grouped by trip type

$sql = "SELECT t.*, c.cab_key, c.name AS cab_name, c.category, c.seats 

        FROM tariffs t 

        JOIN cabs c ON c.id = t.cab_id 

        ORDER BY t.trip_type, c.id, t.hours, t.km_limit, t.ac";

$res = $db->query($sql);



$tariffsByTab = [

    'local' => [],

    'rental' => [],

    'outstation' => [],

    'airport' => []

];



$allCabs = [];

$localRatesByCab = [];



while ($row = $res->fetch_assoc()) {

    $type = $row['trip_type'];

    if (!isset($allCabs[$row['cab_key']])) {

        $allCabs[$row['cab_key']] = $row['cab_name'];

    }



    if ($type === 'local') {

        // Keep the shortest local tier for each vehicle and AC option.

        $acKey = (int)$row['ac'] === 1 ? 'ac' : 'non_ac';

        if (!isset($localRatesByCab[$row['cab_key']][$acKey])

            || (int)$row['hours'] < (int)$localRatesByCab[$row['cab_key']][$acKey]['hours']) {

            $localRatesByCab[$row['cab_key']][$acKey] = $row;

        }

    } elseif ($type === 'rental') {

        $tariffsByTab['rental'][] = $row;

    } elseif ($type === 'outstation_oneway' || $type === 'outstation_round') {

        $tariffsByTab['outstation'][] = $row;

    } elseif ($type === 'airport') {

        $tariffsByTab['airport'][] = $row;

    }

}

foreach ($localRatesByCab as $rates) {

    foreach ($rates as $rateRow) {

        $tariffsByTab['local'][] = $rateRow;

    }

}



// Fetch recent audit logs for quick inspection

$auditLogs = [];

$auditRes = $db->query("SELECT a.*, t.trip_type, t.package_name, c.name as cab_name 

                        FROM tariff_audit_log a 

                        LEFT JOIN tariffs t ON t.id = a.tariff_id 

                        LEFT JOIN cabs c ON c.id = t.cab_id 

                        ORDER BY a.changed_at DESC LIMIT 6");

if ($auditRes) {

    while ($alog = $auditRes->fetch_assoc()) {

        $auditLogs[] = $alog;

    }

}

?>

<!DOCTYPE html>

<html lang="en">

<head>

    <meta charset="utf-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Pricing & Tariffs - Hanuman Call Taxi</title>

    <style>

        :root {

            --bg-dark: #0f172a;

            --card-dark: #1e293b;

            --card-border: #334155;

            --primary: #f59e0b;

            --primary-hover: #d97706;

            --text-light: #f8fafc;

            --text-dim: #94a3b8;

            --success: #10b981;

            --danger: #ef4444;

            --badge-verified: #065f46;

            --badge-sample: #854d0e;

        }



        * {

            box-sizing: border-box;

            margin: 0;

            padding: 0;

            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Oxygen, Ubuntu, Cantarell, sans-serif;

        }



        body {

            background-color: var(--bg-dark);

            color: var(--text-light);

            min-height: 100vh;

            display: flex;

            flex-direction: column;

        }



        header.topbar {

            background-color: var(--card-dark);

            border-bottom: 1px solid var(--card-border);

            padding: 1rem 2rem;

            display: flex;

            justify-content: space-between;

            align-items: center;

        }



        .brand-container {

            display: flex;

            align-items: center;

            gap: 1rem;

        }



        .brand-logo {

            font-size: 1.25rem;

            font-weight: 800;

            color: var(--primary);

            letter-spacing: 0.05em;

            text-decoration: none;

        }



        .brand-subtitle {

            font-size: 0.85rem;

            color: var(--text-dim);

            border-left: 1px solid var(--card-border);

            padding-left: 0.75rem;

        }



        .user-nav {

            display: flex;

            align-items: center;

            gap: 1.25rem;

            font-size: 0.9rem;

        }



        .user-pill {

            background-color: #334155;

            padding: 0.35rem 0.75rem;

            border-radius: 9999px;

            color: #e2e8f0;

        }



        .logout-link {

            color: #f87171;

            text-decoration: none;

            font-weight: 600;

            transition: color 0.2s;

        }



        .logout-link:hover {

            color: #ef4444;

        }



        main.container {

            flex: 1;

            max-width: 1350px;

            width: 100%;

            margin: 2rem auto;

        }



        .page-header {

            margin-bottom: 1.5rem;

            display: flex;

            justify-content: space-between;

            align-items: flex-end;

            flex-wrap: wrap;

            gap: 1rem;

        }



        .page-header h1 {

            font-size: 1.75rem;

            font-weight: 700;

        }



        .page-header p {

            color: var(--text-dim);

            font-size: 0.9rem;

            margin-top: 0.25rem;

        }



        .alert-banner {

            padding: 1rem 1.25rem;

            border-radius: 8px;

            margin-bottom: 1.5rem;

            font-size: 0.95rem;

            display: flex;

            align-items: center;

            justify-content: space-between;

        }



        .alert-success {

            background-color: rgba(16, 185, 129, 0.15);

            border: 1px solid var(--success);

            color: #6ee7b7;

        }



        .alert-danger {

            background-color: rgba(239, 68, 68, 0.15);

            border: 1px solid var(--danger);

            color: #fca5a5;

        }



        /* Tabs */

        .tabs {

            display: flex;

            gap: 0.5rem;

            border-bottom: 2px solid var(--card-border);

            margin-bottom: 1.5rem;

            overflow-x: auto;

        }



        .tab-btn {

            padding: 0.75rem 1.5rem;

            background: none;

            border: none;

            color: var(--text-dim);

            font-size: 1rem;

            font-weight: 600;

            cursor: pointer;

            text-decoration: none;

            border-bottom: 3px solid transparent;

            margin-bottom: -2px;

            transition: all 0.2s;

            white-space: nowrap;

        }



        .tab-btn:hover {

            color: var(--text-light);

        }



        .tab-btn.active {

            color: var(--primary);

            border-bottom-color: var(--primary);

        }



        .card {

            background-color: var(--card-dark);

            border: 1px solid var(--card-border);

            border-radius: 12px;

            padding: 1.5rem;

            box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.3);

            margin-bottom: 2rem;

        }



        .card-actions {

            display: flex;

            justify-content: space-between;

            align-items: center;

            margin-bottom: 1.25rem;

            flex-wrap: wrap;

            gap: 1rem;

        }



        .filters-group {

            display: flex;

            align-items: center;

            gap: 0.75rem;

            flex-wrap: wrap;

        }



        .filter-select {

            background-color: #0f172a;

            border: 1px solid var(--card-border);

            color: var(--text-light);

            padding: 0.5rem 0.85rem;

            border-radius: 8px;

            font-size: 0.875rem;

            outline: none;

            cursor: pointer;

        }



        .filter-select:focus {

            border-color: var(--primary);

        }



        .tab-info {

            font-size: 0.9rem;

            color: var(--text-dim);

            margin-bottom: 0.75rem;

        }



        .btn {

            display: inline-flex;

            align-items: center;

            gap: 0.5rem;

            padding: 0.6rem 1.25rem;

            font-size: 0.9rem;

            font-weight: 600;

            border-radius: 8px;

            cursor: pointer;

            border: none;

            transition: background-color 0.2s;

            text-decoration: none;

        }



        .btn-primary {

            background-color: var(--primary);

            color: #0f172a;

        }



        .btn-primary:hover {

            background-color: var(--primary-hover);

        }



        .btn-sm {

            padding: 0.4rem 0.8rem;

            font-size: 0.825rem;

        }



        .btn-secondary {

            background-color: #334155;

            color: var(--text-light);

        }



        .btn-secondary:hover {

            background-color: #475569;

        }



        /* Tables */

        .table-responsive {

            overflow-x: auto;

            max-height: 700px;

        }



        table.tariff-table {

            width: 100%;

            border-collapse: collapse;

            font-size: 0.9rem;

            text-align: left;

        }



        table.tariff-table th {

            background-color: #0f172a;

            color: var(--text-dim);

            padding: 0.85rem 1rem;

            font-weight: 600;

            border-bottom: 2px solid var(--card-border);

            white-space: nowrap;

            position: sticky;

            top: 0;

            z-index: 10;

        }



        table.tariff-table td {

            padding: 0.75rem 1rem;

            border-bottom: 1px solid var(--card-border);

            vertical-align: middle;

        }



        table.tariff-table tr:hover td {

            background-color: rgba(255, 255, 255, 0.03);

        }



        .availability-card { padding: 1.5rem; }

        .availability-card h2 { font-size: 1.3rem; margin-bottom: .35rem; }

        .availability-card .tab-info { margin-bottom: 1rem; }

        .availability-card .table-responsive { max-height: none; }

        .availability-table { min-width: 760px; }

        .availability-table td:first-child { width: 155px; font-weight: 600; white-space: nowrap; }

        .availability-controls { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; }

        .availability-option {

            display: inline-flex; align-items: center; gap: .55rem; min-height: 38px;

            padding: .4rem .65rem; border: 1px solid #40506a; border-radius: 8px;

            background: #172337; color: var(--text-light); font-size: .82rem; cursor: pointer;

            transition: border-color .15s, background-color .15s;

        }

        .availability-option:hover { border-color: var(--primary); background: #223149; }

        .availability-option input {

            appearance: none; width: 17px; height: 17px; flex: 0 0 17px; margin: 0;

            border: 1.5px solid #8291a8; border-radius: 4px; background: #0f172a; cursor: pointer;

        }

        .availability-option input:checked { border-color: var(--primary); background: var(--primary); }

        .availability-option input:checked::after {

            content: ""; display: block; width: 4px; height: 8px; margin: 2px 5px;

            border: solid #0f172a; border-width: 0 2px 2px 0; transform: rotate(45deg);

        }

        .availability-option input:focus-visible { outline: 2px solid #fcd34d; outline-offset: 2px; }

        .availability-bulk {

            min-height: 36px; padding: .4rem .75rem; border: 1px solid #52627a; border-radius: 7px;

            background: transparent; color: #cbd5e1; font-size: .8rem; font-weight: 600; cursor: pointer;

            transition: background-color .15s, border-color .15s, color .15s;

        }

        .availability-bulk:hover { border-color: var(--primary); background: rgba(245, 158, 11, .1); color: var(--text-light); }

        .availability-actions { justify-content: flex-end; margin: 1rem 0 0; }

        .availability-save { min-width: 145px; justify-content: center; }

        .availability-save:disabled { background: #475569; color: #aab5c5; cursor: not-allowed; opacity: .65; }

        @media (max-width: 600px) {

            .availability-card { padding: 1rem; }

            .availability-card .table-responsive { margin-right: -1rem; padding-right: 1rem; }

            .availability-actions .availability-save { width: 100%; }

        }



        .cab-title {

            font-weight: 600;

            color: var(--text-light);

        }



        .cab-sub {

            font-size: 0.775rem;

            color: var(--text-dim);

        }



        input.num-input {

            width: 95px;

            padding: 0.45rem 0.6rem;

            background-color: #0f172a;

            border: 1px solid var(--card-border);

            border-radius: 6px;

            color: #ffffff;

            font-size: 0.9rem;

            text-align: right;

            transition: border-color 0.2s;

        }



        input.num-input:focus {

            border-color: var(--primary);

            outline: none;

            box-shadow: 0 0 0 1px var(--primary);

        }



        .badge {

            display: inline-block;

            padding: 0.2rem 0.55rem;

            border-radius: 6px;

            font-size: 0.75rem;

            font-weight: 600;

            text-transform: uppercase;

            letter-spacing: 0.03em;

        }



        .badge-verified {

            background-color: rgba(16, 185, 129, 0.2);

            color: #34d399;

            border: 1px solid #059669;

        }



        .badge-sample {

            background-color: rgba(245, 158, 11, 0.2);

            color: #fbbf24;

            border: 1px solid #d97706;

        }



        .badge-ac {

            background-color: rgba(59, 130, 246, 0.2);

            color: #60a5fa;

            border: 1px solid #2563eb;

        }



        .badge-non-ac {

            background-color: rgba(100, 116, 139, 0.2);

            color: #94a3b8;

            border: 1px solid #475569;

        }



        .checkbox-container {

            display: flex;

            align-items: center;

            gap: 0.4rem;

            cursor: pointer;

            font-size: 0.85rem;

        }



        .checkbox-container input[type="checkbox"] {

            accent-color: var(--primary);

            width: 16px;

            height: 16px;

            cursor: pointer;

        }



        /* Audit summary */

        .audit-list {

            list-style: none;

            font-size: 0.85rem;

        }



        .audit-item {

            padding: 0.6rem 0;

            border-bottom: 1px solid #334155;

            display: flex;

            justify-content: space-between;

            align-items: center;

        }



        .audit-item:last-child {

            border-bottom: none;

        }



        .audit-time {

            color: var(--text-dim);

            font-size: 0.8rem;

        }



        .status-msg {

            font-size: 0.825rem;

            margin-left: 0.5rem;

            display: none;

        }

    </style>

</head>

<body>

    <header class="topbar">

        <div class="brand-container">

            <a href="pricing.php" class="brand-logo">HANUMAN CALL TAXI</a>

            <span class="brand-subtitle">Admin Tariff & Fare Center</span>

        </div>

        <nav class="user-nav">

            <span class="user-pill">Admin: <?= htmlspecialchars($admin['username'], ENT_QUOTES, 'UTF-8') ?></span>

            <a href="logout.php" class="logout-link">Log Out</a>

        </nav>

    </header>



    <main class="container">

        <div class="page-header">

            <div>

                <h1>Tariff & Rates Manager</h1>

                <p>Edit fares, extra kilometre charges, driver allowances and verification status. Changes apply immediately to all bookings.</p>

            </div>

        </div>



        <?php if ($flashSuccess): ?>

            <div class="alert-banner alert-success" role="alert">

                <span>✓ <?= htmlspecialchars($flashSuccess, ENT_QUOTES, 'UTF-8') ?></span>

            </div>

        <?php endif; ?>



        <?php if ($flashError): ?>

            <div class="alert-banner alert-danger" role="alert">

                <span>⚠ <?= htmlspecialchars($flashError, ENT_QUOTES, 'UTF-8') ?></span>

            </div>

        <?php endif; ?>



        <!-- Tabs -->

        <nav class="tabs" aria-label="Tariff sections">
            <a href="pricing.php?tab=rental" class="tab-btn <?= $activeTab === 'rental' ? 'active' : '' ?>">Rental Packages (<?= count($tariffsByTab['rental']) ?>)</a>

            <a href="pricing.php?tab=local" class="tab-btn <?= $activeTab === 'local' ? 'active' : '' ?>">Local Fares (<?= count($localRatesByCab) ?>)</a>

            <a href="pricing.php?tab=outstation_packages" class="tab-btn <?= $activeTab === 'outstation_packages' ? 'active' : '' ?>">Outstation Package</a>

            <a href="pricing.php?tab=airport" class="tab-btn <?= $activeTab === 'airport' ? 'active' : '' ?>">Airport Transfers (<?= count($tariffsByTab['airport']) ?>)</a>

            <a href="pricing.php?tab=available_cab_by_trip" class="tab-btn <?= $activeTab === 'available_cab_by_trip' ? 'active' : '' ?>">Available Cab by Trip</a>

            <a href="pricing.php?tab=local_trip_settings" class="tab-btn <?= $activeTab === 'local_trip_settings' ? 'active' : '' ?>">Local Trip Radius Settings</a>

        </nav>



        <!-- Main Tariff Editor Card -->

        <div class="card">

            <?php if ($activeTab === 'available_cab_by_trip'): ?>

                <div class="availability-card">

                    <h2>Available Cab by Trip</h2>

                    <p class="tab-info">Choose which cabs customers can book for each trip type. At least one cab must stay enabled per trip type.</p>

                    <div id="availabilityStatus" role="status" aria-live="polite" style="margin:1rem 0;color:var(--text-dim)">Loading cab availability…</div>

                    <div id="availabilityMatrix" class="table-responsive"></div>

                    <div class="card-actions availability-actions"><button type="button" class="btn btn-primary availability-save" id="saveAvailability" disabled>Save Changes</button></div>

                </div>

            <?php elseif ($activeTab === 'outstation_packages'): ?>

                <iframe src="outstation_packages.php" title="Outstation Package" style="display:block;width:100%;height:1200px;border:0;border-radius:8px;background:#0f172a"></iframe>

            <?php elseif ($activeTab === 'local_trip_settings'): ?>

                <iframe src="local_trip_settings.php?embedded=1" title="Local Trip Radius Settings" style="display:block;width:100%;height:850px;border:0;border-radius:8px;background:#0f172a"></iframe>

            <?php else: ?>

            <form method="POST" action="save_tariff.php" id="batchForm">

                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">

                <input type="hidden" name="active_tab" value="<?= htmlspecialchars($activeTab, ENT_QUOTES, 'UTF-8') ?>">

                <input type="hidden" name="active_ac" value="<?= $activeLocalAc === 1 ? 'ac' : 'non_ac' ?>">



                <div class="tab-info">

                    <?php if ($activeTab === 'rental'): ?>

                        <strong>Rental Packages:</strong> 1 to 12 Hours (10 km to 120 km) for all 6 cabs, with AC and Non-AC distinction.

                    <?php elseif ($activeTab === 'local'): ?>

                        <strong>Local Trips:</strong> Separate AC and Non-AC base fares and extra kilometre rates for each cab. Included distance and One Way Fare are shared. One Way Fare applies only to one way trips from 14 to under 20 km.

                    <?php elseif ($activeTab === 'outstation'): ?>

                        <strong>Outstation Trips:</strong> Set the One Way rate per km for each vehicle and AC type; One Way uses route kilometres only with no base fare. Round Trip keeps its existing minimum km, driver bata, and night charge settings.

                    <?php elseif ($activeTab === 'airport'): ?>

                        <strong>Airport Transfers:</strong> Per-kilometre rates by distance band (30, 60, 100 km), with no base fare. Waiting charges apply after 45 min.

                    <?php endif; ?>

                </div>



                <div class="card-actions">

                    <div class="filters-group">

                        <label for="filterVehicle" style="font-size: 0.85rem; color: var(--text-dim);">Filter Vehicle:</label>

                        <select id="filterVehicle" class="filter-select">

                            <option value="all">All Vehicles (<?= count($allCabs) ?>)</option>

                            <?php foreach ($allCabs as $ckey => $cname): ?>

                                <option value="<?= htmlspecialchars($ckey, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($cname, ENT_QUOTES, 'UTF-8') ?></option>

                            <?php endforeach; ?>

                        </select>



                        <?php if ($activeTab === 'rental'): ?>

                            <label for="filterHours" style="font-size: 0.85rem; color: var(--text-dim); margin-left: 0.5rem;">Hours:</label>

                            <select id="filterHours" class="filter-select">

                                <option value="all">All Hours (1–12 Hrs)</option>

                                <?php for ($h = 1; $h <= 12; $h++): ?>

                                    <option value="<?= $h ?>"><?= $h ?> <?= $h === 1 ? 'Hour' : 'Hours' ?></option>

                                <?php endfor; ?>

                            </select>

                        <?php endif; ?>

                    </div>

                    <div>

                        <button type="submit" class="btn btn-primary" id="saveAllBtn">Save All <?= ucfirst($activeTab) ?> Rates</button>

                    </div>

                </div>



                <div class="table-responsive">

                    <?php if ($activeTab === 'rental'): ?>

                        <!-- RENTAL TAB -->

                        <table class="tariff-table" id="tariffsTable">

                            <thead>

                                <tr>

                                    <th>Vehicle</th>

                                    <th>Package</th>

                                    <th>AC Option</th>

                                    <th>Base Fare (₹)</th>

                                    <th>Extra Km (₹/km)</th>

                                    <th>Extra Hr (₹/hr)</th>

                                    <th>Status</th>

                                    <th>Action</th>

                                </tr>

                            </thead>

                            <tbody>

                                <?php foreach ($tariffsByTab['rental'] as $row): ?>

                                    <tr id="row-<?= (int)$row['id'] ?>" data-cab="<?= htmlspecialchars($row['cab_key'], ENT_QUOTES, 'UTF-8') ?>" data-hours="<?= (int)$row['hours'] ?>">

                                        <td>

                                            <div class="cab-title"><?= htmlspecialchars($row['cab_name'], ENT_QUOTES, 'UTF-8') ?></div>

                                            <div class="cab-sub"><?= htmlspecialchars($row['category'], ENT_QUOTES, 'UTF-8') ?></div>

                                        </td>

                                        <td>

                                        <td>
                                            <strong><?= htmlspecialchars($row['package_name'], ENT_QUOTES, 'UTF-8') ?></strong>

                                            <div class="cab-sub"><?= (int)$row['km_limit'] ?> km • <?= (int)$row['hours'] ?> hrs</div>

                                        </td>

                                        <td>

                                            <span class="badge <?= (int)$row['ac'] === 1 ? 'badge-ac' : 'badge-non-ac' ?>">

                                                <?= (int)$row['ac'] === 1 ? 'AC' : 'Non-AC' ?>

                                            </span>

                                        </td>

                                        <td>

                                            <input type="number" step="0.01" min="0" class="num-input" name="tariffs[<?= (int)$row['id'] ?>][extra_km_rate]" value="<?= htmlspecialchars((string)$row['extra_km_rate'], ENT_QUOTES, 'UTF-8') ?>" required>

                                        </td>

                                        <td>

                                            <?php if ((int)$row['ac'] === 1): ?>

                                                <input type="number" step="0.01" min="0" class="num-input" name="tariffs[<?= (int)$row['id'] ?>][local_return_km]" value="<?= htmlspecialchars((string)($row['local_return_km'] ?? 10), ENT_QUOTES, 'UTF-8') ?>" required>

                                            <?php else: ?>

                                                <span class="cab-sub">Shared with AC</span>

                                            <?php endif; ?>

                                        </td>

                                        <td>

                                            <input type="number" step="0.01" min="0" class="num-input" name="tariffs[<?= (int)$row['id'] ?>][extra_hour_rate]" value="<?= htmlspecialchars((string)$row['extra_hour_rate'], ENT_QUOTES, 'UTF-8') ?>" placeholder="0.00">

                                        </td>

                                        <td>

                                            <label class="checkbox-container">

                                                <input type="hidden" name="tariffs[<?= (int)$row['id'] ?>][is_verified]" value="0">

                                                <input type="checkbox" name="tariffs[<?= (int)$row['id'] ?>][is_verified]" value="1" <?= (int)$row['is_verified'] === 1 ? 'checked' : '' ?>>

                                                <span class="badge <?= (int)$row['is_verified'] === 1 ? 'badge-verified' : 'badge-sample' ?>">

                                                    <?= (int)$row['is_verified'] === 1 ? 'Verified' : 'Sample' ?>

                                                </span>

                                            </label>

                                        </td>

                                        <td>

                                            <button type="button" class="btn btn-secondary btn-sm single-save-btn" data-id="<?= (int)$row['id'] ?>">Save</button>

                                            <span class="status-msg" id="status-<?= (int)$row['id'] ?>"></span>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            </tbody>

                        </table>



                    <?php elseif ($activeTab === 'local'): ?>

                        <!-- LOCAL TAB -->

                        <table class="tariff-table" id="tariffsTable">

                            <thead>

                                <tr>

                                    <th>Vehicle</th>

                                    <th>AC Option</th>

                                    <th>Included Km (fare)</th>

                                    <th>Base Fare (₹)</th>

                                    <th>Extra Km (₹/km)</th>

                                    <th>One Way Fare (₹)</th>

                                    <th>Extra Hr (₹/hr)</th>

                                    <th>Status</th>

                                    <th>Action</th>

                                </tr>

                            </thead>

                            <tbody>

                                <?php foreach ($tariffsByTab['local'] as $row): ?>

                                    <tr id="row-<?= (int)$row['id'] ?>" data-cab="<?= htmlspecialchars($row['cab_key'], ENT_QUOTES, 'UTF-8') ?>" data-hours="<?= (int)$row['hours'] ?>">

                                        <td>

                                            <div class="cab-title"><?= htmlspecialchars($row['cab_name'], ENT_QUOTES, 'UTF-8') ?></div>

                                            <div class="cab-sub"><?= htmlspecialchars($row['category'], ENT_QUOTES, 'UTF-8') ?> • <?= (int)$row['seats'] ?> seats</div>

                                        </td>

                                        <td>

                                            <span class="badge <?= (int)$row['ac'] === 1 ? 'badge-ac' : 'badge-non-ac' ?>"><?= (int)$row['ac'] === 1 ? 'AC' : 'Non-AC' ?></span>

                                        </td>

                                        <td>

                                            <?php if ((int)$row['ac'] === 1): ?>

                                                <input type="number" step="1" min="0" class="num-input" name="tariffs[<?= (int)$row['id'] ?>][included_km]" value="<?= htmlspecialchars((string)($row['included_km'] ?? 4), ENT_QUOTES, 'UTF-8') ?>" required>

                                            <?php else: ?>

                                                <span class="cab-sub">Shared with AC</span>

                                            <?php endif; ?>

                                        </td>

                                        <td>

                                            <input type="number" step="0.01" min="0" class="num-input" name="tariffs[<?= (int)$row['id'] ?>][base_fare]" value="<?= htmlspecialchars((string)$row['base_fare'], ENT_QUOTES, 'UTF-8') ?>" required>

                                        </td>

                                        <td>

                                            <input type="number" step="0.01" min="0" class="num-input" name="tariffs[<?= (int)$row['id'] ?>][extra_km_rate]" value="<?= htmlspecialchars((string)$row['extra_km_rate'], ENT_QUOTES, 'UTF-8') ?>" required>

                                        </td>

                                        <td>

                                            <?php if ((int)$row['ac'] === 1 && isset($localRatesByCab[$row['cab_key']]['ac']) && (int)$localRatesByCab[$row['cab_key']]['ac']['id'] === (int)$row['id']): ?>

                                                <input type="number" step="0.01" min="0" class="num-input" name="tariffs[<?= (int)$row['id'] ?>][local_one_way_fare]" value="<?= htmlspecialchars((string)($row['local_one_way_fare'] ?? 200), ENT_QUOTES, 'UTF-8') ?>" required>

                                            <?php else: ?>

                                                <span class="cab-sub"><?= (int)$row['ac'] === 1 ? 'Set on base tier' : 'Shared with AC' ?></span>

                                            <?php endif; ?>

                                        </td>

                                        <td>

                                            <label class="checkbox-container">

                                                <input type="hidden" name="tariffs[<?= (int)$row['id'] ?>][is_verified]" value="0">

                                                <input type="checkbox" name="tariffs[<?= (int)$row['id'] ?>][is_verified]" value="1" <?= (int)$row['is_verified'] === 1 ? 'checked' : '' ?>>

                                                <span class="badge <?= (int)$row['is_verified'] === 1 ? 'badge-verified' : 'badge-sample' ?>">

                                                    <?= (int)$row['is_verified'] === 1 ? 'Verified' : 'Sample' ?>

                                                </span>

                                            </label>

                                        </td>

                                        <td>

                                            <button type="button" class="btn btn-secondary btn-sm single-save-btn" data-id="<?= (int)$row['id'] ?>">Save</button>

                                            <span class="status-msg" id="status-<?= (int)$row['id'] ?>"></span>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            </tbody>

                        </table>



                    <?php elseif ($activeTab === 'outstation'): ?>

                        <!-- OUTSTATION TAB -->

                        <table class="tariff-table" id="tariffsTable">

                            <thead>

                                <tr>

                                    <th>Vehicle</th>

                                    <th>Type</th>

                                    <th>Rate (₹/km)</th>

                                    <th>Min Km/Day</th>

                                    <th>Driver Bata (₹/day)</th>

                                    <th>Night Charge (₹)</th>

                                    <th>Status</th>

                                    <th>Action</th>

                                </tr>

                            </thead>

                            <tbody>

                                <?php foreach ($tariffsByTab['outstation'] as $row): ?>

                                    <tr id="row-<?= (int)$row['id'] ?>" data-cab="<?= htmlspecialchars($row['cab_key'], ENT_QUOTES, 'UTF-8') ?>">

                                        <td>

                                            <div class="cab-title"><?= htmlspecialchars($row['cab_name'], ENT_QUOTES, 'UTF-8') ?></div>

                                            <div class="cab-sub"><?= htmlspecialchars($row['category'], ENT_QUOTES, 'UTF-8') ?></div>

                                        </td>

                                        <td>

                                            <strong><?= $row['trip_type'] === 'outstation_round' ? 'Round Trip' : 'One Way' ?></strong>

                                        </td>

                                        <td>

                                            <input type="number" step="0.01" min="0" class="num-input" name="tariffs[<?= (int)$row['id'] ?>][rate_per_km]" value="<?= htmlspecialchars((string)$row['rate_per_km'], ENT_QUOTES, 'UTF-8') ?>" required>

                                        </td>

                                        <td>

                                            <input type="number" step="1" min="0" class="num-input" name="tariffs[<?= (int)$row['id'] ?>][min_km_per_day]" value="<?= htmlspecialchars((string)$row['min_km_per_day'], ENT_QUOTES, 'UTF-8') ?>">

                                        </td>

                                        <td>

                                            <input type="number" step="0.01" min="0" class="num-input" name="tariffs[<?= (int)$row['id'] ?>][driver_bata_per_day]" value="<?= htmlspecialchars((string)$row['driver_bata_per_day'], ENT_QUOTES, 'UTF-8') ?>" required>

                                        </td>

                                        <td>

                                            <input type="number" step="0.01" min="0" class="num-input" name="tariffs[<?= (int)$row['id'] ?>][night_charge]" value="<?= htmlspecialchars((string)$row['night_charge'], ENT_QUOTES, 'UTF-8') ?>" placeholder="0.00">

                                        </td>

                                        <td>

                                            <label class="checkbox-container">

                                                <input type="hidden" name="tariffs[<?= (int)$row['id'] ?>][is_verified]" value="0">

                                                <input type="checkbox" name="tariffs[<?= (int)$row['id'] ?>][is_verified]" value="1" <?= (int)$row['is_verified'] === 1 ? 'checked' : '' ?>>

                                                <span class="badge <?= (int)$row['is_verified'] === 1 ? 'badge-verified' : 'badge-sample' ?>">

                                                    <?= (int)$row['is_verified'] === 1 ? 'Verified' : 'Sample' ?>

                                                </span>

                                            </label>

                                        </td>

                                        <td>

                                            <button type="button" class="btn btn-secondary btn-sm single-save-btn" data-id="<?= (int)$row['id'] ?>">Save</button>

                                            <span class="status-msg" id="status-<?= (int)$row['id'] ?>"></span>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            </tbody>

                        </table>



                    <?php elseif ($activeTab === 'airport'): ?>

                        <!-- AIRPORT TAB -->

                        <table class="tariff-table" id="tariffsTable">

                            <thead>

                                <tr>

                                    <th>Vehicle</th>

                                    <!-- <th>Distance Band</th> -->

                                    <th>Rate (₹/km)</th>

                                    <th>Waiting (₹/30m)</th>

                                    <th>Status</th>

                                    <th>Action</th>

                                </tr>

                            </thead>

                            <tbody>

                                <?php foreach ($tariffsByTab['airport'] as $row): ?>

                                    <tr id="row-<?= (int)$row['id'] ?>" data-cab="<?= htmlspecialchars($row['cab_key'], ENT_QUOTES, 'UTF-8') ?>">

                                        <td>

                                            <div class="cab-title"><?= htmlspecialchars($row['cab_name'], ENT_QUOTES, 'UTF-8') ?></div>

                                            <div class="cab-sub"><?= htmlspecialchars($row['category'], ENT_QUOTES, 'UTF-8') ?></div>

                                        </td>

                                        <!-- <td>
                                            <strong><?= htmlspecialchars($row['package_name'], ENT_QUOTES, 'UTF-8') ?></strong>
                                            <div class="cab-sub">Band: <?= (int)$row['km_limit'] ?> km limit</div>
                                        </td> -->
                                        <td>

                                            <input type="number" step="0.01" min="0" class="num-input" name="tariffs[<?= (int)$row['id'] ?>][extra_km_rate]" value="<?= htmlspecialchars((string)$row['extra_km_rate'], ENT_QUOTES, 'UTF-8') ?>" required>

                                        </td>

                                        <td>

                                            <input type="number" step="0.01" min="0" class="num-input" name="tariffs[<?= (int)$row['id'] ?>][waiting_charge]" value="<?= htmlspecialchars((string)$row['waiting_charge'], ENT_QUOTES, 'UTF-8') ?>" required>

                                        </td>

                                        <td>

                                            <label class="checkbox-container">

                                                <input type="hidden" name="tariffs[<?= (int)$row['id'] ?>][is_verified]" value="0">

                                                <input type="checkbox" name="tariffs[<?= (int)$row['id'] ?>][is_verified]" value="1" <?= (int)$row['is_verified'] === 1 ? 'checked' : '' ?>>

                                                <span class="badge <?= (int)$row['is_verified'] === 1 ? 'badge-verified' : 'badge-sample' ?>">

                                                    <?= (int)$row['is_verified'] === 1 ? 'Verified' : 'Sample' ?>

                                                </span>

                                            </label>

                                        </td>

                                        <td>

                                            <button type="button" class="btn btn-secondary btn-sm single-save-btn" data-id="<?= (int)$row['id'] ?>">Save</button>

                                            <span class="status-msg" id="status-<?= (int)$row['id'] ?>"></span>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            </tbody>

                        </table>

                    <?php endif; ?>

                </div>

            </form>

            <?php endif; ?>

        </div>



        <!-- Recent Audit Log History -->

        <div class="card">

            <h2 style="font-size: 1.15rem; margin-bottom: 1rem; color: #cbd5e1;">Recent Tariff Update Audits</h2>

            <?php if (empty($auditLogs)): ?>

                <p style="color: var(--text-dim); font-size: 0.9rem;">No tariff modifications recorded yet.</p>

            <?php else: ?>

                <ul class="audit-list">

                    <?php foreach ($auditLogs as $log): ?>

                        <li class="audit-item">

                            <div>

                                <strong><?= htmlspecialchars($log['cab_name'] ?? 'Tariff #' . $log['tariff_id'], ENT_QUOTES, 'UTF-8') ?></strong>

                                <span style="color: var(--text-dim); margin-left: 0.5rem; font-size: 0.8rem;">

                                    (<?= htmlspecialchars($log['trip_type'] ?? '', ENT_QUOTES, 'UTF-8') ?> - <?= htmlspecialchars($log['package_name'] ?? '', ENT_QUOTES, 'UTF-8') ?>)

                                </span>

                                <div style="color: #94a3b8; font-size: 0.8rem; margin-top: 0.2rem;">

                                    Updated by <strong><?= htmlspecialchars($log['changed_by'] ?? 'admin', ENT_QUOTES, 'UTF-8') ?></strong>

                                </div>

                            </div>

                            <div class="audit-time">

                                <?= htmlspecialchars($log['changed_at'], ENT_QUOTES, 'UTF-8') ?>

                            </div>

                        </li>

                    <?php endforeach; ?>

                </ul>

            <?php endif; ?>

        </div>

    </main>



    <script>

        const availabilityTab = <?= json_encode($activeTab === 'available_cab_by_trip') ?>;

        if (availabilityTab) {

            const csrfToken = <?= json_encode($csrfToken) ?>;

            const labels = { local: 'Local', rental: 'Rental', outstation_oneway: 'Outstation One Way', outstation_round: 'Round Trip', airport: 'Airport' };

            const matrix = document.getElementById('availabilityMatrix');

            const status = document.getElementById('availabilityStatus');

            const save = document.getElementById('saveAvailability');

            let original = null, state = null, cabs = [], trips = [];

            function changed() { save.disabled = !state || JSON.stringify(state) === JSON.stringify(original); }

            function render() {

                const table = document.createElement('table'); table.className = 'tariff-table availability-table';

                const head = document.createElement('thead');

                head.innerHTML = '<tr><th>Trip type</th><th>Available cabs</th></tr>'; table.appendChild(head);

                const body = document.createElement('tbody');

                trips.forEach(function (trip) {

                    const row = document.createElement('tr'), tripCell = document.createElement('td'), cabCell = document.createElement('td');

                    tripCell.textContent = labels[trip] || trip;

                    const controls = document.createElement('div'); controls.className = 'availability-controls';

                    cabs.forEach(function (cab) {

                        const label = document.createElement('label'); label.className = 'availability-option';

                        const input = document.createElement('input'); input.type = 'checkbox'; input.checked = !!state[trip][cab.cab_key]; input.dataset.trip = trip; input.dataset.cab = cab.cab_key;

                        input.addEventListener('change', function () {

                            state[trip][cab.cab_key] = input.checked;

                            status.textContent = controls.querySelectorAll('input:checked').length ? '' : 'At least one cab must remain enabled for each trip type.';

                            changed();

                        });

                        label.append(input, document.createTextNode(cab.category + ' · ' + cab.name)); controls.appendChild(label);

                    });

                    ['Select all', 'Clear all'].forEach(function (title) {

                        const button = document.createElement('button'); button.type = 'button'; button.className = 'availability-bulk'; button.textContent = title;

                        button.addEventListener('click', function () {

                            const value = title === 'Select all';

                            cabs.forEach(function (cab) { state[trip][cab.cab_key] = value; });

                            status.textContent = value ? '' : 'At least one cab must remain enabled for each trip type.';

                            render(); changed();

                        }); controls.appendChild(button);

                    });

                    cabCell.appendChild(controls); row.append(tripCell, cabCell); body.appendChild(row);

                });

                table.appendChild(body); matrix.replaceChildren(table);

            }

            fetch('cab_trip_availability.php', { credentials: 'same-origin' }).then(function (response) {

                if (!response.ok) throw new Error('Could not load cab availability.'); return response.json();

            }).then(function (result) {

                trips = result.trips; cabs = result.cabs; state = result.availability; original = JSON.parse(JSON.stringify(state)); render(); status.textContent = '';

            }).catch(function (error) { status.textContent = error.message; status.style.color = 'var(--danger)'; });

            save.addEventListener('click', function () {

                if (save.disabled) return;

                save.disabled = true; status.textContent = 'Saving…'; status.style.color = 'var(--text-dim)';

                fetch('cab_trip_availability.php', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ csrf_token: csrfToken, availability: state }) })

                    .then(function (response) { return response.json().then(function (body) { if (!response.ok) throw new Error(body.error || 'Save failed.'); return body; }); })

                    .then(function (body) { original = JSON.parse(JSON.stringify(state)); status.textContent = body.message; status.style.color = 'var(--success)'; })

                    .catch(function (error) { status.textContent = error.message; status.style.color = 'var(--danger)'; })

                    .finally(changed);

            });

            document.querySelectorAll('.tabs a').forEach(function (link) { link.addEventListener('click', function (event) { if (!save.disabled && !window.confirm('You have unsaved changes. Leave this tab?')) event.preventDefault(); }); });

        }

        // Vehicle and Hours Filter

        const filterVehicle = document.getElementById('filterVehicle');

        const filterHours = document.getElementById('filterHours');

        const rows = document.querySelectorAll('#tariffsTable tbody tr');



        function applyFilters() {

            const selectedVehicle = filterVehicle ? filterVehicle.value : 'all';

            const selectedHours = filterHours ? filterHours.value : 'all';



            rows.forEach(row => {

                const cabMatch = (selectedVehicle === 'all' || row.dataset.cab === selectedVehicle);

                const hoursMatch = (selectedHours === 'all' || !row.dataset.hours || row.dataset.hours === selectedHours);



                if (cabMatch && hoursMatch) {

                    row.style.display = '';

                } else {

                    row.style.display = 'none';

                }

            });

        }



        if (filterVehicle) filterVehicle.addEventListener('change', applyFilters);

        if (filterHours) filterHours.addEventListener('change', applyFilters);



        // Interactive AJAX save for individual rows

        document.querySelectorAll('.single-save-btn').forEach(button => {

            button.addEventListener('click', async function () {

                const tariffId = this.dataset.id;

                const row = document.getElementById('row-' + tariffId);

                const statusSpan = document.getElementById('status-' + tariffId);

                const csrfToken = '<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>';

                const activeTab = '<?= htmlspecialchars($activeTab, ENT_QUOTES, 'UTF-8') ?>';



                const formData = new FormData();

                formData.append('csrf_token', csrfToken);

                formData.append('tariff_id', tariffId);

                formData.append('active_tab', activeTab);

                formData.append('active_ac', '<?= $activeLocalAc === 1 ? 'ac' : 'non_ac' ?>');



                // Collect inputs from this row

                row.querySelectorAll('input').forEach(input => {

                    if (input.type === 'checkbox') {

                        formData.append(input.name.split(']').pop().replace('[', ''), input.checked ? '1' : '0');

                    } else if (input.type !== 'hidden') {

                        const parts = input.name.split('[');

                        const fieldName = parts[parts.length - 1].replace(']', '');

                        formData.append(fieldName, input.value);

                    }

                });



                this.disabled = true;

                this.textContent = 'Saving...';

                statusSpan.style.display = 'inline';

                statusSpan.style.color = '#94a3b8';

                statusSpan.textContent = '';



                try {

                    const response = await fetch('save_tariff.php?format=json', {

                        method: 'POST',

                        headers: { 'X-Requested-With': 'XMLHttpRequest' },

                        body: formData

                    });

                    const result = await response.json();



                    if (result.success) {

                        statusSpan.style.color = '#34d399';

                        statusSpan.textContent = '✓ Saved';

                        // Update badge

                        const isVerifiedCheckbox = row.querySelector('input[type="checkbox"]');

                        const badge = row.querySelector('.badge-verified, .badge-sample');

                        if (badge && isVerifiedCheckbox) {

                            if (isVerifiedCheckbox.checked) {

                                badge.className = 'badge badge-verified';

                                badge.textContent = 'Verified';

                            } else {

                                badge.className = 'badge badge-sample';

                                badge.textContent = 'Sample';

                            }

                        }

                    } else {

                        statusSpan.style.color = '#f87171';

                        statusSpan.textContent = '⚠ ' + (result.message || 'Error');

                    }

                } catch (err) {

                    statusSpan.style.color = '#f87171';

                    statusSpan.textContent = '⚠ Network error';

                } finally {

                    this.disabled = false;

                    this.textContent = 'Save';

                    setTimeout(() => {

                        if (statusSpan.textContent === '✓ Saved') {

                            statusSpan.style.display = 'none';

                        }

                    }, 3000);

                }

            });

        });

    </script>

</body>

</html>

