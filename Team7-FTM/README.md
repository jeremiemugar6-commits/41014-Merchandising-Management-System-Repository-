# RAM-YUM Fleet and Transportation Management

This version merges the Figma mobile driver design with the existing PHP/MySQL system. The desktop dashboard and all existing modules remain PHP-based, while the Driver Mobile UI uses live trip, vehicle, cost, and incident data from MySQL.

## Requirements

- XAMPP with PHP 8.0 or newer
- Apache
- MySQL/MariaDB configured on port `3307`
- A modern browser

## Installation

1. Copy the `Team7-FTM` folder into `C:\xampp\htdocs\`.
2. Start Apache and MySQL in XAMPP.
3. Open phpMyAdmin at `http://localhost/phpmyadmin`.
4. Create a database named `ramyum_fleet`.
5. Import `ramyum_fleet.sql` from this folder.
6. Open `http://localhost/Team7-FTM/`.

Demo login:

- Username: `admin`
- Password: `admin`

## Mobile Driver UI

From the desktop dashboard, open **Driver & Trip Monitoring** and select **Driver Mobile UI**.

Direct local URL:

`http://localhost/Team7-FTM/dashboard.php?driver_mobile=1`

To open it on a phone connected to the same Wi-Fi, replace `localhost` with the laptop's IPv4 address:

`http://YOUR-LAPTOP-IP/Team7-FTM/dashboard.php?driver_mobile=1`

The mobile interface includes Dashboard, Trips, Trip Details, Activity Logs, Profile, arrival confirmation, and incident reporting. Data comes from the same `ramyum_fleet` database used by the desktop modules.
