<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>RAM-YUM Fleet | Fuel Management System</title>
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
                <a href="dashboard.php" class="menu-item">📊 Dashboard Overview</a>
                <a href="fleet_and_vehicle_management.php" class="menu-item">🚚 Fleet & Vehicle Management</a>
                <a href="Vehicle reservation & Dispatch.php" class="menu-item">📅 Vehicle Reservation & Dispatch</a>
                <a href="Driver & Trip Monitoring.php" class="menu-item">👤 Driver & Trip Monitoring</a>
                <a href="Fuel Management System.php" class="menu-item active">⛽ Fuel Management System</a>
                <a href="Transport Cost Analysis.php" class="menu-item">💰 Transport Cost Analysis</a>
                <a href="route_planning.php" class="menu-item">🗺️ Route Planning & Optimization</a>
                <a href="mobile_command_logs.php" class="menu-item">🚨 Mobile Fleet Command Logs</a>
            </nav>
        </aside>
        <main class="main-content">
            <header class="main-header">
                <div class="header-title"><h2>Fuel Management System</h2></div>
                <div class="header-profile">
                    <span class="user-role-badge">Fuel Manager</span>
                    <button class="logout-btn" onclick="window.location.href='logout.php'">Logout</button>
                </div>
            </header>

            <section class="margin-top-20">
                <div class="content-card">
                    <div class="card-header"><h3>Fuel Records</h3></div>
                    <div style="margin:12px 0; display:flex; gap:10px;">
                        <button class="logout-btn" onclick="addFuel()">＋ Add Fuel Record</button>
                        <button class="logout-btn" onclick="refreshFuel()">Refresh</button>
                    </div>
                    <div class="table-container">
                        <table class="data-table" style="width:100%">
                            <thead><tr><th>ID</th><th>Vehicle</th><th>Liters</th><th>Cost</th><th>Date</th></tr></thead>
                            <tbody id="fuelTable">
                                <tr><td>F-001</td><td>V001</td><td>40</td><td>₱2000</td><td>2026-07-14</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>

        </main>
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
