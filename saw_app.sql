-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Waktu pembuatan: 13 Nov 2025 pada 05.24
-- Versi server: 10.4.32-MariaDB
-- Versi PHP: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `saw_app`
--

-- --------------------------------------------------------

--
-- Struktur dari tabel `attendance`
--

CREATE TABLE `attendance` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `tanggal` date NOT NULL,
  `checkin_time` datetime DEFAULT NULL,
  `checkin_lat` decimal(10,7) DEFAULT NULL,
  `checkin_lng` decimal(10,7) DEFAULT NULL,
  `checkin_status` enum('ONTIME','LATE','ALPA','NA') DEFAULT 'NA',
  `checkout_time` datetime DEFAULT NULL,
  `checkout_lat` decimal(10,7) DEFAULT NULL,
  `checkout_lng` decimal(10,7) DEFAULT NULL,
  `checkout_status` enum('OK','FORGOT','NA') DEFAULT 'NA',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `attendance`
--

INSERT INTO `attendance` (`id`, `user_id`, `tanggal`, `checkin_time`, `checkin_lat`, `checkin_lng`, `checkin_status`, `checkout_time`, `checkout_lat`, `checkout_lng`, `checkout_status`, `created_at`, `updated_at`) VALUES
(1, 2, '2025-11-13', '2025-11-13 03:13:37', -6.1335411, 106.7293611, 'ONTIME', '2025-11-13 04:13:47', -6.1335411, 106.7293611, 'OK', '2025-11-13 04:13:37', '2025-11-13 04:13:47');

-- --------------------------------------------------------

--
-- Struktur dari tabel `criteria`
--

