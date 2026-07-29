<?php
session_start();
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header('Location: index.php');
    exit;
}

/* ============================================================
   DB CONNECTION
   ============================================================ */
$db = new mysqli('localhost', 'root', '', 'ramyum_fleet', 3307);
if ($db->connect_error) {
    die('DB connection failed: ' . $db->connect_error);
}

function esc($val) { global $db; return mysqli_real_escape_string($db, trim($val)); }
function h($val)   { return htmlspecialchars($val, ENT_QUOTES, 'UTF-8'); }

/* ============================================================
   FLEET & VEHICLE MANAGEMENT — CRUD
   ============================================================ */
$fleet_msg      = '';
$editVehicle    = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['fleet_action'])) {
    $fa = $_POST['fleet_action'];

    if ($fa === 'add') {
        $vc = esc($_POST['vehicle_code'] ?? '');
        $pl = esc($_POST['plate']        ?? '');
        $ty = esc($_POST['type']         ?? '');
        $dr = esc($_POST['driver']       ?? '');
        $st = esc($_POST['status']       ?? 'Available');
        if ($vc && $pl && $ty && $dr) {
            $s = $db->prepare("INSERT INTO vehicles (vehicle_code,plate_number,vehicle_type,driver_name,status) VALUES (?,?,?,?,?)");
            $s->bind_param('sssss', $vc, $pl, $ty, $dr, $st);
            $fleet_msg = $s->execute() ? 'Vehicle added.' : 'Error: '.$s->error;
            $s->close();
        } else { $fleet_msg = 'Please fill in all fields.'; }
    }

    if ($fa === 'update') {
        $id = (int)($_POST['id'] ?? 0);
        $vc = esc($_POST['vehicle_code'] ?? '');
        $pl = esc($_POST['plate']        ?? '');
        $ty = esc($_POST['type']         ?? '');
        $dr = esc($_POST['driver']       ?? '');
        $st = esc($_POST['status']       ?? 'Available');
        if ($id && $vc && $pl && $ty && $dr) {
            $s = $db->prepare("UPDATE vehicles SET vehicle_code=?,plate_number=?,vehicle_type=?,driver_name=?,status=? WHERE id=?");
            $s->bind_param('sssssi', $vc, $pl, $ty, $dr, $st, $id);
            $fleet_msg = $s->execute() ? 'Vehicle updated.' : 'Error: '.$s->error;
            $s->close();
        }
    }

    if ($fa === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id) {
            $s = $db->prepare("DELETE FROM vehicles WHERE id=?");
            $s->bind_param('i', $id);
            $fleet_msg = $s->execute() ? 'Vehicle deleted.' : 'Error: '.$s->error;
            $s->close();
        }
    }
}

if (isset($_GET['edit_vehicle']) && is_numeric($_GET['edit_vehicle'])) {
    $r = $db->query("SELECT * FROM vehicles WHERE id=".(int)$_GET['edit_vehicle']." LIMIT 1");
    $editVehicle = $r ? $r->fetch_assoc() : null;
}

$r_vehicles = $db->query("SELECT * FROM vehicles ORDER BY id DESC");
$vehicles   = $r_vehicles ? $r_vehicles->fetch_all(MYSQLI_ASSOC) : [];

/* ============================================================
   VEHICLE RESERVATION & DISPATCH — CRUD
   ============================================================ */
$res_msg = '';

if (isset($_GET['delete_res'])) {
    $id = (int)$_GET['delete_res'];
    $s  = $db->prepare("DELETE FROM reservations WHERE id=?");
    $s->bind_param('i', $id); $s->execute(); $s->close();
    header('Location: dashboard.php?section=reservation'); exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['res_action'])) {
    $ra  = $_POST['res_action'];
    $rid = esc($_POST['res_id']      ?? '');
    $veh = esc($_POST['vehicle']     ?? '');
    $drv = esc($_POST['driver']      ?? '');
    $dst = esc($_POST['destination'] ?? '');
    $rdt = esc($_POST['res_date']    ?? '');
    $rst = esc($_POST['status']      ?? 'Pending');

    if ($ra === 'add') {
        $s = $db->prepare("INSERT INTO reservations (res_id,vehicle,driver,destination,res_date,status) VALUES (?,?,?,?,?,?)");
        $s->bind_param('ssssss', $rid, $veh, $drv, $dst, $rdt, $rst);
        $res_msg = $s->execute() ? 'Reservation saved.' : 'Error: '.$s->error;
        $s->close();
    }
    if ($ra === 'update') {
        $id = (int)($_POST['id'] ?? 0);
        $s  = $db->prepare("UPDATE reservations SET res_id=?,vehicle=?,driver=?,destination=?,res_date=?,status=? WHERE id=?");
        $s->bind_param('ssssssi', $rid, $veh, $drv, $dst, $rdt, $rst, $id);
        $res_msg = $s->execute() ? 'Reservation updated.' : 'Error: '.$s->error;
        $s->close();
    }
}

$editReservation = null;
if (isset($_GET['edit_res']) && is_numeric($_GET['edit_res'])) {
    $r = $db->query("SELECT * FROM reservations WHERE id=".(int)$_GET['edit_res']." LIMIT 1");
    $editReservation = $r ? $r->fetch_assoc() : null;
}

$r_res        = $db->query("SELECT * FROM reservations ORDER BY id DESC");
$reservations = $r_res ? $r_res->fetch_all(MYSQLI_ASSOC) : [];

$r_avail      = $db->query("SELECT * FROM vehicles WHERE status='Available' ORDER BY vehicle_code ASC");
$availVehicles = $r_avail ? $r_avail->fetch_all(MYSQLI_ASSOC) : [];

/* ============================================================
   ACTIVE SECTION (from URL ?section=xxx)
   ============================================================ */
$activeSection = $_GET['section'] ?? 'overview';

/* ============================================================
   TRANSPORT COST ANALYSIS — TABLE SETUP + CRUD
   ============================================================ */

// Auto-create table if not exists
$db->query("CREATE TABLE IF NOT EXISTS transport_costs (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    trip_date    DATE         NOT NULL,
    vehicle_code VARCHAR(50)  NOT NULL,
    driver_name  VARCHAR(100) NOT NULL,
    distance_km  DECIMAL(8,2) NOT NULL DEFAULT 0,
    fuel_liters  DECIMAL(8,2) NOT NULL DEFAULT 0,
    fuel_price   DECIMAL(8,2) NOT NULL DEFAULT 0,
    toll_fee     DECIMAL(8,2) NOT NULL DEFAULT 0,
    other_cost   DECIMAL(8,2) NOT NULL DEFAULT 0,
    notes        VARCHAR(255) DEFAULT '',
    created_at   TIMESTAMP    DEFAULT CURRENT_TIMESTAMP
)");

$cost_msg = '';

// DELETE
if (isset($_GET['delete_cost'])) {
    $cid = (int)$_GET['delete_cost'];
    $s = $db->prepare("DELETE FROM transport_costs WHERE id=?");
    $s->bind_param('i', $cid); $s->execute(); $s->close();
    header('Location: dashboard.php?section=cost'); exit;
}

// ADD / UPDATE
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cost_action'])) {
    $ca   = $_POST['cost_action'];
    $date = esc($_POST['trip_date']    ?? date('Y-m-d'));
    $vc   = esc($_POST['vehicle_code'] ?? '');
    $drv  = esc($_POST['driver_name']  ?? '');
    $km   = (float)($_POST['distance_km']  ?? 0);
    $lit  = (float)($_POST['fuel_liters']  ?? 0);
    $pri  = (float)($_POST['fuel_price']   ?? 0);
    $toll = (float)($_POST['toll_fee']     ?? 0);
    $oth  = (float)($_POST['other_cost']   ?? 0);
    $note = esc($_POST['notes']            ?? '');

    if ($ca === 'add') {
        $s = $db->prepare("INSERT INTO transport_costs (trip_date,vehicle_code,driver_name,distance_km,fuel_liters,fuel_price,toll_fee,other_cost,notes) VALUES (?,?,?,?,?,?,?,?,?)");
        $s->bind_param('sssddddds', $date,$vc,$drv,$km,$lit,$pri,$toll,$oth,$note);
        $cost_msg = $s->execute() ? 'Cost record added.' : 'Error: '.$s->error;
        $s->close();
    }
    if ($ca === 'update') {
        $cid = (int)($_POST['id'] ?? 0);
        $s = $db->prepare("UPDATE transport_costs SET trip_date=?,vehicle_code=?,driver_name=?,distance_km=?,fuel_liters=?,fuel_price=?,toll_fee=?,other_cost=?,notes=? WHERE id=?");
        $s->bind_param('sssdddddsi', $date,$vc,$drv,$km,$lit,$pri,$toll,$oth,$note,$cid);
        $cost_msg = $s->execute() ? 'Record updated.' : 'Error: '.$s->error;
        $s->close();
    }
}

