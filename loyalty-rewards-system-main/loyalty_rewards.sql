-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Nov 30, 2026 at 02:12 PM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `loyalty_rewards`
--

-- --------------------------------------------------------

--
-- Table structure for table `audit_logs`
--

CREATE TABLE `audit_logs` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED DEFAULT NULL,
  `ip_address` varchar(45) NOT NULL,
  `attempted_code` varchar(64) DEFAULT NULL,
  `action` varchar(50) NOT NULL,
  `status` enum('success','failed','blocked','flagged') NOT NULL,
  `details` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `audit_logs`
--

INSERT INTO `audit_logs` (`id`, `user_id`, `ip_address`, `attempted_code`, `action`, `status`, `details`, `created_at`) VALUES
(1, 1, '::1', NULL, 'login', 'success', 'User signed in', '2026-11-30 06:57:58'),
(2, 1, '::1', NULL, 'create_batch', 'success', 'Created BATCH-20261130-55C77A (10 codes, 150 pts each)', '2026-11-30 07:04:27'),
(3, 1, '::1', NULL, 'export_batch_csv', 'success', 'Exported CSV for BATCH-20261130-55C77A', '2026-11-30 07:09:24'),
(4, 1, '::1', NULL, 'activate_batch', 'success', 'Activated batch #1', '2026-11-30 07:10:50'),
(5, 1, '::1', NULL, 'export_batch_csv', 'success', 'Exported CSV for BATCH-20261130-55C77A', '2026-11-30 07:10:57'),
(6, 2, '::1', NULL, 'login', 'success', 'User signed in', '2026-11-30 07:18:33'),
(7, 2, '::1', 'SPC-XXV7-KZVS-NUDF', 'claim_code', 'success', 'Credited 150 pts', '2026-11-30 07:20:23'),
(8, 2, '::1', 'SPC-XXV7-KZVS-NUDF', 'claim_code', 'failed', 'Duplicate redemption attempt', '2026-11-30 07:21:39');

-- --------------------------------------------------------

--
-- Table structure for table `batches`
--

