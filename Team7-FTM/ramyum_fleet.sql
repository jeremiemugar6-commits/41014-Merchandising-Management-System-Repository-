-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1:3307
-- Generation Time: Sep 01, 2026 at 02:02 PM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.0.30

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `ramyum_fleet`
--

-- --------------------------------------------------------

--
-- Table structure for table `accident_reports`
--

CREATE TABLE `accident_reports` (
  `id` int(11) NOT NULL,
  `trip_id` int(11) NOT NULL,
  `trip_code` varchar(50) NOT NULL,
  `vehicle_code` varchar(50) NOT NULL,
  `driver_name` varchar(150) NOT NULL,
  `accident_type` varchar(100) NOT NULL,
  `description` text NOT NULL,
  `location` varchar(255) DEFAULT '',
  `severity` varchar(30) NOT NULL DEFAULT 'Minor',
  `reported_at` datetime NOT NULL,
  `status` varchar(30) NOT NULL DEFAULT 'Reported'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `accident_reports`
--

INSERT INTO `accident_reports` (`id`, `trip_id`, `trip_code`, `vehicle_code`, `driver_name`, `accident_type`, `description`, `location`, `severity`, `reported_at`, `status`) VALUES
(1, 16, 'TRIP - 112', 'V13', 'Pedro Santos', 'Collision', 'BINANGGA NG TAO YUNG SASAKYAN KO', 'Manila,Kingspoint', 'Moderate', '2026-08-21 18:33:34', 'Reported'),
(2, 19, 'TRIP - 115', 'V12', 'Juan Dela Cruz', 'Vehicle Damage', 'nabangga ng truck', 'BGC', 'Severe', '2026-08-25 16:01:19', 'Reported'),
(3, 20, 'TRIP - 116', 'V18', 'Jonathan', 'Mechanical Failure', 'Nabutas gulong', 'Manila', 'Minor', '2026-08-25 16:07:12', 'Reported');

-- --------------------------------------------------------

--
-- Table structure for table `fleet_routes`
--

CREATE TABLE `fleet_routes` (
  `id` int(11) NOT NULL,
  `route_id` varchar(20) NOT NULL,
  `origin` varchar(100) NOT NULL,
  `destination` varchar(100) NOT NULL,
  `distance_km` decimal(6,2) NOT NULL,
  `est_minutes` int(11) NOT NULL,
  `traffic` varchar(20) DEFAULT 'Moderate',
  `status` varchar(30) DEFAULT 'Pending Optimization',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `fleet_routes`
--

INSERT INTO `fleet_routes` (`id`, `route_id`, `origin`, `destination`, `distance_km`, `est_minutes`, `traffic`, `status`, `created_at`) VALUES
(1, 'R-101', 'Caloocan', 'Manila', 10.20, 38, 'Heavy', 'Pending Optimization', '2026-08-18 03:18:07'),
(2, 'R-102', 'Manila', 'Cubao', 11.80, 42, 'Heavy', 'Pending Optimization', '2026-08-18 03:18:07'),
(3, 'R-103', 'Cubao', 'Caloocan', 9.50, 34, 'Moderate', 'Optimized', '2026-08-18 03:18:07'),
(4, 'aada', 'Caloocan', 'Manila', 1231.00, 2131, '0', 'Optimized', '2026-08-18 03:18:37');

-- --------------------------------------------------------

--
-- Table structure for table `maintenance_requests`
--

CREATE TABLE `maintenance_requests` (
  `id` int(11) NOT NULL,
  `maintenance_id` varchar(50) NOT NULL DEFAULT '',
  `vehicle_code` varchar(50) NOT NULL,
  `trip_id` varchar(50) DEFAULT NULL,
  `incident_id` varchar(50) DEFAULT NULL,
  `reason` varchar(255) NOT NULL,
  `severity` varchar(30) DEFAULT 'Minor',
  `status` varchar(40) NOT NULL DEFAULT 'Pending Inspection',
  `requested_at` datetime NOT NULL,
  `completed_at` datetime DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `accident_report_id` int(11) DEFAULT NULL,
  `priority` varchar(30) NOT NULL DEFAULT 'High'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `maintenance_requests`
--

INSERT INTO `maintenance_requests` (`id`, `maintenance_id`, `vehicle_code`, `trip_id`, `incident_id`, `reason`, `severity`, `status`, `requested_at`, `completed_at`, `notes`, `created_at`, `accident_report_id`, `priority`) VALUES
(1, '', 'V18', '20', NULL, 'Accident: Mechanical Failure - Nabutas gulong', 'Minor', 'Completed', '2026-08-25 16:07:12', '2026-08-25 16:07:32', NULL, '2026-08-25 08:07:12', 3, 'Normal');

-- --------------------------------------------------------

--
-- Table structure for table `mobile_command_logs`
--

CREATE TABLE `mobile_command_logs` (
  `id` int(11) NOT NULL,
  `log_time` varchar(10) NOT NULL,
  `device` varchar(50) NOT NULL,
  `type` varchar(20) NOT NULL,
  `message` text NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `reservations`
--

CREATE TABLE `reservations` (
  `id` int(11) NOT NULL,
  `res_id` varchar(50) NOT NULL,
  `vehicle` varchar(100) NOT NULL,
  `driver` varchar(100) NOT NULL,
  `destination` varchar(255) NOT NULL,
  `res_date` date NOT NULL,
  `status` varchar(50) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `reservations`
--

INSERT INTO `reservations` (`id`, `res_id`, `vehicle`, `driver`, `destination`, `res_date`, `status`) VALUES
(21, 'RES-109', 'V23', 'KEN', 'Caloocan', '2026-08-19', 'Cancelled'),
(22, 'RES-110', 'V13', 'Pedro Santos', 'Manila', '2026-08-19', 'Pending'),
(24, 'RES-112', 'V18', 'Jonathan', 'Caloocan', '2026-08-19', 'Dispatched'),
(26, 'RES-114', 'V23', 'KEN', 'Caloocan', '2026-08-19', 'Dispatched');

-- --------------------------------------------------------

--
-- Table structure for table `routes`
--

CREATE TABLE `routes` (
  `id` int(11) NOT NULL,
  `route_id` varchar(50) NOT NULL,
  `destination` varchar(255) NOT NULL,
  `traffic` varchar(50) NOT NULL,
  `status` varchar(50) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `transport_costs`
--

CREATE TABLE `transport_costs` (
  `id` int(11) NOT NULL,
  `trip_date` date NOT NULL,
  `vehicle_code` varchar(50) NOT NULL,
  `driver_name` varchar(100) NOT NULL,
  `distance_km` decimal(8,2) NOT NULL DEFAULT 0.00,
  `fuel_liters` decimal(8,2) NOT NULL DEFAULT 0.00,
  `fuel_price` decimal(8,2) NOT NULL DEFAULT 0.00,
  `toll_fee` decimal(8,2) NOT NULL DEFAULT 0.00,
  `other_cost` decimal(8,2) NOT NULL DEFAULT 0.00,
  `notes` varchar(255) DEFAULT '',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `trip_id` varchar(50) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `transport_costs`
--

INSERT INTO `transport_costs` (`id`, `trip_date`, `vehicle_code`, `driver_name`, `distance_km`, `fuel_liters`, `fuel_price`, `toll_fee`, `other_cost`, `notes`, `created_at`, `trip_id`) VALUES
(5, '2026-08-19', 'V17', 'Joshua Kawaling', 7.87, 0.66, 68.00, 0.00, 0.00, 'Auto-created from completed trip. Fuel liters are estimated from route distance and vehicle efficiency.', '2026-08-21 11:21:29', 'TRIP - 113'),
(6, '2026-08-19', 'V15', 'Carlos Reyes', 9.39, 1.17, 60.00, 0.00, 0.00, 'Auto-created from completed trip. Fuel liters are estimated from route distance and vehicle efficiency.', '2026-08-25 08:09:40', 'TRIP - 117'),
(7, '2026-08-25', 'V17', 'Joshua Kawaling', 7.87, 0.66, 60.00, 0.00, 0.00, 'Auto-created from completed trip. Fuel liters are estimated from route distance and vehicle efficiency.', '2026-08-25 11:38:52', 'TRIP-012');

-- --------------------------------------------------------

--
-- Table structure for table `trips`
--

CREATE TABLE `trips` (
  `id` int(11) NOT NULL,
  `trip_id` varchar(50) NOT NULL,
  `driver` varchar(150) NOT NULL,
  `vehicle` varchar(50) NOT NULL,
  `destination` varchar(255) NOT NULL,
  `trip_date` date NOT NULL,
  `departure` time NOT NULL,
  `arrival` time NOT NULL,
  `status` varchar(30) NOT NULL DEFAULT 'Scheduled',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `reservation_id` int(11) DEFAULT NULL,
  `actual_arrival` datetime DEFAULT NULL,
  `completed_at` datetime DEFAULT NULL,
  `arrived_at` datetime DEFAULT NULL,
  `arrival_lat` decimal(10,7) DEFAULT NULL,
  `arrival_lng` decimal(10,7) DEFAULT NULL,
  `arrival_distance_m` decimal(10,2) DEFAULT NULL,
  `cancellation_reason` varchar(255) DEFAULT NULL,
  `cancelled_at` datetime DEFAULT NULL,
  `returned_at` datetime DEFAULT NULL,
  `origin` varchar(255) NOT NULL DEFAULT 'Main Depot',
  `distance_km` decimal(10,2) DEFAULT 0.00,
  `estimated_minutes` int(11) DEFAULT 0,
  `estimated_arrival` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `trips`
--

INSERT INTO `trips` (`id`, `trip_id`, `driver`, `vehicle`, `destination`, `trip_date`, `departure`, `arrival`, `status`, `created_at`, `reservation_id`, `actual_arrival`, `completed_at`, `arrived_at`, `arrival_lat`, `arrival_lng`, `arrival_distance_m`, `cancellation_reason`, `cancelled_at`, `returned_at`, `origin`, `distance_km`, `estimated_minutes`, `estimated_arrival`) VALUES
(1, 'TRIP-002', 'Jenny Kim', 'V17', 'Manila', '2026-08-18', '17:16:00', '19:26:00', 'Completed', '2026-08-18 05:16:27', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Main Depot', 0.00, 0, NULL),
(6, 'TRIP - 006', 'Ana Cruz', 'V16', 'Manila', '2026-08-18', '09:07:00', '21:08:00', 'Completed', '2026-08-18 13:08:11', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Main Depot', 0.00, 0, NULL),
(7, 'TRIP-003', 'Joshua Kawaling', 'V17', 'Cubao', '2026-08-21', '15:01:00', '17:01:00', 'Completed', '2026-08-21 06:01:46', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Main Depot', 0.00, 0, NULL),
(8, 'TRIP - 005', 'Carlos Reyes', 'V15', 'Cubao', '2026-08-26', '15:29:00', '17:29:00', 'Completed', '2026-08-21 06:29:46', 13, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Main Depot', 0.00, 0, NULL),
(9, 'TRIP - 006', 'Juan Dela Cruz', 'V12', 'Manila', '2026-08-25', '17:35:00', '16:36:00', 'Cancelled', '2026-08-21 06:36:04', 15, NULL, NULL, NULL, NULL, NULL, NULL, 'Ayaw na', '2026-08-21 16:59:16', '2026-08-21 16:59:21', 'Main Depot', 0.00, 0, NULL),
(10, 'TRIP - 007', 'Carlos Reyes', 'V15', 'Caloocan', '2026-08-25', '06:36:00', '07:39:00', 'Cancelled', '2026-08-21 06:36:59', 11, NULL, NULL, NULL, NULL, NULL, NULL, 'SARADO DAW', '2026-08-21 16:58:30', '2026-08-21 16:58:36', 'Main Depot', 0.00, 0, NULL),
(12, 'TRIP - 009', 'KEN', 'V23', 'Manila', '2026-08-24', '10:19:00', '10:31:00', 'Completed', '2026-08-21 09:20:36', 16, '2026-08-21 17:21:27', '2026-08-21 17:21:27', '2026-08-21 17:21:12', NULL, NULL, NULL, NULL, NULL, NULL, 'Caloocan', 7.87, 12, '2026-08-24 10:31:00'),
(13, 'TRIP - 009', 'Carlos Reyes', 'V15', 'Cubao', '2026-08-19', '18:50:00', '19:52:00', 'Cancelled', '2026-08-21 09:50:25', 14, NULL, NULL, NULL, NULL, NULL, NULL, 'Sarado', '2026-08-21 17:51:22', '2026-08-21 17:51:27', 'Main Depot', 0.00, 0, NULL),
(14, 'TRIP - 110', 'Maria Garcia', 'V14', 'Cubao', '2026-08-19', '20:56:00', '21:11:00', 'Completed', '2026-08-21 09:56:56', 17, '2026-08-21 17:57:23', '2026-08-21 17:57:23', '2026-08-21 17:57:12', NULL, NULL, NULL, NULL, NULL, NULL, 'Manila', 9.39, 15, '2026-08-19 21:11:00'),
(15, 'TRIP - 111', 'Joshua Kawaling', 'V17', 'Manila', '2026-08-19', '07:59:00', '08:11:00', 'Completed', '2026-08-21 10:00:08', 18, '2026-08-21 18:00:31', '2026-08-21 18:00:31', '2026-08-21 18:00:24', NULL, NULL, NULL, NULL, NULL, NULL, 'Caloocan', 7.87, 12, '2026-08-19 08:11:00'),
(17, 'TRIP - 113', 'Joshua Kawaling', 'V17', 'Manila', '2026-08-19', '10:00:00', '10:12:00', 'Completed', '2026-08-21 11:19:37', 20, '2026-08-21 19:21:29', '2026-08-21 19:21:29', '2026-08-21 19:20:47', NULL, NULL, NULL, NULL, NULL, NULL, 'Caloocan', 7.87, 12, '2026-08-19 10:12:00'),
(18, 'TRIP - 114', 'KEN', 'V23', 'Caloocan', '2026-08-19', '11:24:00', '11:47:00', 'Cancelled', '2026-08-21 11:25:11', 21, NULL, NULL, NULL, NULL, NULL, NULL, 'Sarado yung shop', '2026-08-21 19:25:49', '2026-08-21 19:26:05', 'Makati CBD', 17.25, 23, '2026-08-19 11:47:00'),
(19, 'TRIP - 115', 'Juan Dela Cruz', 'V12', 'Cubao', '2026-08-19', '06:00:00', '07:00:00', 'Accident Reported', '2026-08-25 08:00:47', 23, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Caloocan', 13.92, 20, '2026-08-19 06:20:00'),
(20, 'TRIP - 116', 'Jonathan', 'V18', 'Caloocan', '2026-08-19', '06:06:00', '06:25:00', 'Accident Reported', '2026-08-25 08:06:44', 24, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Cubao', 13.29, 19, '2026-08-19 06:25:00'),
(21, 'TRIP - 117', 'Carlos Reyes', 'V15', 'Cubao', '2026-08-19', '07:08:00', '07:23:00', 'Completed', '2026-08-25 08:09:06', 25, '2026-08-25 16:09:40', '2026-08-25 16:09:40', '2026-08-25 16:09:25', NULL, NULL, NULL, NULL, NULL, NULL, 'Manila', 9.39, 15, '2026-08-19 07:23:00'),
(22, 'TRIP-011', 'KEN', 'V23', 'Caloocan', '2026-08-19', '10:11:00', '10:30:00', 'Arrived', '2026-08-25 11:11:37', 26, '2026-08-25 19:40:17', NULL, '2026-08-25 19:40:17', NULL, NULL, NULL, NULL, NULL, NULL, 'Cubao', 13.29, 19, '2026-08-19 10:30:00'),
(23, 'TRIP-012', 'Joshua Kawaling', 'V17', 'Manila', '2026-08-25', '09:37:00', '09:49:00', 'Completed', '2026-08-25 11:37:54', 27, '2026-08-25 19:38:52', '2026-08-25 19:38:52', '2026-08-25 19:38:39', NULL, NULL, NULL, NULL, NULL, NULL, 'Caloocan', 7.87, 12, '2026-08-25 09:49:00');

-- --------------------------------------------------------

--
-- Table structure for table `trip_incidents`
--

CREATE TABLE `trip_incidents` (
  `id` int(11) NOT NULL,
  `incident_id` varchar(50) NOT NULL,
  `trip_db_id` int(11) NOT NULL,
  `trip_id` varchar(50) NOT NULL,
  `vehicle_code` varchar(50) NOT NULL,
  `driver_name` varchar(100) NOT NULL,
  `incident_type` varchar(80) NOT NULL,
  `severity` varchar(30) NOT NULL,
  `location` varchar(255) DEFAULT '',
  `description` text DEFAULT NULL,
  `incident_time` datetime NOT NULL,
  `status` varchar(40) NOT NULL DEFAULT 'Reported',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `vehicles`
--

CREATE TABLE `vehicles` (
  `id` int(11) NOT NULL,
  `vehicle_code` varchar(50) NOT NULL,
  `plate_number` varchar(50) NOT NULL,
  `vehicle_type` varchar(100) NOT NULL,
  `driver_name` varchar(100) NOT NULL,
  `status` varchar(50) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `vehicles`
--

INSERT INTO `vehicles` (`id`, `vehicle_code`, `plate_number`, `vehicle_type`, `driver_name`, `status`) VALUES
(19, 'V23', 'hji213', 'CAR', 'KEN', 'On Trip'),
(20, 'V12', 'ABC1234', 'Car', 'Juan Dela Cruz', 'Maintenance'),
(21, 'V13', 'XYZ5678', 'Motorcycle', 'Pedro Santos', 'On Trip'),
(23, 'V15', 'GHI3456', 'L300', 'Carlos Reyes', 'Available'),
(26, 'V16', 'PLO231', 'Car', 'Ana Cruz', 'Available'),
(27, 'V17', 'LKO456', 'Car', 'Joshua Kawaling', 'Available'),
(28, 'V18', 'ASD564', 'Car', 'Jonathan', 'Available');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `accident_reports`
--
ALTER TABLE `accident_reports`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `fleet_routes`
--
ALTER TABLE `fleet_routes`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `maintenance_requests`
--
ALTER TABLE `maintenance_requests`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `maintenance_id` (`maintenance_id`);

--
-- Indexes for table `mobile_command_logs`
--
ALTER TABLE `mobile_command_logs`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `reservations`
--
ALTER TABLE `reservations`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `routes`
--
ALTER TABLE `routes`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `transport_costs`
--
ALTER TABLE `transport_costs`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `trips`
--
ALTER TABLE `trips`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `trip_incidents`
--
ALTER TABLE `trip_incidents`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `incident_id` (`incident_id`);

--
-- Indexes for table `vehicles`
--
ALTER TABLE `vehicles`
  ADD PRIMARY KEY (`id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `accident_reports`
--
ALTER TABLE `accident_reports`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `fleet_routes`
--
ALTER TABLE `fleet_routes`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `maintenance_requests`
--
ALTER TABLE `maintenance_requests`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `mobile_command_logs`
--
ALTER TABLE `mobile_command_logs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `reservations`
--
ALTER TABLE `reservations`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=28;

--
-- AUTO_INCREMENT for table `routes`
--
ALTER TABLE `routes`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `transport_costs`
--
ALTER TABLE `transport_costs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `trips`
--
ALTER TABLE `trips`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=24;

--
-- AUTO_INCREMENT for table `trip_incidents`
--
ALTER TABLE `trip_incidents`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `vehicles`
--
ALTER TABLE `vehicles`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=29;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
