<?php
$host = 'localhost';
$username = 'root';
$password = '';
$dbname = 'ramyum_fleet';
$port = 3307;
$connection = new mysqli(
    $host,
    $username,
    $password,
    $dbname,
    $port
);

if ($connection->connect_error) {
    die('Connection failed: ' . $connection->connect_error);
}

function escape($string) {
    global $connection;
    return mysqli_real_escape_string($connection, trim($string));
}

function h($value) {
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

$message = '';
$editVehicle = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'add') {
        $vehicle_code = escape($_POST['vehicle_code'] ?? '');
        $plate = escape($_POST['plate'] ?? '');
        $type = escape($_POST['type'] ?? '');
        $driver = escape($_POST['driver'] ?? '');
        $status = escape($_POST['status'] ?? 'Available');

        if ($vehicle_code && $plate && $type && $driver) {
          $stmt = $connection->prepare(
    "INSERT INTO vehicles
    (vehicle_code, plate_number, vehicle_type, driver_name, status)
    VALUES (?, ?, ?, ?, ?)"
);

if (!$stmt) {
    die("Prepare failed: " . $connection->error);
}

$stmt->bind_param(
    "sssss",
    $vehicle_code,
    $plate,
    $type,
    $driver,
    $status
);
            if ($stmt->execute()) {
               header("Location: fleet_and_vehicle_management.php?success=1");
    exit();
            } else {
               $message = "Unable to save vehicle. " . $stmt->error;
            }
            $stmt->close();
        } else {
            $message = 'Please complete all fields before saving.';
        }
    }

    if ($action === 'update') {
        $id = (int)($_POST['id'] ?? 0);
        $vehicle_code = escape($_POST['vehicle_code'] ?? '');
        $plate = escape($_POST['plate'] ?? '');
        $type = escape($_POST['type'] ?? '');
        $driver = escape($_POST['driver'] ?? '');
        $status = escape($_POST['status'] ?? 'Available');

        if ($id && $vehicle_code && $plate && $type && $driver) {
 $stmt = $connection->prepare('UPDATE vehicles SET
vehicle_code=?,
plate_number=?,
vehicle_type=?,
driver_name=?,
status=?
WHERE id=?');


            $stmt->bind_param('sssssi', $vehicle_code, $plate, $type, $driver, $status, $id);
            if ($stmt->execute()) {
                $message = 'Vehicle updated successfully.';
            } else {
                $message = 'Unable to update the vehicle.';
            }
            $stmt->close();
        } else {
            $message = 'Please complete all fields to update the record.';
        }
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id) {
            $stmt = $connection->prepare('DELETE FROM vehicles WHERE id = ?');
            $stmt->bind_param('i', $id);
            if ($stmt->execute()) {
                $message = 'Vehicle deleted successfully.';
            } else {
                $message = 'Unable to delete the vehicle.';
            }
            $stmt->close();
        }
    }
}

if (isset($_GET['edit_id']) && is_numeric($_GET['edit_id'])) {
    $id = (int)$_GET['edit_id'];
    $result = $connection->query("SELECT * FROM vehicles WHERE id = $id LIMIT 1");
    $editVehicle = $result ? $result->fetch_assoc() : null;
}

$result = $connection->query('SELECT * FROM vehicles ORDER BY id DESC');
$vehicles = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];


?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>RAM-YUM Fleet | Fleet & Vehicle Management</title>
    <link rel="stylesheet" href="style.css">
