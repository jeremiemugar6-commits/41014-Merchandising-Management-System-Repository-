<?php
$host = 'localhost';
$username = 'root';
$password = '';
$dbname = 'ramyum_fleet';
$port = 3306;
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
// DELETE RESERVATION
if(isset($_GET['delete'])){

    $id = (int)$_GET['delete'];

    $stmt = $connection->prepare(
        "DELETE FROM reservations WHERE id=?"
    );

    $stmt->bind_param("i",$id);

    if($stmt->execute()){

        header("Location: Vehicle reservation & Dispatch.php");
        exit();

    }

    $stmt->close();
}

$editReservation = null;

if(isset($_POST['id']) && $_POST['id'] != ""){

    $stmt = $connection->prepare("
        UPDATE reservations
        SET
            res_id=?,
            vehicle=?,
            driver=?,
            destination=?,
            res_date=?,
            status=?
        WHERE id=?
    ");

    $stmt->bind_param(
        "ssssssi",
        $res_id,
        $vehicle,
        $driver,
        $destination,
        $res_date,
        $status,
        $_POST['id']
    );

}
// Get all available vehicles
$vehicleList = [];

$result = $connection->query("
    SELECT
        id,
        vehicle_code,
        plate_number,
        vehicle_type,
        driver_name,
        status
    FROM vehicles
    WHERE status='Available'
    ORDER BY vehicle_code ASC
");

while($row = $result->fetch_assoc()){
    $vehicleList[] = $row;
}
// 2. Handle Form Submission
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['add_reservation'])) {

    $res_id = $_POST['res_id'];
    $vehicle = $_POST['vehicle'];
    $driver = $_POST['driver'];
    $res_date = $_POST['res_date'];
    $destination = $_POST['destination'];
    $status = $_POST['status'];

    $stmt = $connection->prepare("
        INSERT INTO reservations
        (
            res_id,
            vehicle,
            driver,
            res_date,
            destination,
            status
        )
        VALUES (?, ?, ?, ?, ?, ?)
    ");

    if (!$stmt) {
        die("Prepare failed: " . $connection->error);
    }

    $stmt->bind_param(
        "ssssss",
        $res_id,
        $vehicle,
        $driver,
        $res_date,
        $destination,
        $status
    );

    if ($stmt->execute()) {
        header("Location: Vehicle reservation & Dispatch.php");
        exit();
    } else {
        die("Execute failed: " . $stmt->error);
    }

    $stmt->close();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>RAM-YUM Fleet | Vehicle Reservation & Dispatch</title>
    <link rel="stylesheet" href="style.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body class="dashboard-body">
    <div class="dashboard-container">
        <aside class="sidebar">
            <div class="sidebar-brand">
                <img src="assets/images/ramyumlogo.jpg" alt="RAM-YUM Logo" class="sidebar-logo">
                <h3>RAM-YUM Fleet</h3>
            </div>
            <nav class="sidebar-menu">
                <a href="dashboard.php" class="menu-item">📊 Dashboard Overview</a>
                <a href="fleet_and_vehicle_management.php" class="menu-item">🚚 Fleet & Vehicle Management</a>
                <a href="Vehicle reservation &amp; Dispatch.php" class="menu-item active">📅 Vehicle Reservation & Dispatch</a>
                <a href="Driver &amp; Trip Monitoring.php" class="menu-item">👤 Driver & Trip Monitoring</a>
                <a href="Fuel Management System.php" class="menu-item">⛽ Fuel Management System</a>
                <a href="Transport Cost Analysis.php" class="menu-item">💰 Transport Cost Analysis</a>
                <a href="route_planning.php" class="menu-item">🗺️ Route Planning & Optimization</a>
                <a href="mobile_command_logs.php" class="menu-item">🚨 Mobile Fleet Command Logs</a>
            </nav>
        </aside>
        <main class="main-content">
            <header class="main-header">
                <div class="header-title"><h2>Vehicle Reservation & Dispatch</h2></div>
                <div class="header-profile">
                    <span class="user-role-badge">Dispatch</span>
                    <button class="logout-btn" onclick="window.location.href='logout.php'">Logout</button>
                </div>
            </header>

            <section class="margin-top-20">
                <div class="content-card">
                    <div class="card-header"><h3>Reservations</h3></div>
                    <div style="margin:12px 0; display:flex; gap:10px;">
                        <button id="openReservationBtn" class="logout-btn" type="button">＋ New Reservation</button>
                        <button class="logout-btn" onclick="refreshReservations()">Refresh</button>
                    </div>
            
                    <div class="table-container">
                        <table class="data-table" style="width:100%">
                            <thead><tr><th>Res ID</th><th>Vehicle</th><th>Driver</th><th>Date</th><th>Destination</th><th>Status</th><th>Actions</th></tr></thead>
                            <tbody id="reservationTable">
 <?php
// Kuhanin ang mga data mula sa database
$sql = "SELECT * FROM reservations ORDER BY id DESC";
$result = $connection->query($sql);

// Check if query was successful to avoid "property num_rows on bool" error
if ($result && $result->num_rows > 0) {
    // I-loop ang bawat data at i-display sa table rows
    while($row = $result->fetch_assoc()) {
        echo "<tr>";
        echo "<td>" . htmlspecialchars($row['res_id']) . "</td>";
        echo "<td>" . htmlspecialchars($row['vehicle']) . "</td>";
        echo "<td>" . htmlspecialchars($row['driver']) . "</td>";
        echo "<td>" . htmlspecialchars($row['res_date']) . "</td>";
        echo "<td>" . htmlspecialchars($row['destination']) . "</td>";
        echo "<td>" . htmlspecialchars($row['status']) . "</td>";
       echo "<td>
    <a href='Vehicle reservation & Dispatch.php?edit=".$row['id']."' class='edit-btn'>✏ Edit</a>
    <a href='Vehicle reservation & Dispatch.php?delete=".$row['id']."'
       class='delete-btn'
       onclick=\"return confirm('Are you sure you want to delete this reservation?');\">
       🗑 Delete
    </a>
</td>";
        echo "</tr>";
    }
} else {
    // If the query failed completely, output the exact SQL error to help you fix the database side
    if (!$result) {
        echo "<tr><td colspan='5' style='text-align:center; color:#d9534f; font-weight:bold;'>Database Error: " . htmlspecialchars($connection->error) . "</td></tr>";
    } else {
        echo "<tr><td colspan='5' style='text-align:center;'>No reservations found.</td></tr>";
    }
}

// Isara ang database connection pagkatapos gamitin
$connection->close();
?>
</tbody>
                        </table>
                    </div>
                </div>
            </section>

        </main>
    </div>
 
<!-- Vehicle Reservation Modal -->
<div id="reservationModal" class="modal-overlay" style="display: none;">
    <div class="modal-content">
        <div class="modal-header">
            <h3>Add New Reservation</h3>
            <button type="button" class="close-modal-btn" id="closeReservationBtn">&times;</button>
        </div>
        <form id="reservationForm" method="POST">

  <input
    type="hidden"
    name="id"
    value="<?= $editReservation['id'] ?? '' ?>"
>

    <div class="modal-form-group">
        <label>Reservation ID</label>
       <input
    type="text"
    name="res_id"
    value="<?= $editReservation['res_id'] ?? '' ?>"
    required
>
    </div>


    <div class="modal-form-group">
        <label>Vehicle</label>
<select name="vehicle" id="vehicleSelect" required>
    <option value="">Select Vehicle</option>
    <?php foreach($vehicleList as $vehicle): ?>
        <option
            value="<?= htmlspecialchars($vehicle['vehicle_code']) ?>"
            data-driver="<?= htmlspecialchars($vehicle['driver_name']) ?>"
        >
            <?= htmlspecialchars($vehicle['vehicle_code']) ?>
            |
            <?= htmlspecialchars($vehicle['plate_number']) ?>
            |
            <?= htmlspecialchars($vehicle['driver_name']) ?>
        </option>
    <?php endforeach; ?>
</select>
    </div>

    <div class="modal-form-group">
        <label>Assigned Driver</label>
     <input
    type="text"
    id="driver"
    name="driver"
    readonly
    required
>
    </div>

    <div class="modal-form-group">
        <label>Destination</label>
        <input type="text" name="destination" placeholder="SM City" required>
    </div>

    <div class="modal-form-group">
        <label>Reservation Date</label>
        <input type="date" name="res_date" required>
    </div>

    <div class="modal-form-group">
        <label>Status</label>
        <select name="status" required>
            <option value="Pending">Pending</option>
            <option value="Approved">Approved</option>
            <option value="Dispatched">Dispatched</option>
            <option value="Completed">Completed</option>
            <option value="Cancelled">Cancelled</option>
        </select>
    </div>

    <div class="modal-footer-buttons">
        <button type="button" class="btn-secondary" id="cancelReservationBtn">
            Cancel
        </button>

        <button type="submit" name = "add_reservation" class="logout-btn">
            Save Reservation
        </button>
    </div>

</form>
    </div>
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

    <script>

const vehicleSelect=document.getElementById("vehicleSelect");
const driver=document.getElementById("driver");

vehicleSelect.addEventListener("change",function(){

    const selected=this.options[this.selectedIndex];

    driver.value=selected.dataset.driver || "";

});

</script>
<?php if($editReservation): ?>

<script>

document.getElementById("reservationModal").style.display="flex";

</script>

<?php endif; ?>
</body>
</html>