// FETCH all records
$r_costs = $db->query("SELECT *, (fuel_liters * fuel_price) AS fuel_cost, (fuel_liters * fuel_price + toll_fee + other_cost) AS total_cost FROM transport_costs ORDER BY trip_date DESC");
$cost_records = $r_costs ? $r_costs->fetch_all(MYSQLI_ASSOC) : [];

// AGGREGATES
$agg = $db->query("SELECT
    SUM(fuel_liters * fuel_price)                   AS total_fuel_cost,
    SUM(toll_fee)                                   AS total_toll,
    SUM(other_cost)                                 AS total_other,
    SUM(fuel_liters * fuel_price + toll_fee + other_cost) AS grand_total,
    SUM(distance_km)                                AS total_km,
    SUM(fuel_liters)                                AS total_liters,
    AVG(fuel_price)                                 AS avg_price_per_liter,
    COUNT(*)                                        AS total_trips
    FROM transport_costs")->fetch_assoc();

// Cost per km (grand total / total km)
$cost_per_km = ($agg['total_km'] > 0) ? round($agg['grand_total'] / $agg['total_km'], 2) : 0;
// Fuel efficiency (km per liter)
$km_per_liter = ($agg['total_liters'] > 0) ? round($agg['total_km'] / $agg['total_liters'], 2) : 0;

// DAILY chart data — last 14 days
$chart_rows = $db->query("
    SELECT trip_date,
           SUM(fuel_liters * fuel_price) AS fuel_cost,
           SUM(toll_fee + other_cost)    AS other_cost,
           SUM(fuel_liters * fuel_price + toll_fee + other_cost) AS total_cost
    FROM transport_costs
    WHERE trip_date >= DATE_SUB(CURDATE(), INTERVAL 14 DAY)
    GROUP BY trip_date
    ORDER BY trip_date ASC");
$chart_labels = $chart_fuel = $chart_other = $chart_total = [];
if ($chart_rows) {
    while ($crow = $chart_rows->fetch_assoc()) {
        $chart_labels[] = date('D M-d', strtotime($crow['trip_date']));
        $chart_fuel[]   = round((float)$crow['fuel_cost'], 2);
        $chart_other[]  = round((float)$crow['other_cost'], 2);
        $chart_total[]  = round((float)$crow['total_cost'], 2);
    }
}

/* KPI counts for overview */
$kpi_vehicles   = $db->query("SELECT COUNT(*) c FROM vehicles")->fetch_assoc()['c'] ?? 0;
$kpi_available  = $db->query("SELECT COUNT(*) c FROM vehicles WHERE status='Available'")->fetch_assoc()['c'] ?? 0;
$kpi_ontrip     = $db->query("SELECT COUNT(*) c FROM vehicles WHERE status='On Trip'")->fetch_assoc()['c'] ?? 0;
$kpi_reserv     = $db->query("SELECT COUNT(*) c FROM reservations")->fetch_assoc()['c'] ?? 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>RAM-YUM Fleet &amp; Transport Management</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&family=Poppins:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="dashboard.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://unpkg.com/lucide@latest"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        /* ── MODULE SECTION PANEL ── */
        .module-section { display: none; }
        .module-section.active { display: block; animation: fadeIn .35s ease; }
        @keyframes fadeIn { from { opacity:0; transform:translateY(10px); } to { opacity:1; transform:translateY(0); } }

        /* ── PAGE TITLE BAR ── */
        .page-title-bar {
            display: flex; align-items: center; justify-content: space-between;
            background: rgba(255,255,255,.95); border: 3px solid var(--primary-brown);
            border-radius: 14px; padding: 18px 26px; margin-bottom: 24px;
            box-shadow: 0 4px 14px rgba(0,0,0,.08);
        }
        .page-title-bar h2 {
            font-size: 22px; font-weight: 900; color: var(--primary-red);
            text-shadow: 1px 1px 0 #000;
        }

        /* ── KPI GRID ── */
        .kpi-grid { display: grid; grid-template-columns: repeat(auto-fit,minmax(200px,1fr)); gap:18px; margin-bottom:24px; }
        .kpi-card {
            background: rgba(255,255,255,.95); border: 3px solid var(--primary-brown);
            border-radius: 14px; padding: 22px 20px;
            display: flex; align-items: center; gap:16px;
            box-shadow: 0 4px 14px rgba(0,0,0,.08);
            transition: transform .25s, box-shadow .25s;
        }
        .kpi-card:hover { transform:translateY(-4px); box-shadow:0 8px 22px rgba(0,0,0,.14); }
        .kpi-icon { font-size:34px; flex-shrink:0; }
        .kpi-label { font-size:12px; font-weight:700; color:#777; text-transform:uppercase; letter-spacing:.5px; }
        .kpi-value { font-size:30px; font-weight:900; color:#222; line-height:1.1; }

        /* ── MODULE CARD ── */
        .mod-card {
            background: rgba(255,255,255,.95); border: 3px solid var(--primary-brown);
            border-radius: 14px; padding: 24px; margin-bottom: 24px;
            box-shadow: 0 4px 14px rgba(0,0,0,.08);
        }
        .mod-card-header {
            display:flex; align-items:center; justify-content:space-between;
            margin-bottom: 18px; padding-bottom: 14px;
            border-bottom: 2px solid rgba(139,69,19,.15);
        }
        .mod-card-header h3 { font-size:17px; font-weight:800; color:var(--primary-red); }

        /* ── ACTION BUTTONS ── */
        .btn-primary {
            background: var(--primary-red); color:#fff;
            border: 2px solid var(--primary-brown); border-radius:9px;
            padding: 9px 18px; font-weight:800; font-size:13px;
            cursor:pointer; transition:all .25s; display:inline-flex; align-items:center; gap:6px;
        }
        .btn-primary:hover { background:var(--primary-red-dark); transform:translateY(-2px); box-shadow:0 4px 12px rgba(255,51,51,.4); }
        .btn-secondary {
            background:#fff; color:var(--primary-brown);
            border: 2px solid var(--primary-brown); border-radius:9px;
            padding: 9px 18px; font-weight:700; font-size:13px; cursor:pointer; transition:all .25s;
        }
        .btn-secondary:hover { background:rgba(139,69,19,.08); }
        .btn-sm { padding:5px 12px; font-size:12px; }
        .btn-danger { background:#c0392b; border-color:#7b241c; }
        .btn-danger:hover { background:#a93226; }

        /* ── TABLE ── */
        .mod-table { width:100%; border-collapse:collapse; font-size:13px; }
        .mod-table thead tr { background: linear-gradient(135deg,var(--primary-red),#ff5555); color:#fff; }
        .mod-table th { padding:11px 14px; text-align:left; font-weight:700; white-space:nowrap; }
        .mod-table tbody tr { border-bottom:1px solid rgba(139,69,19,.12); transition:background .2s; }
        .mod-table tbody tr:hover { background:rgba(255,51,51,.04); }
        .mod-table td { padding:10px 14px; color:#333; vertical-align:middle; }
        .table-wrap { overflow-x:auto; border-radius:10px; border:2px solid rgba(139,69,19,.15); }

        /* ── STATUS BADGES ── */
        .badge {
            display:inline-block; padding:3px 10px; border-radius:20px;
            font-size:11px; font-weight:700; letter-spacing:.3px;
        }
        .badge-green  { background:#d4edda; color:#155724; }
        .badge-red    { background:#f8d7da; color:#721c24; }
        .badge-yellow { background:#fff3cd; color:#856404; }
        .badge-blue   { background:#d1ecf1; color:#0c5460; }
        .badge-grey   { background:#e2e3e5; color:#383d41; }

        /* ── MODAL ── */
        .modal-overlay {
            display:none; position:fixed; inset:0;
            background:rgba(0,0,0,.55); z-index:2000;
            align-items:center; justify-content:center;
        }
        .modal-overlay.open { display:flex; }
        .modal-box {
            background:#fff; border: 3px solid var(--primary-brown);
            border-radius:16px; width:100%; max-width:500px; max-height:90vh;
            overflow-y:auto; padding:28px 30px;
            box-shadow:0 20px 60px rgba(0,0,0,.3); animation: fadeIn .3s ease;
        }
        .modal-box h3 { font-size:18px; font-weight:900; color:var(--primary-red); margin-bottom:20px; }
        .form-group { margin-bottom:16px; }
        .form-group label { display:block; font-weight:700; font-size:13px; color:#444; margin-bottom:6px; }
        .form-group input,
        .form-group select,
        .form-group textarea {
            width:100%; padding:10px 13px;
            border:2px solid rgba(139,69,19,.4); border-radius:9px;
            font-size:14px; font-family:inherit; transition:border .25s;
        }
        .form-group input:focus,
        .form-group select:focus { outline:none; border-color:var(--primary-red); box-shadow:0 0 0 3px rgba(255,51,51,.1); }
        .form-row { display:grid; grid-template-columns:1fr 1fr; gap:14px; }
        .modal-footer { display:flex; gap:10px; justify-content:flex-end; margin-top:20px; padding-top:16px; border-top:2px solid rgba(139,69,19,.15); }

        /* ── ALERT MSG ── */
        .alert-box {
            padding:12px 16px; border-radius:9px; margin-bottom:18px;
            font-size:13px; font-weight:600; display:flex; align-items:center; gap:8px;
        }
        .alert-success { background:#d4edda; color:#155724; border:1px solid #c3e6cb; }
        .alert-error   { background:#f8d7da; color:#721c24; border:1px solid #f5c6cb; }

        /* ── LOG FEED ── */
        .log-feed { display:flex; flex-direction:column; gap:12px; }
        .log-item {
            padding:13px 16px; border-radius:10px;
            border-left:5px solid #ccc; background:#fafafa;
            font-size:13px; line-height:1.6;
        }
        .log-item.warning { border-color:#e67e22; background:#fff8f0; }
        .log-item.success { border-color:#27ae60; background:#f0fff4; }
        .log-item.info    { border-color:#2980b9; background:#f0f8ff; }
        .log-time { font-weight:800; color:#555; margin-right:8px; }
        .log-device { background:#eedcca; color:#333; padding:2px 8px; border-radius:5px; font-size:11px; font-weight:700; margin-right:6px; }

        /* ── ROUTE MAP PLACEHOLDER ── */
        .mock-map {
            background: linear-gradient(135deg,#e8f4f8,#d6eaf8);
            border: 2px dashed rgba(139,69,19,.3); border-radius:12px;
            min-height:220px; position:relative; overflow:hidden;
            display:flex; align-items:center; justify-content:center;
        }
        .mock-map .map-label { font-size:14px; color:#777; font-weight:600; }
        .map-pin { position:absolute; font-size:22px; }

        /* ── OVERVIEW SHORTCUT CARDS ── */
        .shortcut-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(200px,1fr)); gap:16px; margin-top:8px; }
        .shortcut-card {
            background:rgba(255,255,255,.95); border:3px solid var(--primary-brown);
            border-radius:14px; padding:22px; text-align:center; cursor:pointer;
            transition:all .25s; box-shadow:0 4px 14px rgba(0,0,0,.07);
            text-decoration:none; display:block;
        }
        .shortcut-card:hover { transform:translateY(-5px); box-shadow:0 10px 26px rgba(0,0,0,.15); border-color:var(--primary-red); }
        .shortcut-card .sc-icon { font-size:38px; margin-bottom:10px; }
        .shortcut-card .sc-title { font-size:13px; font-weight:800; color:var(--primary-red); }

        /* ── CHART CONTAINER ── */
        .chart-wrap { position:relative; height:300px; }

        /* Traffic colours for route table */
        .traffic-heavy { color:#c0392b; font-weight:700; }
        .traffic-light { color:#27ae60; font-weight:700; }
        .traffic-mod   { color:#e67e22; font-weight:700; }
    </style>
</head>
<body>
<div class="dashboard-container">

    <!-- ══════════════════ HEADER ══════════════════ -->
    <header class="dashboard-header">
        <div class="header-left">
            <img src="assets/images/ramyumlogo.jpg" alt="Logo" class="header-logo">
            <h1>RAM-YUM Fleet &amp; Transport</h1>
        </div>
        <div class="header-right">
            <span class="user-info">👤 <?= h($_SESSION['username'] ?? 'Admin') ?></span>
            <button class="logout-btn" onclick="window.location.href='logout.php'">Logout</button>
        </div>
    </header>

    <div class="main-content">

        <!-- ══════════════════ SIDEBAR ══════════════════ -->
        <aside class="sidebar">
            <nav class="sidebar-nav">

                <div class="nav-item <?= $activeSection==='overview'?'active':'' ?>">
                    <a href="javascript:void(0)" onclick="showSection('overview')" class="nav-link">
                        <i data-lucide="layout-dashboard" class="nav-icon"></i>
                        <span class="nav-text">Dashboard Overview</span>
                    </a>
                </div>

                <!-- Fleet Management -->
                <div class="nav-section">
                    <div class="nav-section-header" onclick="toggleSection(this)">
                        <i data-lucide="truck" class="nav-icon"></i>
                        <span class="nav-text">FLEET MANAGEMENT</span>
                        <i data-lucide="chevron-down" class="nav-arrow"></i>
                    </div>
                    <div class="nav-section-content">
                        <div class="nav-item <?= $activeSection==='fleet'?'active':'' ?>">
                            <a href="javascript:void(0)" onclick="showSection('fleet')" class="nav-link sub-link">
                                <i data-lucide="truck" class="nav-icon-small"></i>
                                <span class="nav-text">Fleet &amp; Vehicle Mgmt</span>
                            </a>
                        </div>
                        <div class="nav-item <?= $activeSection==='reservation'?'active':'' ?>">
                            <a href="javascript:void(0)" onclick="showSection('reservation')" class="nav-link sub-link">
                                <i data-lucide="calendar-check" class="nav-icon-small"></i>
                                <span class="nav-text">Reservation &amp; Dispatch</span>
                            </a>
                        </div>
                    </div>
                </div>

                <!-- Driver & Trip -->
                <div class="nav-section">
                    <div class="nav-section-header" onclick="toggleSection(this)">
                        <i data-lucide="user-check" class="nav-icon"></i>
                        <span class="nav-text">DRIVER &amp; TRIP</span>
                        <i data-lucide="chevron-down" class="nav-arrow"></i>
                    </div>
                    <div class="nav-section-content">
                        <div class="nav-item <?= $activeSection==='driver'?'active':'' ?>">
                            <a href="javascript:void(0)" onclick="showSection('driver')" class="nav-link sub-link">
                                <i data-lucide="activity" class="nav-icon-small"></i>
                                <span class="nav-text">Driver &amp; Trip Monitoring</span>
                            </a>
                        </div>
                        <div class="nav-item <?= $activeSection==='route'?'active':'' ?>">
                            <a href="javascript:void(0)" onclick="showSection('route')" class="nav-link sub-link">
                                <i data-lucide="map" class="nav-icon-small"></i>
                                <span class="nav-text">Route Planning &amp; Optimization</span>
                            </a>
                        </div>
                    </div>
                </div>

                <!-- Finance & Fuel -->
                <div class="nav-section">
                    <div class="nav-section-header" onclick="toggleSection(this)">
                        <i data-lucide="bar-chart-3" class="nav-icon"></i>
                        <span class="nav-text">FINANCE &amp; FUEL</span>
                        <i data-lucide="chevron-down" class="nav-arrow"></i>
                    </div>
                    <div class="nav-section-content">
                        <div class="nav-item <?= $activeSection==='fuel'?'active':'' ?>">
                            <a href="javascript:void(0)" onclick="showSection('fuel')" class="nav-link sub-link">
                                <i data-lucide="fuel" class="nav-icon-small"></i>
                                <span class="nav-text">Fuel Management System</span>
                            </a>
                        </div>
                        <div class="nav-item <?= $activeSection==='cost'?'active':'' ?>">
                            <a href="javascript:void(0)" onclick="showSection('cost')" class="nav-link sub-link">
                                <i data-lucide="trending-up" class="nav-icon-small"></i>
                                <span class="nav-text">Transport Cost Analysis</span>
                            </a>
                        </div>
                    </div>
                </div>

                <!-- Operations -->
                <div class="nav-section">
                    <div class="nav-section-header" onclick="toggleSection(this)">
                        <i data-lucide="shield" class="nav-icon"></i>
                        <span class="nav-text">OPERATIONS</span>
                        <i data-lucide="chevron-down" class="nav-arrow"></i>
                    </div>
                    <div class="nav-section-content">
                        <div class="nav-item <?= $activeSection==='logs'?'active':'' ?>">
                            <a href="javascript:void(0)" onclick="showSection('logs')" class="nav-link sub-link">
                                <i data-lucide="radio" class="nav-icon-small"></i>
                                <span class="nav-text">Mobile Command Logs</span>
                            </a>
                        </div>
                    </div>
                </div>

                <!-- Session -->
                <div class="nav-section">
                    <div class="nav-section-header" onclick="toggleSection(this)">
                        <i data-lucide="power" class="nav-icon"></i>
                        <span class="nav-text">SESSION</span>
                        <i data-lucide="chevron-down" class="nav-arrow"></i>
                    </div>
                    <div class="nav-section-content">
                        <div class="nav-item">
                            <a href="logout.php" class="nav-link sub-link">
                                <i data-lucide="log-out" class="nav-icon-small"></i>
                                <span class="nav-text">Sign Out</span>
                            </a>
                        </div>
                    </div>
                </div>

            </nav>
        </aside>
        <!-- ══════════════════ END SIDEBAR ══════════════════ -->

        <div class="dashboard-content">

            <!-- ══════════════════════════════════════════════
                 SECTION 1 — DASHBOARD OVERVIEW
            ══════════════════════════════════════════════ -->
            <div id="sec-overview" class="module-section <?= $activeSection==='overview'?'active':'' ?>">

                <div class="page-title-bar">
                    <h2>📊 Dashboard Overview</h2>
                    <span style="font-size:13px;color:#777;">RAM-YUM Fleet &amp; Transport Management</span>
                </div>

                <!-- KPI cards -->
                <div class="kpi-grid">
                    <div class="kpi-card">
                        <div class="kpi-icon">🚚</div>
                        <div><div class="kpi-label">Total Vehicles</div><div class="kpi-value"><?= $kpi_vehicles ?></div></div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-icon">✅</div>
                        <div><div class="kpi-label">Available</div><div class="kpi-value"><?= $kpi_available ?></div></div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-icon">🛣️</div>
                        <div><div class="kpi-label">On Trip</div><div class="kpi-value"><?= $kpi_ontrip ?></div></div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-icon">📅</div>
                        <div><div class="kpi-label">Reservations</div><div class="kpi-value"><?= $kpi_reserv ?></div></div>
                    </div>
                </div>

                <!-- Module shortcuts -->
                <div class="mod-card">
                    <div class="mod-card-header"><h3>Quick Access</h3></div>
                    <div class="shortcut-grid">
                        <a class="shortcut-card" href="javascript:void(0)" onclick="showSection('fleet')">
                            <div class="sc-icon">🚗</div>
                            <div class="sc-title">Fleet &amp; Vehicle Management</div>
                        </a>
                        <a class="shortcut-card" href="javascript:void(0)" onclick="showSection('reservation')">
                            <div class="sc-icon">📅</div>
                            <div class="sc-title">Vehicle Reservation &amp; Dispatch</div>
                        </a>
                        <a class="shortcut-card" href="javascript:void(0)" onclick="showSection('driver')">
                            <div class="sc-icon">👤</div>
                            <div class="sc-title">Driver &amp; Trip Monitoring</div>
                        </a>
                        <a class="shortcut-card" href="javascript:void(0)" onclick="showSection('fuel')">
                            <div class="sc-icon">⛽</div>
                            <div class="sc-title">Fuel Management System</div>
                        </a>
                        <a class="shortcut-card" href="javascript:void(0)" onclick="showSection('cost')">
                            <div class="sc-icon">💰</div>
                            <div class="sc-title">Transport Cost Analysis</div>
                        </a>
                        <a class="shortcut-card" href="javascript:void(0)" onclick="showSection('route')">
                            <div class="sc-icon">🗺️</div>
                            <div class="sc-title">Route Planning &amp; Optimization</div>
                        </a>
                        <a class="shortcut-card" href="javascript:void(0)" onclick="showSection('logs')">
                            <div class="sc-icon">🚨</div>
                            <div class="sc-title">Mobile Fleet Command Logs</div>
                        </a>
                    </div>
                </div>

            </div><!-- end overview -->

            <!-- ══════════════════════════════════════════════
                 SECTION 2 — FLEET & VEHICLE MANAGEMENT
            ══════════════════════════════════════════════ -->
            <div id="sec-fleet" class="module-section <?= $activeSection==='fleet'?'active':'' ?>">

                <div class="page-title-bar">
                    <h2>🚗 Fleet &amp; Vehicle Management</h2>
                    <button class="btn-primary" onclick="openModal('vehicleModal')">＋ New Vehicle</button>
                </div>

                <?php if ($fleet_msg): ?>
                    <div class="alert-box alert-success">✅ <?= h($fleet_msg) ?></div>
                <?php endif; ?>

                <div class="mod-card">
                    <div class="mod-card-header">
                        <h3>Registered Vehicles</h3>
                        <span style="font-size:12px;color:#888;"><?= count($vehicles) ?> record(s)</span>
                    </div>
                    <div class="table-wrap">
                        <table class="mod-table">
                            <thead>
                                <tr>
                                    <th>#</th><th>Code</th><th>Plate</th><th>Type</th>
                                    <th>Driver</th><th>Status</th><th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php if (empty($vehicles)): ?>
                                <tr><td colspan="7" style="text-align:center;padding:30px;color:#aaa;">No vehicles found. Add one above.</td></tr>
                            <?php else: foreach ($vehicles as $i => $v): ?>
                                <tr>
                                    <td><?= $i+1 ?></td>
                                    <td><strong><?= h($v['vehicle_code']) ?></strong></td>
                                    <td><?= h($v['plate_number']) ?></td>
                                    <td><?= h($v['vehicle_type']) ?></td>
                                    <td><?= h($v['driver_name']) ?></td>
                                    <td>
                                        <?php
                                            $bc = match($v['status']) {
                                                'Available'   => 'badge-green',
                                                'On Trip'     => 'badge-blue',
                                                'Maintenance' => 'badge-red',
                                                default       => 'badge-grey'
                                            };
                                        ?>
                                        <span class="badge <?= $bc ?>"><?= h($v['status']) ?></span>
                                    </td>
                                    <td style="white-space:nowrap;">
                                        <button class="btn-primary btn-sm"
                                            onclick="openEditVehicle(<?= h(json_encode($v)) ?>)">✏ Edit</button>
                                        <form method="POST" style="display:inline;">
                                            <input type="hidden" name="fleet_action" value="delete">
                                            <input type="hidden" name="id" value="<?= $v['id'] ?>">
                                            <button type="submit" class="btn-primary btn-sm btn-danger"
                                                onclick="return confirm('Delete this vehicle?')">🗑 Delete</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

            </div><!-- end fleet -->

            <!-- Vehicle Modal -->
            <div id="vehicleModal" class="modal-overlay <?= $editVehicle?'open':'' ?>">
                <div class="modal-box">
                    <h3 id="vehicleModalTitle">🚗 Add New Vehicle</h3>
                    <form method="POST" id="vehicleForm">
                        <input type="hidden" name="fleet_action" id="fleetAction" value="add">
                        <input type="hidden" name="id" id="vehicleId" value="">
                        <div class="form-row">
                            <div class="form-group">
                                <label>Vehicle Code</label>
                                <input type="text" name="vehicle_code" id="f_code"
                                    value="<?= h($editVehicle['vehicle_code'] ?? '') ?>"
                                    placeholder="e.g. V001" required>
                            </div>
                            <div class="form-group">
                                <label>Plate Number</label>
                                <input type="text" name="plate" id="f_plate"
                                    value="<?= h($editVehicle['plate_number'] ?? '') ?>"
                                    placeholder="e.g. ABC1234" required>
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="form-group">
                                <label>Vehicle Type</label>
                                <input type="text" name="type" id="f_type"
                                    value="<?= h($editVehicle['vehicle_type'] ?? '') ?>"
                                    placeholder="e.g. Truck, Motorcycle" required>
                            </div>
                            <div class="form-group">
                                <label>Driver Name</label>
                                <input type="text" name="driver" id="f_driver"
                                    value="<?= h($editVehicle['driver_name'] ?? '') ?>"
                                    placeholder="e.g. Juan Dela Cruz" required>
                            </div>
                        </div>
                        <div class="form-group">
                            <label>Status</label>
                            <select name="status" id="f_status">
                                <?php foreach (['Available','On Trip','Maintenance'] as $opt): ?>
                                    <option value="<?= $opt ?>"
                                        <?= (isset($editVehicle['status']) && $editVehicle['status']===$opt)?'selected':'' ?>>
                                        <?= $opt ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn-secondary" onclick="closeModal('vehicleModal')">Cancel</button>
                            <button type="submit" class="btn-primary" id="vehicleSaveBtn">💾 Save Vehicle</button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- ══════════════════════════════════════════════
                 SECTION 3 — VEHICLE RESERVATION & DISPATCH
            ══════════════════════════════════════════════ -->
            <div id="sec-reservation" class="module-section <?= $activeSection==='reservation'?'active':'' ?>">

                <div class="page-title-bar">
                    <h2>📅 Vehicle Reservation &amp; Dispatch</h2>
                    <button class="btn-primary" onclick="openModal('resModal')">＋ New Reservation</button>
                </div>

                <?php if ($res_msg): ?>
                    <div class="alert-box alert-success">✅ <?= h($res_msg) ?></div>
                <?php endif; ?>

                <div class="mod-card">
                    <div class="mod-card-header">
                        <h3>All Reservations</h3>
                        <span style="font-size:12px;color:#888;"><?= count($reservations) ?> record(s)</span>
                    </div>
                    <div class="table-wrap">
                        <table class="mod-table">
                            <thead>
                                <tr><th>#</th><th>Res ID</th><th>Vehicle</th><th>Driver</th>
                                    <th>Date</th><th>Destination</th><th>Status</th><th>Actions</th></tr>
                            </thead>
                            <tbody>
                            <?php if (empty($reservations)): ?>
                                <tr><td colspan="8" style="text-align:center;padding:30px;color:#aaa;">No reservations yet.</td></tr>
                            <?php else: foreach ($reservations as $i => $res): ?>
                                <tr>
                                    <td><?= $i+1 ?></td>
                                    <td><strong><?= h($res['res_id']) ?></strong></td>
                                    <td><?= h($res['vehicle']) ?></td>
                                    <td><?= h($res['driver']) ?></td>
                                    <td><?= h($res['res_date']) ?></td>
                                    <td><?= h($res['destination']) ?></td>
                                    <td>
                                        <?php
                                            $rc = match($res['status']) {
                                                'Approved'   => 'badge-green',
                                                'Dispatched' => 'badge-blue',
                                                'Completed'  => 'badge-grey',
                                                'Cancelled'  => 'badge-red',
                                                default      => 'badge-yellow'
                                            };
                                        ?>
                                        <span class="badge <?= $rc ?>"><?= h($res['status']) ?></span>
                                    </td>
                                    <td style="white-space:nowrap;">
                                        <button class="btn-primary btn-sm"
                                            onclick="openEditReservation(<?= h(json_encode($res)) ?>)">✏ Edit</button>
                                        <a href="?section=reservation&delete_res=<?= $res['id'] ?>"
                                            class="btn-primary btn-sm btn-danger"
                                            onclick="return confirm('Delete this reservation?')"
                                            style="text-decoration:none;">🗑 Delete</a>
                                    </td>
                                </tr>
                            <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

            </div><!-- end reservation -->

            <!-- Reservation Modal -->
            <div id="resModal" class="modal-overlay <?= $editReservation?'open':'' ?>">
                <div class="modal-box">
                    <h3 id="resModalTitle">📅 Add New Reservation</h3>
                    <form method="POST" id="resForm">
                        <input type="hidden" name="res_action" id="resAction" value="add">
                        <input type="hidden" name="id" id="resId" value="">
                        <div class="form-row">
                            <div class="form-group">
                                <label>Reservation ID</label>
                                <input type="text" name="res_id" id="r_resid"
                                    value="<?= h($editReservation['res_id'] ?? '') ?>"
                                    placeholder="e.g. RES-001" required>
                            </div>
                            <div class="form-group">
                                <label>Reservation Date</label>
                                <input type="date" name="res_date" id="r_date"
                                    value="<?= h($editReservation['res_date'] ?? '') ?>" required>
                            </div>
                        </div>
                        <div class="form-group">
                            <label>Vehicle</label>
                            <select name="vehicle" id="r_vehicle" onchange="autoFillDriver(this)" required>
                                <option value="">— Select Vehicle —</option>
                                <?php foreach ($availVehicles as $av): ?>
                                    <option value="<?= h($av['vehicle_code']) ?>"
                                        data-driver="<?= h($av['driver_name']) ?>"
                                        <?= (isset($editReservation['vehicle']) && $editReservation['vehicle']===$av['vehicle_code'])?'selected':'' ?>>
                                        <?= h($av['vehicle_code']) ?> | <?= h($av['plate_number']) ?> | <?= h($av['driver_name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-row">
                            <div class="form-group">
                                <label>Assigned Driver</label>
                                <input type="text" name="driver" id="r_driver"
                                    value="<?= h($editReservation['driver'] ?? '') ?>"
                                    placeholder="Auto-filled from vehicle" readonly>
                            </div>
                            <div class="form-group">
                                <label>Destination</label>
                                <input type="text" name="destination" id="r_dest"
                                    value="<?= h($editReservation['destination'] ?? '') ?>"
                                    placeholder="e.g. SM City Marikina" required>
                            </div>
                        </div>
                        <div class="form-group">
                            <label>Status</label>
                            <select name="status" id="r_status" required>
                                <?php foreach (['Pending','Approved','Dispatched','Completed','Cancelled'] as $opt): ?>
                                    <option value="<?= $opt ?>"
                                        <?= (isset($editReservation['status']) && $editReservation['status']===$opt)?'selected':'' ?>>
                                        <?= $opt ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn-secondary" onclick="closeModal('resModal')">Cancel</button>
                            <button type="submit" class="btn-primary" id="resSaveBtn">💾 Save Reservation</button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- ══════════════════════════════════════════════
                 SECTION 4 — DRIVER & TRIP MONITORING
            ══════════════════════════════════════════════ -->
            <div id="sec-driver" class="module-section <?= $activeSection==='driver'?'active':'' ?>">

                <div class="page-title-bar">
                    <h2>👤 Driver &amp; Trip Monitoring</h2>
                    <button class="btn-primary" onclick="alert('Feature coming soon!')">＋ Log New Trip</button>
                </div>

                <div class="kpi-grid">
                    <div class="kpi-card">
                        <div class="kpi-icon">🛣️</div>
                        <div><div class="kpi-label">Active Trips</div><div class="kpi-value">1</div></div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-icon">👤</div>
                        <div><div class="kpi-label">Drivers On Duty</div><div class="kpi-value">1</div></div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-icon">📈</div>
                        <div><div class="kpi-label">Avg Driver Score</div><div class="kpi-value">5.3<small style="font-size:14px;color:#888;">/10</small></div></div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-icon">⚠️</div>
                        <div><div class="kpi-label">Incidents</div><div class="kpi-value">0</div></div>
                    </div>
                </div>

                <div class="mod-card">
                    <div class="mod-card-header">
                        <h3>Active Trips</h3>
                        <button class="btn-secondary" onclick="location.reload()">🔄 Refresh</button>
                    </div>
                    <div class="table-wrap">
                        <table class="mod-table">
                            <thead>
                                <tr><th>Trip ID</th><th>Vehicle</th><th>Driver</th><th>Origin</th><th>Destination</th><th>ETA</th><th>Status</th></tr>
                            </thead>
                            <tbody id="tripsTable">
                                <tr>
                                    <td><strong>T-100</strong></td>
                                    <td>V001</td>
                                    <td>Juan Dela Cruz</td>
                                    <td>Main Depot</td>
                                    <td>Branch A (QC)</td>
                                    <td>00:45</td>
                                    <td><span class="badge badge-blue">En Route</span></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="mod-card">
                    <div class="mod-card-header"><h3>Driver Performance Board</h3></div>
                    <div class="table-wrap">
                        <table class="mod-table">
                            <thead>
                                <tr><th>Driver</th><th>Total Trips</th><th>On-Time %</th><th>Score</th><th>Status</th></tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td>Juan Dela Cruz</td><td>24</td><td>91%</td>
                                    <td><strong>8.4/10</strong></td><td><span class="badge badge-green">Active</span></td>
                                </tr>
                                <tr>
                                    <td>Maria Santos</td><td>18</td><td>85%</td>
                                    <td><strong>7.1/10</strong></td><td><span class="badge badge-green">Active</span></td>
                                </tr>
                                <tr>
                                    <td>Pedro Reyes</td><td>9</td><td>78%</td>
                                    <td><strong>5.3/10</strong></td><td><span class="badge badge-yellow">On Leave</span></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

            </div><!-- end driver -->

            <!-- ══════════════════════════════════════════════
                 SECTION 5 — FUEL MANAGEMENT SYSTEM
            ══════════════════════════════════════════════ -->
            <div id="sec-fuel" class="module-section <?= $activeSection==='fuel'?'active':'' ?>">

                <div class="page-title-bar">
                    <h2>⛽ Fuel Management System</h2>
                    <button class="btn-primary" onclick="openModal('fuelModal')">＋ Add Fuel Record</button>
                </div>

                <div class="kpi-grid">
                    <div class="kpi-card">
                        <div class="kpi-icon">⛽</div>
                        <div><div class="kpi-label">Total Fuel Used</div><div class="kpi-value">40 L</div></div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-icon">💰</div>
                        <div><div class="kpi-label">Total Fuel Cost</div><div class="kpi-value">₱2,000</div></div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-icon">📋</div>
                        <div><div class="kpi-label">Records This Month</div><div class="kpi-value">1</div></div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-icon">📉</div>
                        <div><div class="kpi-label">Avg Cost/Liter</div><div class="kpi-value">₱50.00</div></div>
                    </div>
                </div>

                <div class="mod-card">
                    <div class="mod-card-header">
                        <h3>Fuel Records</h3>
                        <button class="btn-secondary" onclick="location.reload()">🔄 Refresh</button>
                    </div>
                    <div class="table-wrap">
                        <table class="mod-table">
                            <thead>
                                <tr><th>#</th><th>Record ID</th><th>Vehicle</th><th>Driver</th><th>Liters</th><th>Cost (₱)</th><th>Date</th><th>Station</th></tr>
                            </thead>
                            <tbody id="fuelTable">
                                <tr>
                                    <td>1</td>
                                    <td><strong>F-001</strong></td>
                                    <td>V001</td>
                                    <td>Juan Dela Cruz</td>
                                    <td>40 L</td>
                                    <td>₱2,000.00</td>
                                    <td>2026-07-14</td>
                                    <td>Shell EDSA</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

            </div><!-- end fuel -->

            <!-- Fuel Modal -->
            <div id="fuelModal" class="modal-overlay">
                <div class="modal-box">
                    <h3>⛽ Add Fuel Record</h3>
                    <form onsubmit="saveFuelRecord(event)">
                        <div class="form-row">
                            <div class="form-group">
                                <label>Record ID</label>
                                <input type="text" id="fu_id" placeholder="e.g. F-002" required>
                            </div>
                            <div class="form-group">
                                <label>Vehicle Code</label>
                                <input type="text" id="fu_vehicle" placeholder="e.g. V001" required>
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="form-group">
                                <label>Driver Name</label>
                                <input type="text" id="fu_driver" placeholder="e.g. Juan" required>
                            </div>
                            <div class="form-group">
                                <label>Liters</label>
                                <input type="number" id="fu_liters" placeholder="e.g. 40" min="1" required>
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="form-group">
                                <label>Cost (₱)</label>
                                <input type="number" id="fu_cost" placeholder="e.g. 2000" min="0" step="0.01" required>
                            </div>
                            <div class="form-group">
                                <label>Date</label>
                                <input type="date" id="fu_date" required>
                            </div>
                        </div>
                        <div class="form-group">
                            <label>Fuel Station</label>
                            <input type="text" id="fu_station" placeholder="e.g. Shell EDSA">
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn-secondary" onclick="closeModal('fuelModal')">Cancel</button>
                            <button type="submit" class="btn-primary">💾 Save Record</button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- ══════════════════════════════════════════════
                 SECTION 6 — TRANSPORT COST ANALYSIS
            ══════════════════════════════════════════════ -->
            <div id="sec-cost" class="module-section <?= $activeSection==='cost'?'active':'' ?>">

                <div class="page-title-bar">
                    <h2>💰 Transport Cost Analysis</h2>
                    <button class="btn-primary" onclick="openModal('costModal')">＋ Add Trip Cost</button>
                </div>

                <?php if ($cost_msg): ?>
                    <div class="alert-box alert-success">✅ <?= h($cost_msg) ?></div>
                <?php endif; ?>

                <!-- KPI CARDS -->
                <div class="kpi-grid">
                    <div class="kpi-card">
                        <div class="kpi-icon">💰</div>
                        <div>
                            <div class="kpi-label">Grand Total Cost</div>
                            <div class="kpi-value">₱<?= number_format($agg['grand_total'] ?? 0, 2) ?></div>
                        </div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-icon">⛽</div>
                        <div>
                            <div class="kpi-label">Total Fuel Cost</div>
                            <div class="kpi-value">₱<?= number_format($agg['total_fuel_cost'] ?? 0, 2) ?></div>
                        </div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-icon">🛣️</div>
                        <div>
                            <div class="kpi-label">Cost per KM</div>
                            <div class="kpi-value">₱<?= number_format($cost_per_km, 2) ?></div>
                        </div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-icon">�</div>
                        <div>
                            <div class="kpi-label">Total KM Travelled</div>
                            <div class="kpi-value"><?= number_format($agg['total_km'] ?? 0, 1) ?> km</div>
                        </div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-icon">🔋</div>
                        <div>
                            <div class="kpi-label">Fuel Efficiency</div>
                            <div class="kpi-value"><?= $km_per_liter ?> <small style="font-size:13px;color:#888;">km/L</small></div>
                        </div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-icon">🧾</div>
                        <div>
                            <div class="kpi-label">Avg Fuel Price/L</div>
                            <div class="kpi-value">₱<?= number_format($agg['avg_price_per_liter'] ?? 0, 2) ?></div>
                        </div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-icon">�️</div>
                        <div>
                            <div class="kpi-label">Total Toll Fees</div>
                            <div class="kpi-value">₱<?= number_format($agg['total_toll'] ?? 0, 2) ?></div>
                        </div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-icon">📋</div>
                        <div>
                            <div class="kpi-label">Total Trips Logged</div>
                            <div class="kpi-value"><?= $agg['total_trips'] ?? 0 ?></div>
                        </div>
                    </div>
                </div>

                <!-- CHARTS ROW -->
                <div style="display:grid;grid-template-columns:2fr 1fr;gap:20px;margin-bottom:24px;">
                    <!-- Daily Cost Bar Chart -->
                    <div class="mod-card" style="margin:0;">
                        <div class="mod-card-header"><h3>📅 Daily Cost Trend (Last 14 Days)</h3></div>
                        <?php if (empty($chart_labels)): ?>
                            <div style="text-align:center;padding:40px;color:#aaa;">No data yet — add trip cost records to see the chart.</div>
                        <?php else: ?>
                            <div class="chart-wrap"><canvas id="costBarChart"></canvas></div>
                        <?php endif; ?>
                    </div>
                    <!-- Breakdown Donut -->
                    <div class="mod-card" style="margin:0;">
                        <div class="mod-card-header"><h3>🍩 Cost Breakdown</h3></div>
                        <?php
                            $b_fuel  = round($agg['total_fuel_cost'] ?? 0, 2);
                            $b_toll  = round($agg['total_toll']      ?? 0, 2);
                            $b_other = round($agg['total_other']     ?? 0, 2);
                        ?>
                        <?php if ($b_fuel + $b_toll + $b_other == 0): ?>
                            <div style="text-align:center;padding:40px;color:#aaa;">No data yet.</div>
                        <?php else: ?>
                            <div class="chart-wrap" style="height:240px;"><canvas id="costDonut"></canvas></div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- RECORDS TABLE -->
                <div class="mod-card">
                    <div class="mod-card-header">
                        <h3>📋 Trip Cost Records</h3>
                        <span style="font-size:12px;color:#888;"><?= count($cost_records) ?> record(s)</span>
                    </div>
                    <div class="table-wrap">
                        <table class="mod-table">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Date</th>
                                    <th>Vehicle</th>
                                    <th>Driver</th>
                                    <th>Distance</th>
                                    <th>Liters</th>
                                    <th>Price/L</th>
                                    <th>Fuel Cost</th>
                                    <th>Toll</th>
                                    <th>Others</th>
                                    <th>Total Cost</th>
                                    <th>Cost/KM</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php if (empty($cost_records)): ?>
                                <tr><td colspan="13" style="text-align:center;padding:30px;color:#aaa;">No records yet. Click <strong>＋ Add Trip Cost</strong> to get started.</td></tr>
                            <?php else: foreach ($cost_records as $i => $c):
                                $row_cpm = ($c['distance_km'] > 0) ? round($c['total_cost'] / $c['distance_km'], 2) : 0;
                            ?>
                                <tr>
                                    <td><?= $i+1 ?></td>
                                    <td><?= h($c['trip_date']) ?></td>
                                    <td><strong><?= h($c['vehicle_code']) ?></strong></td>
                                    <td><?= h($c['driver_name']) ?></td>
                                    <td><?= number_format($c['distance_km'], 1) ?> km</td>
                                    <td><?= number_format($c['fuel_liters'], 2) ?> L</td>
                                    <td>₱<?= number_format($c['fuel_price'], 2) ?></td>
                                    <td>₱<?= number_format($c['fuel_cost'], 2) ?></td>
                                    <td>₱<?= number_format($c['toll_fee'], 2) ?></td>
                                    <td>₱<?= number_format($c['other_cost'], 2) ?></td>
                                    <td><strong>₱<?= number_format($c['total_cost'], 2) ?></strong></td>
                                    <td>
                                        <?php
                                            $color = '#27ae60';
                                            if ($row_cpm > 20) $color = '#e67e22';
                                            if ($row_cpm > 40) $color = '#c0392b';
                                        ?>
                                        <strong style="color:<?= $color ?>">₱<?= number_format($row_cpm, 2) ?></strong>
                                    </td>
                                    <td style="white-space:nowrap;">
                                        <button class="btn-primary btn-sm"
                                            onclick="openEditCost(<?= h(json_encode($c)) ?>)">✏ Edit</button>
                                        <a href="?section=cost&delete_cost=<?= $c['id'] ?>"
                                            class="btn-primary btn-sm btn-danger"
                                            onclick="return confirm('Delete this record?')"
                                            style="text-decoration:none;">🗑</a>
                                    </td>
                                </tr>
                            <?php endforeach; endif; ?>
                            </tbody>
                            <?php if (!empty($cost_records)): ?>
                            <tfoot>
                                <tr style="background:rgba(255,51,51,.06);font-weight:800;">
                                    <td colspan="4" style="padding:10px 14px;">TOTALS</td>
                                    <td><?= number_format($agg['total_km'], 1) ?> km</td>
                                    <td><?= number_format($agg['total_liters'], 2) ?> L</td>
                                    <td>—</td>
                                    <td>₱<?= number_format($agg['total_fuel_cost'], 2) ?></td>
                                    <td>₱<?= number_format($agg['total_toll'], 2) ?></td>
                                    <td>₱<?= number_format($agg['total_other'], 2) ?></td>
                                    <td>₱<?= number_format($agg['grand_total'], 2) ?></td>
                                    <td>₱<?= number_format($cost_per_km, 2) ?>/km</td>
                                    <td></td>
                                </tr>
                            </tfoot>
                            <?php endif; ?>
                        </table>
                    </div>
                </div>

            </div><!-- end cost -->

            <!-- Cost Modal -->
            <div id="costModal" class="modal-overlay">
                <div class="modal-box" style="max-width:560px;">
                    <h3 id="costModalTitle">➕ Add Trip Cost Record</h3>
                    <form method="POST" id="costForm">
                        <input type="hidden" name="cost_action" id="costAction" value="add">
                        <input type="hidden" name="id" id="costId" value="">

                        <div class="form-row">
                            <div class="form-group">
                                <label>Trip Date</label>
                                <input type="date" name="trip_date" id="c_date" value="<?= date('Y-m-d') ?>" required>
                            </div>
                            <div class="form-group">
                                <label>Vehicle Code</label>
                                <input type="text" name="vehicle_code" id="c_vehicle" placeholder="e.g. V001" required>
                            </div>
                        </div>
                        <div class="form-group">
                            <label>Driver Name</label>
                            <input type="text" name="driver_name" id="c_driver" placeholder="e.g. Juan Dela Cruz" required>
                        </div>
                        <div class="form-row">
                            <div class="form-group">
                                <label>Distance (km)</label>
                                <input type="number" name="distance_km" id="c_km" placeholder="e.g. 25.5" step="0.1" min="0" oninput="calcCostPreview()" required>
                            </div>
                            <div class="form-group">
                                <label>Fuel Used (Liters)</label>
                                <input type="number" name="fuel_liters" id="c_liters" placeholder="e.g. 8.5" step="0.01" min="0" oninput="calcCostPreview()">
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="form-group">
                                <label>Fuel Price per Liter (₱)</label>
                                <input type="number" name="fuel_price" id="c_price" placeholder="e.g. 62.50" step="0.01" min="0" oninput="calcCostPreview()">
                            </div>
                            <div class="form-group">
                                <label>Toll Fees (₱)</label>
                                <input type="number" name="toll_fee" id="c_toll" placeholder="e.g. 120" step="0.01" min="0" value="0" oninput="calcCostPreview()">
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="form-group">
                                <label>Other Costs (₱)</label>
                                <input type="number" name="other_cost" id="c_other" placeholder="e.g. 200" step="0.01" min="0" value="0" oninput="calcCostPreview()">
                            </div>
                            <div class="form-group">
                                <label>Notes</label>
                                <input type="text" name="notes" id="c_notes" placeholder="Optional remarks">
                            </div>
                        </div>

                        <!-- Live Preview -->
                        <div id="costPreview" style="background:#fff8f0;border:2px solid #e67e22;border-radius:10px;padding:14px;margin-top:4px;display:none;">
                            <div style="font-weight:800;color:#e67e22;margin-bottom:8px;">📊 Live Cost Preview</div>
                            <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:8px;font-size:13px;">
                                <div><span style="color:#888;">Fuel Cost</span><br><strong id="prev_fuel">₱0.00</strong></div>
                                <div><span style="color:#888;">Total Cost</span><br><strong id="prev_total">₱0.00</strong></div>
                                <div><span style="color:#888;">Cost per KM</span><br><strong id="prev_cpm">₱0.00</strong></div>
                            </div>
                        </div>

                        <div class="modal-footer">
                            <button type="button" class="btn-secondary" onclick="closeModal('costModal')">Cancel</button>
                            <button type="submit" class="btn-primary" id="costSaveBtn">💾 Save Record</button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- ══════════════════════════════════════════════
                 SECTION 7 — ROUTE PLANNING & OPTIMIZATION
            ══════════════════════════════════════════════ -->
            <?php
            $routes = [
                ['id'=>'R-101','destination'=>'Branch A (Quezon City)','distance'=>'12.5 km','est_time'=>'45 mins','traffic'=>'Heavy','status'=>'Pending Optimization'],
                ['id'=>'R-102','destination'=>'Branch B (Manila)',     'distance'=>'18.2 km','est_time'=>'35 mins','traffic'=>'Light', 'status'=>'Optimized'],
                ['id'=>'R-103','destination'=>'Central Warehouse',     'distance'=>'8.0 km', 'est_time'=>'20 mins','traffic'=>'Moderate','status'=>'Optimized'],
            ];
            ?>
            <div id="sec-route" class="module-section <?= $activeSection==='route'?'active':'' ?>">

                <div class="page-title-bar">
                    <h2>🗺️ Route Planning &amp; Optimization</h2>
                    <button class="btn-primary" onclick="openModal('routeModal')">＋ New Route</button>
                </div>

                <div class="mod-card">
                    <div class="mod-card-header"><h3>Interactive Route Generator</h3></div>
                    <form onsubmit="calcRoute(event)" style="display:grid;grid-template-columns:1fr 1fr auto;gap:12px;align-items:end;">
                        <div class="form-group" style="margin:0;">
                            <label>Starting Point</label>
                            <input type="text" id="route_from" placeholder="e.g. Main Depot">
                        </div>
                        <div class="form-group" style="margin:0;">
                            <label>Target Destination</label>
                            <input type="text" id="route_to" placeholder="e.g. Branch A, QC">
                        </div>
                        <button type="submit" class="btn-primary">🗺️ Calculate Best Route</button>
                    </form>
                    <div id="routeResult" style="margin-top:16px;display:none;" class="alert-box alert-success"></div>
                    <div class="mock-map" style="margin-top:16px;">
                        <span class="map-pin" style="top:30%;left:25%;">📍</span>
                        <span class="map-pin" style="top:55%;left:70%;">🏁</span>
                        <div class="map-label">Map View — Routing Engine</div>
                    </div>
                </div>

                <div class="mod-card">
                    <div class="mod-card-header">
                        <h3>Active Fleet Routes</h3>
                        <button class="btn-secondary" onclick="location.reload()">🔄 Refresh</button>
                    </div>
                    <div class="table-wrap">
                        <table class="mod-table">
                            <thead>
                                <tr><th>Route ID</th><th>Destination</th><th>Distance</th><th>Est. Time</th><th>Traffic</th><th>Status</th><th>Action</th></tr>
                            </thead>
                            <tbody>
                            <?php foreach ($routes as $rt): ?>
                                <tr>
                                    <td><strong><?= $rt['id'] ?></strong></td>
                                    <td><?= $rt['destination'] ?></td>
                                    <td><?= $rt['distance'] ?></td>
                                    <td><?= $rt['est_time'] ?></td>
                                    <td>
                                        <?php
                                            $tc = match($rt['traffic']) {
                                                'Heavy'    => 'traffic-heavy',
                                                'Light'    => 'traffic-light',
                                                default    => 'traffic-mod'
                                            };
                                        ?>
                                        <span class="<?= $tc ?>"><?= $rt['traffic'] ?></span>
                                    </td>
                                    <td>
                                        <?php if ($rt['status']==='Optimized'): ?>
                                            <span class="badge badge-green">Optimized</span>
                                        <?php else: ?>
                                            <span class="badge badge-yellow">Pending</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($rt['status']!=='Optimized'): ?>
                                            <button class="btn-primary btn-sm"
                                                onclick="optimizeRoute('<?= $rt['id'] ?>')">⚡ Optimize</button>
                                        <?php else: ?>
                                            <span style="color:#888;font-size:12px;">— Done —</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

            </div><!-- end route -->

            <!-- Route Add Modal -->
            <div id="routeModal" class="modal-overlay">
                <div class="modal-box">
                    <h3>🗺️ Add New Route</h3>
                    <div class="form-group">
                        <label>Route ID</label>
                        <input type="text" placeholder="e.g. R-104">
                    </div>
                    <div class="form-group">
                        <label>Destination</label>
                        <input type="text" placeholder="e.g. Branch C (Pasig)">
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>Distance</label>
                            <input type="text" placeholder="e.g. 10.5 km">
                        </div>
                        <div class="form-group">
                            <label>Est. Time</label>
                            <input type="text" placeholder="e.g. 30 mins">
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn-secondary" onclick="closeModal('routeModal')">Cancel</button>
                        <button type="button" class="btn-primary" onclick="closeModal('routeModal');alert('Route saved!')">💾 Save Route</button>
                    </div>
                </div>
            </div>

            <!-- ══════════════════════════════════════════════
                 SECTION 8 — MOBILE FLEET COMMAND LOGS
            ══════════════════════════════════════════════ -->
            <?php
            $logs = [
                ['time'=>'21:45','device'=>'M-Unit 03','type'=>'warning','message'=>'Heavy congestion detected on Route 51-3. Alternate optimization route suggested.'],
                ['time'=>'21:30','device'=>'M-Unit 09','type'=>'info',   'message'=>'Driver B started active run for Trip #8001. GPS active.'],
                ['time'=>'21:04','device'=>'System-Auto','type'=>'success','message'=>'Vehicle Maintenance ID #14 checked and cleared for operations.'],
                ['time'=>'20:15','device'=>'M-Unit 01','type'=>'warning','message'=>'Sudden deceleration warning triggered near Highway sector 4.'],
            ];
            ?>
            <div id="sec-logs" class="module-section <?= $activeSection==='logs'?'active':'' ?>">

                <div class="page-title-bar">
                    <h2>🚨 Mobile Fleet Command Logs</h2>
                    <button class="btn-primary" onclick="location.reload()">🔄 Refresh Stream</button>
                </div>

                <div class="kpi-grid">
                    <div class="kpi-card">
                        <div class="kpi-icon">📡</div>
                        <div><div class="kpi-label">Active Units</div><div class="kpi-value">3</div></div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-icon">⚠️</div>
                        <div><div class="kpi-label">Warnings Today</div><div class="kpi-value">2</div></div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-icon">✅</div>
                        <div><div class="kpi-label">Cleared Events</div><div class="kpi-value">1</div></div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-icon">📋</div>
                        <div><div class="kpi-label">Total Log Entries</div><div class="kpi-value"><?= count($logs) ?></div></div>
                    </div>
                </div>

                <div class="mod-card">
                    <div class="mod-card-header">
                        <h3>Realtime Mobile Device Influx</h3>
                        <span style="font-size:12px;color:#888;">Last updated: <?= date('H:i:s') ?></span>
                    </div>
                    <div class="log-feed">
                        <?php foreach ($logs as $log): ?>
                            <div class="log-item <?= $log['type'] ?>">
                                <span class="log-time">[<?= $log['time'] ?>]</span>
                                <span class="log-device"><?= h($log['device']) ?></span>
                                <strong>System Notification:</strong> <?= h($log['message']) ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

            </div><!-- end logs -->

        </div><!-- end dashboard-content -->
    </div><!-- end main-content -->

    <!-- ══════════════════ FOOTER ══════════════════ -->
    <footer class="footer">
        <div class="footer-content">
            <div class="footer-text">
                RAM-YUM Fleet &amp; Transport Management &nbsp;|&nbsp; &copy; 2026
            </div>
        </div>
    </footer>

</div><!-- end dashboard-container -->

<script>
/* PHP → JS data bridge (chart data + initial section) */
window.INIT_SECTION = '<?= $activeSection ?>';
window.CHART_DATA   = {
    labels:    <?= json_encode($chart_labels) ?>,
    fuel:      <?= json_encode($chart_fuel)   ?>,
    other:     <?= json_encode($chart_other)  ?>,
    total:     <?= json_encode($chart_total)  ?>,
    breakdown: {
        bFuel:  <?= json_encode($b_fuel  ?? 0) ?>,
        bToll:  <?= json_encode($b_toll  ?? 0) ?>,
        bOther: <?= json_encode($b_other ?? 0) ?>
    }
};
</script>
<script src="script2.js"></script>
</body>
</html>