</head>
<body class="dashboard-body">

    <div class="dashboard-container">
        <aside class="sidebar">
            <div class="sidebar-brand">
                <img src="assets/images/ramyumlogo.jpg" alt="RAM-YUM Logo" class="sidebar-logo">
                <h3>RAM-YUM Fleet</h3>
            </div>
            <nav class="sidebar-menu">
                <a href="dashboard.php" class="menu-item">🚚 Dashboard Overview</a>
                <a href="fleet_and_vehicle_management.php" class="menu-item active">🚗 Fleet & Vehicle Management</a>
                <a href="Vehicle reservation &amp; Dispatch.php" class="menu-item">📅 Vehicle Reservation & Dispatch</a>
                <a href="Driver &amp; Trip Monitoring.php" class="menu-item">👤 Driver & Trip Monitoring</a>
                <a href="Fuel Management System.php" class="menu-item">⛽ Fuel Management System</a>
                <a href="Transport Cost Analysis.php" class="menu-item">💰 Transport Cost Analysis</a>
                <a href="route_planning.php" class="menu-item">🗺️ Route Planning & Optimization</a>
                <a href="mobile_command_logs.php" class="menu-item">🚨 Mobile Fleet Command Logs</a>
            </nav>
        </aside>

        <main class="main-content">
            <header class="main-header">
                <div class="header-title"><h2>Fleet & Vehicle Management</h2></div>
                <div class="header-profile">
                    <span class="user-role-badge">Admin Manager</span>
                    <button class="logout-btn" onclick="window.location.href='index.php'">Logout</button>
                </div>
            </header>

            <section class="margin-top-20">
                <div class="content-card">
                    <div class="card-header" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px;">
                        <h3 style="margin: 0;">Vehicles</h3>
                        <button id="openModalBtn" class="logout-btn" type="button">＋ New Vehicle</button>
                    </div>
                    <?php if ($message): ?>
                        <div style="background:#f8fff0; color:#264d00; border:1px solid #c1e1a6; padding: 12px; border-radius: 6px; margin-bottom: 15px;">
                            <?= h($message) ?>
                        </div>
                    <?php endif; ?>

                    <div class="table-container">
                        <table class="data-table" style="width:100%;">
                            <thead>
                                <tr>
                                    <th>Code</th>
                                    <th>Plate</th>
                                    <th>Type</th>
                                    <th>Driver</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (count($vehicles) === 0): ?>
                                    <tr><td colspan="7" style="text-align:center;">No vehicles saved yet.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($vehicles as $vehicle): ?>
                                        <tr>
                                            <td><?= h($vehicle['vehicle_code']) ?></td>
                                            <td><?= h($vehicle['plate_number']) ?></td>
                                            <td><?= h($vehicle['vehicle_type']) ?></td>
                                            <td><?= h($vehicle['driver_name']) ?></td>
                                            <td><?= h($vehicle['status']) ?></td>
                                            <td>
                                                <a class="logout-btn" href="fleet_and_vehicle_management.php?edit_id=<?= h($vehicle['id']) ?>">Edit</a>
                                                <form method="POST" style="display:inline-block; margin:0;">
                                                    <input type="hidden" name="action" value="delete">
                                                    <input type="hidden" name="id" value="<?= h($vehicle['id']) ?>">
                                                    <button type="submit" class="logout-btn" onclick="return confirm('Delete this vehicle?');">Delete</button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>

        </main>
    </div>

    <!-- ========================================== -->
    <!--          MODAL POPUP WINDOW                -->
    <!-- ========================================== -->
    <div id="vehicleModal" class="modal-overlay" <?php if ($editVehicle) echo 'style="display: flex;"'; ?>>
        <div class="modal-content">
            <div class="modal-header">
                <h3><?= $editVehicle ? '✏️ Edit Vehicle Details' : '🚗 Add New Vehicle' ?></h3>
                <button type="button" class="close-modal-btn" id="closeModalBtn">&times;</button>
            </div>
            
            <form method="POST">
                <input type="hidden" name="action" value="<?= $editVehicle ? 'update' : 'add' ?>">
                <?php if ($editVehicle): ?>
                    <input type="hidden" name="id" value="<?= h($editVehicle['id']) ?>">
                <?php endif; ?>

                <div class="modal-form-group">
                    <label>Vehicle Code</label>
                    <input type="text" name="vehicle_code" value="<?= h($editVehicle['vehicle_code'] ?? '') ?>" placeholder="e.g. V003" required>
                </div>

                <div class="modal-form-group">
                    <label>Plate Number</label>
                    <input type="text" name="plate" value="<?= h($editVehicle['plate'] ?? '') ?>" placeholder="e.g. ABC1234" required>
                </div>

                <div class="modal-form-group">
                    <label>Vehicle Type</label>
                    <input type="text" name="type" value="<?= h($editVehicle['type'] ?? '') ?>" placeholder="e.g. Motorcycle, Truck" required>
                </div>

                <div class="modal-form-group">
                    <label>Driver</label>
                    <input type="text" name="driver" value="<?= h($editVehicle['driver'] ?? '') ?>" placeholder="e.g. Juan" required>
                </div>

                <div class="modal-form-group">
                    <label>Status</label>
                    <select name="status" required>
                        <option value="Available" <?= (isset($editVehicle['status']) && $editVehicle['status'] === 'Available') ? 'selected' : '' ?>>Available</option>
                        <option value="On Trip" <?= (isset($editVehicle['status']) && $editVehicle['status'] === 'On Trip') ? 'selected' : '' ?>>On Trip</option>
                        <option value="Maintenance" <?= (isset($editVehicle['status']) && $editVehicle['status'] === 'Maintenance') ? 'selected' : '' ?>>Maintenance</option>
                    </select>
                </div>

                <div class="modal-footer-buttons">
                    <button type="button" class="btn-secondary" id="cancelModalBtn">Cancel</button>
                    <button type="submit" class="logout-btn" style="padding: 10px 20px; font-weight: bold;">
                        <?= $editVehicle ? 'Save Changes' : 'Save Vehicle' ?>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <footer class="dashboard-footer">
        <div class="footer-decor-blocks">
            <span>[+]</span><span>[+]</span><span>[+]</span><span>[+]</span><span>[+]</span>
        </div>
        <p>RAM-YUM Store | Korean and Japanese Store | © 2026</p>
        <div class="footer-decor-blocks">
            <span>[+]</span><span>[+]</span><span>[+]</span><span>[+]</span><span>[+]</span>
        </div>
    </footer>

    <script src="script.js"></script>
</body>
</html>