CREATE TABLE `batches` (
  `id` int(10) UNSIGNED NOT NULL,
  `batch_code` varchar(40) NOT NULL,
  `product_name` varchar(150) NOT NULL,
  `quantity` int(10) UNSIGNED NOT NULL,
  `points_value` int(10) UNSIGNED NOT NULL,
  `status` enum('draft','active','revoked') NOT NULL DEFAULT 'draft',
  `expires_at` datetime DEFAULT NULL,
  `created_by` int(10) UNSIGNED NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `batches`
--

INSERT INTO `batches` (`id`, `batch_code`, `product_name`, `quantity`, `points_value`, `status`, `expires_at`, `created_by`, `created_at`) VALUES
(1, 'BATCH-20261130-55C77A', 'Organic Spice Box', 10, 150, 'active', NULL, 1, '2026-11-30 07:04:27');

-- --------------------------------------------------------

--
-- Table structure for table `point_transactions`
--

CREATE TABLE `point_transactions` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `type` enum('earn','spend','refund') NOT NULL,
  `points` int(11) NOT NULL,
  `reference_code` varchar(64) DEFAULT NULL,
  `description` varchar(255) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `point_transactions`
--

INSERT INTO `point_transactions` (`id`, `user_id`, `type`, `points`, `reference_code`, `description`, `created_at`) VALUES
(1, 2, 'earn', 150, 'SPC-XXV7-KZVS-NUDF', 'Box claimed: Organic Spice Box', '2026-11-30 07:20:23');

-- --------------------------------------------------------

--
-- Table structure for table `product_codes`
--

CREATE TABLE `product_codes` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `batch_id` int(10) UNSIGNED NOT NULL,
  `code` varchar(32) NOT NULL,
  `status` enum('unused','redeemed','revoked') NOT NULL DEFAULT 'unused',
  `redeemed_by` int(10) UNSIGNED DEFAULT NULL,
  `redeemed_at` datetime DEFAULT NULL,
  `redeemed_ip` varchar(45) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `product_codes`
--

INSERT INTO `product_codes` (`id`, `batch_id`, `code`, `status`, `redeemed_by`, `redeemed_at`, `redeemed_ip`, `created_at`) VALUES
(1, 1, 'SPC-XXV7-KZVS-NUDF', 'redeemed', 2, '2026-11-30 12:50:23', '::1', '2026-11-30 07:04:27'),
(2, 1, 'SPC-NV9M-F9HJ-FHGG', 'unused', NULL, NULL, NULL, '2026-11-30 07:04:27'),
(3, 1, 'SPC-VXAR-7JL9-2D5X', 'unused', NULL, NULL, NULL, '2026-11-30 07:04:27'),
(4, 1, 'SPC-8JLT-BBZ5-7R45', 'unused', NULL, NULL, NULL, '2026-11-30 07:04:27'),
(5, 1, 'SPC-ALRF-4SGX-CWNS', 'unused', NULL, NULL, NULL, '2026-11-30 07:04:27'),
(6, 1, 'SPC-G3XT-NQBB-TTGM', 'unused', NULL, NULL, NULL, '2026-11-30 07:04:27'),
(7, 1, 'SPC-7JA3-CYZ7-T5MN', 'unused', NULL, NULL, NULL, '2026-11-30 07:04:27'),
(8, 1, 'SPC-4AZ3-XSP5-K2WD', 'unused', NULL, NULL, NULL, '2026-11-30 07:04:27'),
(9, 1, 'SPC-ETNY-G6W4-8HR3', 'unused', NULL, NULL, NULL, '2026-11-30 07:04:27'),
(10, 1, 'SPC-EFL5-XK4C-F5H5', 'unused', NULL, NULL, NULL, '2026-11-30 07:04:27');

-- --------------------------------------------------------

--
-- Table structure for table `redemptions`
--

CREATE TABLE `redemptions` (
  `id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `reward_id` int(10) UNSIGNED NOT NULL,
  `points_spent` int(10) UNSIGNED NOT NULL,
  `status` enum('pending','approved','fulfilled','rejected') NOT NULL DEFAULT 'pending',
  `voucher_code` varchar(64) DEFAULT NULL,
  `admin_note` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `rewards`
--

CREATE TABLE `rewards` (
  `id` int(10) UNSIGNED NOT NULL,
  `title` varchar(150) NOT NULL,
  `description` text NOT NULL,
  `points_cost` int(10) UNSIGNED NOT NULL,
  `stock_qty` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `rewards`
--

INSERT INTO `rewards` (`id`, `title`, `description`, `points_cost`, `stock_qty`, `is_active`, `created_at`) VALUES
(1, 'Rs. 100 Cashback Voucher', 'Instant Rs. 100 discount voucher valid on your next retail pack.', 200, 100, 1, '2026-11-29 15:04:01'),
(2, 'Free Standard Product Box', 'Redeem for one complimentary standard factory-sealed box delivered to your address.', 500, 50, 1, '2026-11-29 15:04:01'),
(3, 'Factory VIP Gift Hamper', 'Limited edition assorted family gift box with bonus merchandise.', 1200, 20, 1, '2026-11-29 15:04:01');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(10) UNSIGNED NOT NULL,
  `name` varchar(100) NOT NULL,
  `email` varchar(150) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `role` enum('customer','admin') NOT NULL DEFAULT 'customer',
  `points_balance` int(11) NOT NULL DEFAULT 0,
  `is_flagged` tinyint(1) NOT NULL DEFAULT 0,
  `flag_reason` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `name`, `email`, `password_hash`, `role`, `points_balance`, `is_flagged`, `flag_reason`, `created_at`) VALUES
(1, 'Factory Owner', 'admin@factory.local', '$2y$10$S6cWbPUiWKHlgeqR6ERzfOqtB93395bdKCmKTq4vJ8ObmKO3TKgD.', 'admin', 0, 0, NULL, '2026-11-30 06:51:51'),
(2, 'Demo Customer', 'customer@example.com', '$2y$10$r22q2cDZVNSW1Czi70B2MOfF2z08y4nra3CgWcTwGHxYdhKEzHXta', 'customer', 150, 0, NULL, '2026-11-30 06:51:51');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `audit_logs`
--
ALTER TABLE `audit_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_audit_rate_ip` (`ip_address`,`action`,`status`,`created_at`),
  ADD KEY `idx_audit_rate_user` (`user_id`,`action`,`status`,`created_at`);

--
-- Indexes for table `batches`
--
ALTER TABLE `batches`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_batches_code` (`batch_code`),
  ADD KEY `fk_batches_creator` (`created_by`);

--
-- Indexes for table `point_transactions`
--
ALTER TABLE `point_transactions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_pt_user_date` (`user_id`,`created_at`);

--
-- Indexes for table `product_codes`
--
ALTER TABLE `product_codes`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_product_codes_code` (`code`),
  ADD KEY `idx_product_codes_batch_status` (`batch_id`,`status`),
  ADD KEY `fk_codes_user` (`redeemed_by`);

--
-- Indexes for table `redemptions`
--
ALTER TABLE `redemptions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_redemptions_user` (`user_id`,`created_at`),
  ADD KEY `fk_redemptions_reward` (`reward_id`);

--
-- Indexes for table `rewards`
--
ALTER TABLE `rewards`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_users_email` (`email`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `audit_logs`
--
ALTER TABLE `audit_logs`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=32;

--
-- AUTO_INCREMENT for table `batches`
--
ALTER TABLE `batches`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `point_transactions`
--
ALTER TABLE `point_transactions`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=13;

--
-- AUTO_INCREMENT for table `product_codes`
--
ALTER TABLE `product_codes`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=27;

--
-- AUTO_INCREMENT for table `redemptions`
--
ALTER TABLE `redemptions`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `rewards`
--
ALTER TABLE `rewards`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `audit_logs`
--
ALTER TABLE `audit_logs`
  ADD CONSTRAINT `fk_audit_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `batches`
--
ALTER TABLE `batches`
  ADD CONSTRAINT `fk_batches_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`);

--
-- Constraints for table `point_transactions`
--
ALTER TABLE `point_transactions`
  ADD CONSTRAINT `fk_pt_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`);

--
-- Constraints for table `product_codes`
--
ALTER TABLE `product_codes`
  ADD CONSTRAINT `fk_codes_batch` FOREIGN KEY (`batch_id`) REFERENCES `batches` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_codes_user` FOREIGN KEY (`redeemed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `redemptions`
--
ALTER TABLE `redemptions`
  ADD CONSTRAINT `fk_redemptions_reward` FOREIGN KEY (`reward_id`) REFERENCES `rewards` (`id`),
  ADD CONSTRAINT `fk_redemptions_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
