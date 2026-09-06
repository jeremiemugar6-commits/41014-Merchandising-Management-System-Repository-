<?php
// Mock Data Array mimicking immediate live database updates from mobile units
$command_logs = [
    ['time' => '21:45', 'device' => 'M-Unit 03', 'type' => 'warning', 'message' => 'Heavy congestion detected on Route 51-3. Alternate optimization route suggested.'],
    ['time' => '21:30', 'device' => 'M-Unit 09', 'type' => 'info', 'message' => 'Driver B started active run for Trip #8001. GPS active.'],
    ['time' => '21:04', 'device' => 'System-Auto', 'type' => 'success', 'message' => 'Vehicle Maintenance ID #14 checked and cleared for operations.'],
    ['time' => '20:15', 'device' => 'M-Unit 01', 'type' => 'warning', 'message' => 'Sudden deceleration warning triggered near Highway sector 4.']
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>RAM-YUM Fleet | Mobile Command Logs</title>
    <link rel="stylesheet" href="style.css">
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
                <a href="route_planning.php" class="menu-item">🗺️ Route Planning & Optimization</a>
                <a href="mobile_command_logs.php" class="menu-item active">🚨 Mobile Fleet Command Logs</a>
            </nav>
        </aside>

        <!-- MAIN MAIN CONTENT VIEW AREA -->
        <main class="main-content">
            <header class="main-header">
                <div class="header-title">
                    <h2>Mobile Fleet Command Logs</h2>
                </div>
                <div class="header-profile">
                    <span class="user-role-badge">Admin Manager</span>
                    <button class="logout-btn" onclick="window.location.href='logout.php'">Logout</button>
                </div>
            </header>

            <!-- FULL LOGS INTERFACE -->
            <section class="dashboard-grid-two-col" style="grid-template-columns: 1fr;">
                <div class="content-card col-span-12">
                    <div class="card-header" style="display: flex; justify-content: space-between; align-items: center;">
                        <h3>Realtime Mobile Device Influx</h3>
                        <button class="logout-btn" style="background:#800020; margin:0;" onclick="location.reload();">🔄 Refresh Stream</button>
                    </div>
                    
                    <div class="log-ticker" style="max-height: none; padding: 15px;">
                        <?php foreach($command_logs as $log): ?>
                            <div class="log-item <?php echo $log['type']; ?>" style="margin-bottom: 12px; font-size: 15px; border-left: 4px solid <?php echo ($log['type'] == 'warning') ? '#d9534f' : (($log['type'] == 'success') ? '#5cb85c' : '#5bc0de'); ?>;">
                                <span class="log-time">[<?php echo $log['time']; ?>]</span> 
                                <span class="badge" style="background: #eedcca; color:#333; margin-right: 5px;"><?php echo $log['device']; ?></span>
                                <strong>System Notification:</strong> <?php echo $log['message']; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </section>
        </main>
    </div>
</body>
</html>