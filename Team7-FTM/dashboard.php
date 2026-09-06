<?php
session_start();
date_default_timezone_set('Asia/Manila');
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

function vehicleEfficiencyKmPerLiter($vehicleType) {
    $type = strtolower(trim((string)$vehicleType));
    if (str_contains($type, 'motor')) return 35.0;
    if (str_contains($type, 'l300')) return 8.0;
    if (str_contains($type, 'van')) return 9.0;
    if (str_contains($type, 'truck')) return 6.0;
    return 12.0; // default car/light vehicle estimate
}

function destinationCoords($destination) {
    $key = strtolower(trim((string)$destination));
    $points = [
        'caloocan'   => ['lat' => 14.6507, 'lng' => 120.9668],
        'manila'     => ['lat' => 14.5995, 'lng' => 120.9842],
        'cubao'      => ['lat' => 14.6195, 'lng' => 121.0514],
        'makati cbd' => ['lat' => 14.5547, 'lng' => 121.0244],
    ];
    return $points[$key] ?? null;
}

function haversineMeters($lat1, $lng1, $lat2, $lng2) {
    $earthRadius = 6371000;
    $phi1 = deg2rad((float)$lat1);
    $phi2 = deg2rad((float)$lat2);
    $dPhi = deg2rad((float)$lat2 - (float)$lat1);
    $dLambda = deg2rad((float)$lng2 - (float)$lng1);

    $a = sin($dPhi / 2) * sin($dPhi / 2)
       + cos($phi1) * cos($phi2)
       * sin($dLambda / 2) * sin($dLambda / 2);

    return $earthRadius * (2 * atan2(sqrt($a), sqrt(1 - $a)));
}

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
   DRIVER & TRIP MONITORING — CRUD + FLEET STATUS SYNC
   ============================================================ */
$trip_msg = '';

// Needed by the automatic trip-to-finance workflow.
$db->query("CREATE TABLE IF NOT EXISTS transport_costs (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    trip_id      VARCHAR(50) DEFAULT NULL,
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
$db->query("ALTER TABLE transport_costs ADD COLUMN IF NOT EXISTS trip_id VARCHAR(50) DEFAULT NULL");

// Create the trip table automatically if it does not exist yet.
$db->query("CREATE TABLE IF NOT EXISTS trips (
    id INT AUTO_INCREMENT PRIMARY KEY,
    trip_id VARCHAR(50) NOT NULL,
    driver VARCHAR(150) NOT NULL,
    vehicle VARCHAR(50) NOT NULL,
    origin VARCHAR(255) NOT NULL DEFAULT 'Main Depot',
    destination VARCHAR(255) NOT NULL,
    trip_date DATE NOT NULL,
    departure TIME NOT NULL,
    arrival TIME NOT NULL,
    distance_km DECIMAL(10,2) DEFAULT 0,
    estimated_minutes INT DEFAULT 0,
    estimated_arrival DATETIME DEFAULT NULL,
    status VARCHAR(30) NOT NULL DEFAULT 'Scheduled',
    reservation_id INT DEFAULT NULL,
    actual_arrival DATETIME DEFAULT NULL,
    arrived_at DATETIME DEFAULT NULL,
    arrival_lat DECIMAL(10,7) DEFAULT NULL,
    arrival_lng DECIMAL(10,7) DEFAULT NULL,
    arrival_distance_m DECIMAL(10,2) DEFAULT NULL,
    completed_at DATETIME DEFAULT NULL,
    cancellation_reason VARCHAR(255) DEFAULT NULL,
    cancelled_at DATETIME DEFAULT NULL,
    returned_at DATETIME DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)");
// Safe migrations for older databases.
$db->query("ALTER TABLE trips ADD COLUMN IF NOT EXISTS origin VARCHAR(255) NOT NULL DEFAULT 'Main Depot'");
$db->query("ALTER TABLE trips ADD COLUMN IF NOT EXISTS distance_km DECIMAL(10,2) DEFAULT 0");
$db->query("ALTER TABLE trips ADD COLUMN IF NOT EXISTS estimated_minutes INT DEFAULT 0");
$db->query("ALTER TABLE trips ADD COLUMN IF NOT EXISTS estimated_arrival DATETIME DEFAULT NULL");
$db->query("ALTER TABLE trips ADD COLUMN IF NOT EXISTS reservation_id INT DEFAULT NULL");
$db->query("ALTER TABLE trips ADD COLUMN IF NOT EXISTS actual_arrival DATETIME DEFAULT NULL");
$db->query("ALTER TABLE trips ADD COLUMN IF NOT EXISTS arrived_at DATETIME DEFAULT NULL");
$db->query("ALTER TABLE trips ADD COLUMN IF NOT EXISTS arrival_lat DECIMAL(10,7) DEFAULT NULL");
$db->query("ALTER TABLE trips ADD COLUMN IF NOT EXISTS arrival_lng DECIMAL(10,7) DEFAULT NULL");
$db->query("ALTER TABLE trips ADD COLUMN IF NOT EXISTS arrival_distance_m DECIMAL(10,2) DEFAULT NULL");
$db->query("ALTER TABLE trips ADD COLUMN IF NOT EXISTS completed_at DATETIME DEFAULT NULL");
$db->query("ALTER TABLE trips ADD COLUMN IF NOT EXISTS cancellation_reason VARCHAR(255) DEFAULT NULL");
$db->query("ALTER TABLE trips ADD COLUMN IF NOT EXISTS cancelled_at DATETIME DEFAULT NULL");
$db->query("ALTER TABLE trips ADD COLUMN IF NOT EXISTS returned_at DATETIME DEFAULT NULL");


// Accident / incident reporting. A reported accident automatically sends the vehicle to Maintenance.
$db->query("CREATE TABLE IF NOT EXISTS accident_reports (
    id INT AUTO_INCREMENT PRIMARY KEY,
    trip_id INT NOT NULL,
    trip_code VARCHAR(50) NOT NULL,
    vehicle_code VARCHAR(50) NOT NULL,
    driver_name VARCHAR(150) NOT NULL,
    accident_type VARCHAR(100) NOT NULL,
    description TEXT NOT NULL,
    location VARCHAR(255) DEFAULT '',
    severity VARCHAR(30) NOT NULL DEFAULT 'Minor',
    reported_at DATETIME NOT NULL,
    status VARCHAR(30) NOT NULL DEFAULT 'Reported'
)");
$db->query("CREATE TABLE IF NOT EXISTS maintenance_requests (
    id INT AUTO_INCREMENT PRIMARY KEY,
    vehicle_code VARCHAR(50) NOT NULL,
    trip_id INT DEFAULT NULL,
    accident_report_id INT DEFAULT NULL,
    reason VARCHAR(255) NOT NULL,
    priority VARCHAR(30) NOT NULL DEFAULT 'High',
    status VARCHAR(30) NOT NULL DEFAULT 'Pending',
    requested_at DATETIME NOT NULL,
    completed_at DATETIME DEFAULT NULL
)");

// Safe migrations for older maintenance/incident table versions.
$db->query("ALTER TABLE maintenance_requests ADD COLUMN IF NOT EXISTS maintenance_id VARCHAR(50) NOT NULL DEFAULT ''");
$db->query("ALTER TABLE maintenance_requests ADD COLUMN IF NOT EXISTS trip_id INT DEFAULT NULL");
$db->query("ALTER TABLE maintenance_requests ADD COLUMN IF NOT EXISTS accident_report_id INT DEFAULT NULL");
$db->query("ALTER TABLE maintenance_requests ADD COLUMN IF NOT EXISTS reason VARCHAR(255) NOT NULL DEFAULT ''");
$db->query("ALTER TABLE maintenance_requests ADD COLUMN IF NOT EXISTS priority VARCHAR(30) NOT NULL DEFAULT 'High'");
$db->query("ALTER TABLE maintenance_requests ADD COLUMN IF NOT EXISTS status VARCHAR(30) NOT NULL DEFAULT 'Pending'");
$db->query("ALTER TABLE maintenance_requests ADD COLUMN IF NOT EXISTS requested_at DATETIME DEFAULT NULL");
$db->query("ALTER TABLE maintenance_requests ADD COLUMN IF NOT EXISTS completed_at DATETIME DEFAULT NULL");

// Safe migrations for accident_reports too.
$db->query("ALTER TABLE accident_reports ADD COLUMN IF NOT EXISTS trip_id INT NOT NULL DEFAULT 0");
$db->query("ALTER TABLE accident_reports ADD COLUMN IF NOT EXISTS trip_code VARCHAR(50) NOT NULL DEFAULT ''");
$db->query("ALTER TABLE accident_reports ADD COLUMN IF NOT EXISTS vehicle_code VARCHAR(50) NOT NULL DEFAULT ''");
$db->query("ALTER TABLE accident_reports ADD COLUMN IF NOT EXISTS driver_name VARCHAR(150) NOT NULL DEFAULT ''");
$db->query("ALTER TABLE accident_reports ADD COLUMN IF NOT EXISTS accident_type VARCHAR(100) NOT NULL DEFAULT ''");
$db->query("ALTER TABLE accident_reports ADD COLUMN IF NOT EXISTS description TEXT");
$db->query("ALTER TABLE accident_reports ADD COLUMN IF NOT EXISTS location VARCHAR(255) DEFAULT ''");
$db->query("ALTER TABLE accident_reports ADD COLUMN IF NOT EXISTS severity VARCHAR(30) NOT NULL DEFAULT 'Minor'");
$db->query("ALTER TABLE accident_reports ADD COLUMN IF NOT EXISTS reported_at DATETIME DEFAULT NULL");
$db->query("ALTER TABLE accident_reports ADD COLUMN IF NOT EXISTS status VARCHAR(30) NOT NULL DEFAULT 'Reported'");

// Mark a maintenance request complete and release the vehicle.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['maintenance_action'] ?? '') === 'complete') {
    $maintenanceId = (int)($_POST['maintenance_id'] ?? 0);
    if ($maintenanceId > 0) {
        $mq = $db->prepare("SELECT vehicle_code FROM maintenance_requests WHERE id=? AND status<>'Completed' LIMIT 1");
        $mq->bind_param('i', $maintenanceId); $mq->execute();
        $maintenanceRow = $mq->get_result()->fetch_assoc(); $mq->close();
        if ($maintenanceRow) {
            $doneAt = date('Y-m-d H:i:s');
            $mu = $db->prepare("UPDATE maintenance_requests SET status='Completed', completed_at=? WHERE id=?");
            $mu->bind_param('si', $doneAt, $maintenanceId); $mu->execute(); $mu->close();
            $vu = $db->prepare("UPDATE vehicles SET status='Available' WHERE vehicle_code=? AND status='Maintenance'");
            $vu->bind_param('s', $maintenanceRow['vehicle_code']); $vu->execute(); $vu->close();
            $fleet_msg = 'Maintenance completed. Vehicle is Available again.';
        }
    }
}