CREATE TABLE `criteria` (
  `id` int(11) NOT NULL,
  `code` varchar(20) NOT NULL,
  `name` varchar(100) NOT NULL,
  `type` enum('benefit','cost') NOT NULL,
  `source` enum('supervisor','auto') NOT NULL,
  `weight` decimal(8,4) NOT NULL DEFAULT 0.0000,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `criteria`
--

INSERT INTO `criteria` (`id`, `code`, `name`, `type`, `source`, `weight`, `is_active`, `created_at`) VALUES
(1, 'DIS', 'Disiplin', 'benefit', 'supervisor', 0.1500, 1, '2025-11-13 01:54:30'),
(2, 'TJP', 'Tanggung Jawab', 'benefit', 'supervisor', 0.1500, 1, '2025-11-13 01:54:30'),
(3, 'PRD', 'Produktivitas', 'benefit', 'supervisor', 0.1500, 1, '2025-11-13 01:54:30'),
(4, 'KJS', 'Kerjasama', 'benefit', 'supervisor', 0.1500, 1, '2025-11-13 01:54:30'),
(5, 'SOP', 'Kepatuhan SOP', 'benefit', 'supervisor', 0.1500, 1, '2025-11-13 01:54:30'),
(6, 'KHD', 'Kehadiran (hari hadir)', 'benefit', 'auto', 0.1500, 1, '2025-11-13 01:54:30'),
(7, 'TLT', 'Keterlambatan (hari telat)', 'cost', 'auto', 0.0500, 1, '2025-11-13 01:54:30'),
(8, 'LBR', 'Lembur (jam)', 'benefit', 'auto', 0.0500, 1, '2025-11-13 01:54:30');

-- --------------------------------------------------------

--
-- Struktur dari tabel `leave_requests`
--

CREATE TABLE `leave_requests` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `type` enum('SAKIT','CUTI','LAINNYA') NOT NULL,
  `start_date` date NOT NULL,
  `end_date` date NOT NULL,
  `status` enum('PENDING','APPROVED','REJECTED') NOT NULL DEFAULT 'PENDING',
  `approved_by` int(11) DEFAULT NULL,
  `approved_at` datetime DEFAULT NULL,
  `notes` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Struktur dari tabel `overtime_requests`
--

CREATE TABLE `overtime_requests` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `start_time` datetime NOT NULL,
  `end_time` datetime NOT NULL,
  `status` enum('PENDING','APPROVED','REJECTED') NOT NULL DEFAULT 'PENDING',
  `approved_by` int(11) DEFAULT NULL,
  `approved_at` datetime DEFAULT NULL,
  `reason` varchar(255) DEFAULT NULL,
  `total_hours` decimal(6,2) DEFAULT 0.00,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `overtime_requests`
--

INSERT INTO `overtime_requests` (`id`, `user_id`, `start_time`, `end_time`, `status`, `approved_by`, `approved_at`, `reason`, `total_hours`, `created_at`) VALUES
(1, 2, '2025-11-14 02:43:00', '2025-11-17 06:43:00', 'APPROVED', 4, '2025-11-13 02:44:15', 'mau jalan kelaur kota', 76.00, '2025-11-13 02:43:56'),
(2, 2, '2025-11-15 05:00:00', '2025-11-13 02:57:00', 'APPROVED', 4, '2025-11-13 02:57:40', 'eeee', 0.00, '2025-11-13 02:57:34'),
(3, 2, '2025-11-21 02:58:00', '2025-11-21 02:58:00', 'APPROVED', 4, '2025-11-13 03:00:38', 'getgeg', 0.00, '2025-11-13 02:58:34'),
(4, 2, '2025-11-14 03:04:00', '2025-11-15 03:04:00', 'APPROVED', 4, '2025-11-13 03:11:24', 'eeee', 24.00, '2025-11-13 03:04:33'),
(5, 2, '2025-11-14 03:07:00', '2025-11-28 03:07:00', 'APPROVED', 4, '2025-11-13 03:11:22', 'mau jalan kelaur kota', 336.00, '2025-11-13 03:07:18'),
(6, 2, '2025-11-14 03:11:00', '2025-11-28 03:11:00', 'APPROVED', 4, '2025-11-13 03:24:19', 'eeee', 336.00, '2025-11-13 03:11:58'),
(7, 2, '2025-11-14 03:13:00', '2025-11-19 03:13:00', 'APPROVED', 4, '2025-11-13 03:24:19', 'mau jalan kelaur kota', 120.00, '2025-11-13 03:13:43'),
(8, 2, '2025-11-14 03:16:00', '2025-11-29 03:16:00', 'REJECTED', 4, '2025-11-13 03:24:18', 'mau jalan kelaur kota', 0.00, '2025-11-13 03:16:06'),
(9, 2, '2025-11-14 03:16:00', '2025-11-29 03:16:00', 'APPROVED', 4, '2025-11-13 03:24:17', 'mau jalan kelaur kota', 360.00, '2025-11-13 03:16:21'),
(10, 2, '2025-11-15 03:21:00', '2025-11-27 03:21:00', 'APPROVED', 4, '2025-11-13 03:24:15', 'mau jalan kelaur kota', 288.00, '2025-11-13 03:21:30'),
(11, 2, '2025-11-14 03:35:00', '2025-11-19 03:35:00', 'REJECTED', 4, '2025-11-13 03:54:28', 'mau jalan kelaur kota', 0.00, '2025-11-13 03:35:17'),
(12, 2, '2025-11-14 03:37:00', '2025-11-19 03:37:00', 'APPROVED', 4, '2025-11-13 03:41:09', 'eeee', 106.62, '2025-11-13 03:37:39'),
(13, 2, '2025-11-21 04:56:00', '2025-11-22 04:57:00', 'REJECTED', 4, '2025-11-13 04:58:23', 'dur nikah', 0.00, '2025-11-13 04:57:22');

-- --------------------------------------------------------

--
-- Struktur dari tabel `rating_scale`
--

CREATE TABLE `rating_scale` (
  `id` int(11) NOT NULL,
  `label` varchar(50) NOT NULL,
  `score` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `rating_scale`
--

INSERT INTO `rating_scale` (`id`, `label`, `score`) VALUES
(1, 'Sangat Baik', 50),
(2, 'Baik', 40),
(3, 'Cukup', 30),
(4, 'Kurang', 20),
(5, 'Gagal', 10);

-- --------------------------------------------------------

--
-- Struktur dari tabel `saw_results`
--

CREATE TABLE `saw_results` (
  `id` int(11) NOT NULL,
  `period` char(7) NOT NULL,
  `employee_id` int(11) NOT NULL,
  `score` decimal(12,6) NOT NULL,
  `rank` int(11) NOT NULL,
  `is_best` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `saw_results`
--

INSERT INTO `saw_results` (`id`, `period`, `employee_id`, `score`, `rank`, `is_best`, `created_at`) VALUES
(10, '2025-11', 2, 0.869048, 1, 1, '2025-11-13 05:03:17'),
(11, '2025-11', 6, 0.735000, 2, 0, '2025-11-13 05:03:17');

-- --------------------------------------------------------

--
-- Struktur dari tabel `settings`
--

CREATE TABLE `settings` (
  `id` int(11) NOT NULL,
  `office_lat` decimal(10,7) DEFAULT NULL,
  `office_lng` decimal(10,7) DEFAULT NULL,
  `attendance_radius_m` int(11) DEFAULT 100,
  `jam_masuk` time DEFAULT '08:00:00',
  `jam_pulang` time DEFAULT '17:00:00',
  `batas_telat_menit` int(11) DEFAULT 15,
  `min_remaining_minutes_for_checkin` int(11) DEFAULT 240,
  `lembur_min_jam` decimal(5,2) DEFAULT 1.00,
  `lembur_bobot_per_jam` decimal(8,4) DEFAULT 0.0000,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `settings`
--

INSERT INTO `settings` (`id`, `office_lat`, `office_lng`, `attendance_radius_m`, `jam_masuk`, `jam_pulang`, `batas_telat_menit`, `min_remaining_minutes_for_checkin`, `lembur_min_jam`, `lembur_bobot_per_jam`, `created_at`, `updated_at`) VALUES
(1, -6.2259200, 106.8302336, 170, '04:00:00', '09:00:00', 15, 240, 1.00, 0.0000, '2025-11-13 01:54:30', '2025-11-13 04:24:00');

-- --------------------------------------------------------

--
-- Struktur dari tabel `supervisor_ratings`
--

CREATE TABLE `supervisor_ratings` (
  `id` int(11) NOT NULL,
  `period` char(7) NOT NULL,
  `employee_id` int(11) NOT NULL,
  `supervisor_id` int(11) NOT NULL,
  `criterion_id` int(11) NOT NULL,
  `score` int(11) NOT NULL,
  `notes` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `supervisor_ratings`
--

INSERT INTO `supervisor_ratings` (`id`, `period`, `employee_id`, `supervisor_id`, `criterion_id`, `score`, `notes`, `created_at`) VALUES
(1, '2025-11', 2, 4, 1, 50, NULL, '2025-11-13 02:31:29'),
(2, '2025-11', 2, 4, 2, 30, NULL, '2025-11-13 02:31:29'),
(3, '2025-11', 2, 4, 3, 30, NULL, '2025-11-13 02:31:29'),
(4, '2025-11', 2, 4, 4, 30, NULL, '2025-11-13 02:31:29'),
(5, '2025-11', 2, 4, 5, 40, NULL, '2025-11-13 02:31:29'),
(6, '2025-11', 6, 4, 1, 40, NULL, '2025-11-13 05:02:23'),
(7, '2025-11', 6, 4, 2, 20, NULL, '2025-11-13 05:02:24'),
(8, '2025-11', 6, 4, 3, 20, NULL, '2025-11-13 05:02:24'),
(9, '2025-11', 6, 4, 4, 20, NULL, '2025-11-13 05:02:24'),
(10, '2025-11', 6, 4, 5, 40, NULL, '2025-11-13 05:02:24'),
(11, '2025-11', 6, 4, 1, 50, NULL, '2025-11-13 05:03:06'),
(12, '2025-11', 6, 4, 2, 50, NULL, '2025-11-13 05:03:06'),
(13, '2025-11', 6, 4, 3, 50, NULL, '2025-11-13 05:03:06'),
(14, '2025-11', 6, 4, 4, 50, NULL, '2025-11-13 05:03:06'),
(15, '2025-11', 6, 4, 5, 50, NULL, '2025-11-13 05:03:06');

-- --------------------------------------------------------

--
-- Struktur dari tabel `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `role` enum('admin','supervisor','karyawan') NOT NULL,
  `jobdesk` varchar(255) DEFAULT NULL,
  `phone` varchar(30) DEFAULT NULL,
  `password_hash` varchar(255) NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `users`
--

INSERT INTO `users` (`id`, `name`, `role`, `jobdesk`, `phone`, `password_hash`, `is_active`, `created_at`) VALUES
(1, 'admin', 'admin', 'tugas', '6289694801197', '$2y$10$Ew1BR7FhjFFApzQ9PxFpeuuhWAZfoLp.uUyBXVnZKZJozi6aICQga', 1, '2025-11-13 01:56:06'),
(2, 'Basilius Mario Vikranta Rahanubun', 'karyawan', 'Ikan', '62882019728202', '$2y$10$kQYfHC376ztoLXaW57Vh6usDZ.fTbbf2OptplC9ie4Mb0aMTSJS4i', 1, '2025-11-13 02:23:43'),
(4, 'mario', 'supervisor', 'Bos', '6282248139051', '$2y$10$W4ye9m7QYGRGtUTtE/y2aufV2dZ2fXMXXWjwdYrM9tYqvNjy/e2fW', 1, '2025-11-13 02:25:33'),
(6, 'Ficky', 'karyawan', 'Ikan', '628124894881', '$2y$10$KbE6uJx6dmlVvpCuiE5IWOTGneMq/uyqyKM2iSuOUZgCBtezx6/OW', 1, '2025-11-13 05:00:20');

--
-- Indexes for dumped tables
--

--
-- Indeks untuk tabel `attendance`
--
ALTER TABLE `attendance`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_user_tanggal` (`user_id`,`tanggal`);

--
-- Indeks untuk tabel `criteria`
--
ALTER TABLE `criteria`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `idx_criteria_code` (`code`);

--
-- Indeks untuk tabel `leave_requests`
--
ALTER TABLE `leave_requests`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_lv_user` (`user_id`),
  ADD KEY `fk_lv_approver` (`approved_by`);

--
-- Indeks untuk tabel `overtime_requests`
--
ALTER TABLE `overtime_requests`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_ov_approver` (`approved_by`),
  ADD KEY `idx_ov_user_status` (`user_id`,`status`);

--
-- Indeks untuk tabel `rating_scale`
--
ALTER TABLE `rating_scale`
  ADD PRIMARY KEY (`id`);

--
-- Indeks untuk tabel `saw_results`
--
ALTER TABLE `saw_results`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_saw_period_employee` (`period`,`employee_id`),
  ADD KEY `fk_saw_user` (`employee_id`),
  ADD KEY `idx_saw_period_rank` (`period`,`rank`);

--
-- Indeks untuk tabel `settings`
--
ALTER TABLE `settings`
  ADD PRIMARY KEY (`id`);

--
-- Indeks untuk tabel `supervisor_ratings`
--
ALTER TABLE `supervisor_ratings`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_sr_employee` (`employee_id`),
  ADD KEY `fk_sr_supervisor` (`supervisor_id`),
  ADD KEY `fk_sr_criterion` (`criterion_id`),
  ADD KEY `idx_sr_period_employee` (`period`,`employee_id`);

--
-- Indeks untuk tabel `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `idx_users_phone` (`phone`),
  ADD KEY `idx_users_role` (`role`);

--
-- AUTO_INCREMENT untuk tabel yang dibuang
--

--
-- AUTO_INCREMENT untuk tabel `attendance`
--
ALTER TABLE `attendance`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT untuk tabel `criteria`
--
ALTER TABLE `criteria`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT untuk tabel `leave_requests`
--
ALTER TABLE `leave_requests`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT untuk tabel `overtime_requests`
--
ALTER TABLE `overtime_requests`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=14;

--
-- AUTO_INCREMENT untuk tabel `rating_scale`
--
ALTER TABLE `rating_scale`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT untuk tabel `saw_results`
--
ALTER TABLE `saw_results`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=12;

--
-- AUTO_INCREMENT untuk tabel `settings`
--
ALTER TABLE `settings`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT untuk tabel `supervisor_ratings`
--
ALTER TABLE `supervisor_ratings`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=16;

--
-- AUTO_INCREMENT untuk tabel `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- Ketidakleluasaan untuk tabel pelimpahan (Dumped Tables)
--

--
-- Ketidakleluasaan untuk tabel `attendance`
--
ALTER TABLE `attendance`
  ADD CONSTRAINT `fk_att_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`);

--
-- Ketidakleluasaan untuk tabel `leave_requests`
--
ALTER TABLE `leave_requests`
  ADD CONSTRAINT `fk_lv_approver` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `fk_lv_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`);

--
-- Ketidakleluasaan untuk tabel `overtime_requests`
--
ALTER TABLE `overtime_requests`
  ADD CONSTRAINT `fk_ov_approver` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `fk_ov_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`);

--
-- Ketidakleluasaan untuk tabel `saw_results`
--
ALTER TABLE `saw_results`
  ADD CONSTRAINT `fk_saw_user` FOREIGN KEY (`employee_id`) REFERENCES `users` (`id`);

--
-- Ketidakleluasaan untuk tabel `supervisor_ratings`
--
ALTER TABLE `supervisor_ratings`
  ADD CONSTRAINT `fk_sr_criterion` FOREIGN KEY (`criterion_id`) REFERENCES `criteria` (`id`),
  ADD CONSTRAINT `fk_sr_employee` FOREIGN KEY (`employee_id`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `fk_sr_supervisor` FOREIGN KEY (`supervisor_id`) REFERENCES `users` (`id`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
