<?php
// Database connection template (Uncomment and edit with your actual DB credentials)
/*
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "ramyum_fleet";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) { die("Connection failed: " . $conn->connect_error); }
*/

// Mock Data matching the RAM-YUM Branch styling if DB isn't fully pulled yet
$routes = [
    ['id' => 'R-101', 'destination' => 'Branch A (Quezon City)', 'distance' => '12.5 km', 'est_time' => '45 mins', 'traffic' => 'Heavy', 'status' => 'Pending Optimization'],
    ['id' => 'R-102', 'destination' => 'Branch B (Manila)', 'distance' => '18.2 km', 'est_time' => '35 mins', 'traffic' => 'Light', 'status' => 'Optimized'],
    ['id' => 'R-103', 'destination' => 'Central Warehouse', 'distance' => '8.0 km', 'est_time' => '20 mins', 'traffic' => 'Moderate', 'status' => 'Optimized']
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>RAM-YUM Fleet | Route Planning</title>
    <link rel="stylesheet" href="style.css">
    <style>
        /* Contextual enhancements keeping the exact crimson/yellow theme alignment */
        .btn-optimize { background-color: #800020; color: #fff; border: none; padding: 6px 12px; border-radius: 4px; cursor: pointer; font-weight: bold; }
        .btn-optimize:hover { background-color: #a01030; }
        .traffic-heavy { color: #d9534f; font-weight: bold; }
        .traffic-light { color: #5cb85c; font-weight: bold; }
        .traffic-mod { color: #f0ad4e; font-weight: bold; }
    </style>
</head>
<body class="dashboard-body">

    <div class="dashboard-container">
        <!-- SIDEBAR NAVIGATION -->
        <aside class="sidebar">
            <div class="sidebar-brand">
                <img src="assets/images/ramyumlogo.jpg" alt="RAM-YUM Logo" class="sidebar-logo">
                <h3>RAM-YUM Fleet</h3>
            </div>
            <nav class="sidebar-menu">
                <a href="dashboard.php" class="menu-item">📊 Dashboard Overview</a>
                <a href="fleet_and_vehicle_management.php" class="menu-item">🚚 Fleet & Vehicle Management</a>
                <a href="Vehicle reservation &amp; Dispatch.php" class="menu-item">📅 Vehicle Reservation & Dispatch</a>
                <a href="Driver &amp; Trip Monitoring.php" class="menu-item">👤 Driver & Trip Monitoring</a>
                <a href="Fuel Management System.php" class="menu-item">⛽ Fuel Management System</a>
                <a href="Transport Cost Analysis.php" class="menu-item">💰 Transport Cost Analysis</a>
                <a href="route_planning.php" class="menu-item active">🗺️ Route Planning & Optimization</a>
                <a href="mobile_command_logs.php" class="menu-item">🚨 Mobile Fleet Command Logs</a>
            </nav>
        </aside>

        <!-- MAIN MAIN CONTENT VIEW AREA -->
        <main class="main-content">
            <header class="main-header">
                <div class="header-title">
                    <h2>Route Planning & AI Optimization</h2>
                </div>
                <div class="header-profile">
                    <span class="user-role-badge">Admin Manager</span>
                    <button class="logout-btn" onclick="window.location.href='logout.php'">Logout</button>
                </div>
            </header>

            <!-- ROW 1: Optimization Tools -->
            <section class="dashboard-grid-two-col">
                <div class="content-card col-span-7">
                    <div class="card-header">
                        <h3>Interactive Route Generation</h3>
                    </div>
                    <div style="padding: 15px;">
                        <form method="POST" action="" style="display: grid; gap: 10px; grid-template-columns: 1fr 1fr auto;">
                            <input type="text" placeholder="Starting Dispatch Point" style="padding: 8px; border: 1px solid #ccc; border-radius:4px;" required>
                            <input type="text" placeholder="Target Destination / Branch" style="padding: 8px; border: 1px solid #ccc; border-radius:4px;" required>
                            <button type="submit" class="btn-optimize">Calculate Best Route</button>
                        </form>
                    </div>
                    <div class="map-placeholder" style="margin-top: 10px;">
                        <div class="mock-map-bg" style="min-height: 250px;">
                            <span class="map-indicator animate-pulse" style="top: 30%; left: 40%;">📍 Dispatch Hub</span>
                            <span class="map-indicator alert-pulse" style="top: 55%; left: 70%;">🏁 Branch Target</span>
                        </div>
                    </div>
                </div>

                <div class="content-card col-span-5">
                    <div class="card-header">
                        <h3>Active Fleet Dispatch Routes</h3>
                    </div>
                    <div class="table-container">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Route ID</th>
                                    <th>Destination</th>
                                    <th>Traffic Status</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach($routes as $route): ?>
                                <tr>
                                    <td><strong><?php echo $route['id']; ?></strong></td>
                                    <td><?php echo $route['destination']; ?></td>
                                    <td>
                                        <span class="<?php echo ($route['traffic'] == 'Heavy') ? 'traffic-heavy' : (($route['traffic'] == 'Light') ? 'traffic-light' : 'traffic-mod'); ?>">
                                            <?php echo $route['traffic']; ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if($route['status'] == 'Pending Optimization'): ?>
                                            <button class="btn-optimize" onclick="optimizeRoute('<?php echo $route['id']; ?>')">Optimize</button>
                                        <?php else: ?>
                                            <span class="badge status-mapped">Optimized</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>
        </main>
    </div>

    <script>
        function optimizeRoute(id) {
            alert("AI Route Optimization Algorithm applied to: " + id + "\nCalculated alternative bypass around congested sectors.");
            location.reload();
        }
    </script>
</body>
</html>