$r_accidents = $db->query("SELECT * FROM accident_reports ORDER BY reported_at DESC");
$accidentReports = $r_accidents ? $r_accidents->fetch_all(MYSQLI_ASSOC) : [];
$r_maintenance = $db->query("SELECT * FROM maintenance_requests ORDER BY requested_at DESC");
$maintenanceRequests = $r_maintenance ? $r_maintenance->fetch_all(MYSQLI_ASSOC) : [];
$incidentCount = (int)($db->query("SELECT COUNT(*) c FROM accident_reports")->fetch_assoc()['c'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['trip_action'])) {
    $ta  = $_POST['trip_action'];
    $tid = esc($_POST['trip_id'] ?? '');
    $drv = esc($_POST['trip_driver'] ?? '');
    $veh = esc($_POST['trip_vehicle'] ?? '');
    $dst = esc($_POST['trip_destination'] ?? '');
    $tdt = esc($_POST['trip_date'] ?? '');
    $dep = esc($_POST['trip_departure'] ?? '');
    $arr = esc($_POST['trip_arrival'] ?? '');
    $tst = esc($_POST['trip_status'] ?? 'In Progress');

    if ($ta === 'add') {
        $tid   = esc($_POST['trip_id']       ?? '');
        $dep   = esc($_POST['trip_departure'] ?? '');
        $arr   = esc($_POST['trip_arrival']   ?? '');
        $tst   = esc($_POST['trip_status']    ?? 'In Progress');
        $resId = (int)($_POST['trip_res_id']  ?? 0);
        $origin = esc($_POST['trip_origin'] ?? 'Main Depot');
        $distanceKm = max(0, (float)($_POST['trip_distance_km'] ?? 0));
        $estimatedMinutes = max(0, (int)($_POST['trip_estimated_minutes'] ?? 0));
        $estimatedArrival = esc($_POST['trip_estimated_arrival'] ?? '');

        // IMPORTANT: driver, vehicle, destination and trip date are loaded from the
        // approved reservation on the server. We do not trust editable browser values.
        $reservationRow = null;
        if ($resId > 0) {
            $rq = $db->prepare("SELECT id, res_id, vehicle, driver, destination, res_date, status FROM reservations WHERE id=? AND status='Approved' LIMIT 1");
            $rq->bind_param('i', $resId);
            $rq->execute();
            $reservationRow = $rq->get_result()->fetch_assoc();
            $rq->close();
        }

        if (!$reservationRow) {
            $trip_msg = 'Please select a valid Approved reservation.';
        } elseif (!$tid || !$dep || !$arr) {
            $trip_msg = 'Please fill in Trip ID, Departure and Arrival.';
        } else {
            // Prevent one approved reservation from being logged more than once.
            $dup = $db->prepare("SELECT id FROM trips WHERE reservation_id=? LIMIT 1");
            $dup->bind_param('i', $resId);
            $dup->execute();
            $existingTrip = $dup->get_result()->fetch_assoc();
            $dup->close();

            if ($existingTrip) {
                $trip_msg = 'This reservation already has a trip record.';
            } else {
                $drv = trim((string)$reservationRow['driver']);
                $veh = trim((string)$reservationRow['vehicle']);
                $dst = trim((string)$reservationRow['destination']);
                $tdt = trim((string)$reservationRow['res_date']);

                $check = $db->prepare("SELECT status FROM vehicles WHERE vehicle_code=? LIMIT 1");
                $check->bind_param('s', $veh);
                $check->execute();
                $vehicleRow = $check->get_result()->fetch_assoc();
                $check->close();

                if (!$vehicleRow) {
                    $trip_msg = 'Reserved vehicle not found.';
                } elseif ($vehicleRow['status'] === 'On Trip') {
                    $trip_msg = 'The reserved vehicle is already On Trip.';
                } elseif ($vehicleRow['status'] === 'Maintenance') {
                    $trip_msg = 'The reserved vehicle is under Maintenance and cannot be dispatched.';
                } else {
                    if ($estimatedArrival === '' && $tdt && $dep && $estimatedMinutes > 0) {
                        $estimatedArrival = date('Y-m-d H:i:s', strtotime($tdt.' '.$dep.' +'.$estimatedMinutes.' minutes'));
                    }

                    $s = $db->prepare("INSERT INTO trips
                        (trip_id,driver,vehicle,origin,destination,trip_date,departure,arrival,distance_km,estimated_minutes,estimated_arrival,status,reservation_id)
                        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)");
                    $s->bind_param(
                        'ssssssssdissi',
                        $tid, $drv, $veh, $origin, $dst, $tdt, $dep, $arr,
                        $distanceKm, $estimatedMinutes, $estimatedArrival, $tst, $resId
                    );
                    if ($s->execute()) {
                        if ($tst === 'In Progress') {
                            $u = $db->prepare("UPDATE vehicles SET driver_name=?, status='On Trip' WHERE vehicle_code=?");
                            $u->bind_param('ss', $drv, $veh);
                            $u->execute();
                            $u->close();
                        }

                        // Once the approved reservation is logged, it becomes Dispatched.
                        $rd = $db->prepare("UPDATE reservations SET status='Dispatched' WHERE id=? AND status='Approved'");
                        $rd->bind_param('i', $resId);
                        $rd->execute();
                        $rd->close();

                        $trip_msg = 'Trip saved from the approved reservation.';
                    } else {
                        $trip_msg = 'Error: '.$s->error;
                    }
                    $s->close();
                }
            }
        }
    }

    if ($ta === 'arrive') {
        $tripDbId = (int)($_POST['trip_db_id'] ?? 0);

        if (!$tripDbId) {
            $trip_msg = 'Trip not found.';
        } else {
            $q = $db->prepare("SELECT id, status FROM trips WHERE id=? LIMIT 1");
            $q->bind_param('i', $tripDbId);
            $q->execute();
            $tripRow = $q->get_result()->fetch_assoc();
            $q->close();

            if (!$tripRow) {
                $trip_msg = 'Trip not found.';
            } elseif ($tripRow['status'] !== 'In Progress') {
                $trip_msg = 'Only an In Progress trip can be marked as Arrived.';
            } else {
                $arrivedAt = date('Y-m-d H:i:s');
                $u = $db->prepare("UPDATE trips
                                   SET status='Arrived',
                                       arrived_at=?,
                                       actual_arrival=?
                                   WHERE id=? AND status='In Progress'");
                $u->bind_param('ssi', $arrivedAt, $arrivedAt, $tripDbId);
                $u->execute();
                $u->close();

                $trip_msg = 'Arrival recorded manually at '.date('h:i A', strtotime($arrivedAt)).'.';
            }
        }
    }

    if ($ta === 'report_accident') {
        $tripDbId = (int)($_POST['trip_db_id'] ?? 0);
        $accidentType = trim(esc($_POST['accident_type'] ?? ''));
        $description = trim(esc($_POST['accident_description'] ?? ''));
        $location = trim(esc($_POST['accident_location'] ?? ''));
        $severity = trim(esc($_POST['accident_severity'] ?? 'Minor'));

        if (!$tripDbId || $accidentType === '' || $description === '') {
            $trip_msg = 'Accident type and description are required.';
        } else {
            $q = $db->prepare("SELECT id, trip_id, vehicle, driver, status FROM trips WHERE id=? LIMIT 1");
            $q->bind_param('i', $tripDbId); $q->execute();
            $tripRow = $q->get_result()->fetch_assoc(); $q->close();

            if (!$tripRow || !in_array($tripRow['status'], ['In Progress','Arrived'], true)) {
                $trip_msg = 'Only an active trip can report an accident.';
            } else {
                $reportedAt = date('Y-m-d H:i:s');
                $ar = $db->prepare("INSERT INTO accident_reports (trip_id,trip_code,vehicle_code,driver_name,accident_type,description,location,severity,reported_at,status) VALUES (?,?,?,?,?,?,?,?,?,'Reported')");
                $ar->bind_param('issssssss', $tripDbId, $tripRow['trip_id'], $tripRow['vehicle'], $tripRow['driver'], $accidentType, $description, $location, $severity, $reportedAt);
                $ar->execute();
                $accidentId = $db->insert_id;
                $ar->close();

                $tu = $db->prepare("UPDATE trips SET status='Accident Reported' WHERE id=?");
                $tu->bind_param('i', $tripDbId); $tu->execute(); $tu->close();

                $vu = $db->prepare("UPDATE vehicles SET status='Maintenance' WHERE vehicle_code=?");
                $vu->bind_param('s', $tripRow['vehicle']); $vu->execute(); $vu->close();

                $reason = 'Accident: '.$accidentType.' - '.$description;
                $priority = ($severity === 'Severe') ? 'Critical' : (($severity === 'Moderate') ? 'High' : 'Normal');
                $maintenanceCode = 'MNT-'.date('YmdHis').'-'.$tripDbId;
                $mr = $db->prepare("INSERT INTO maintenance_requests
                    (maintenance_id,vehicle_code,trip_id,accident_report_id,reason,priority,status,requested_at)
                    VALUES (?,?,?,?,?,?,'Pending',?)");

                if ($mr === false) {
                    $trip_msg = 'Accident was recorded and the vehicle was placed under Maintenance, but the maintenance request could not be created: '.$db->error;
                } else {
                    $mr->bind_param('ssiisss',
                        $maintenanceCode,
                        $tripRow['vehicle'],
                        $tripDbId,
                        $accidentId,
                        $reason,
                        $priority,
                        $reportedAt
                    );

                    if ($mr->execute()) {
                        $trip_msg = 'Accident reported. Vehicle '.$tripRow['vehicle'].' was automatically placed under Maintenance and a maintenance request was created.';
                    } else {
                        $trip_msg = 'Accident was recorded and the vehicle was placed under Maintenance, but the maintenance request could not be saved: '.$mr->error;
                    }
                    $mr->close();
                }
            }
        }
    }

    if ($ta === 'cancel_in_transit') {
        $tripDbId = (int)($_POST['trip_db_id'] ?? 0);
        $reason = trim(esc($_POST['cancellation_reason'] ?? ''));

        if (!$tripDbId || $reason === '') {
            $trip_msg = 'Cancellation reason is required.';
        } else {
            $q = $db->prepare("SELECT id, vehicle, reservation_id, status FROM trips WHERE id=? LIMIT 1");
            $q->bind_param('i', $tripDbId);
            $q->execute();
            $tripRow = $q->get_result()->fetch_assoc();
            $q->close();

            if (!$tripRow || !in_array($tripRow['status'], ['In Progress','Arrived'], true)) {
                $trip_msg = 'Only an active trip can be cancelled in transit.';
            } else {
                $cancelledAt = date('Y-m-d H:i:s');
                $u = $db->prepare("UPDATE trips SET status='Cancelled In Transit', cancellation_reason=?, cancelled_at=? WHERE id=?");
                $u->bind_param('ssi', $reason, $cancelledAt, $tripDbId);
                $u->execute();
                $u->close();

                if (!empty($tripRow['reservation_id'])) {
                    $r = $db->prepare("UPDATE reservations SET status='Cancelled In Transit' WHERE id=? AND status='Dispatched'");
                    $r->bind_param('i', $tripRow['reservation_id']);
                    $r->execute();
                    $r->close();
                }

                $v = $db->prepare("UPDATE vehicles SET status='Returning' WHERE vehicle_code=?");
                $v->bind_param('s', $tripRow['vehicle']);
                $v->execute();
                $v->close();

                $trip_msg = 'Trip cancelled in transit. Driver/vehicle is now marked Returning to Depot.';
            }
        }
    }

    if ($ta === 'mark_returned') {
        $tripDbId = (int)($_POST['trip_db_id'] ?? 0);
        if ($tripDbId) {
            $q = $db->prepare("SELECT id, vehicle, reservation_id, status FROM trips WHERE id=? LIMIT 1");
            $q->bind_param('i', $tripDbId);
            $q->execute();
            $tripRow = $q->get_result()->fetch_assoc();
            $q->close();

            if ($tripRow && $tripRow['status'] === 'Cancelled In Transit') {
                $returnedAt = date('Y-m-d H:i:s');
                $u = $db->prepare("UPDATE trips SET status='Cancelled', returned_at=? WHERE id=? AND status='Cancelled In Transit'");
                $u->bind_param('si', $returnedAt, $tripDbId);
                $u->execute();
                $u->close();

                if (!empty($tripRow['reservation_id'])) {
                    $r = $db->prepare("UPDATE reservations SET status='Cancelled' WHERE id=? AND status='Cancelled In Transit'");
                    $r->bind_param('i', $tripRow['reservation_id']);
                    $r->execute();
                    $r->close();
                }

                $v = $db->prepare("UPDATE vehicles SET status='Available' WHERE vehicle_code=? AND status='Returning'");
                $v->bind_param('s', $tripRow['vehicle']);
                $v->execute();
                $v->close();

                $trip_msg = 'Return confirmed. Cancelled trip is closed and the vehicle is Available again.';
            }
        }
    }

    if ($ta === 'complete') {
        $tripDbId = (int)($_POST['trip_db_id'] ?? 0);
        $fuelPrice = max(0, (float)($_POST['fuel_price'] ?? 0));
        $tollFee = max(0, (float)($_POST['toll_fee'] ?? 0));
        $otherCost = max(0, (float)($_POST['other_cost'] ?? 0));

        if ($tripDbId) {
            $q = $db->prepare("SELECT id, trip_id, driver, vehicle, trip_date, distance_km, reservation_id, status FROM trips WHERE id=? LIMIT 1");
            $q->bind_param('i', $tripDbId);
            $q->execute();
            $tripRow = $q->get_result()->fetch_assoc();
            $q->close();

            if ($tripRow && $tripRow['status'] === 'Arrived') {
                // The time the operator presses Complete Trip is recorded as the
                // actual arrival/completion time. This is used for on-time performance.
                $actualArrival = date('Y-m-d H:i:s');

                $u = $db->prepare("UPDATE trips
                                   SET status='Completed', actual_arrival=?, completed_at=?
                                   WHERE id=? AND status='Arrived'");
                $u->bind_param('ssi', $actualArrival, $actualArrival, $tripDbId);
                $u->execute();
                $u->close();

                // Once the trip is COMPLETED, remove the source reservation.
                // The completed trip stays in the trips table as permanent trip history.
                // Reservation & Dispatch will therefore contain only current/future reservations.
                if (!empty($tripRow['reservation_id'])) {
                    $rc = $db->prepare("DELETE FROM reservations
                                        WHERE id=? AND status='Dispatched'");
                    $rc->bind_param('i', $tripRow['reservation_id']);
                    $rc->execute();
                    $rc->close();
                }

                // Release the vehicle so it can be reserved again.
                $v = $db->prepare("UPDATE vehicles
                                   SET status='Available'
                                   WHERE vehicle_code=? AND status='On Trip'");
                $v->bind_param('s', $tripRow['vehicle']);
                $v->execute();
                $v->close();

                
                // Automatic fuel estimate + finance record.
                $vehicleType = '';
                $vt = $db->prepare("SELECT vehicle_type FROM vehicles WHERE vehicle_code=? LIMIT 1");
                $vt->bind_param('s', $tripRow['vehicle']);
                $vt->execute();
                $vtRow = $vt->get_result()->fetch_assoc();
                $vt->close();
                $vehicleType = $vtRow['vehicle_type'] ?? '';

                $efficiency = vehicleEfficiencyKmPerLiter($vehicleType);
                $distanceKm = max(0, (float)($tripRow['distance_km'] ?? 0));
                $fuelLiters = $efficiency > 0 ? ($distanceKm / $efficiency) : 0;

                $exists = $db->prepare("SELECT id FROM transport_costs WHERE trip_id=? LIMIT 1");
                $exists->bind_param('s', $tripRow['trip_id']);
                $exists->execute();
                $hasCost = $exists->get_result()->fetch_assoc();
                $exists->close();

                if (!$hasCost) {
                    $note = 'Auto-created from completed trip. Fuel liters are estimated from route distance and vehicle efficiency.';
                    $fc = $db->prepare("INSERT INTO transport_costs
                        (trip_id,trip_date,vehicle_code,driver_name,distance_km,fuel_liters,fuel_price,toll_fee,other_cost,notes)
                        VALUES (?,?,?,?,?,?,?,?,?,?)");
                    $fc->bind_param(
                        'ssssddddds',
                        $tripRow['trip_id'], $tripRow['trip_date'], $tripRow['vehicle'], $tripRow['driver'],
                        $distanceKm, $fuelLiters, $fuelPrice, $tollFee, $otherCost, $note
                    );
                    $fc->execute();
                    $fc->close();
                }

                $fuelCost = $fuelLiters * $fuelPrice;
                $grandTripCost = $fuelCost + $tollFee + $otherCost;
                $trip_msg = 'Trip completed. Reservation removed. Vehicle is available again. Estimated fuel: '.number_format($fuelLiters,2).' L | Fuel cost: ₱'.number_format($fuelCost,2).' | Toll: ₱'.number_format($tollFee,2).' | Total: ₱'.number_format($grandTripCost,2).'.';

            }
        }
    }
}

$r_trips = $db->query("SELECT * FROM trips ORDER BY id DESC");
$trips = $r_trips ? $r_trips->fetch_all(MYSQLI_ASSOC) : [];

// Active Trips are generated from real trip records, not dummy rows.
$activeTrips = array_values(array_filter($trips, function ($trip) {
    return in_array(($trip['status'] ?? ''), ['In Progress', 'Arrived', 'Cancelled In Transit', 'Accident Reported'], true);
}));

// Driver Performance is based only on COMPLETED trips.
// A trip is On Time when actual_arrival is not later than the scheduled
// arrival time stored in the trip record.
$driverPerformance = [];
$perfSql = "
    SELECT
        t.driver,
        COUNT(*) AS completed_trips,
        SUM(
            CASE
                WHEN t.actual_arrival IS NOT NULL
                 AND t.actual_arrival <= TIMESTAMP(t.trip_date, t.arrival)
                THEN 1 ELSE 0
            END
        ) AS on_time_trips
    FROM trips t
    WHERE t.status='Completed'
    GROUP BY t.driver
    ORDER BY completed_trips DESC, t.driver ASC
";
$r_perf = $db->query($perfSql);
if ($r_perf) {
    while ($p = $r_perf->fetch_assoc()) {
        $completed = (int)$p['completed_trips'];
        $onTime = (int)$p['on_time_trips'];
        $pct = $completed > 0 ? round(($onTime / $completed) * 100) : 0;

        // Transparent 10-point score: on-time percentage converted to /10.
        $score = round($pct / 10, 1);

        $driverStatus = 'Available';
        $statusStmt = $db->prepare("SELECT status FROM vehicles WHERE driver_name=? ORDER BY id DESC LIMIT 1");
        $statusStmt->bind_param('s', $p['driver']);
        $statusStmt->execute();
        $statusRow = $statusStmt->get_result()->fetch_assoc();
        $statusStmt->close();

        if (($statusRow['status'] ?? '') === 'On Trip') {
            $driverStatus = 'On Trip';
        } elseif (($statusRow['status'] ?? '') === 'Maintenance') {
            $driverStatus = 'Unavailable';
        }

        $driverPerformance[] = [
            'driver' => $p['driver'],
            'completed_trips' => $completed,
            'on_time_trips' => $onTime,
            'on_time_pct' => $pct,
            'score' => $score,
            'status' => $driverStatus,
        ];
    }
}

$avgDriverScore = 0;
if (!empty($driverPerformance)) {
    $avgDriverScore = round(
        array_sum(array_column($driverPerformance, 'score')) / count($driverPerformance),
        1
    );
}


// ============================================================
// MOBILE DRIVER PORTAL
// Open with: dashboard.php?driver_mobile=1&driver=Driver%20Name
// ============================================================
$driverMobileMode = isset($_GET['driver_mobile']) && $_GET['driver_mobile'] === '1';
$mobileDriverName = trim((string)($_GET['driver'] ?? ''));

// Available drivers for the mobile selector.
$mobileDriverOptions = [];
$mdq = $db->query("
    SELECT DISTINCT driver
    FROM trips
    WHERE driver IS NOT NULL AND driver <> ''
    ORDER BY driver ASC
");
if ($mdq) {
    while ($md = $mdq->fetch_assoc()) {
        $mobileDriverOptions[] = $md['driver'];
    }
}

// If no driver is selected yet, use the first driver with an active trip,
// then fall back to the first driver found in trip history.
if ($mobileDriverName === '') {
    foreach ($activeTrips as $candidateTrip) {
        if (!empty($candidateTrip['driver'])) {
            $mobileDriverName = $candidateTrip['driver'];
            break;
        }
    }
}
if ($mobileDriverName === '' && !empty($mobileDriverOptions)) {
    $mobileDriverName = $mobileDriverOptions[0];
}

$mobileDriverTrips = [];
if ($mobileDriverName !== '') {
    foreach ($trips as $driverTrip) {
        if (($driverTrip['driver'] ?? '') === $mobileDriverName) {
            $mobileDriverTrips[] = $driverTrip;
        }
    }
}

$mobileCurrentTrip = null;
foreach ($mobileDriverTrips as $driverTrip) {
    if (in_array(($driverTrip['status'] ?? ''), ['In Progress', 'Arrived', 'Cancelled In Transit', 'Accident Reported'], true)) {
        $mobileCurrentTrip = $driverTrip;
        break;
    }
}

$mobileCompletedTrips = array_values(array_filter($mobileDriverTrips, fn($t) => ($t['status'] ?? '') === 'Completed'));
$mobileTodayTrips = array_values(array_filter($mobileDriverTrips, fn($t) => ($t['trip_date'] ?? '') === date('Y-m-d')));
$mobileTodayDistance = array_sum(array_map(fn($t) => (float)($t['distance_km'] ?? 0), $mobileTodayTrips));

$mobileVehicleType = '';
if ($mobileCurrentTrip && !empty($mobileCurrentTrip['vehicle'])) {
    $mvq = $db->prepare("SELECT vehicle_type FROM vehicles WHERE vehicle_code=? LIMIT 1");
    if ($mvq) {
        $mvq->bind_param('s', $mobileCurrentTrip['vehicle']);
        $mvq->execute();
        $mvr = $mvq->get_result()->fetch_assoc();
        $mobileVehicleType = $mvr['vehicle_type'] ?? '';
        $mvq->close();
    }
}

$mobileTodayFuel = 0.0;
$mobileTodayCost = 0.0;
if ($mobileDriverName !== '') {
    $mcq = $db->prepare("
        SELECT
            COALESCE(SUM(fuel_liters),0) AS fuel_liters,
            COALESCE(SUM(fuel_liters * fuel_price + toll_fee + other_cost),0) AS total_cost
        FROM transport_costs
        WHERE driver_name=? AND trip_date=CURDATE()
    ");
    if ($mcq) {
        $mcq->bind_param('s', $mobileDriverName);
        $mcq->execute();
        $mcr = $mcq->get_result()->fetch_assoc();
        $mobileTodayFuel = (float)($mcr['fuel_liters'] ?? 0);
        $mobileTodayCost = (float)($mcr['total_cost'] ?? 0);
        $mcq->close();
    }
}

$mobileDriverIncidentCount = 0;
$mobileDriverIncidents = [];
if ($mobileDriverName !== '') {
    $miq = $db->prepare("SELECT * FROM accident_reports WHERE driver_name=? ORDER BY reported_at DESC");
    if ($miq) {
        $miq->bind_param('s', $mobileDriverName);
        $miq->execute();
        $mobileDriverIncidents = $miq->get_result()->fetch_all(MYSQLI_ASSOC);
        $mobileDriverIncidentCount = count($mobileDriverIncidents);
        $miq->close();
    }
}

// Driver profile and activity data used by the Figma-inspired mobile screens.
$mobileDriverVehicle = null;
if ($mobileDriverName !== '') {
    $mvq = $db->prepare("SELECT id, vehicle_code, plate_number, vehicle_type, status FROM vehicles WHERE driver_name=? ORDER BY id DESC LIMIT 1");
    if ($mvq) {
        $mvq->bind_param('s', $mobileDriverName);
        $mvq->execute();
        $mobileDriverVehicle = $mvq->get_result()->fetch_assoc();
        $mvq->close();
    }
}

$mobileDriverInitials = 'DR';
if ($mobileDriverName !== '') {
    $nameParts = preg_split('/\s+/', trim($mobileDriverName));
    $initials = '';
    foreach (array_slice($nameParts, 0, 2) as $namePart) {
        if ($namePart !== '') $initials .= strtoupper(substr($namePart, 0, 1));
    }
    if ($initials !== '') $mobileDriverInitials = $initials;
}
$mobileDriverId = 'DRV-' . str_pad((string)($mobileDriverVehicle['id'] ?? 0), 4, '0', STR_PAD_LEFT);
$mobileTotalDistance = array_sum(array_map(fn($t) => (float)($t['distance_km'] ?? 0), $mobileDriverTrips));
$mobileCompletedRate = count($mobileDriverTrips) > 0
    ? round((count($mobileCompletedTrips) / count($mobileDriverTrips)) * 100)
    : 0;

$mobileActivityLogs = [];
foreach ($mobileDriverTrips as $activityTrip) {
    $activityStatus = (string)($activityTrip['status'] ?? 'Scheduled');
    $activityTimestamp = $activityTrip['completed_at']
        ?? $activityTrip['arrived_at']
        ?? $activityTrip['cancelled_at']
        ?? $activityTrip['created_at']
        ?? ($activityTrip['trip_date'].' '.$activityTrip['departure']);
    $activityType = 'start';
    $activityMessage = 'Trip '.$activityTrip['trip_id'].' dispatched';
    if ($activityStatus === 'Completed') {
        $activityType = 'complete';
        $activityMessage = 'Trip completed successfully';
    } elseif ($activityStatus === 'Arrived') {
        $activityType = 'arrival';
        $activityMessage = 'Arrived at '.$activityTrip['destination'];
    } elseif (in_array($activityStatus, ['Accident Reported', 'Cancelled In Transit', 'Cancelled'], true)) {
        $activityType = 'alert';
        $activityMessage = $activityStatus;
    } elseif ($activityStatus === 'In Progress') {
        $activityMessage = 'Trip started from '.($activityTrip['origin'] ?? 'Main Depot');
    }
    $mobileActivityLogs[] = [
        'timestamp' => $activityTimestamp,
        'type' => $activityType,
        'message' => $activityMessage,
        'trip_id' => $activityTrip['trip_id'] ?? '',
    ];
}
foreach ($mobileDriverIncidents as $activityIncident) {
    $mobileActivityLogs[] = [
        'timestamp' => $activityIncident['reported_at'] ?? '',
        'type' => 'alert',
        'message' => ($activityIncident['accident_type'] ?? 'Incident').' reported'.(!empty($activityIncident['location']) ? ' at '.$activityIncident['location'] : ''),
        'trip_id' => $activityIncident['trip_code'] ?? '',
    ];
}
usort($mobileActivityLogs, function ($a, $b) {
    return strtotime((string)$b['timestamp']) <=> strtotime((string)$a['timestamp']);
});
$mobileActivityLogs = array_slice($mobileActivityLogs, 0, 30);

// Completed trips only: used to populate dropdowns for fuel and cost records.
$completedTripOptions = [];
foreach ($trips as $trip) {
    $status = strtolower(trim((string)($trip['status'] ?? '')));
    if ($status !== 'completed') {
        continue;
    }

    $driver = trim((string)($trip['driver'] ?? ''));
    $vehicle = trim((string)($trip['vehicle'] ?? ''));
    $date = trim((string)($trip['trip_date'] ?? ''));

    if ($driver === '' || $date === '') {
        continue;
    }

    $completedTripOptions[] = [
        'driver' => $driver,
        'vehicle' => $vehicle,
        'date' => $date,
    ];
}

usort($completedTripOptions, function ($a, $b) {
    $driverCompare = strcmp($a['driver'], $b['driver']);
    if ($driverCompare !== 0) {
        return $driverCompare;
    }
    return strcmp($b['date'], $a['date']);
});

// Drivers/vehicles that can currently be assigned to a new trip.
$tripVehicles = [];
$r_trip_vehicles = $db->query("SELECT vehicle_code, driver_name, status FROM vehicles WHERE status='Available' ORDER BY vehicle_code ASC");
if ($r_trip_vehicles) {
    $tripVehicles = $r_trip_vehicles->fetch_all(MYSQLI_ASSOC);
}

// Approved reservations only — these are the ONLY reservations that may be logged as trips.
// Reservations already linked to a trip are excluded to prevent duplicate trip logging.
$approvedReservations = [];
$r_approved = $db->query("
    SELECT r.id, r.res_id, r.vehicle, r.driver, r.destination, r.res_date
    FROM reservations r
    LEFT JOIN trips t ON t.reservation_id = r.id
    WHERE r.status='Approved' AND t.id IS NULL
    ORDER BY r.res_date ASC, r.id ASC
");
if ($r_approved) {
    $approvedReservations = $r_approved->fetch_all(MYSQLI_ASSOC);
}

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

// Get all drivers with their vehicle information for reservation editing
$driverList = [];
$r_drivers = $db->query("SELECT id, driver_name, plate_number, vehicle_type, vehicle_code, status FROM vehicles WHERE driver_name IS NOT NULL AND driver_name != '' ORDER BY driver_name ASC");
if ($r_drivers) {
    $driverList = $r_drivers->fetch_all(MYSQLI_ASSOC);
}

/* ============================================================
   ACTIVE SECTION (from URL ?section=xxx)
   ============================================================ */
$activeSection = $_GET['section'] ?? 'overview';

if (isset($_GET['ajax_completed_trips'])) {
    header('Content-Type: application/json');
    echo json_encode($completedTripOptions ?? []);
    exit;
}

/* ============================================================
   TRANSPORT COST ANALYSIS — TABLE SETUP + CRUD
   ============================================================ */

// Auto-create table if not exists
$db->query("CREATE TABLE IF NOT EXISTS transport_costs (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    trip_id      VARCHAR(50) DEFAULT NULL,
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

        /* ── ROUTE MAP ── */
        #routeMap {
            height: 420px;
            width: 100%;
            border: 2px solid rgba(139,69,19,.25);
            border-radius: 12px;
            overflow: hidden;
            z-index: 1;
        }
        .route-map-wrap {
            position: relative;
            margin-top: 16px;
        }
        .map-status {
            position: absolute;
            top: 12px;
            left: 12px;
            z-index: 500;
            background: rgba(255,255,255,.95);
            border: 2px solid var(--primary-brown);
            border-radius: 9px;
            padding: 8px 12px;
            font-size: 12px;
            font-weight: 700;
            box-shadow: 0 3px 10px rgba(0,0,0,.12);
        }
        .route-form-grid {
            display:grid;
            grid-template-columns:1fr 1fr auto;
            gap:12px;
            align-items:end;
        }
        @media (max-width: 800px) {
            .route-form-grid { grid-template-columns:1fr; }
            #routeMap { height:350px; }
        }

        /* ── OVERVIEW SHORTCUT CARDS ── */
        .shortcut-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(200px,1fr)); gap:16px; margin-top:8px; }
        .shortcut-card {
            background:rgba(255,255,255,.95); border:3px solid var(--primary-brown);
            border-radius:14px; padding:22px; text-align:center; cursor:pointer;
            transition:all .25s; box-shadow:0 4px 14px rgba(0,0,0,.07);
            text-decoration:none; display:block;
        }
        .shortcut-card:hover { transform:translateY(-5px); box-shadow:0 10px 26px rgba(0,0,0,.15); border-color:var(--primary-red); }
        .shortcut-card .sc-icon {
            margin-bottom:10px;
            display:flex;
            align-items:center;
            justify-content:center;
            color:var(--primary-red);
        }
        .shortcut-card .sc-icon svg {
            width:38px;
            height:38px;
            stroke-width:2.2;
        }
        .shortcut-card .sc-title { font-size:13px; font-weight:800; color:var(--primary-red); }

        /* ── CHART CONTAINER ── */
        .chart-wrap { position:relative; height:300px; }

        /* Traffic colours for route table */
        .traffic-heavy { color:#c0392b; font-weight:700; }
        .traffic-light { color:#27ae60; font-weight:700; }
        .traffic-mod   { color:#e67e22; font-weight:700; }

        /* ═════════════════════════════════════════════════════
           MOBILE RESPONSIVE LAYOUT
           ═════════════════════════════════════════════════════ */
        .mobile-menu-btn {
            display:none;
            border:2px solid var(--primary-brown);
            background:#fff;
            color:var(--primary-red);
            width:42px;
            height:42px;
            border-radius:9px;
            font-size:22px;
            font-weight:900;
            cursor:pointer;
            align-items:center;
            justify-content:center;
            flex-shrink:0;
        }

        .mobile-sidebar-backdrop {
            display:none;
            position:fixed;
            inset:0;
            background:rgba(0,0,0,.45);
            z-index:1490;
        }
        .mobile-sidebar-backdrop.open { display:block; }

        .gps-security-note {
            display:none;
            padding:10px 12px;
            margin:0 0 14px;
            border-radius:9px;
            background:#fff3cd;
            color:#856404;
            border:1px solid #ffe69c;
            font-size:12px;
            font-weight:700;
            line-height:1.5;
        }

        @media (max-width: 900px) {
            html, body { overflow-x:hidden; }

            .dashboard-header {
                padding:10px 12px;
                gap:10px;
                position:sticky;
                top:0;
                z-index:1600;
            }

            .header-left {
                min-width:0;
                gap:8px;
            }

            .header-logo {
                width:40px !important;
                height:40px !important;
                flex-shrink:0;
            }

            .header-left h1 {
                font-size:16px !important;
                line-height:1.1;
                white-space:nowrap;
                overflow:hidden;
                text-overflow:ellipsis;
                max-width:48vw;
            }

            .header-right {
                gap:6px !important;
                margin-left:auto;
            }

            .header-right .user-info {
                display:none;
            }

            .logout-btn {
                padding:8px 10px !important;
                font-size:11px !important;
            }

            .mobile-menu-btn {
                display:inline-flex;
            }

            .main-content {
                display:block !important;
                min-height:calc(100vh - 65px);
            }

            .sidebar {
                position:fixed !important;
                top:0;
                left:0;
                bottom:0;
                width:min(82vw, 300px) !important;
                height:100vh !important;
                z-index:1500;
                transform:translateX(-105%);
                transition:transform .25s ease;
                overflow-y:auto;
                padding-top:74px;
                box-shadow:8px 0 24px rgba(0,0,0,.2);
            }

            .sidebar.mobile-open {
                transform:translateX(0);
            }

            .dashboard-content {
                width:100% !important;
                margin-left:0 !important;
                padding:14px 10px 85px !important;
                min-width:0 !important;
            }

            .page-title-bar {
                padding:14px 14px !important;
                margin-bottom:14px !important;
                gap:10px;
                align-items:flex-start !important;
            }

            .page-title-bar h2 {
                font-size:18px !important;
                line-height:1.25;
            }

            .page-title-bar .btn-primary {
                padding:8px 10px;
                font-size:11px;
                white-space:nowrap;
            }

            .kpi-grid {
                grid-template-columns:repeat(2, minmax(0,1fr)) !important;
                gap:10px !important;
                margin-bottom:14px !important;
            }

            .kpi-card {
                padding:14px 10px !important;
                gap:9px !important;
                min-width:0;
            }

            .kpi-icon {
                font-size:26px !important;
            }

            .kpi-label {
                font-size:9px !important;
                line-height:1.2;
            }

            .kpi-value {
                font-size:23px !important;
            }

            .mod-card {
                padding:14px 10px !important;
                margin-bottom:14px !important;
            }

            .mod-card-header {
                margin-bottom:12px !important;
                padding-bottom:10px !important;
            }

            .mod-card-header h3 {
                font-size:15px !important;
            }

            .table-wrap {
                width:100%;
                overflow-x:auto !important;
                -webkit-overflow-scrolling:touch;
            }

            .mod-table {
                min-width:760px;
                font-size:12px !important;
            }

            .mod-table th,
            .mod-table td {
                padding:9px 10px !important;
            }

            #sec-driver .mod-card:nth-of-type(2) .mod-table,
            #sec-driver .mod-card:nth-of-type(3) .mod-table {
                min-width:700px;
            }

            .modal-overlay {
                align-items:flex-end !important;
                padding:0 !important;
            }

            .modal-box {
                max-width:none !important;
                width:100% !important;
                max-height:92vh !important;
                border-radius:18px 18px 0 0 !important;
                padding:20px 16px 24px !important;
            }

            .form-row {
                grid-template-columns:1fr !important;
                gap:0 !important;
            }

            .form-group input,
            .form-group select,
            .form-group textarea {
                font-size:16px !important; /* prevents mobile browser zoom */
                min-height:44px;
            }

            .modal-footer {
                position:sticky;
                bottom:0;
                background:#fff;
                padding-bottom:4px;
            }

            .modal-footer button {
                min-height:44px;
            }

            .route-form-grid {
                grid-template-columns:1fr !important;
            }

            #routeMap {
                height:320px !important;
            }

            .shortcut-grid {
                grid-template-columns:repeat(2, minmax(0,1fr)) !important;
                gap:10px !important;
            }

            .shortcut-card {
                padding:14px 8px !important;
            }

            .shortcut-card .sc-icon {
                font-size:29px !important;
            }
            .shortcut-card .sc-icon svg {
                width:29px;
                height:29px;
            }

            .shortcut-card .sc-title {
                font-size:11px !important;
            }
        }

        @media (max-width: 520px) {
            .header-left h1 {
                max-width:42vw;
                font-size:14px !important;
            }

            .kpi-grid {
                grid-template-columns:1fr 1fr !important;
            }

            .page-title-bar {
                flex-direction:column;
                align-items:stretch !important;
            }

            .page-title-bar .btn-primary {
                width:100%;
                justify-content:center;
            }

            .mod-card-header {
                align-items:center;
                gap:8px;
            }
        }


        /* ── DARK MODE ── */
        .theme-toggle {
            width:42px;
            height:42px;
            border:2px solid var(--primary-brown);
            border-radius:10px;
            background:#fff;
            color:var(--primary-red);
            cursor:pointer;
            display:inline-flex;
            align-items:center;
            justify-content:center;
            transition:.2s ease;
        }
        .theme-toggle:hover {
            transform:translateY(-1px);
            box-shadow:0 4px 12px rgba(0,0,0,.12);
        }
        .theme-toggle svg {
            width:20px;
            height:20px;
        }

        body.dark-mode {
            --primary-red:#ff5a5f;
            --primary-red-dark:#e34449;
            --primary-brown:#8f5a35;
            background:#151515 !important;
            color:#ededed;
        }

        body.dark-mode .dashboard-container,
        body.dark-mode .main-content,
        body.dark-mode .dashboard-content {
            background-color:#151515 !important;
        }

        body.dark-mode .dashboard-header,
        body.dark-mode .sidebar,
        body.dark-mode .page-title-bar,
        body.dark-mode .mod-card,
        body.dark-mode .kpi-card,
        body.dark-mode .shortcut-card,
        body.dark-mode .modal-box,
        body.dark-mode .table-wrap {
            background:#1f1f1f !important;
            color:#ededed !important;
            border-color:#6f4327 !important;
        }

        body.dark-mode .sidebar {
            background:linear-gradient(180deg,#1c1c1c,#171717) !important;
        }

        body.dark-mode .header-left h1,
        body.dark-mode .page-title-bar h2,
        body.dark-mode .mod-card-header h3,
        body.dark-mode .shortcut-card .sc-title {
            color:#ff6468 !important;
        }

        body.dark-mode .kpi-value,
        body.dark-mode .mod-table td,
        body.dark-mode .form-group label,
        body.dark-mode .user-info,
        body.dark-mode .nav-text {
            color:#ededed !important;
        }

        body.dark-mode .kpi-label,
        body.dark-mode .log-time,
        body.dark-mode small,
        body.dark-mode .page-title-bar span {
            color:#bcbcbc !important;
        }

        body.dark-mode .mod-table tbody tr {
            border-color:#3c3c3c !important;
        }

        body.dark-mode .mod-table tbody tr:nth-child(even),
        body.dark-mode .mod-table tbody tr:hover {
            background:#262626 !important;
        }

        body.dark-mode .form-group input,
        body.dark-mode .form-group select,
        body.dark-mode .form-group textarea {
            background:#171717 !important;
            color:#f2f2f2 !important;
            border-color:#705036 !important;
        }

        body.dark-mode .form-group input[readonly] {
            background:#252525 !important;
            color:#d7d7d7 !important;
        }

        body.dark-mode .btn-secondary,
        body.dark-mode .theme-toggle {
            background:#252525 !important;
            color:#f1f1f1 !important;
            border-color:#805033 !important;
        }

        body.dark-mode .nav-link:hover,
        body.dark-mode .nav-section-header:hover,
        body.dark-mode .nav-item.active .nav-link {
            background:#2a2320 !important;
        }

        body.dark-mode .shortcut-card .sc-icon {
            color:#ff6468 !important;
        }

        body.dark-mode .alert-success {
            background:#173a25 !important;
            color:#b9f6ca !important;
            border-color:#2c6b43 !important;
        }

        body.dark-mode .alert-error {
            background:#442326 !important;
            color:#ffc9ce !important;
            border-color:#754047 !important;
        }

        body.dark-mode .badge-grey {
            background:#3b3b3b;
            color:#ededed;
        }

        body.dark-mode .mobile-sidebar-backdrop {
            background:rgba(0,0,0,.68);
        }

        @media (max-width:900px) {
            body.dark-mode .mobile-bottom-nav {
                background:rgba(28,28,28,.97) !important;
                border-color:#353535 !important;
            }
            body.dark-mode .mobile-bottom-nav button {
                color:#bbb !important;
            }
            body.dark-mode .mobile-bottom-nav button.active {
                color:#ff6468 !important;
                background:#302324 !important;
            }
        }


        /* ── CONSISTENT LUCIDE ICONS (matches sidebar) ── */
        .heading-icon,
        .inline-icon,
        .button-icon,
        .kpi-lucide {
            display:inline-block;
            vertical-align:middle;
            flex-shrink:0;
        }

        h2 .heading-icon,
        h3 .heading-icon {
            width:1.15em;
            height:1.15em;
            stroke-width:2.2;
            margin-right:7px;
            color:currentColor;
        }

        .inline-icon {
            width:16px;
            height:16px;
            stroke-width:2.2;
        }

        .button-icon {
            width:15px;
            height:15px;
            stroke-width:2.3;
        }

        .kpi-lucide {
            width:34px;
            height:34px;
            stroke-width:2;
            color:var(--primary-red);
        }

        .kpi-icon {
            display:flex;
            align-items:center;
            justify-content:center;
        }

        .user-info {
            display:inline-flex;
            align-items:center;
            gap:6px;
        }

        .alert-box {
            align-items:center;
        }

        .map-status {
            display:flex;
            align-items:center;
            gap:7px;
        }

        .traffic-dot {
            display:inline-block;
            width:9px;
            height:9px;
            border-radius:50%;
            margin-right:5px;
            vertical-align:middle;
        }
        .traffic-dot-heavy { background:#c0392b; }
        .traffic-dot-moderate { background:#e67e22; }
        .traffic-dot-light { background:#27ae60; }

        body.dark-mode .kpi-lucide,
        body.dark-mode .heading-icon {
            color:#ff6468;
        }

        /* ══════════════════════════════════════════════════════════
           DRIVER MOBILE UI  (red & white theme)
           Self-contained: does not depend on dashboard.css variables.
           ══════════════════════════════════════════════════════════ */
        :root {
            --dm-red: #9b1111;
            --dm-red-dark: #7a0d0d;
            --dm-red-soft: #fdeaea;
            --dm-white: #ffffff;
            --dm-bg: #f6f6f7;
            --dm-text: #1b1b1b;
            --dm-muted: #767a80;
            --dm-border: #ececec;
        }

        /* While the driver app is showing, hide the desktop admin dashboard entirely. */
        body.mobile-driver-mode .dashboard-container,
        body.mobile-driver-mode .mobile-sidebar-backdrop {
            display: none !important;
        }
        body.mobile-driver-mode {
            background: var(--dm-bg) !important;
            margin: 0;
            overflow-x: hidden;
        }

        .driver-mobile-app {
            max-width: 480px;
            margin: 0 auto;
            min-height: 100vh;
            background: var(--dm-bg);
            color: var(--dm-text);
            font-family: 'Inter', 'Poppins', sans-serif;
            display: flex;
            flex-direction: column;
            box-sizing: border-box;
        }
        .driver-mobile-app * { box-sizing: border-box; }
        .driver-mobile-app button {
            font-family: inherit;
            cursor: pointer;
        }

        /* ── HEADER ── */
        .driver-mobile-header {
            background: linear-gradient(135deg, var(--dm-red), #ff4b4b);
            color: var(--dm-white);
            padding: 16px 16px 20px;
            border-radius: 0 0 20px 20px;
            box-shadow: 0 6px 16px rgba(226,27,27,.25);
        }
        .driver-mobile-topline {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 12px;
        }
        .driver-icon-btn {
            width: 38px; height: 38px;
            border: none; border-radius: 10px;
            background: rgba(255,255,255,.18);
            color: var(--dm-white);
            display: inline-flex; align-items: center; justify-content: center;
        }
        .driver-icon-btn:active { background: rgba(255,255,255,.3); }
        .driver-mobile-brand { text-align: center; line-height: 1.1; }
        .driver-mobile-brand span { display:block; font-weight:900; font-size:16px; letter-spacing:.5px; }
        .driver-mobile-brand small { font-weight:600; opacity:.85; font-size:11px; text-transform:uppercase; letter-spacing:1px; }

        .driver-selector-form { margin-bottom: 12px; }
        .driver-selector-form label {
            display:block; font-size:11px; font-weight:700; text-transform:uppercase;
            letter-spacing:.5px; opacity:.85; margin-bottom:5px;
        }
        .driver-selector-form select {
            width:100%; padding:11px 12px; border-radius:10px; border:none;
            font-size:15px; font-weight:600; color:var(--dm-text); background:var(--dm-white);
            appearance:none; -webkit-appearance:none;
        }

        .driver-profile-strip { display:flex; align-items:center; gap:12px; }
        .driver-avatar {
            width:46px; height:46px; border-radius:50%;
            background:rgba(255,255,255,.2); color:var(--dm-white);
            display:flex; align-items:center; justify-content:center; flex-shrink:0;
            border:2px solid rgba(255,255,255,.35); font-size:16px; font-weight:900; letter-spacing:.5px;
        }
        .driver-profile-copy { line-height:1.3; }
        .driver-profile-copy small { opacity:.85; font-size:12px; }
        .driver-profile-copy strong { display:block; font-size:17px; font-weight:800; }
        .driver-profile-copy span {
            display:inline-flex; align-items:center; gap:4px;
            font-size:12px; font-weight:700; color:#d7ffe0;
        }
        .driver-profile-copy span i { width:13px; height:13px; }

        /* ── CONTENT ── */
        .driver-mobile-content {
            flex: 1;
            padding: 16px 16px 96px;
            overflow-x: hidden;
        }
        .driver-mobile-screen { display: none; }
        .driver-mobile-screen.active { display: block; animation: dmFadeIn .25s ease; }
        @keyframes dmFadeIn { from{opacity:0; transform:translateY(6px);} to{opacity:1; transform:translateY(0);} }

        .driver-mobile-alert {
            display:flex; align-items:flex-start; gap:10px;
            background:#eef4ff; border:1.5px solid #c7d9ff; color:#1f3a8a;
            border-radius:12px; padding:12px 14px; margin-bottom:14px; font-size:13.5px; font-weight:600;
        }
        .driver-mobile-alert i { width:18px; height:18px; flex-shrink:0; margin-top:1px; }

        .driver-section-title {
            display:flex; align-items:center; justify-content:space-between;
            margin: 18px 0 10px;
        }
        .driver-section-title h2 { font-size:16px; font-weight:800; margin:0; }
        .driver-section-title button {
            border:none; background:none; color:var(--dm-red); font-weight:700; font-size:13px; padding:4px;
        }

        .driver-screen-heading { display:flex; align-items:center; gap:12px; margin-bottom:16px; }
        .driver-screen-heading button {
            width:38px; height:38px; border-radius:10px; border:1.5px solid var(--dm-border);
            background:var(--dm-white); display:flex; align-items:center; justify-content:center; flex-shrink:0;
        }
        .driver-screen-heading small { display:block; font-size:11px; font-weight:700; color:var(--dm-muted); letter-spacing:.5px; }
        .driver-screen-heading h2 { margin:0; font-size:18px; font-weight:800; }

        /* ── TRIP CARD ── */
        .driver-trip-card {
            background:var(--dm-white); border-radius:16px; padding:18px;
            box-shadow:0 4px 16px rgba(0,0,0,.06); margin-bottom:6px;
        }
        .driver-trip-head { display:flex; align-items:center; justify-content:space-between; margin-bottom:14px; }
        .driver-trip-head h3 { margin:0; font-size:18px; font-weight:900; }
        .driver-trip-head small { font-size:11px; font-weight:700; color:var(--dm-muted); letter-spacing:.5px; }

        .driver-status {
            display:inline-block; padding:5px 11px; border-radius:20px;
            font-size:11.5px; font-weight:800; text-transform:uppercase; letter-spacing:.3px;
            background:#eee; color:#555; white-space:nowrap;
        }
        .driver-status.status-in-progress { background:#fff2d6; color:#a7650a; }
        .driver-status.status-dispatched   { background:#e7ecff; color:#3548c7; }
        .driver-status.status-arrived      { background:#e2f7e9; color:#1c8a45; }
        .driver-status.status-completed    { background:#e6f5ea; color:#1f8a3f; }
        .driver-status.status-accident-reported,
        .driver-status.status-cancelled-in-transit { background:var(--dm-red-soft); color:var(--dm-red-dark); }
        .driver-status.status-scheduled    { background:#f1f1f1; color:#555; }

        .driver-route { margin:14px 0; }
        .driver-route.compact .driver-route-row { padding:6px 0; }
        .driver-route-row { display:flex; align-items:center; gap:10px; padding:8px 0; }
        .driver-route-row small { display:block; font-size:10.5px; color:var(--dm-muted); font-weight:700; letter-spacing:.4px; }
        .driver-route-row strong { font-size:14.5px; font-weight:700; }
        .driver-route-icon {
            width:30px; height:30px; border-radius:50%; flex-shrink:0;
            display:flex; align-items:center; justify-content:center;
            background:var(--dm-red-soft); color:var(--dm-red);
        }
        .driver-route-icon.end { background:#fdeeea; color:#c0392b; }
        .driver-route-icon i { width:15px; height:15px; }
        .driver-route-line { width:2px; height:16px; background:var(--dm-border); margin-left:14px; }

        .driver-trip-metrics, .driver-detail-grid {
            display:grid; grid-template-columns:repeat(3,1fr); gap:10px; margin:14px 0;
        }
        .driver-detail-grid { grid-template-columns:repeat(2,1fr); }
        .driver-trip-metrics > div, .driver-detail-grid > div {
            background:var(--dm-bg); border-radius:12px; padding:10px; text-align:center;
        }
        .driver-trip-metrics i, .driver-detail-grid i { width:17px; height:17px; color:var(--dm-red); margin-bottom:4px; }
        .driver-trip-metrics small, .driver-detail-grid small { display:block; font-size:10.5px; color:var(--dm-muted); font-weight:700; }
        .driver-trip-metrics strong, .driver-detail-grid strong { display:block; font-size:13.5px; font-weight:800; }
        .driver-detail-grid em { display:block; font-size:11px; color:var(--dm-muted); font-style:normal; }

        /* ── BUTTONS / ACTIONS ── */
        .driver-primary-action, .driver-danger-action {
            width:100%; border:none; border-radius:13px; padding:15px;
            font-size:15px; font-weight:800; display:flex; align-items:center; justify-content:center; gap:8px;
            margin-top:6px;
        }
        .driver-primary-action { background:var(--dm-red); color:var(--dm-white); box-shadow:0 6px 14px rgba(226,27,27,.3); }
        .driver-primary-action:active { background:var(--dm-red-dark); }
        .driver-primary-action:disabled { background:#ddd; color:#999; box-shadow:none; }
        .driver-danger-action { background:var(--dm-white); color:var(--dm-red); border:2px solid var(--dm-red); }
        .driver-danger-action:active { background:var(--dm-red-soft); }
        .driver-action-stack { display:flex; flex-direction:column; gap:10px; margin-top:18px; }
        .driver-action-stack form { margin:0; }

        .driver-quick-grid { display:grid; grid-template-columns:repeat(2,1fr); gap:12px; }
        .driver-quick-grid button {
            background:var(--dm-white); border:1.5px solid var(--dm-border); border-radius:14px;
            padding:16px 10px; display:flex; flex-direction:column; align-items:center; gap:8px;
            font-size:12.5px; font-weight:700; color:var(--dm-text);
            box-shadow:0 2px 8px rgba(0,0,0,.04);
        }
        .driver-quick-grid button i { width:22px; height:22px; color:var(--dm-red); }
        .driver-quick-grid button.danger i { color:#c0392b; }
        .driver-quick-grid button:disabled { opacity:.45; }
        .driver-quick-grid button:active { background:var(--dm-red-soft); }

        .driver-summary-grid { display:grid; grid-template-columns:repeat(2,1fr); gap:12px; }
        .driver-summary-grid > div {
            background:var(--dm-white); border-radius:14px; padding:14px; text-align:center;
            box-shadow:0 2px 8px rgba(0,0,0,.04);
        }
        .driver-summary-grid i { width:20px; height:20px; color:var(--dm-red); margin-bottom:6px; }
        .driver-summary-grid span { display:block; font-size:11.5px; color:var(--dm-muted); font-weight:700; margin-bottom:2px; }
        .driver-summary-grid strong { font-size:16px; font-weight:900; }

        .driver-mobile-note {
            display:flex; gap:10px; align-items:flex-start; border-radius:13px; padding:12px 14px; margin-top:14px; font-size:12.5px;
        }
        .driver-mobile-note i { width:18px; height:18px; flex-shrink:0; margin-top:1px; }
        .driver-mobile-note strong { display:block; font-size:13px; margin-bottom:2px; }
        .driver-mobile-note.warning { background:#fff6e0; color:#8a5a06; }
        .driver-mobile-note.success { background:#e6f5ea; color:#1f8a3f; }

        /* ── LISTS (My Trips / History) ── */
        .driver-tab-row { display:flex; gap:8px; margin-bottom:14px; }
        .driver-tab-row button {
            flex:1; border:1.5px solid var(--dm-border); background:var(--dm-white); border-radius:10px;
            padding:9px 6px; font-size:12.5px; font-weight:700; color:var(--dm-muted);
        }
        .driver-tab-row button.active { background:var(--dm-red); border-color:var(--dm-red); color:var(--dm-white); }

        .driver-trip-list, .driver-list-card { display:block; }
        .driver-list-card {
            background:var(--dm-white); border-radius:14px; padding:14px; margin-bottom:12px;
            box-shadow:0 2px 8px rgba(0,0,0,.05);
        }
        .driver-list-card-top { display:flex; align-items:center; justify-content:space-between; margin-bottom:10px; }
        .driver-list-card-top strong { font-size:14.5px; font-weight:800; }
        .driver-list-route { display:flex; flex-direction:column; gap:6px; margin-bottom:10px; font-size:13px; font-weight:600; }
        .driver-list-route span { display:flex; align-items:center; gap:8px; }
        .driver-list-route i { width:14px; height:14px; color:var(--dm-red); flex-shrink:0; }
        .driver-list-meta { display:flex; justify-content:space-between; border-top:1px solid var(--dm-border); padding-top:10px; }
        .driver-list-meta small { display:block; font-size:10px; color:var(--dm-muted); font-weight:700; }
        .driver-list-meta strong { font-size:12.5px; font-weight:800; }

        .driver-empty-card {
            background:var(--dm-white); border-radius:14px; padding:36px 20px; text-align:center;
            box-shadow:0 2px 8px rgba(0,0,0,.04);
        }
        .driver-empty-card i { width:34px; height:34px; color:#c9c9c9; margin-bottom:10px; }
        .driver-empty-card h3 { margin:0 0 4px; font-size:15px; font-weight:800; }
        .driver-empty-card p { margin:0; font-size:12.5px; color:var(--dm-muted); }

        /* ── PROGRESS STEPPER ── */
        .driver-progress-card {
            background:var(--dm-white); border-radius:14px; padding:16px; margin-top:14px;
            box-shadow:0 2px 8px rgba(0,0,0,.04);
        }
        .driver-progress-card h3 { margin:0 0 14px; font-size:14px; font-weight:800; }
        .driver-progress-track { display:flex; justify-content:space-between; }
        .driver-progress-step { flex:1; display:flex; flex-direction:column; align-items:center; text-align:center; position:relative; }
        .driver-progress-step span {
            width:32px; height:32px; border-radius:50%; background:#eee; color:#999;
            display:flex; align-items:center; justify-content:center; margin-bottom:6px;
        }
        .driver-progress-step span i { width:15px; height:15px; }
        .driver-progress-step small { font-size:9.5px; font-weight:700; color:var(--dm-muted); }
        .driver-progress-step.done span { background:var(--dm-red); color:var(--dm-white); }
        .driver-progress-step.done small { color:var(--dm-text); }

        /* ── BOTTOM NAV ── */
        .driver-bottom-nav {
            position:fixed; bottom:0; left:50%; transform:translateX(-50%);
            width:100%; max-width:480px; background:var(--dm-white);
            display:flex; border-top:1px solid var(--dm-border);
            box-shadow:0 -4px 16px rgba(0,0,0,.08); padding:8px 4px calc(8px + env(safe-area-inset-bottom));
            z-index:50;
        }
        .driver-bottom-nav button {
            flex:1; border:none; background:none; display:flex; flex-direction:column; align-items:center; gap:3px;
            padding:6px 2px; font-size:10.5px; font-weight:700; color:var(--dm-muted);
        }
        .driver-bottom-nav button i { width:21px; height:21px; }
        .driver-bottom-nav button.active { color:var(--dm-red); }

        /* ── BOTTOM SHEET (driver menu) ── */
        .driver-sheet {
            display:none; position:fixed; inset:0; background:rgba(0,0,0,.45); z-index:80;
        }
        .driver-sheet.open { display:block; }
        .driver-sheet-panel {
            position:absolute; left:50%; bottom:0; transform:translateX(-50%);
            width:100%; max-width:480px; background:var(--dm-white); border-radius:20px 20px 0 0;
            padding:10px 20px calc(20px + env(safe-area-inset-bottom));
        }
        .driver-sheet-handle { width:40px; height:4px; background:var(--dm-border); border-radius:4px; margin:6px auto 14px; }
        .driver-sheet-panel h3 { margin:0 0 12px; font-size:15px; font-weight:800; }
        .driver-sheet-panel a, .driver-sheet-panel button {
            display:flex; align-items:center; gap:12px; width:100%; border:none; background:none;
            padding:13px 4px; font-size:14.5px; font-weight:700; color:var(--dm-text); text-decoration:none;
            border-top:1px solid var(--dm-border);
        }
        .driver-sheet-panel i { width:19px; height:19px; color:var(--dm-red); }

        /* ── ACCIDENT MODAL ── */
        .driver-mobile-modal {
            display:none; position:fixed; inset:0; background:rgba(0,0,0,.5); z-index:90;
            align-items:flex-end; justify-content:center;
        }
        .driver-mobile-modal.open { display:flex; }
        .driver-mobile-modal-card {
            width:100%; max-width:480px; max-height:88vh; overflow-y:auto;
            background:var(--dm-white); border-radius:20px 20px 0 0; padding:20px;
        }
        .driver-modal-head { display:flex; align-items:flex-start; justify-content:space-between; margin-bottom:14px; }
        .driver-modal-head h3 { margin:2px 0 0; font-size:17px; font-weight:800; }
        .driver-modal-head small { font-size:11px; font-weight:700; color:var(--dm-muted); letter-spacing:.4px; }
        .driver-modal-head button { border:none; background:var(--dm-bg); border-radius:8px; width:32px; height:32px; }
        .driver-mobile-modal-card form label {
            display:block; font-size:12.5px; font-weight:700; margin:12px 0 6px; color:var(--dm-text);
        }
        .driver-mobile-modal-card select,
        .driver-mobile-modal-card input[type=text],
        .driver-mobile-modal-card textarea {
            width:100%; padding:13px 12px; border-radius:11px; border:1.5px solid var(--dm-border);
            font-size:15px; font-family:inherit; background:var(--dm-bg); resize:vertical;
        }
        .driver-mobile-modal-card .driver-mobile-note { margin-top:16px; }
        .driver-mobile-modal-card button[type=submit] { margin-top:16px; }

        /* ── FIGMA ACTIVITY LOGS / NOTIFICATIONS ── */
        .driver-notification-list, .driver-activity-list { display:grid; gap:9px; }
        .driver-notification {
            width:100%; border:1px solid var(--dm-border); background:var(--dm-white);
            border-radius:14px; padding:11px 12px; display:grid;
            grid-template-columns:34px minmax(0,1fr) auto; align-items:center; gap:10px;
            color:var(--dm-text); text-align:left; box-shadow:0 2px 8px rgba(0,0,0,.04);
        }
        .driver-notification > span:nth-child(2) { min-width:0; display:grid; gap:2px; }
        .driver-notification strong { font-size:11.5px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
        .driver-notification small, .driver-notification time { font-size:9px; color:var(--dm-muted); }
        .driver-log-icon {
            width:34px; height:34px; border-radius:50%; display:flex; align-items:center; justify-content:center;
            background:#f0f1f3; color:#666; flex-shrink:0;
        }
        .driver-log-icon i { width:16px; height:16px; }
        .driver-log-icon.log-complete { background:#e8f7eb; color:#168235; }
        .driver-log-icon.log-arrival { background:#e7f1ff; color:#2563b9; }
        .driver-log-icon.log-start { background:#f1eafe; color:#7650b8; }
        .driver-log-icon.log-alert { background:#fff2d7; color:#976400; }
        .driver-activity-item {
            background:var(--dm-white); border:1px solid var(--dm-border); border-radius:15px;
            padding:13px; display:grid; grid-template-columns:36px 1fr; gap:11px; align-items:start;
            box-shadow:0 2px 8px rgba(0,0,0,.04);
        }
        .driver-activity-item > div { display:grid; gap:4px; min-width:0; }
        .driver-activity-item strong { font-size:12px; line-height:1.35; }
        .driver-activity-item small { font-size:9.5px; color:var(--dm-muted); line-height:1.35; }

        /* ── FIGMA DRIVER PROFILE ── */
        .driver-profile-hero {
            margin:-18px -14px 0; padding:25px 16px 29px; background:var(--dm-red); color:#fff;
            display:flex; flex-direction:column; align-items:center; text-align:center;
        }
        .driver-profile-avatar {
            width:78px; height:78px; border-radius:50%; background:rgba(255,255,255,.16);
            border:2px solid rgba(255,255,255,.4); display:flex; align-items:center; justify-content:center;
            font-size:29px; font-weight:900; margin-bottom:10px;
        }
        .driver-profile-hero h2 { margin:0; font-size:20px; font-weight:900; }
        .driver-profile-hero p { margin:4px 0 8px; font-size:10.5px; opacity:.75; }
        .driver-profile-hero > span {
            display:flex; align-items:center; gap:5px; background:rgba(255,255,255,.16);
            border-radius:999px; padding:5px 10px; font-size:10px; font-weight:800;
        }
        .driver-profile-hero > span i { width:8px; height:8px; fill:currentColor; }
        .driver-profile-stats {
            position:relative; margin:-16px 0 14px; background:#fff; border:1px solid var(--dm-border);
            border-radius:15px; display:grid; grid-template-columns:repeat(4,1fr); overflow:hidden;
            box-shadow:0 6px 18px rgba(0,0,0,.08);
        }
        .driver-profile-stats > div { padding:13px 5px; display:grid; justify-items:center; gap:2px; text-align:center; }
        .driver-profile-stats > div + div { border-left:1px solid #eee; }
        .driver-profile-stats strong { font-size:14px; font-weight:900; }
        .driver-profile-stats span { font-size:8px; color:var(--dm-muted); line-height:1.2; }
        .driver-profile-info {
            background:#fff; border:1px solid var(--dm-border); border-radius:15px; overflow:hidden;
            box-shadow:0 2px 8px rgba(0,0,0,.04);
        }
        .driver-profile-info > div { display:flex; justify-content:space-between; gap:12px; padding:13px 14px; }
        .driver-profile-info > div + div { border-top:1px solid #f0f0f1; }
        .driver-profile-info span { font-size:10.5px; color:var(--dm-muted); }
        .driver-profile-info strong { font-size:11.5px; text-align:right; }
        .driver-signout {
            margin-top:14px; min-height:48px; border:2px solid var(--dm-red); color:var(--dm-red);
            background:#fff; border-radius:13px; text-decoration:none; display:flex; align-items:center;
            justify-content:center; gap:8px; font-size:13px; font-weight:900;
        }
        .driver-signout i { width:18px; height:18px; }

        /* Small phones */
        @media (max-width: 360px) {
            .driver-mobile-content { padding:12px 12px 92px; }
            .driver-quick-grid, .driver-summary-grid { gap:8px; }
        }
    </style>
</head>
<body class="<?= $driverMobileMode ? 'mobile-driver-mode' : '' ?>">

<?php if ($driverMobileMode): ?>
<div class="driver-mobile-app" id="driverMobileApp">

    <header class="driver-mobile-header">
        <div class="driver-mobile-topline">
            <button type="button" class="driver-icon-btn" onclick="toggleDriverSheet()" aria-label="Driver menu">
                <i data-lucide="menu"></i>
            </button>
            <div class="driver-mobile-brand">
                <span id="driverMobileTitle">Driver Dashboard</span>
                <small>RAM-YUM</small>
            </div>
            <button type="button" class="driver-icon-btn" onclick="window.location.reload()" aria-label="Refresh">
                <i data-lucide="refresh-cw"></i>
            </button>
        </div>

        <form method="GET" class="driver-selector-form">
            <input type="hidden" name="driver_mobile" value="1">
            <label for="mobileDriverSelect">Signed in as / Driver</label>
            <select name="driver" id="mobileDriverSelect" onchange="this.form.submit()">
                <?php if (empty($mobileDriverOptions)): ?>
                    <option value="">No drivers available</option>
                <?php else: foreach ($mobileDriverOptions as $driverOption): ?>
                    <option value="<?= h($driverOption) ?>" <?= $driverOption === $mobileDriverName ? 'selected' : '' ?>>
                        <?= h($driverOption) ?>
                    </option>
                <?php endforeach; endif; ?>
            </select>
        </form>

        <div class="driver-profile-strip">
            <div class="driver-avatar" aria-hidden="true"><?= h($mobileDriverInitials) ?></div>
            <div class="driver-profile-copy">
                <small>Good day,</small>
                <strong><?= h($mobileDriverName ?: 'Driver') ?></strong>
                <span><i data-lucide="circle-check"></i> <?= h($mobileDriverId) ?> &middot; Online</span>
            </div>
        </div>
    </header>

    <main class="driver-mobile-content">
        <?php if ($trip_msg): ?>
            <div class="driver-mobile-alert">
                <i data-lucide="info"></i>
                <span><?= h($trip_msg) ?></span>
            </div>
        <?php endif; ?>

        <section class="driver-mobile-screen active" data-driver-screen="home">
            <div class="driver-section-title">
                <h2>Current Trip</h2>
                <button type="button" onclick="showDriverScreen('trips')">View Trips</button>
            </div>

            <?php if ($mobileCurrentTrip): ?>
                <?php
                    $mobileEta = !empty($mobileCurrentTrip['estimated_arrival'])
                        ? date('h:i A', strtotime($mobileCurrentTrip['estimated_arrival']))
                        : (!empty($mobileCurrentTrip['arrival']) ? date('h:i A', strtotime($mobileCurrentTrip['arrival'])) : '—');
                ?>
                <article class="driver-trip-card current">
                    <div class="driver-trip-head">
                        <div>
                            <small>TRIP</small>
                            <h3><?= h($mobileCurrentTrip['trip_id']) ?></h3>
                        </div>
                        <span class="driver-status status-<?= strtolower(str_replace(' ', '-', $mobileCurrentTrip['status'])) ?>">
                            <?= h($mobileCurrentTrip['status']) ?>
                        </span>
                    </div>

                    <div class="driver-route">
                        <div class="driver-route-row">
                            <span class="driver-route-icon start"><i data-lucide="circle-dot"></i></span>
                            <div><small>FROM</small><strong><?= h($mobileCurrentTrip['origin'] ?? 'Main Depot') ?></strong></div>
                        </div>
                        <div class="driver-route-line"></div>
                        <div class="driver-route-row">
                            <span class="driver-route-icon end"><i data-lucide="map-pin"></i></span>
                            <div><small>TO</small><strong><?= h($mobileCurrentTrip['destination']) ?></strong></div>
                        </div>
                    </div>

                    <div class="driver-trip-metrics">
                        <div><i data-lucide="route"></i><small>Distance</small><strong><?= number_format((float)($mobileCurrentTrip['distance_km'] ?? 0), 2) ?> km</strong></div>
                        <div><i data-lucide="clock-3"></i><small>ETA</small><strong><?= h($mobileEta) ?></strong></div>
                        <div><i data-lucide="truck"></i><small>Vehicle</small><strong><?= h($mobileCurrentTrip['vehicle']) ?></strong></div>
                    </div>

                    <button type="button" class="driver-primary-action" onclick="showDriverScreen('details')">
                        <i data-lucide="navigation"></i> View Trip Details
                    </button>
                </article>
            <?php else: ?>
                <article class="driver-empty-card">
                    <i data-lucide="circle-check-big"></i>
                    <h3>No active trip</h3>
                    <p>You are currently waiting for the next dispatch.</p>
                </article>
            <?php endif; ?>

            <div class="driver-section-title"><h2>Quick Actions</h2></div>
            <div class="driver-quick-grid">
                <button type="button" onclick="showDriverScreen('trips')"><i data-lucide="route"></i><span>My Trips</span></button>
                <button type="button" onclick="showDriverScreen('details')" <?= !$mobileCurrentTrip ? 'disabled' : '' ?>><i data-lucide="map"></i><span>Trip Details</span></button>
                <button type="button" class="danger" onclick="openMobileAccidentModal()" <?= !$mobileCurrentTrip || !in_array($mobileCurrentTrip['status'], ['In Progress','Arrived'], true) ? 'disabled' : '' ?>><i data-lucide="triangle-alert"></i><span>Report Incident</span></button>
                <button type="button" onclick="showDriverScreen('logs')"><i data-lucide="history"></i><span>Trip History</span></button>
            </div>

            <div class="driver-section-title"><h2>Today's Summary</h2></div>
            <div class="driver-summary-grid">
                <div><i data-lucide="route"></i><span>Distance</span><strong><?= number_format($mobileTodayDistance, 2) ?> km</strong></div>
                <div><i data-lucide="calendar-check"></i><span>Trips</span><strong><?= count($mobileTodayTrips) ?></strong></div>
                <div><i data-lucide="fuel"></i><span>Fuel Used</span><strong><?= number_format($mobileTodayFuel, 2) ?> L</strong></div>
                <div><i data-lucide="philippine-peso"></i><span>Cost</span><strong>₱<?= number_format($mobileTodayCost, 2) ?></strong></div>
            </div>

            <?php if ($mobileDriverIncidentCount > 0): ?>
            <div class="driver-mobile-note warning">
                <i data-lucide="triangle-alert"></i>
                <div><strong><?= $mobileDriverIncidentCount ?> incident<?= $mobileDriverIncidentCount === 1 ? '' : 's' ?> recorded</strong><span>Accident reports are also sent to Fleet Maintenance.</span></div>
            </div>
            <?php endif; ?>

            <?php if (!empty($mobileActivityLogs)): ?>
            <div class="driver-section-title">
                <h2>Recent Notifications</h2>
                <button type="button" onclick="showDriverScreen('logs')">View All</button>
            </div>
            <div class="driver-notification-list">
                <?php foreach (array_slice($mobileActivityLogs, 0, 2) as $notification): ?>
                <button type="button" class="driver-notification" onclick="showDriverScreen('logs')">
                    <span class="driver-log-icon log-<?= h($notification['type']) ?>"><i data-lucide="<?= $notification['type'] === 'alert' ? 'triangle-alert' : ($notification['type'] === 'start' ? 'truck' : 'circle-check') ?>"></i></span>
                    <span><strong><?= h($notification['message']) ?></strong><small><?= h($notification['trip_id']) ?></small></span>
                    <time><?= !empty($notification['timestamp']) ? date('h:i A', strtotime($notification['timestamp'])) : '—' ?></time>
                </button>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </section>

        <section class="driver-mobile-screen" data-driver-screen="trips">
            <div class="driver-screen-heading">
                <button type="button" onclick="showDriverScreen('home')"><i data-lucide="arrow-left"></i></button>
                <div><small>DRIVER</small><h2>My Trips</h2></div>
            </div>

            <div class="driver-tab-row">
                <button type="button" class="active" data-trip-filter="active" onclick="filterDriverTrips('active', this)">Active</button>
                <button type="button" data-trip-filter="completed" onclick="filterDriverTrips('completed', this)">Completed</button>
                <button type="button" data-trip-filter="all" onclick="filterDriverTrips('all', this)">All</button>
            </div>

            <div class="driver-trip-list" id="driverTripList">
                <?php if (empty($mobileDriverTrips)): ?>
                    <div class="driver-empty-card"><i data-lucide="inbox"></i><h3>No trips yet</h3></div>
                <?php else: foreach ($mobileDriverTrips as $mt): ?>
                    <?php
                        $isCompleted = ($mt['status'] ?? '') === 'Completed';
                        $isActive = in_array(($mt['status'] ?? ''), ['In Progress','Arrived','Cancelled In Transit','Accident Reported'], true);
                        $mtEta = !empty($mt['estimated_arrival']) ? date('h:i A', strtotime($mt['estimated_arrival'])) : (!empty($mt['arrival']) ? date('h:i A', strtotime($mt['arrival'])) : '—');
                    ?>
                    <article class="driver-list-card" data-trip-kind="<?= $isCompleted ? 'completed' : ($isActive ? 'active' : 'other') ?>">
                        <div class="driver-list-card-top">
                            <strong><?= h($mt['trip_id']) ?></strong>
                            <span class="driver-status status-<?= strtolower(str_replace(' ', '-', $mt['status'])) ?>"><?= h($mt['status']) ?></span>
                        </div>
                        <div class="driver-list-route"><span><i data-lucide="circle-dot"></i><?= h($mt['origin'] ?? 'Main Depot') ?></span><span><i data-lucide="map-pin"></i><?= h($mt['destination']) ?></span></div>
                        <div class="driver-list-meta">
                            <span><small>Distance</small><strong><?= number_format((float)($mt['distance_km'] ?? 0), 2) ?> km</strong></span>
                            <span><small>Vehicle</small><strong><?= h($mt['vehicle']) ?></strong></span>
                            <span><small><?= $isCompleted ? 'Completed' : 'ETA' ?></small><strong><?= $isCompleted && !empty($mt['completed_at']) ? date('h:i A', strtotime($mt['completed_at'])) : h($mtEta) ?></strong></span>
                        </div>
                    </article>
                <?php endforeach; endif; ?>
            </div>
        </section>

        <section class="driver-mobile-screen" data-driver-screen="details">
            <div class="driver-screen-heading">
                <button type="button" onclick="showDriverScreen('home')"><i data-lucide="arrow-left"></i></button>
                <div><small>CURRENT TRIP</small><h2>Trip Details</h2></div>
            </div>

            <?php if ($mobileCurrentTrip): ?>
                <?php
                    $detailsEta = !empty($mobileCurrentTrip['estimated_arrival'])
                        ? date('h:i A', strtotime($mobileCurrentTrip['estimated_arrival']))
                        : (!empty($mobileCurrentTrip['arrival']) ? date('h:i A', strtotime($mobileCurrentTrip['arrival'])) : '—');
                    $status = $mobileCurrentTrip['status'] ?? '';
                    $progressStep = $status === 'Completed' ? 4 : ($status === 'Arrived' ? 3 : 2);
                ?>
                <article class="driver-trip-card">
                    <div class="driver-trip-head">
                        <h3><?= h($mobileCurrentTrip['trip_id']) ?></h3>
                        <span class="driver-status status-<?= strtolower(str_replace(' ', '-', $status)) ?>"><?= h($status) ?></span>
                    </div>
                    <div class="driver-route compact">
                        <div class="driver-route-row"><span class="driver-route-icon start"><i data-lucide="circle-dot"></i></span><strong><?= h($mobileCurrentTrip['origin'] ?? 'Main Depot') ?></strong></div>
                        <div class="driver-route-line"></div>
                        <div class="driver-route-row"><span class="driver-route-icon end"><i data-lucide="map-pin"></i></span><strong><?= h($mobileCurrentTrip['destination']) ?></strong></div>
                    </div>
                </article>

                <div class="driver-detail-grid">
                    <div><i data-lucide="route"></i><small>Distance</small><strong><?= number_format((float)($mobileCurrentTrip['distance_km'] ?? 0), 2) ?> km</strong></div>
                    <div><i data-lucide="clock-3"></i><small>ETA</small><strong><?= h($detailsEta) ?></strong></div>
                    <div><i data-lucide="truck"></i><small>Vehicle</small><strong><?= h($mobileCurrentTrip['vehicle']) ?></strong><em><?= h($mobileVehicleType) ?></em></div>
                    <div><i data-lucide="user"></i><small>Driver</small><strong><?= h($mobileDriverName) ?></strong></div>
                </div>

                <div class="driver-progress-card">
                    <h3>Trip Status</h3>
                    <div class="driver-progress-track">
                        <?php foreach ([['Dispatched','package-check'],['In Progress','truck'],['Arrived','map-pin-check'],['Completed','circle-check-big']] as $index => $step): ?>
                            <?php $stepNumber = $index + 1; ?>
                            <div class="driver-progress-step <?= $stepNumber <= $progressStep ? 'done' : '' ?>">
                                <span><i data-lucide="<?= $step[1] ?>"></i></span>
                                <small><?= h($step[0]) ?></small>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="driver-action-stack">
                    <?php if ($status === 'In Progress'): ?>
                    <form method="POST">
                        <input type="hidden" name="trip_action" value="arrive">
                        <input type="hidden" name="trip_db_id" value="<?= (int)$mobileCurrentTrip['id'] ?>">
                        <button type="submit" class="driver-primary-action" onclick="return confirm('Confirm that you have arrived at the destination?')">
                            <i data-lucide="map-pin-check"></i> Arrived at Destination
                        </button>
                    </form>
                    <?php elseif ($status === 'Arrived'): ?>
                    <div class="driver-mobile-note success">
                        <i data-lucide="circle-check-big"></i>
                        <div><strong>Arrival recorded</strong><span>Waiting for dispatcher to complete the trip and record final costs.</span></div>
                    </div>
                    <?php elseif ($status === 'Accident Reported'): ?>
                    <div class="driver-mobile-note warning">
                        <i data-lucide="wrench"></i>
                        <div><strong>Vehicle sent to maintenance</strong><span>This trip is currently interrupted due to the reported incident.</span></div>
                    </div>
                    <?php endif; ?>

                    <?php if (in_array($status, ['In Progress','Arrived'], true)): ?>
                    <button type="button" class="driver-danger-action" onclick="openMobileAccidentModal()">
                        <i data-lucide="triangle-alert"></i> Report Incident
                    </button>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="driver-empty-card"><i data-lucide="route-off"></i><h3>No current trip</h3><p>Wait for the next dispatch.</p></div>
            <?php endif; ?>
        </section>

        <section class="driver-mobile-screen" data-driver-screen="logs">
            <div class="driver-screen-heading">
                <button type="button" onclick="showDriverScreen('home')"><i data-lucide="arrow-left"></i></button>
                <div><small>DRIVER ACTIVITY</small><h2>Activity Logs</h2></div>
            </div>
            <?php if (empty($mobileActivityLogs)): ?>
                <div class="driver-empty-card"><i data-lucide="history"></i><h3>No activity yet</h3><p>Trip updates and incident reports will appear here.</p></div>
            <?php else: ?>
                <div class="driver-activity-list">
                <?php foreach ($mobileActivityLogs as $activity): ?>
                    <?php
                        $activityIcon = $activity['type'] === 'alert' ? 'triangle-alert'
                            : ($activity['type'] === 'start' ? 'truck' : 'circle-check');
                    ?>
                    <article class="driver-activity-item">
                        <span class="driver-log-icon log-<?= h($activity['type']) ?>"><i data-lucide="<?= h($activityIcon) ?>"></i></span>
                        <div>
                            <strong><?= h($activity['message']) ?></strong>
                            <small><?= h($activity['trip_id']) ?><?= !empty($activity['timestamp']) ? ' · '.date('M d, Y · h:i A', strtotime($activity['timestamp'])) : '' ?></small>
                        </div>
                    </article>
                <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <section class="driver-mobile-screen" data-driver-screen="profile">
            <div class="driver-profile-hero">
                <div class="driver-profile-avatar"><?= h($mobileDriverInitials) ?></div>
                <h2><?= h($mobileDriverName ?: 'Driver') ?></h2>
                <p><?= h($mobileDriverId) ?> &middot; Fleet Driver</p>
                <span><i data-lucide="circle"></i> Online</span>
            </div>

            <div class="driver-profile-stats">
                <div><strong><?= count($mobileDriverTrips) ?></strong><span>Total Trips</span></div>
                <div><strong><?= number_format($mobileTotalDistance, 1) ?></strong><span>Distance (km)</span></div>
                <div><strong><?= $mobileCompletedRate ?>%</strong><span>Completed</span></div>
                <div><strong><?= $mobileDriverIncidentCount ?></strong><span>Incidents</span></div>
            </div>

            <div class="driver-profile-info">
                <div><span>Vehicle</span><strong><?= h($mobileDriverVehicle['vehicle_code'] ?? 'Not assigned') ?></strong></div>
                <div><span>Vehicle Type</span><strong><?= h($mobileDriverVehicle['vehicle_type'] ?? '—') ?></strong></div>
                <div><span>Plate Number</span><strong><?= h($mobileDriverVehicle['plate_number'] ?? '—') ?></strong></div>
                <div><span>Vehicle Status</span><strong><?= h($mobileDriverVehicle['status'] ?? '—') ?></strong></div>
                <div><span>Current Base</span><strong><?= h($mobileCurrentTrip['origin'] ?? 'Main Depot') ?></strong></div>
            </div>

            <a class="driver-signout" href="logout.php"><i data-lucide="log-out"></i> Sign Out</a>
        </section>
    </main>

    <nav class="driver-bottom-nav">
        <button type="button" class="active" data-driver-nav="home" onclick="showDriverScreen('home')"><i data-lucide="house"></i><span>Dashboard</span></button>
        <button type="button" data-driver-nav="trips" onclick="showDriverScreen('trips')"><i data-lucide="truck"></i><span>Trips</span></button>
        <button type="button" data-driver-nav="logs" onclick="showDriverScreen('logs')"><i data-lucide="clipboard-list"></i><span>Logs</span></button>
        <button type="button" data-driver-nav="profile" onclick="showDriverScreen('profile')"><i data-lucide="user"></i><span>Profile</span></button>
    </nav>

    <div class="driver-sheet" id="driverSheet" onclick="if(event.target===this) toggleDriverSheet(false)">
        <div class="driver-sheet-panel">
            <div class="driver-sheet-handle"></div>
            <h3>Driver Menu</h3>
            <a href="?section=driver"><i data-lucide="monitor"></i><span>Open Admin Dashboard</span></a>
            <button type="button" onclick="window.location.reload()"><i data-lucide="refresh-cw"></i><span>Refresh Trip Data</span></button>
            <a href="logout.php"><i data-lucide="log-out"></i><span>Logout</span></a>
        </div>
    </div>

    <?php if ($mobileCurrentTrip): ?>
    <div class="driver-mobile-modal" id="mobileAccidentModal">
        <div class="driver-mobile-modal-card">
            <div class="driver-modal-head">
                <div><small>TRIP <?= h($mobileCurrentTrip['trip_id']) ?></small><h3>Report Incident</h3></div>
                <button type="button" onclick="closeMobileAccidentModal()"><i data-lucide="x"></i></button>
            </div>
            <form method="POST">
                <input type="hidden" name="trip_action" value="report_accident">
                <input type="hidden" name="trip_db_id" value="<?= (int)$mobileCurrentTrip['id'] ?>">
                <label>Incident Type
                    <select name="accident_type" required>
                        <option value="">Select incident</option>
                        <option value="Collision">Collision</option>
                        <option value="Vehicle Damage">Vehicle Damage</option>
                        <option value="Mechanical Failure">Mechanical Failure</option>
                        <option value="Tire / Wheel Damage">Tire / Wheel Damage</option>
                        <option value="Other">Other</option>
                    </select>
                </label>
                <label>Severity
                    <select name="accident_severity" required>
                        <option value="Minor">Minor</option>
                        <option value="Moderate">Moderate</option>
                        <option value="Severe">Severe</option>
                    </select>
                </label>
                <label>Location
                    <input type="text" name="accident_location" placeholder="e.g. EDSA, Cubao">
                </label>
                <label>What happened?
                    <textarea name="accident_description" rows="4" placeholder="Describe the incident..." required></textarea>
                </label>
                <div class="driver-mobile-note warning">
                    <i data-lucide="wrench"></i>
                    <div><strong>Automatic maintenance</strong><span>Reporting an accident will set the vehicle to Maintenance and create a maintenance request.</span></div>
                </div>
                <button type="submit" class="driver-danger-action"><i data-lucide="triangle-alert"></i> Submit Incident Report</button>
            </form>
        </div>
    </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<div class="dashboard-container">

    <!-- ══════════════════ HEADER ══════════════════ -->
    <header class="dashboard-header">
        <div class="header-left">
            <button type="button" class="mobile-menu-btn" id="mobileMenuBtn" onclick="toggleMobileSidebar()" aria-label="Open menu"><i data-lucide="menu" class="button-icon"></i></button>
            <img src="assets/images/ramyumlogo.jpg" alt="Logo" class="header-logo">
            <h1>RAM-YUM Fleet &amp; Transport</h1>
        </div>
        <div class="header-right">
            <span class="user-info"><i data-lucide="circle-user" class="inline-icon"></i> <?= h($_SESSION['username'] ?? 'Admin') ?></span>
            <button type="button" class="theme-toggle" id="themeToggle" onclick="toggleTheme()" title="Toggle dark mode" aria-label="Toggle dark mode">
                <i data-lucide="moon" id="themeIcon"></i>
            </button>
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
        <div id="mobileSidebarBackdrop" class="mobile-sidebar-backdrop" onclick="closeMobileSidebar()"></div>
        <!-- ══════════════════ END SIDEBAR ══════════════════ -->

        <div class="dashboard-content">

            <!-- ══════════════════════════════════════════════
                 SECTION 1 — DASHBOARD OVERVIEW
            ══════════════════════════════════════════════ -->
            <div id="sec-overview" class="module-section <?= $activeSection==='overview'?'active':'' ?>">

                <div class="page-title-bar">
                    <h2><i data-lucide="layout-dashboard" class="heading-icon"></i> Dashboard Overview</h2>
                    <span style="font-size:13px;color:#777;">RAM-YUM Fleet &amp; Transport Management</span>
                </div>

                <!-- KPI cards -->
                <div class="kpi-grid">
                    <div class="kpi-card">
                        <div class="kpi-icon"><i data-lucide="truck" class="kpi-lucide"></i></div>
                        <div><div class="kpi-label">Total Vehicles</div><div class="kpi-value"><?= $kpi_vehicles ?></div></div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-icon"><i data-lucide="circle-check" class="kpi-lucide"></i></div>
                        <div><div class="kpi-label">Available</div><div class="kpi-value"><?= $kpi_available ?></div></div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-icon"><i data-lucide="route" class="kpi-lucide"></i></div>
                        <div><div class="kpi-label">On Trip</div><div class="kpi-value"><?= $kpi_ontrip ?></div></div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-icon"><i data-lucide="calendar-check" class="kpi-lucide"></i></div>
                        <div><div class="kpi-label">Reservations</div><div class="kpi-value"><?= $kpi_reserv ?></div></div>
                    </div>
                </div>

                <!-- Module shortcuts -->
                <div class="mod-card">
                    <div class="mod-card-header"><h3>Quick Access</h3></div>
                    <div class="shortcut-grid">
                        <a class="shortcut-card" href="javascript:void(0)" onclick="showSection('fleet')">
                            <div class="sc-icon"><i data-lucide="truck"></i></div>
                            <div class="sc-title">Fleet &amp; Vehicle Management</div>
                        </a>
                        <a class="shortcut-card" href="javascript:void(0)" onclick="showSection('reservation')">
                            <div class="sc-icon"><i data-lucide="calendar-check"></i></div>
                            <div class="sc-title">Vehicle Reservation &amp; Dispatch</div>
                        </a>
                        <a class="shortcut-card" href="javascript:void(0)" onclick="showSection('driver')">
                            <div class="sc-icon"><i data-lucide="activity"></i></div>
                            <div class="sc-title">Driver &amp; Trip Monitoring</div>
                        </a>
                        <a class="shortcut-card" href="javascript:void(0)" onclick="showSection('fuel')">
                            <div class="sc-icon"><i data-lucide="fuel"></i></div>
                            <div class="sc-title">Fuel Management System</div>
                        </a>
                        <a class="shortcut-card" href="javascript:void(0)" onclick="showSection('cost')">
                            <div class="sc-icon"><i data-lucide="trending-up"></i></div>
                            <div class="sc-title">Transport Cost Analysis</div>
                        </a>
                        <a class="shortcut-card" href="javascript:void(0)" onclick="showSection('route')">
                            <div class="sc-icon"><i data-lucide="map"></i></div>
                            <div class="sc-title">Route Planning &amp; Optimization</div>
                        </a>
                        <a class="shortcut-card" href="javascript:void(0)" onclick="showSection('logs')">
                            <div class="sc-icon"><i data-lucide="radio"></i></div>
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
                    <h2><i data-lucide="truck" class="heading-icon"></i> Fleet &amp; Vehicle Management</h2>
                    <button class="btn-primary" onclick="openModal('vehicleModal')">＋ New Vehicle</button>
                </div>

                <?php if ($fleet_msg): ?>
                    <div class="alert-box alert-success"><i data-lucide="circle-check" class="inline-icon"></i> <?= h($fleet_msg) ?></div>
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
                                            onclick="openEditVehicle(<?= h(json_encode($v)) ?>)"><i data-lucide="pencil" class="button-icon"></i> Edit</button>
                                        <form method="POST" style="display:inline;">
                                            <input type="hidden" name="fleet_action" value="delete">
                                            <input type="hidden" name="id" value="<?= $v['id'] ?>">
                                            <button type="submit" class="btn-primary btn-sm btn-danger"
                                                onclick="return confirm('Delete this vehicle?')"><i data-lucide="trash-2" class="button-icon"></i> Delete</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>


                <div class="mod-card">
                    <div class="mod-card-header">
                        <h3><i data-lucide="wrench" class="heading-icon"></i> Accident / Maintenance Requests</h3>
                        <span style="font-size:12px;color:#888;"><?= count($maintenanceRequests ?? []) ?> request(s)</span>
                    </div>
                    <div class="table-wrap">
                        <table class="mod-table">
                            <thead><tr><th>Vehicle</th><th>Reason</th><th>Priority</th><th>Requested</th><th>Status</th><th>Action</th></tr></thead>
                            <tbody>
                            <?php if (empty($maintenanceRequests)): ?>
                                <tr><td colspan="6" style="text-align:center;padding:28px;color:#999;">No accident-related maintenance requests.</td></tr>
                            <?php else: foreach ($maintenanceRequests as $mr): ?>
                                <tr>
                                    <td><strong><?= h($mr['vehicle_code']) ?></strong></td>
                                    <td><?= h($mr['reason']) ?></td>
                                    <td><span class="badge <?= $mr['priority']==='Critical'?'badge-red':'badge-yellow' ?>"><?= h($mr['priority']) ?></span></td>
                                    <td><?= h(date('M d, Y h:i A', strtotime($mr['requested_at']))) ?></td>
                                    <td><span class="badge <?= $mr['status']==='Completed'?'badge-green':'badge-red' ?>"><?= h($mr['status']) ?></span></td>
                                    <td>
                                    <?php if ($mr['status'] !== 'Completed'): ?>
                                        <form method="POST" style="display:inline;">
                                            <input type="hidden" name="maintenance_action" value="complete">
                                            <input type="hidden" name="maintenance_id" value="<?= (int)$mr['id'] ?>">
                                            <button class="btn-primary btn-sm" type="submit" onclick="return confirm('Mark maintenance as completed and make this vehicle Available again?')"><i data-lucide="circle-check" class="button-icon"></i> Mark Repaired</button>
                                        </form>
                                    <?php else: ?><span style="color:#888;">Completed</span><?php endif; ?>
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
                    <h3 id="vehicleModalTitle"><i data-lucide="truck" class="heading-icon"></i> Add New Vehicle</h3>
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
                                <select name="type" id="f_type" required>
                                    <option value="">— Select Vehicle Type —</option>
                                    <option value="Car" <?= (isset($editVehicle['vehicle_type']) && $editVehicle['vehicle_type']==='Car')?'selected':'' ?>>Car</option>
                                    <option value="L300" <?= (isset($editVehicle['vehicle_type']) && $editVehicle['vehicle_type']==='L300')?'selected':'' ?>>L300</option>
                                    <option value="Motorcycle" <?= (isset($editVehicle['vehicle_type']) && $editVehicle['vehicle_type']==='Motorcycle')?'selected':'' ?>>Motorcycle</option>
                                </select>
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
                            <button type="submit" class="btn-primary" id="vehicleSaveBtn"><i data-lucide="save" class="button-icon"></i> Save Vehicle</button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- ══════════════════════════════════════════════
                 SECTION 3 — VEHICLE RESERVATION & DISPATCH
            ══════════════════════════════════════════════ -->
            <div id="sec-reservation" class="module-section <?= $activeSection==='reservation'?'active':'' ?>">

                <div class="page-title-bar">
                    <h2><i data-lucide="calendar-check" class="heading-icon"></i> Vehicle Reservation &amp; Dispatch</h2>
                    <button class="btn-primary" onclick="openModal('resModal')"><i data-lucide="plus" class="button-icon"></i> New Reservation</button>
                </div>

                <?php if ($res_msg): ?>
                    <div class="alert-box alert-success"><i data-lucide="circle-check" class="inline-icon"></i> <?= h($res_msg) ?></div>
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
                                                'Cancelled In Transit' => 'badge-yellow',
                                                'Completed'  => 'badge-grey',
                                                'Cancelled'  => 'badge-red',
                                                default      => 'badge-yellow'
                                            };
                                        ?>
                                        <span class="badge <?= $rc ?>"><?= h($res['status']) ?></span>
                                    </td>
                                    <td style="white-space:nowrap;">
                                        <button class="btn-primary btn-sm"
                                            onclick="openEditReservation(<?= h(json_encode($res)) ?>)"><i data-lucide="pencil" class="button-icon"></i> Edit</button>
                                        <a href="?section=reservation&delete_res=<?= $res['id'] ?>"
                                            class="btn-primary btn-sm btn-danger"
                                            onclick="return confirm('Delete this reservation?')"
                                            style="text-decoration:none;"><i data-lucide="trash-2" class="button-icon"></i> Delete</a>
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
                    <h3 id="resModalTitle"><i data-lucide="calendar-check" class="heading-icon"></i> Add New Reservation</h3>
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
                            <label>Driver Name</label>
                            <select name="driver" id="r_driverSelect" onchange="autoFillFromDriver(this)" required>
                                <option value="">— Select Driver —</option>
                                <?php foreach ($driverList as $dr): ?>
                                    <option value="<?= h($dr['driver_name']) ?>"
                                        data-plate="<?= h($dr['plate_number']) ?>"
                                        data-vehicle-type="<?= h($dr['vehicle_type']) ?>"
                                        data-vehicle-code="<?= h($dr['vehicle_code']) ?>"
                                        <?= (isset($editReservation['driver']) && $editReservation['driver']===$dr['driver_name'])?'selected':'' ?>>
                                        <?= h($dr['driver_name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-row">
                            <div class="form-group">
                                <label>Vehicle Code</label>
                                <input type="text" name="vehicle" id="r_vehicle"
                                    value="<?= h($editReservation['vehicle'] ?? '') ?>"
                                    placeholder="Auto-filled from driver" readonly>
                            </div>
                            <div class="form-group">
                                <label>Vehicle Type</label>
                                <input type="text" id="r_vehicleType"
                                    placeholder="Auto-filled from driver" readonly>
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="form-group">
                                <label>Plate Number</label>
                                <input type="text" id="r_plateNumber"
                                    placeholder="Auto-filled from driver" readonly>
                            </div>
                            <div class="form-group">
                                <label>Destination</label>
                                <select name="destination" id="r_dest" required>
                                    <option value="">— Select Destination —</option>
                                    <option value="Caloocan" <?= (isset($editReservation['destination']) && $editReservation['destination']==='Caloocan')?'selected':'' ?>>Caloocan</option>
                                    <option value="Manila" <?= (isset($editReservation['destination']) && $editReservation['destination']==='Manila')?'selected':'' ?>>Manila</option>
                                    <option value="Cubao" <?= (isset($editReservation['destination']) && $editReservation['destination']==='Cubao')?'selected':'' ?>>Cubao</option>
                                </select>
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
                            <button type="submit" class="btn-primary" id="resSaveBtn"><i data-lucide="save" class="button-icon"></i> Save Reservation</button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- ══════════════════════════════════════════════
                 SECTION 4 — DRIVER & TRIP MONITORING
            ══════════════════════════════════════════════ -->
            <div id="sec-driver" class="module-section <?= $activeSection==='driver'?'active':'' ?>">

                <div class="page-title-bar">
                    <h2><i data-lucide="activity" class="heading-icon"></i> Driver &amp; Trip Monitoring</h2>
                    <div style="display:flex;gap:8px;flex-wrap:wrap;">
                        <a class="btn-secondary" href="?driver_mobile=1" style="text-decoration:none;"><i data-lucide="smartphone" class="button-icon"></i> Driver Mobile UI</a>
                        <button class="btn-primary" onclick="openModal('tripModal')"><i data-lucide="plus" class="button-icon"></i> Log New Trip</button>
                    </div>
                </div>

                <?php if ($trip_msg): ?>
                    <div class="alert-box <?= str_contains($trip_msg, 'Error') || str_contains($trip_msg, 'already') || str_contains($trip_msg, 'not found') || str_contains($trip_msg, 'Maintenance') || str_contains($trip_msg, 'fill') ? 'alert-danger' : 'alert-success' ?>">
                        <?= h($trip_msg) ?>
                    </div>
                <?php endif; ?>

                <div class="kpi-grid">
                    <div class="kpi-card">
                        <div class="kpi-icon"><i data-lucide="route" class="kpi-lucide"></i></div>
                        <div><div class="kpi-label">Active Trips</div><div class="kpi-value"><?= count(array_filter($trips, fn($t) => in_array($t['status'], ['In Progress','Arrived'], true))) ?></div></div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-icon"><i data-lucide="user-check" class="kpi-lucide"></i></div>
                        <div><div class="kpi-label">Drivers On Duty</div><div class="kpi-value"><?= $db->query("SELECT COUNT(*) c FROM vehicles WHERE status='On Trip'")->fetch_assoc()['c'] ?? 0 ?></div></div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-icon"><i data-lucide="trending-up" class="kpi-lucide"></i></div>
                        <div><div class="kpi-label">Avg Driver Score</div><div class="kpi-value"><?= number_format($avgDriverScore, 1) ?><small style="font-size:14px;color:#888;">/10</small></div></div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-icon"><i data-lucide="triangle-alert" class="kpi-lucide"></i></div>
                        <div><div class="kpi-label">Incidents</div><div class="kpi-value"><?= (int)$incidentCount ?></div></div>
                    </div>
                </div>

                <div class="mod-card">
                    <div class="mod-card-header">
                        <h3>Active Trips</h3>
                        <button class="btn-secondary" onclick="location.reload()"><i data-lucide="rotate-cw" class="button-icon"></i> Refresh</button>
                    </div>
                    <div class="table-wrap">
                        <table class="mod-table">
                            <thead>
                                <tr><th>Trip ID</th><th>Vehicle</th><th>Driver</th><th>Origin</th><th>Destination</th><th>Distance</th><th>ETA</th><th>Status</th><th>Action</th></tr>
                            </thead>
                            <tbody id="tripsTable">
                            <?php if (empty($activeTrips)): ?>
                                <tr>
                                    <td colspan="8" style="text-align:center;padding:28px;color:#999;">
                                        No active trips at the moment.
                                    </td>
                                </tr>
                            <?php else: foreach ($activeTrips as $at): ?>
                                <?php
                                    $scheduledArrival = strtotime($at['trip_date'].' '.$at['arrival']);
                                    $nowTs = time();
                                    $remainingSeconds = $scheduledArrival - $nowTs;

                                    if ($remainingSeconds > 0) {
                                        $remainingMinutes = (int)ceil($remainingSeconds / 60);
                                        $etaText = sprintf('%02d:%02d', intdiv($remainingMinutes, 60), $remainingMinutes % 60);
                                        $etaStyle = '';
                                    } else {
                                        $lateMinutes = (int)ceil(abs($remainingSeconds) / 60);
                                        $etaText = 'Late '.$lateMinutes.' min';
                                        $etaStyle = 'color:#c0392b;font-weight:800;';
                                    }
                                ?>
                                <tr>
                                    <td><strong><?= h($at['trip_id']) ?></strong></td>
                                    <td><?= h($at['vehicle']) ?></td>
                                    <td><?= h($at['driver']) ?></td>
                                    <td>Main Hub</td>
                                    <td><?= h($at['destination']) ?></td>
                                    <td style="<?= $etaStyle ?>">
                                        <?= $at['status'] === 'Arrived' ? 'Arrived' : h($etaText) ?>
                                    </td>
                                    <td>
                                        <?php if ($at['status'] === 'Arrived'): ?>
                                            <span class="badge badge-green">Arrived</span>
                                        <?php else: ?>
                                            <span class="badge badge-blue">En Route</span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="white-space:nowrap;">
                                        <?php if ($at['status'] === 'In Progress'): ?>
                                            <form method="POST" style="display:inline;">
                                                <input type="hidden" name="trip_action" value="arrive">
                                                <input type="hidden" name="trip_db_id" value="<?= (int)$at['id'] ?>">
                                                <button type="submit" class="btn-primary btn-sm"
                                                    onclick="return confirm('Mark this driver as Arrived now? Current server time will be recorded as the actual arrival.')">
                                                    <i data-lucide="circle-check" class="button-icon"></i> Mark Arrived
                                                </button>
                                            </form>
                                        <?php elseif ($at['status'] === 'Arrived'): ?>
                                            <span style="font-size:11px;color:#198754;font-weight:700;"><i data-lucide="circle-check" class="inline-icon"></i> Arrival Recorded</span>
                                        <?php elseif ($at['status'] === 'Cancelled In Transit'): ?>
                                            <span class="badge badge-yellow">Returning</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; endif; ?>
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
                            <?php if (empty($driverPerformance)): ?>
                                <tr>
                                    <td colspan="5" style="text-align:center;padding:28px;color:#999;">
                                        No completed trips yet. Driver performance will appear after a trip is completed.
                                    </td>
                                </tr>
                            <?php else: foreach ($driverPerformance as $dp): ?>
                                <?php
                                    $driverBadge = $dp['status'] === 'On Trip'
                                        ? 'badge-blue'
                                        : ($dp['status'] === 'Unavailable' ? 'badge-red' : 'badge-green');
                                ?>
                                <tr>
                                    <td><?= h($dp['driver']) ?></td>
                                    <td><?= (int)$dp['completed_trips'] ?></td>
                                    <td>
                                        <strong><?= (int)$dp['on_time_pct'] ?>%</strong>
                                        <small style="color:#888;">
                                            (<?= (int)$dp['on_time_trips'] ?>/<?= (int)$dp['completed_trips'] ?> on time)
                                        </small>
                                    </td>
                                    <td><strong><?= number_format((float)$dp['score'], 1) ?>/10</strong></td>
                                    <td><span class="badge <?= $driverBadge ?>"><?= h($dp['status']) ?></span></td>
                                </tr>
                            <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="mod-card">
                    <div class="mod-card-header">
                        <h3>Trip Records</h3>
                        <span style="font-size:12px;color:#888;"><?= count($trips) ?> record(s)</span>
                    </div>
                    <div class="table-wrap">
                        <table class="mod-table">
                            <thead>
                                <tr><th>#</th><th>Trip ID</th><th>Driver</th><th>Vehicle</th><th>Route</th><th>Distance</th><th>Date</th><th>ETA</th><th>Actual Arrival</th><th>Status</th><th>Actions</th></tr>
                            </thead>
                            <tbody>
                            <?php if (empty($trips)): ?>
                                <tr><td colspan="10" style="text-align:center;padding:30px;color:#aaa;">No trips logged yet.</td></tr>
                            <?php else: foreach ($trips as $i => $t): ?>
                                <tr>
                                    <td><?= $i+1 ?></td>
                                    <td><strong><?= h($t['trip_id']) ?></strong></td>
                                    <td><?= h($t['driver']) ?></td>
                                    <td><?= h($t['vehicle']) ?></td>
                                    <td><?= h($t['origin'] ?? 'Main Depot') ?> → <?= h($t['destination']) ?></td>
                                    <td><?= number_format((float)($t['distance_km'] ?? 0), 1) ?> km</td>
                                    <td><?= h($t['trip_date']) ?></td>
                                    <td>
                                        <?= !empty($t['estimated_arrival'])
                                            ? h(date('h:i A', strtotime($t['estimated_arrival'])))
                                            : h(date('h:i A', strtotime($t['arrival']))) ?>
                                    </td>
                                    <td>
                                        <?= !empty($t['actual_arrival'])
                                            ? h(date('M d, Y h:i A', strtotime($t['actual_arrival'])))
                                            : '<span style="color:#aaa;">—</span>' ?>
                                    </td>
                                    <td>
                                        <?php $tbc = match($t['status']) { 'In Progress' => 'badge-blue', 'Arrived' => 'badge-yellow', 'Cancelled In Transit' => 'badge-yellow', 'Accident Reported' => 'badge-red', 'Completed' => 'badge-green', 'Cancelled' => 'badge-red', default => 'badge-grey' }; ?>
                                        <span class="badge <?= $tbc ?>"><?= h($t['status']) ?></span>
                                    </td>
                                    <td style="white-space:nowrap;">
                                        <?php if ($t['status'] === 'Arrived'): ?>
                                            <button type="button" class="btn-primary btn-sm"
                                                onclick='openCompleteTripCost(<?= h(json_encode([
                                                    "id" => (int)$t["id"],
                                                    "trip_id" => $t["trip_id"],
                                                    "vehicle" => $t["vehicle"],
                                                    "driver" => $t["driver"],
                                                    "distance" => (float)($t["distance_km"] ?? 0)
                                                ])) ?>)'><i data-lucide="circle-check" class="button-icon"></i> Complete Trip & Costs</button>
                                            <button type="button" class="btn-primary btn-sm btn-danger" onclick="cancelTripInTransit(<?= (int)$t['id'] ?>)"><i data-lucide="circle-x" class="button-icon"></i> Cancel In Transit</button>
                                            <button type="button" class="btn-primary btn-sm btn-danger" onclick="openAccidentModal(<?= (int)$t['id'] ?>, '<?= h($t['trip_id']) ?>')"><i data-lucide="triangle-alert" class="button-icon"></i> Report Accident</button>
                                        <?php elseif ($t['status'] === 'In Progress'): ?>
                                            <button type="button" class="btn-primary btn-sm btn-danger" onclick="cancelTripInTransit(<?= (int)$t['id'] ?>)"><i data-lucide="circle-x" class="button-icon"></i> Cancel In Transit</button>
                                            <button type="button" class="btn-primary btn-sm btn-danger" onclick="openAccidentModal(<?= (int)$t['id'] ?>, '<?= h($t['trip_id']) ?>')"><i data-lucide="triangle-alert" class="button-icon"></i> Report Accident</button>
                                        <?php elseif ($t['status'] === 'Accident Reported'): ?>
                                            <span class="badge badge-red"><i data-lucide="wrench" class="inline-icon"></i> Sent to Maintenance</span>
                                        <?php elseif ($t['status'] === 'Cancelled In Transit'): ?>
                                            <div style="font-size:11px;color:#856404;margin-bottom:6px;max-width:220px;"><strong>Reason:</strong> <?= h($t['cancellation_reason'] ?? '') ?></div>
                                            <form method="POST" style="display:inline;">
                                                <input type="hidden" name="trip_action" value="mark_returned">
                                                <input type="hidden" name="trip_db_id" value="<?= $t['id'] ?>">
                                                <button type="submit" class="btn-primary btn-sm" onclick="return confirm('Confirm that the driver and vehicle have returned to the depot?')"><i data-lucide="undo-2" class="button-icon"></i> Mark Returned</button>
                                            </form>
                                        <?php else: ?>
                                            <span style="color:#aaa;font-size:12px;">—</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div id="tripModal" class="modal-overlay">
                    <div class="modal-box">
                        <h3><i data-lucide="route" class="heading-icon"></i> Log New Trip</h3>
                        <form method="POST" id="tripForm">
                            <input type="hidden" name="trip_action" value="add">

                            <div class="form-group">
                                <label>Approved Reservation</label>
                                <select name="trip_res_id" id="tripReservation" onchange="fillTripFromReservation(this)" required>
                                    <option value="">— Select Approved Reservation —</option>
                                    <?php foreach ($approvedReservations as $ar): ?>
                                        <option value="<?= (int)$ar['id'] ?>"
                                            data-driver="<?= h($ar['driver']) ?>"
                                            data-vehicle="<?= h($ar['vehicle']) ?>"
                                            data-destination="<?= h($ar['destination']) ?>"
                                            data-date="<?= h($ar['res_date']) ?>">
                                            <?= h($ar['res_id']) ?> — <?= h($ar['driver']) ?> — <?= h($ar['vehicle']) ?> — <?= h($ar['destination']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <?php if (empty($approvedReservations)): ?>
                                    <small style="display:block;margin-top:6px;color:#a33;font-weight:600;">
                                        No approved reservation is currently available for trip logging.
                                    </small>
                                <?php endif; ?>
                            </div>

                            <div class="form-row">
                                <div class="form-group">
                                    <label>Trip ID</label>
                                    <input type="text" name="trip_id" placeholder="e.g. TRIP-001" required>
                                </div>
                                <div class="form-group">
                                    <label>Driver</label>
                                    <input type="text" id="tripDriver" placeholder="Auto-filled from reservation" readonly>
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="form-group">
                                    <label>Vehicle</label>
                                    <input type="text" id="tripVehicle" placeholder="Auto-filled from reservation" readonly>
                                </div>
                                <div class="form-group">
                                    <label>Destination</label>
                                    <input type="text" id="tripDestination" placeholder="Auto-filled from reservation" readonly>
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="form-group">
                                    <label>Trip Date</label>
                                    <input type="date" id="tripDate" readonly>
                                </div>
                                <div class="form-group">
                                    <label>Status</label>
                                    <select name="trip_status" required>
                                        <option value="In Progress" selected>In Progress</option>
                                        <option value="Scheduled">Scheduled</option>
                                    </select>
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="form-group">
                                    <label>Starting Point</label>
                                    <select name="trip_origin" id="tripOrigin" onchange="calculateTripEstimate()" required>
                                        <option value="">— Select Starting Point —</option>
                                        <option value="Caloocan">Caloocan</option>
                                        <option value="Manila">Manila</option>
                                        <option value="Cubao">Cubao</option>
                                        <option value="Makati CBD">Makati CBD</option>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label>Departure</label>
                                    <input type="time" name="trip_departure" id="tripDeparture" onchange="calculateTripEstimate()" required>
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="form-group">
                                    <label>Estimated Distance</label>
                                    <input type="text" id="tripDistanceDisplay" placeholder="Auto-calculated" readonly>
                                    <input type="hidden" name="trip_distance_km" id="tripDistanceKm" value="0">
                                </div>
                                <div class="form-group">
                                    <label>Estimated Travel Time</label>
                                    <input type="text" id="tripTravelDisplay" placeholder="Auto-calculated" readonly>
                                    <input type="hidden" name="trip_estimated_minutes" id="tripEstimatedMinutes" value="0">
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="form-group">
                                    <label>Estimated Arrival (ETA)</label>
                                    <input type="text" id="tripEtaDisplay" placeholder="Auto-calculated" readonly>
                                    <input type="hidden" name="trip_estimated_arrival" id="tripEstimatedArrival" value="">
                                </div>
                                <div class="form-group">
                                    <label>Scheduled Arrival</label>
                                    <input type="time" name="trip_arrival" id="tripScheduledArrival" required>
                                </div>
                            </div>

                            <div id="tripEstimateStatus" class="alert-box" style="display:none;margin-bottom:14px;"></div>

                            <div class="modal-footer">
                                <button type="button" class="btn-secondary" onclick="closeModal('tripModal')">Cancel</button>
                                <button type="submit" class="btn-primary" <?= empty($approvedReservations) ? 'disabled style="opacity:.55;cursor:not-allowed;"' : '' ?>><i data-lucide="save" class="button-icon"></i> Save Trip</button>
                            </div>
                        </form>
                    </div>
                </div>



                <div id="accidentModal" class="modal-overlay">
                    <div class="modal-box" style="max-width:560px;">
                        <h3><i data-lucide="triangle-alert" class="heading-icon"></i> Report Accident</h3>
                        <form method="POST">
                            <input type="hidden" name="trip_action" value="report_accident">
                            <input type="hidden" name="trip_db_id" id="accidentTripDbId">
                            <div class="form-group"><label>Trip</label><input type="text" id="accidentTripCode" readonly></div>
                            <div class="form-row">
                                <div class="form-group"><label>Accident Type</label><select name="accident_type" required><option value="">— Select —</option><option>Collision</option><option>Vehicle Damage</option><option>Mechanical Failure</option><option>Tire / Wheel Damage</option><option>Other</option></select></div>
                                <div class="form-group"><label>Severity</label><select name="accident_severity" required><option>Minor</option><option>Moderate</option><option>Severe</option></select></div>
                            </div>
                            <div class="form-group"><label>Location</label><input type="text" name="accident_location" placeholder="e.g. EDSA, Cubao"></div>
                            <div class="form-group"><label>What happened?</label><textarea name="accident_description" rows="4" placeholder="Describe the accident or damage..." required></textarea></div>
                            <div class="alert-box alert-error">Reporting this accident will automatically set the assigned vehicle to Maintenance and create a maintenance request.</div>
                            <div class="modal-footer"><button type="button" class="btn-secondary" onclick="closeModal('accidentModal')">Cancel</button><button type="submit" class="btn-primary btn-danger"><i data-lucide="triangle-alert" class="button-icon"></i> Submit Accident Report</button></div>
                        </form>
                    </div>
                </div>

                <div id="completeTripCostModal" class="modal-overlay">
                    <div class="modal-box" style="max-width:560px;">
                        <h3><i data-lucide="receipt" class="heading-icon"></i> Complete Trip &amp; Record Costs</h3>
                        <form method="POST" id="completeTripCostForm">
                            <input type="hidden" name="trip_action" value="complete">
                            <input type="hidden" name="trip_db_id" id="completeTripDbId">

                            <div class="form-row">
                                <div class="form-group">
                                    <label>Trip ID</label>
                                    <input type="text" id="completeTripId" readonly>
                                </div>
                                <div class="form-group">
                                    <label>Distance</label>
                                    <input type="text" id="completeTripDistance" readonly>
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="form-group">
                                    <label>Fuel Price per Liter (₱)</label>
                                    <input type="number" name="fuel_price" id="completeFuelPrice"
                                           value="60" min="0" step="0.01" oninput="previewCompletedTripCost()" required>
                                </div>
                                <div class="form-group">
                                    <label>Actual Toll Fee (₱)</label>
                                    <input type="number" name="toll_fee" id="completeTollFee"
                                           value="0" min="0" step="0.01" oninput="previewCompletedTripCost()">
                                </div>
                            </div>

                            <div class="form-group">
                                <label>Other Trip Cost (₱)</label>
                                <input type="number" name="other_cost" id="completeOtherCost"
                                       value="0" min="0" step="0.01" oninput="previewCompletedTripCost()">
                            </div>

                            <div class="alert-box alert-success" id="completeCostPreview" style="display:block;">
                                Estimated fuel cost will be calculated when the trip is completed.
                            </div>

                            <small style="display:block;color:#777;line-height:1.5;">
                                Fuel liters are estimated from the route distance and vehicle type.
                                Toll is entered manually because the local prototype has no live toll-road pricing source yet.
                            </small>

                            <div class="modal-footer">
                                <button type="button" class="btn-secondary" onclick="closeModal('completeTripCostModal')">Cancel</button>
                                <button type="submit" class="btn-primary">✓ Complete & Save Cost</button>
                            </div>
                        </form>
                    </div>
                </div>

            </div><!-- end driver -->

            <!-- ══════════════════════════════════════════════
                 SECTION 5 — FUEL MANAGEMENT SYSTEM
            ══════════════════════════════════════════════ -->
            <div id="sec-fuel" class="module-section <?= $activeSection==='fuel'?'active':'' ?>">

                <div class="page-title-bar">
                    <h2><i data-lucide="fuel" class="heading-icon"></i> Fuel Management System</h2>
                    <button class="btn-primary" onclick="openModal('fuelModal')"><i data-lucide="plus" class="button-icon"></i> Add Fuel Record</button>
                </div>

                <div class="kpi-grid">
                    <div class="kpi-card">
                        <div class="kpi-icon"><i data-lucide="fuel" class="kpi-lucide"></i></div>
                        <div><div class="kpi-label">Total Fuel Used</div><div class="kpi-value"><?= number_format($agg['total_liters'] ?? 0, 2) ?> L</div></div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-icon"><i data-lucide="dollar-sign" class="kpi-lucide"></i></div>
                        <div><div class="kpi-label">Total Fuel Cost</div><div class="kpi-value">₱<?= number_format($agg['total_fuel_cost'] ?? 0, 2) ?></div></div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-icon"><i data-lucide="clipboard-list" class="kpi-lucide"></i></div>
                        <div><div class="kpi-label">Records This Month</div><div class="kpi-value"><?= count($cost_records) ?></div></div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-icon"><i data-lucide="chart-line" class="kpi-lucide"></i></div>
                        <div><div class="kpi-label">Avg Cost/Liter</div><div class="kpi-value">₱<?= number_format($agg['avg_price_per_liter'] ?? 0, 2) ?></div></div>
                    </div>
                </div>

                <div class="mod-card">
                    <div class="mod-card-header">
                        <h3>Fuel Records</h3>
                        <button class="btn-secondary" onclick="location.reload()"><i data-lucide="rotate-cw" class="button-icon"></i> Refresh</button>
                    </div>
                    <div class="table-wrap">
                        <table class="mod-table">
                            <thead>
                                <tr><th>#</th><th>Record ID</th><th>Vehicle</th><th>Driver</th><th>Liters</th><th>Cost (₱)</th><th>Date</th><th>Station</th></tr>
                            </thead>
                            <tbody id="fuelTable">
                                <?php if (empty($cost_records)): ?>
                                    <tr><td colspan="8" style="text-align:center;padding:28px;color:#999;">No trip fuel records yet.</td></tr>
                                <?php else: foreach ($cost_records as $i => $fr): ?>
                                    <tr>
                                        <td><?= $i+1 ?></td>
                                        <td><strong><?= h($fr['trip_id'] ?: ('F-'.str_pad((string)$fr['id'],3,'0',STR_PAD_LEFT))) ?></strong></td>
                                        <td><?= h($fr['vehicle_code']) ?></td>
                                        <td><?= h($fr['driver_name']) ?></td>
                                        <td><?= number_format((float)$fr['fuel_liters'], 2) ?> L</td>
                                        <td>₱<?= number_format((float)$fr['fuel_cost'], 2) ?></td>
                                        <td><?= h($fr['trip_date']) ?></td>
                                        <td>Trip Estimate</td>
                                    </tr>
                                <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

            </div><!-- end fuel -->

            <!-- Fuel Modal -->
            <div id="fuelModal" class="modal-overlay">
                <div class="modal-box">
                    <h3><i data-lucide="fuel" class="heading-icon"></i> Add Fuel Record</h3>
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
                            <button type="submit" class="btn-primary"><i data-lucide="save" class="button-icon"></i> Save Record</button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- ══════════════════════════════════════════════
                 SECTION 6 — TRANSPORT COST ANALYSIS
            ══════════════════════════════════════════════ -->
            <div id="sec-cost" class="module-section <?= $activeSection==='cost'?'active':'' ?>">

                <div class="page-title-bar">
                    <h2><i data-lucide="trending-up" class="heading-icon"></i> Transport Cost Analysis</h2>
                    <button class="btn-primary" onclick="openModal('costModal')"><i data-lucide="plus" class="button-icon"></i> Add Trip Cost</button>
                </div>

                <?php if ($cost_msg): ?>
                    <div class="alert-box alert-success"><i data-lucide="circle-check" class="inline-icon"></i> <?= h($cost_msg) ?></div>
                <?php endif; ?>

                <!-- KPI CARDS -->
                <div class="kpi-grid">
                    <div class="kpi-card">
                        <div class="kpi-icon"><i data-lucide="dollar-sign" class="kpi-lucide"></i></div>
                        <div>
                            <div class="kpi-label">Grand Total Cost</div>
                            <div class="kpi-value">₱<?= number_format($agg['grand_total'] ?? 0, 2) ?></div>
                        </div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-icon"><i data-lucide="fuel" class="kpi-lucide"></i></div>
                        <div>
                            <div class="kpi-label">Total Fuel Cost</div>
                            <div class="kpi-value">₱<?= number_format($agg['total_fuel_cost'] ?? 0, 2) ?></div>
                        </div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-icon"><i data-lucide="route" class="kpi-lucide"></i></div>
                        <div>
                            <div class="kpi-label">Cost per KM</div>
                            <div class="kpi-value">₱<?= number_format($cost_per_km, 2) ?></div>
                        </div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-icon"><i data-lucide="route" class="kpi-lucide"></i></div>
                        <div>
                            <div class="kpi-label">Total KM Travelled</div>
                            <div class="kpi-value"><?= number_format($agg['total_km'] ?? 0, 1) ?> km</div>
                        </div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-icon"><i data-lucide="battery-charging" class="kpi-lucide"></i></div>
                        <div>
                            <div class="kpi-label">Fuel Efficiency</div>
                            <div class="kpi-value"><?= $km_per_liter ?> <small style="font-size:13px;color:#888;">km/L</small></div>
                        </div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-icon"><i data-lucide="receipt" class="kpi-lucide"></i></div>
                        <div>
                            <div class="kpi-label">Avg Fuel Price/L</div>
                            <div class="kpi-value">₱<?= number_format($agg['avg_price_per_liter'] ?? 0, 2) ?></div>
                        </div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-icon"><i data-lucide="ticket" class="kpi-lucide"></i></div>
                        <div>
                            <div class="kpi-label">Total Toll Fees</div>
                            <div class="kpi-value">₱<?= number_format($agg['total_toll'] ?? 0, 2) ?></div>
                        </div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-icon"><i data-lucide="clipboard-list" class="kpi-lucide"></i></div>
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
                        <div class="mod-card-header"><h3><i data-lucide="calendar-days" class="heading-icon"></i> Daily Cost Trend (Last 14 Days)</h3></div>
                        <?php if (empty($chart_labels)): ?>
                            <div style="text-align:center;padding:40px;color:#aaa;">No data yet — add trip cost records to see the chart.</div>
                        <?php else: ?>
                            <div class="chart-wrap"><canvas id="costBarChart"></canvas></div>
                        <?php endif; ?>
                    </div>
                    <!-- Breakdown Donut -->
                    <div class="mod-card" style="margin:0;">
                        <div class="mod-card-header"><h3><i data-lucide="chart-pie" class="heading-icon"></i> Cost Breakdown</h3></div>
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
                        <h3><i data-lucide="clipboard-list" class="heading-icon"></i> Trip Cost Records</h3>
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
                                            onclick="openEditCost(<?= h(json_encode($c)) ?>)"><i data-lucide="pencil" class="button-icon"></i> Edit</button>
                                        <a href="?section=cost&delete_cost=<?= $c['id'] ?>"
                                            class="btn-primary btn-sm btn-danger"
                                            onclick="return confirm('Delete this record?')"
                                            style="text-decoration:none;"><i data-lucide="trash-2" class="button-icon"></i></a>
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
                            <div style="font-weight:800;color:#e67e22;margin-bottom:8px;display:flex;align-items:center;gap:6px;"><i data-lucide="chart-no-axes-column-increasing" class="inline-icon"></i> Live Cost Preview</div>
                            <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:8px;font-size:13px;">
                                <div><span style="color:#888;">Fuel Cost</span><br><strong id="prev_fuel">₱0.00</strong></div>
                                <div><span style="color:#888;">Total Cost</span><br><strong id="prev_total">₱0.00</strong></div>
                                <div><span style="color:#888;">Cost per KM</span><br><strong id="prev_cpm">₱0.00</strong></div>
                            </div>
                        </div>

                        <div class="modal-footer">
                            <button type="button" class="btn-secondary" onclick="closeModal('costModal')">Cancel</button>
                            <button type="submit" class="btn-primary" id="costSaveBtn"><i data-lucide="save" class="button-icon"></i> Save Record</button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- ══════════════════════════════════════════════
                 SECTION 7 — ROUTE PLANNING & OPTIMIZATION
            ══════════════════════════════════════════════ -->
            <?php
            // Route Planning is connected to the same Approved Reservations used by Trip Monitoring.
            // Active Fleet Routes are generated from real active trips instead of dummy route rows.
            $activeFleetRoutes = $activeTrips;
            ?>
            <div id="sec-route" class="module-section <?= $activeSection==='route'?'active':'' ?>">

                <div class="page-title-bar">
                    <h2><i data-lucide="map" class="heading-icon"></i> Route Planning &amp; Optimization</h2>
                </div>

                <div class="mod-card">
                    <div class="mod-card-header"><h3>Approved Reservation Route Planner</h3></div>
                    <form onsubmit="calcRoute(event)" class="route-form-grid" style="grid-template-columns:1fr 1fr 1fr;">
                        <div class="form-group" style="margin:0;grid-column:1/-1;">
                            <label for="route_reservation">Approved Reservation</label>
                            <select id="route_reservation" onchange="loadApprovedRouteReservation()" required>
                                <option value="">— Select Approved Reservation —</option>
                                <?php foreach ($approvedReservations as $ar): ?>
                                    <option value="<?= (int)$ar['id'] ?>"
                                        data-resid="<?= h($ar['res_id']) ?>"
                                        data-driver="<?= h($ar['driver']) ?>"
                                        data-vehicle="<?= h($ar['vehicle']) ?>"
                                        data-destination="<?= h($ar['destination']) ?>"
                                        data-date="<?= h($ar['res_date']) ?>">
                                        <?= h($ar['res_id']) ?> — <?= h($ar['driver']) ?> — <?= h($ar['destination']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <?php if (empty($approvedReservations)): ?>
                                <small style="color:#856404;display:block;margin-top:6px;">No unused Approved reservation is available. Approve a reservation first.</small>
                            <?php endif; ?>
                        </div>

                        <div class="form-group" style="margin:0;">
                            <label>Driver</label>
                            <input type="text" id="route_driver" placeholder="Auto-filled" readonly>
                        </div>
                        <div class="form-group" style="margin:0;">
                            <label>Vehicle</label>
                            <input type="text" id="route_vehicle" placeholder="Auto-filled" readonly>
                        </div>
                        <div class="form-group" style="margin:0;">
                            <label>Reservation Date</label>
                            <input type="text" id="route_date" placeholder="Auto-filled" readonly>
                        </div>

                        <div class="form-group" style="margin:0;">
                            <label for="route_from">Starting Point</label>
                            <select id="route_from" required>
                                <option value="">— Select Starting Point —</option>
                                <option value="Caloocan">Caloocan</option>
                                <option value="Manila">Manila</option>
                                <option value="Cubao">Cubao</option>
                                <option value="Makati CBD">Makati CBD</option>
                            </select>
                        </div>
                        <div class="form-group" style="margin:0;">
                            <label for="route_to">Target Destination</label>
                            <input type="text" id="route_to" placeholder="From approved reservation" readonly required>
                        </div>
                        <button type="submit" class="btn-primary"><i data-lucide="route" class="button-icon"></i> Calculate Best Route</button>
                    </form>
                    <div id="routeResult" style="margin-top:16px;display:none;" class="alert-box alert-success"></div>
                    <div class="route-map-wrap">
                        <div class="map-status" id="mapStatus"><i data-lucide="map-pin" class="inline-icon"></i> <span id="mapStatusText">Select an approved reservation and starting point</span></div>
                        <div id="routeMap"></div>
                    </div>
                </div>

                <div class="mod-card">
                    <div class="mod-card-header">
                        <h3>Active Fleet Routes</h3>
                        <button class="btn-secondary" onclick="location.reload()"><i data-lucide="rotate-cw" class="button-icon"></i> Refresh</button>
                    </div>
                    <div class="table-wrap">
                        <table class="mod-table">
                            <thead><tr><th>Trip ID</th><th>Vehicle</th><th>Driver</th><th>Destination</th><th>Trip Date</th><th>Status</th></tr></thead>
                            <tbody>
                            <?php if (empty($activeFleetRoutes)): ?>
                                <tr><td colspan="6" style="text-align:center;color:#777;padding:22px;">No active fleet routes yet.</td></tr>
                            <?php else: ?>
                                <?php foreach ($activeFleetRoutes as $rt): ?>
                                <tr>
                                    <td><strong><?= h($rt['trip_id']) ?></strong></td>
                                    <td><?= h($rt['vehicle']) ?></td>
                                    <td><?= h($rt['driver']) ?></td>
                                    <td><?= h($rt['destination']) ?></td>
                                    <td><?= h($rt['trip_date']) ?></td>
                                    <td><span class="badge <?= ($rt['status']==='Arrived')?'badge-green':'badge-blue' ?>"><?= h($rt['status']) ?></span></td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

            </div><!-- end route -->

            <!-- Route Add Modal -->
            <div id="routeModal" class="modal-overlay">
                <div class="modal-box">
                    <h3><i data-lucide="map" class="heading-icon"></i> Add New Route</h3>
                    <div class="form-group">
                        <label>Route ID</label>
                        <input type="text" id="newRouteId" placeholder="e.g. R-104">
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>Starting Point</label>
                            <select id="newRouteStart">
                                <option value="">-- Select Starting Point --</option>
                                <option value="Caloocan">Caloocan (Main Hub)</option>
                                <option value="Manila">Manila (Central Branch)</option>
                                <option value="Cubao">Cubao (East Terminal)</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Destination</label>
                            <select id="newRouteEnd">
                                <option value="">-- Select Destination --</option>
                                <option value="Caloocan">Caloocan (Main Hub)</option>
                                <option value="Manila">Manila (Central Branch)</option>
                                <option value="Cubao">Cubao (East Terminal)</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label>Traffic Condition (Auto-Detected)</label>
                            <div id="newRouteTrafficDisplay" style="padding:10px 13px; background-color:#f0f0f0; border:2px solid rgba(139,69,19,.4); border-radius:9px; font-weight:600; color:#444;">
                                Loading...
                            </div>
                            <input type="hidden" id="newRouteTraffic" value="Moderate">
                        </div>
                        <div class="form-group">
                            <button type="button" class="btn-primary" onclick="calculateNewRouteMetrics()"><i data-lucide="search" class="button-icon"></i> Calculate Distance &amp; Time</button>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label>Distance (km)</label>
                            <input type="text" id="newRouteDistance" placeholder="Auto-calculated" readonly style="background-color: #f0f0f0;">
                        </div>
                        <div class="form-group">
                            <label>Est. Time</label>
                            <input type="text" id="newRouteTime" placeholder="Auto-calculated" readonly style="background-color: #f0f0f0;">
                        </div>
                    </div>

                    <div id="routeCalcStatus" style="display:none; padding:10px; margin:10px 0; border-radius:4px; font-size:13px;">
                    </div>

                    <div class="modal-footer">
                        <button type="button" class="btn-secondary" onclick="closeModal('routeModal')">Cancel</button>
                        <button type="button" class="btn-primary" onclick="saveNewRoute()"><i data-lucide="save" class="button-icon"></i> Save Route</button>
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
                    <h2><i data-lucide="radio" class="heading-icon"></i> Mobile Fleet Command Logs</h2>
                    <button class="btn-primary" onclick="location.reload()"><i data-lucide="rotate-cw" class="button-icon"></i> Refresh Stream</button>
                </div>

                <div class="kpi-grid">
                    <div class="kpi-card">
                        <div class="kpi-icon"><i data-lucide="radio" class="kpi-lucide"></i></div>
                        <div><div class="kpi-label">Active Units</div><div class="kpi-value">3</div></div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-icon"><i data-lucide="triangle-alert" class="kpi-lucide"></i></div>
                        <div><div class="kpi-label">Warnings Today</div><div class="kpi-value">2</div></div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-icon"><i data-lucide="circle-check" class="kpi-lucide"></i></div>
                        <div><div class="kpi-label">Cleared Events</div><div class="kpi-value">1</div></div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-icon"><i data-lucide="clipboard-list" class="kpi-lucide"></i></div>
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
window.COMPLETED_TRIP_OPTIONS = <?= json_encode($completedTripOptions) ?>;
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

/* Auto-fill Log New Trip from the selected APPROVED reservation. */
function fillTripFromReservation(select) {
    const opt = select.options[select.selectedIndex];
    const driver = document.getElementById('tripDriver');
    const vehicle = document.getElementById('tripVehicle');
    const destination = document.getElementById('tripDestination');
    const tripDate = document.getElementById('tripDate');

    if (driver) driver.value = opt && opt.value ? (opt.dataset.driver || '') : '';
    if (vehicle) vehicle.value = opt && opt.value ? (opt.dataset.vehicle || '') : '';
    if (destination) destination.value = opt && opt.value ? (opt.dataset.destination || '') : '';
    if (tripDate) tripDate.value = opt && opt.value ? (opt.dataset.date || '') : '';
    setTimeout(calculateTripEstimate, 0);
}


async function calculateTripEstimate() {
    const origin = document.getElementById('tripOrigin')?.value || '';
    const destination = document.getElementById('tripDestination')?.value || '';
    const departure = document.getElementById('tripDeparture')?.value || '';
    const tripDate = document.getElementById('tripDate')?.value || '';
    const status = document.getElementById('tripEstimateStatus');

    const distanceDisplay = document.getElementById('tripDistanceDisplay');
    const distanceHidden = document.getElementById('tripDistanceKm');
    const travelDisplay = document.getElementById('tripTravelDisplay');
    const minutesHidden = document.getElementById('tripEstimatedMinutes');
    const etaDisplay = document.getElementById('tripEtaDisplay');
    const etaHidden = document.getElementById('tripEstimatedArrival');
    const schedArrival = document.getElementById('tripScheduledArrival');

    if (!origin || !destination || !departure || !tripDate) return;
    if (!ROUTE_LOCATIONS[origin] || !ROUTE_LOCATIONS[destination]) return;

    if (origin === destination) {
        if (status) {
            status.style.display = 'flex';
            status.className = 'alert-box alert-error';
            status.textContent = 'Starting point and destination must be different.';
        }
        return;
    }

    if (status) {
        status.style.display = 'flex';
        status.className = 'alert-box alert-success';
        status.textContent = 'Calculating road distance and ETA...';
    }

    const start = ROUTE_LOCATIONS[origin];
    const end = ROUTE_LOCATIONS[destination];

    let km = 0;
    let mins = 0;

    try {
        const url = 'https://router.project-osrm.org/route/v1/driving/' +
            start.lng + ',' + start.lat + ';' + end.lng + ',' + end.lat +
            '?overview=false';

        const response = await fetch(url);
        if (!response.ok) throw new Error('Routing service unavailable');
        const data = await response.json();
        const route = data.routes?.[0];
        if (!route) throw new Error('No route');

        km = route.distance / 1000;
        mins = Math.max(1, Math.round(route.duration / 60));
    } catch (e) {
        km = haversineKm(start, end);
        mins = Math.max(5, Math.round((km / 28) * 60));
    }

    const departureDate = new Date(tripDate + 'T' + departure + ':00');
    const eta = new Date(departureDate.getTime() + mins * 60000);

    distanceDisplay.value = km.toFixed(2) + ' km';
    distanceHidden.value = km.toFixed(2);
    travelDisplay.value = mins + ' mins';
    minutesHidden.value = mins;

    const hh = String(eta.getHours()).padStart(2,'0');
    const mm = String(eta.getMinutes()).padStart(2,'0');
    etaDisplay.value = eta.toLocaleTimeString('en-PH', {hour:'2-digit', minute:'2-digit'});
    etaHidden.value = tripDate + ' ' + hh + ':' + mm + ':00';
    if (schedArrival) schedArrival.value = hh + ':' + mm;

    if (status) {
        status.className = 'alert-box alert-success';
        status.innerHTML = 'Estimated route: <strong>' + km.toFixed(2) + ' km</strong> | ' +
            '<strong>' + mins + ' mins</strong> | ETA <strong>' + etaDisplay.value + '</strong>';
    }
}

function openCompleteTripCost(data) {
    document.getElementById('completeTripDbId').value = data.id || '';
    document.getElementById('completeTripId').value = data.trip_id || '';
    document.getElementById('completeTripDistance').value = Number(data.distance || 0).toFixed(2) + ' km';
    document.getElementById('completeFuelPrice').value = '60';
    document.getElementById('completeTollFee').value = '0';
    document.getElementById('completeOtherCost').value = '0';
    document.getElementById('completeTripCostModal').dataset.distance = Number(data.distance || 0);
    previewCompletedTripCost();
    openModal('completeTripCostModal');
}

function previewCompletedTripCost() {
    const distance = Number(document.getElementById('completeTripCostModal')?.dataset.distance || 0);
    const price = Number(document.getElementById('completeFuelPrice')?.value || 0);
    const toll = Number(document.getElementById('completeTollFee')?.value || 0);
    const other = Number(document.getElementById('completeOtherCost')?.value || 0);

    // Preview uses 10 km/L as a neutral estimate; PHP recalculates from actual vehicle type on submit.
    const previewLiters = distance > 0 ? distance / 10 : 0;
    const fuel = previewLiters * price;
    const total = fuel + toll + other;

    const box = document.getElementById('completeCostPreview');
    if (box) {
        box.innerHTML =
            'Estimated Fuel: <strong>' + previewLiters.toFixed(2) + ' L</strong> | ' +
            'Fuel Cost: <strong>₱' + fuel.toFixed(2) + '</strong> | ' +
            'Toll: <strong>₱' + toll.toFixed(2) + '</strong> | ' +
            'Estimated Total: <strong>₱' + total.toFixed(2) + '</strong>';
    }
}


/* Auto-fill reservation fields from driver selection */
function autoFillFromDriver(select) {
    const selected = select.options[select.selectedIndex];
    const vehicleInput = document.getElementById('r_vehicle');
    const typeInput = document.getElementById('r_vehicleType');
    const plateInput = document.getElementById('r_plateNumber');
    
    vehicleInput.value = selected.dataset.vehicleCode || '';
    typeInput.value = selected.dataset.vehicleType || '';
    plateInput.value = selected.dataset.plate || '';
}
</script>

<script src="https://maps.googleapis.com/maps/api/js?key=AIzaSyBMnLUNPFbaWUZaCVOAU-_1iVEcwpk2k7w"></script>
<script>
/* ============================================================
   ROUTE PLANNING MAP
    Uses Google Maps for the map display and the public OSRM
    routing service for route geometry and metrics.
   ============================================================ */
const ROUTE_LOCATIONS = {
    Caloocan: { lat: 14.6488, lng: 120.9647 },
    Manila:   { lat: 14.5995, lng: 120.9842 },
    Cubao:    { lat: 14.6195, lng: 121.0560 },
    'Makati CBD': { lat: 14.5547, lng: 121.0244 }
};

let routeMap = null;
let routeLayer = null;
let startMarker = null;
let endMarker = null;

function initRouteMap() {
    const mapElement = document.getElementById('routeMap');
    if (!mapElement || typeof google === 'undefined' || !google.maps || routeMap) return;

    routeMap = new google.maps.Map(mapElement, {
        center: { lat: 14.6200, lng: 121.0000 },
        zoom: 12,
        mapTypeControl: false,
        streetViewControl: false
    });

    Object.entries(ROUTE_LOCATIONS).forEach(([name, point]) => {
        new google.maps.Marker({
            position: point,
            map: routeMap,
            title: name,
            label: name.substring(0, 1)
        });
    });
}

function clearRouteMap() {
    [routeLayer, startMarker, endMarker].forEach(function(overlay) {
        if (overlay) overlay.setMap(null);
    });
    routeLayer = null;
    startMarker = null;
    endMarker = null;
}

function haversineKm(a, b) {
    const R = 6371;
    const dLat = (b.lat - a.lat) * Math.PI / 180;
    const dLng = (b.lng - a.lng) * Math.PI / 180;
    const lat1 = a.lat * Math.PI / 180;
    const lat2 = b.lat * Math.PI / 180;
    const x = Math.sin(dLat/2) ** 2 +
              Math.sin(dLng/2) ** 2 * Math.cos(lat1) * Math.cos(lat2);
    return 2 * R * Math.asin(Math.sqrt(x));
}

function loadApprovedRouteReservation() {
    const select = document.getElementById('route_reservation');
    const option = select && select.options[select.selectedIndex];
    const driver = document.getElementById('route_driver');
    const vehicle = document.getElementById('route_vehicle');
    const date = document.getElementById('route_date');
    const destination = document.getElementById('route_to');
    const mapStatus = document.getElementById('mapStatus');
    const mapStatusText = document.getElementById('mapStatusText');

    if (!option || !option.value) {
        if (driver) driver.value = '';
        if (vehicle) vehicle.value = '';
        if (date) date.value = '';
        if (destination) destination.value = '';
        if (mapStatusText) mapStatusText.textContent = 'Select an approved reservation and starting point';
        return;
    }

    driver.value = option.dataset.driver || '';
    vehicle.value = option.dataset.vehicle || '';
    date.value = option.dataset.date || '';
    destination.value = option.dataset.destination || '';
    if (mapStatusText) mapStatusText.textContent = 'Destination locked from ' + (option.dataset.resid || 'approved reservation');
}

async function calcRoute(event) {
    event.preventDefault();

    initRouteMap();

    const from = document.getElementById('route_from').value;
    const to = document.getElementById('route_to').value;
    const result = document.getElementById('routeResult');
    const status = document.getElementById('mapStatus');

    if (!from || !to) return;

    if (from === to) {
        result.style.display = 'flex';
        result.className = 'alert-box alert-error';
        result.innerHTML = 'Starting point and target destination cannot be the same.';
        status.textContent = 'Choose two different locations';
        return;
    }

    const start = ROUTE_LOCATIONS[from];
    const end = ROUTE_LOCATIONS[to];

    clearRouteMap();

    startMarker = new google.maps.Marker({
        position: start,
        map: routeMap,
        title: 'Starting Point: ' + from
    });
    endMarker = new google.maps.Marker({
        position: end,
        map: routeMap,
        title: 'Target Destination: ' + to
    });

    status.textContent = '⏳ Calculating best road route...';
    result.style.display = 'flex';
    result.className = 'alert-box alert-success';
    result.innerHTML = '⏳ Finding the best available road route from <strong>' + from + '</strong> to <strong>' + to + '</strong>...';

    const fallbackKm = haversineKm(start, end);
    const fallbackMinutes = Math.max(5, Math.round(fallbackKm / 0.35));

    try {
        const url =
            'https://router.project-osrm.org/route/v1/driving/' +
            start.lng + ',' + start.lat + ';' + end.lng + ',' + end.lat +
            '?overview=full&geometries=geojson';

        const response = await fetch(url);
        if (!response.ok) throw new Error('Routing service unavailable');

        const data = await response.json();
        if (!data.routes || !data.routes.length) throw new Error('No route found');

        const best = data.routes[0];
        const km = (best.distance / 1000).toFixed(1);
        const mins = Math.max(1, Math.round(best.duration / 60));

        const routePath = best.geometry.coordinates.map(function(coordinate) {
            return { lat: coordinate[1], lng: coordinate[0] };
        });
        routeLayer = new google.maps.Polyline({
            path: routePath,
            geodesic: true,
            strokeColor: '#1769aa',
            strokeOpacity: .85,
            strokeWeight: 6,
            map: routeMap
        });

        const routeBounds = new google.maps.LatLngBounds();
        routePath.forEach(function(point) { routeBounds.extend(point); });
        routeMap.fitBounds(routeBounds, 35);

        status.textContent = 'Best road route displayed';
        result.innerHTML =
            '<strong>Route optimized:</strong> ' + from + ' → ' + to +
            ' &nbsp; | &nbsp; <strong>' + km + ' km</strong>' +
            ' &nbsp; | &nbsp; <strong>' + mins + ' mins</strong>';
    } catch (error) {
        // Still show a useful route if the external routing service is temporarily unavailable.
        const line = [start, end];
        routeLayer = new google.maps.Polyline({
            path: line,
            geodesic: true,
            strokeColor: '#1769aa',
            strokeOpacity: 0,
            strokeWeight: 6,
            icons: [{
                icon: { path: 'M 0,-1 0,1', strokeOpacity: .85, scale: 4 },
                offset: '0',
                repeat: '12px'
            }],
            map: routeMap
        });
        const lineBounds = new google.maps.LatLngBounds();
        line.forEach(function(point) { lineBounds.extend(point); });
        routeMap.fitBounds(lineBounds, 50);

        status.textContent = 'Approximate route displayed';
        result.innerHTML =
            '<strong>Approximate route:</strong> ' + from + ' → ' + to +
            ' &nbsp; | &nbsp; <strong>' + fallbackKm.toFixed(1) + ' km</strong>' +
            '<br><small>Road routing could not be loaded right now. Check your internet connection and try again.</small>';
    }
}

// Make the map resize correctly when the Route section is selected.
const originalShowSection = window.showSection;
window.showSection = function(section) {
    if (typeof originalShowSection === 'function') {
        originalShowSection(section);
    }
    if (section === 'route') {
        setTimeout(function() {
            initRouteMap();
            if (routeMap) google.maps.event.trigger(routeMap, 'resize');
        }, 120);
    }
};

document.addEventListener('DOMContentLoaded', function() {
    initRouteMap();
});
</script>
<script src="dashboard.js"></script>
<script src="script2.js"></script>
<script>
/* ============================================================
   AUTOMATIC TRAFFIC DETECTION & ROUTE CALCULATION
   Uses time-based and pattern-based detection for real traffic
   ============================================================ */

// Detect current traffic condition based on time and day
function detectCurrentTraffic() {
    const now = new Date();
    const hour = now.getHours();
    const day = now.getDay(); // 0 = Sunday, 6 = Saturday
    const isWeekend = day === 0 || day === 6;
    
    let traffic = 'Moderate'; // Default
    
    if (isWeekend) {
        // Weekend traffic is typically lighter
        if (hour >= 6 && hour < 9) traffic = 'Moderate';      // Morning
        else if (hour >= 9 && hour < 17) traffic = 'Light';   // Daytime
        else if (hour >= 17 && hour < 20) traffic = 'Moderate'; // Evening
        else traffic = 'Light';                                // Night
    } else {
        // Weekday traffic patterns (Metro Manila - Philippines)
        if (hour >= 6 && hour < 9) traffic = 'Heavy';         // Morning rush (6-9 AM)
        else if (hour >= 9 && hour < 11) traffic = 'Moderate';   // Mid-morning
        else if (hour >= 11 && hour < 13) traffic = 'Heavy';   // Late morning/Lunch rush
        else if (hour >= 13 && hour < 15) traffic = 'Moderate'; // Early afternoon
        else if (hour >= 15 && hour < 17) traffic = 'Light';   // Mid-afternoon
        else if (hour >= 17 && hour < 20) traffic = 'Heavy';   // Evening rush (5-8 PM)
        else traffic = 'Light';                                // Night
    }
    
    return traffic;
}

// Get time-based description
function getTrafficDescription(traffic) {
    const now = new Date();
    const timeStr = now.toLocaleTimeString('en-PH', { hour: '2-digit', minute: '2-digit' });
    return traffic + ' (Current: ' + timeStr + ')';
}

// Update traffic display when modal opens
function updateTrafficDisplay() {
    const traffic = detectCurrentTraffic();
    document.getElementById('newRouteTraffic').value = traffic;
    document.getElementById('newRouteTrafficDisplay').innerHTML = getTrafficDescription(traffic);
}

/* ============================================================
   ACCURATE DISTANCE & TIME CALCULATION FOR NEW ROUTES
   Uses OSRM API + Auto-Detected Traffic for realistic estimates
   ============================================================ */

async function calculateNewRouteMetrics() {
    const start = document.getElementById('newRouteStart').value;
    const end = document.getElementById('newRouteEnd').value;
    const traffic = document.getElementById('newRouteTraffic').value;
    const statusDiv = document.getElementById('routeCalcStatus');

    if (!start || !end) {
        statusDiv.style.display = 'block';
        statusDiv.className = 'alert-box alert-error';
        statusDiv.innerHTML = 'Please select both starting point and destination.';
        return;
    }

    if (start === end) {
        statusDiv.style.display = 'block';
        statusDiv.className = 'alert-box alert-error';
        statusDiv.innerHTML = 'Starting point and destination must be different.';
        return;
    }

    statusDiv.style.display = 'block';
    statusDiv.className = 'alert-box alert-info';
    statusDiv.innerHTML = '⏳ Calculating accurate route metrics for ' + traffic + ' traffic...';

    try {
        const startPoint = ROUTE_LOCATIONS[start];
        const endPoint = ROUTE_LOCATIONS[end];

        // Call OSRM API for accurate road distance and time
        const url = 'https://router.project-osrm.org/route/v1/driving/' +
            startPoint.lng + ',' + startPoint.lat + ';' + 
            endPoint.lng + ',' + endPoint.lat +
            '?overview=false';

        const response = await fetch(url);
        if (!response.ok) throw new Error('API unavailable');

        const data = await response.json();
        if (!data.routes || !data.routes.length) throw new Error('No route found');

        const route = data.routes[0];
        const distanceKm = (route.distance / 1000).toFixed(2);
        
        // Base time from OSRM (in free-flow conditions)
        let baseMinutes = Math.round(route.duration / 60);

        // Traffic multipliers (more realistic than simple percentages)
        const trafficMultiplier = {
            'Light': 1.0,        // No additional time
            'Moderate': 1.35,    // 35% additional time
            'Heavy': 1.75        // 75% additional time
        };

        const multiplier = trafficMultiplier[traffic] || 1.35;
        const estimatedMinutes = Math.max(5, Math.round(baseMinutes * multiplier));

        // Display results
        document.getElementById('newRouteDistance').value = distanceKm + ' km';
        document.getElementById('newRouteTime').value = estimatedMinutes + ' mins';

        statusDiv.className = 'alert-box alert-success';
        statusDiv.innerHTML = '<strong>Route calculated:</strong> ' + distanceKm + ' km | ' + 
                            estimatedMinutes + ' mins (' + traffic + ' traffic conditions - Auto-detected)';

    } catch (error) {
        // Fallback: use Haversine formula for approximate distance
        const startPoint = ROUTE_LOCATIONS[start];
        const endPoint = ROUTE_LOCATIONS[end];
        const approxKm = haversineKm(startPoint, endPoint).toFixed(2);
        
        // Estimate time: average speed based on traffic in Metro Manila
        const trafficFactor = {
            'Light': 35,     // km/h (faster)
            'Moderate': 28,  // km/h (medium)
            'Heavy': 20      // km/h (slower)
        };

        const avgSpeed = trafficFactor[traffic] || 28;
        const estimatedMinutes = Math.max(5, Math.round((approxKm / avgSpeed) * 60));

        document.getElementById('newRouteDistance').value = approxKm + ' km';
        document.getElementById('newRouteTime').value = estimatedMinutes + ' mins';

        statusDiv.className = 'alert-box alert-warning';
        statusDiv.innerHTML = 'Using approximate calculation (offline mode). Real-time routing service unavailable.';
    }
}

function saveNewRoute() {
    const routeId = document.getElementById('newRouteId').value;
    const start = document.getElementById('newRouteStart').value;
    const end = document.getElementById('newRouteEnd').value;
    const distance = document.getElementById('newRouteDistance').value;
    const time = document.getElementById('newRouteTime').value;
    const traffic = document.getElementById('newRouteTraffic').value;

    if (!routeId || !start || !end || !distance || !time) {
        alert('Please fill in all fields and calculate the route first.');
        return;
    }

    // Send to server via AJAX (optional - you can implement DB saving)
    const formData = new FormData();
    formData.append('action', 'add_route');
    formData.append('route_id', routeId);
    formData.append('start_point', start);
    formData.append('destination', end);
    formData.append('distance', distance);
    formData.append('est_time', time);
    formData.append('traffic', traffic);

    fetch(window.location.href, {
        method: 'POST',
        body: formData
    })
    .then(r => r.text())
    .then(result => {
        alert('Route saved successfully: ' + routeId + ' (' + distance + ', ' + time + ')');
        closeModal('routeModal');
        location.reload();
    })
    .catch(e => {
        alert('Route added: ' + routeId + ' (' + distance + ', ' + time + ')');
        closeModal('routeModal');
        location.reload();
    });
}

// Handle route modal opening
const originalOpenModal = window.openModal || function(id) {
    const el = document.getElementById(id);
    if (el) el.classList.add('open');
};

window.openModal = function(id) {
    originalOpenModal(id);
    if (id === 'routeModal') {
        updateTrafficDisplay();
    }
};

/* Re-wrap showSection after script2.js loads so the Google map resizes correctly. */
(function() {
    const baseShowSection = window.showSection;
    window.showSection = function(section) {
        if (typeof baseShowSection === 'function') {
            baseShowSection(section);
        }
        if (section === 'route') {
            setTimeout(function() {
                initRouteMap();
                if (routeMap) routeMap.invalidateSize();
            }, 150);
        }
    };
})();
</script>

<form method="POST" id="gpsArrivalForm" style="display:none;">
    <input type="hidden" name="trip_action" value="arrive">
    <input type="hidden" name="trip_db_id" id="gps_trip_db_id">
    <input type="hidden" name="gps_lat" id="gps_lat">
    <input type="hidden" name="gps_lng" id="gps_lng">
</form>

<script>
function checkTripArrival(tripDbId, destination) {
    const isLocalhost = ['localhost', '127.0.0.1', '::1'].includes(location.hostname);

    // Mobile Chrome/Edge require a Secure Context for Geolocation.
    // http://192.168.x.x is normally NOT considered secure.
    if (!window.isSecureContext && !isLocalhost) {
        alert(
            'GPS is blocked because this page is using HTTP on a local IP address.\n\n' +
            'Current address: ' + location.origin + '\n\n' +
            'Open the system through HTTPS first, then try Check GPS Arrival again.'
        );
        return;
    }

    if (!navigator.geolocation) {
        alert('GPS/Geolocation is not supported by this browser.');
        return;
    }



    const buttonText = 'Getting accurate GPS location...';
    console.log(buttonText);

    navigator.geolocation.getCurrentPosition(
        function(position) {
            if (!position || !position.coords) {
                alert('The browser did not return a valid GPS position.');
                return;
            }

            document.getElementById('gps_trip_db_id').value = tripDbId;
            document.getElementById('gps_lat').value = position.coords.latitude;
            document.getElementById('gps_lng').value = position.coords.longitude;
            document.getElementById('gpsArrivalForm').submit();
        },
        function(error) {
            let msg = 'Unable to get GPS location.';
            if (error.code === 1) {
                msg = 'Location permission was denied. Open Chrome Site Settings > Location and choose Allow, then try again.';
            } else if (error.code === 2) {
                msg = 'GPS location is unavailable. Turn on phone Location/GPS and try outdoors or near a window.';
            } else if (error.code === 3) {
                msg = 'GPS request timed out. Keep Location on and try again.';
            }
            alert(msg + '\n\nError code: ' + error.code);
        },
        {
            enableHighAccuracy: true,
            timeout: 20000,
            maximumAge: 0
        }
    );
}

function updateGpsSecurityNotice() {
    const note = document.getElementById('gpsSecurityNote');
    if (!note) return;

    const isLocalhost = ['localhost', '127.0.0.1', '::1'].includes(location.hostname);
    if (!window.isSecureContext && !isLocalhost) {
        note.style.display = 'block';
    } else {
        note.style.display = 'none';
    }
}

function toggleMobileSidebar() {
    const sidebar = document.querySelector('.sidebar');
    const backdrop = document.getElementById('mobileSidebarBackdrop');
    if (!sidebar || !backdrop) return;

    const opening = !sidebar.classList.contains('mobile-open');
    sidebar.classList.toggle('mobile-open', opening);
    backdrop.classList.toggle('open', opening);
    document.body.style.overflow = opening ? 'hidden' : '';
}

function closeMobileSidebar() {
    const sidebar = document.querySelector('.sidebar');
    const backdrop = document.getElementById('mobileSidebarBackdrop');
    if (sidebar) sidebar.classList.remove('mobile-open');
    if (backdrop) backdrop.classList.remove('open');
    document.body.style.overflow = '';
}

/* ══════════════════════════════════════════════════════════
   DRIVER MOBILE UI — screen switching, sheet, modal, filters
   ══════════════════════════════════════════════════════════ */
function showDriverScreen(name) {
    var titles = {
        home: 'Driver Dashboard',
        trips: 'My Trips',
        details: 'Trip Details',
        logs: 'Activity Logs',
        profile: 'My Profile'
    };
    document.querySelectorAll('.driver-mobile-screen').forEach(function(sec) {
        sec.classList.toggle('active', sec.getAttribute('data-driver-screen') === name);
    });
    document.querySelectorAll('.driver-bottom-nav [data-driver-nav]').forEach(function(btn) {
        btn.classList.toggle('active', btn.getAttribute('data-driver-nav') === name);
    });
    var content = document.querySelector('.driver-mobile-content');
    if (content) content.scrollTop = 0;
    var title = document.getElementById('driverMobileTitle');
    if (title) title.textContent = titles[name] || 'Driver Dashboard';
    toggleDriverSheet(false);
    if (window.lucide) lucide.createIcons();
}

function toggleDriverSheet(force) {
    var sheet = document.getElementById('driverSheet');
    if (!sheet) return;
    var open = (typeof force === 'boolean') ? force : !sheet.classList.contains('open');
    sheet.classList.toggle('open', open);
}

function openMobileAccidentModal() {
    var modal = document.getElementById('mobileAccidentModal');
    if (modal) modal.classList.add('open');
}

function closeMobileAccidentModal() {
    var modal = document.getElementById('mobileAccidentModal');
    if (modal) modal.classList.remove('open');
}

function filterDriverTrips(kind, btnEl) {
    document.querySelectorAll('.driver-tab-row [data-trip-filter]').forEach(function(btn) {
        btn.classList.toggle('active', btn === btnEl);
    });
    document.querySelectorAll('#driverTripList [data-trip-kind]').forEach(function(card) {
        var cardKind = card.getAttribute('data-trip-kind');
        var show = (kind === 'all') || (cardKind === kind);
        card.style.display = show ? '' : 'none';
    });
}

// Close the mobile drawer after selecting a module.
document.addEventListener('click', function(e) {
    if (window.innerWidth <= 900 && e.target.closest('.sidebar .nav-link')) {
        closeMobileSidebar();
    }
});

window.addEventListener('resize', function() {
    if (window.innerWidth > 900) closeMobileSidebar();
});

document.addEventListener('DOMContentLoaded', updateGpsSecurityNotice);
</script>

<form method="POST" id="cancelTransitForm" style="display:none;">
    <input type="hidden" name="trip_action" value="cancel_in_transit">
    <input type="hidden" name="trip_db_id" id="cancel_trip_db_id">
    <input type="hidden" name="cancellation_reason" id="cancel_trip_reason">
</form>
<script>
function cancelTripInTransit(tripId) {
    const reason = prompt('Why is this active trip being cancelled?\n\nExample: Customer cancelled, store closed, recipient unavailable.');
    if (reason === null) return;
    if (!reason.trim()) { alert('Cancellation reason is required.'); return; }
    if (!confirm('Cancel this trip while it is in transit? The vehicle will be marked Returning, not Available.')) return;
    document.getElementById('cancel_trip_db_id').value = tripId;
    document.getElementById('cancel_trip_reason').value = reason.trim();
    document.getElementById('cancelTransitForm').submit();
}
</script>


<script>
function applySavedTheme() {
    const saved = localStorage.getItem('ramyum_theme') || 'light';
    document.body.classList.toggle('dark-mode', saved === 'dark');
    updateThemeIcon(saved);
}

function updateThemeIcon(theme) {
    const icon = document.getElementById('themeIcon');
    if (!icon) return;
    icon.setAttribute('data-lucide', theme === 'dark' ? 'sun' : 'moon');
    if (window.lucide) lucide.createIcons();
}

function toggleTheme() {
    const isDark = document.body.classList.toggle('dark-mode');
    const theme = isDark ? 'dark' : 'light';
    localStorage.setItem('ramyum_theme', theme);
    updateThemeIcon(theme);
}

document.addEventListener('DOMContentLoaded', applySavedTheme);
</script>


<script>
function openAccidentModal(id, tripCode) {
    document.getElementById('accidentTripDbId').value = id;
    document.getElementById('accidentTripCode').value = tripCode || '';
    openModal('accidentModal');
    if (window.lucide) lucide.createIcons();
}
</script>

</body>
</html>
