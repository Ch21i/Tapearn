-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Apr 20, 2025 at 04:53 PM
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
-- Database: `spinearn_db`
--

-- --------------------------------------------------------

--
-- Table structure for table `activity_log`
--

CREATE TABLE `activity_log` (
  `log_id` bigint(20) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `activity_type` varchar(50) NOT NULL COMMENT 'e.g., login, register, spin_win, spin_lose, slots_win, slots_lose, scratch_win, scratch_lose, daily_bonus, redeem_request, redeem_complete, refer_signup, refer_bonus',
  `description` varchar(255) DEFAULT NULL,
  `points_change` int(11) DEFAULT NULL COMMENT 'Positive for gains, negative for costs/losses',
  `details` text DEFAULT NULL COMMENT 'Optional JSON or text for extra info (e.g., winning symbols)',
  `timestamp` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `activity_log`
--

INSERT INTO `activity_log` (`log_id`, `user_id`, `activity_type`, `description`, `points_change`, `details`, `timestamp`) VALUES
(1, 1, 'register', 'Account created successfully.', NULL, NULL, '2025-04-14 19:33:52'),
(2, 1, 'login', 'Logged in successfully.', NULL, NULL, '2025-04-14 19:34:12'),
(3, 1, 'login', 'Logged in successfully.', NULL, NULL, '2025-04-14 19:35:29'),
(4, 1, 'spin_win', 'Won 15 points from the spin wheel.', 15, NULL, '2025-04-14 19:35:55'),
(5, 1, 'spin_win', 'Won 25 points from the spin wheel.', 25, NULL, '2025-04-14 19:36:16'),
(6, 1, 'scratch_win', 'Won 25 points from a scratch card.', 25, NULL, '2025-04-14 19:36:45'),
(7, 1, 'scratch_win', 'Won 5 points from a scratch card.', 5, NULL, '2025-04-14 19:36:51'),
(8, 1, 'scratch_lose', 'Received no prize from a scratch card.', 0, NULL, '2025-04-14 19:36:57'),
(9, 1, 'login', 'Logged in successfully.', NULL, NULL, '2025-04-14 19:44:13'),
(10, 1, 'slots_lose', 'No win from slots (🍋🍊７).', 0, '{\"reels\":[\"\\ud83c\\udf4b\",\"\\ud83c\\udf4a\",\"\\uff17\"]}', '2025-04-14 19:44:19'),
(11, 1, 'slots_lose', 'No win from slots (🍋７🔔).', 0, '{\"reels\":[\"\\ud83c\\udf4b\",\"\\uff17\",\"\\ud83d\\udd14\"]}', '2025-04-14 19:44:28'),
(12, 1, 'slots_lose', 'No win from slots (🍋🍉🍒).', 0, '{\"reels\":[\"\\ud83c\\udf4b\",\"\\ud83c\\udf49\",\"\\ud83c\\udf52\"]}', '2025-04-14 19:44:38'),
(13, 1, 'daily_bonus', 'Claimed 50 points daily bonus.', 50, NULL, '2025-04-14 19:44:50'),
(14, 1, 'spin_win', 'Won 25 points from the spin wheel.', 25, NULL, '2025-04-14 19:45:57'),
(15, 1, 'spin_win', 'Won 25 points from the spin wheel.', 25, NULL, '2025-04-14 19:46:04'),
(16, 1, 'spin_win', 'Won 50 points from the spin wheel.', 50, NULL, '2025-04-14 19:46:10'),
(17, 1, 'slots_lose', 'No win from slots (🔔🍊🍒).', 0, '{\"reels\":[\"\\ud83d\\udd14\",\"\\ud83c\\udf4a\",\"\\ud83c\\udf52\"]}', '2025-04-14 19:46:20'),
(18, 1, 'slots_lose', 'No win from slots (７🍉🍒).', 0, '{\"reels\":[\"\\uff17\",\"\\ud83c\\udf49\",\"\\ud83c\\udf52\"]}', '2025-04-14 19:46:25'),
(19, 1, 'slots_lose', 'No win from slots (🍉🍉🍋).', 0, '{\"reels\":[\"\\ud83c\\udf49\",\"\\ud83c\\udf49\",\"\\ud83c\\udf4b\"]}', '2025-04-14 19:46:30'),
(20, 1, 'slots_win', 'Won 5 points from slots (🔔🍒🍒).', 5, '{\"reels\":[\"\\ud83d\\udd14\",\"\\ud83c\\udf52\",\"\\ud83c\\udf52\"]}', '2025-04-14 19:46:35'),
(21, 1, 'slots_lose', 'No win from slots (⭐７🍒).', 0, '{\"reels\":[\"\\u2b50\",\"\\uff17\",\"\\ud83c\\udf52\"]}', '2025-04-14 19:46:40'),
(22, 1, 'slots_win', 'Won 2 points from slots (🍒🍊⭐).', 2, '{\"reels\":[\"\\ud83c\\udf52\",\"\\ud83c\\udf4a\",\"\\u2b50\"]}', '2025-04-14 19:46:45'),
(23, 1, 'slots_lose', 'No win from slots (🔔🍒🍊).', 0, '{\"reels\":[\"\\ud83d\\udd14\",\"\\ud83c\\udf52\",\"\\ud83c\\udf4a\"]}', '2025-04-14 19:46:50'),
(24, 1, 'redeem_request', 'Requested withdrawal of 100 points via paypal.', -100, '{\"withdrawal_id\":\"1\"}', '2025-04-14 19:47:38'),
(25, 1, 'logout', 'Logged out.', NULL, NULL, '2025-04-14 19:48:37'),
(26, 1, 'login', 'Logged in successfully.', NULL, NULL, '2025-04-14 19:48:47');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `user_id` int(10) UNSIGNED NOT NULL,
  `username` varchar(50) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `points` bigint(20) NOT NULL DEFAULT 100 COMMENT 'Start with some points',
  `spins_left` int(11) NOT NULL DEFAULT 5 COMMENT 'Daily spins',
  `slot_tokens` int(11) NOT NULL DEFAULT 10 COMMENT 'Tokens for slots',
  `scratch_cards_left` int(11) NOT NULL DEFAULT 3 COMMENT 'Daily scratch cards',
  `last_daily_bonus_claim` date DEFAULT NULL,
  `last_reset_time` timestamp NULL DEFAULT current_timestamp() COMMENT 'Timestamp for daily reset checks',
  `referral_code` varchar(10) NOT NULL,
  `referred_by` int(10) UNSIGNED DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `last_login_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`user_id`, `username`, `password_hash`, `points`, `spins_left`, `slot_tokens`, `scratch_cards_left`, `last_daily_bonus_claim`, `last_reset_time`, `referral_code`, `referred_by`, `created_at`, `last_login_at`) VALUES
(1, 'saiyedkhan', '$2y$10$BEf9FnoWce20Ehc/fyEaF.qoqxcwpJL8yY6dqGbBHoYF.1IPTaO8O', 227, 0, 0, 0, '2025-04-14', '2025-04-14 19:33:52', '31ec1ad9', NULL, '2025-04-14 19:33:52', '2025-04-14 19:48:47');

--
-- Triggers `users`
--
DELIMITER $$
CREATE TRIGGER `before_user_insert` BEFORE INSERT ON `users` FOR EACH ROW BEGIN
  SET NEW.referral_code = SUBSTRING(MD5(RAND()), 1, 8); -- Generate an 8-char random code
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `withdrawals`
--

CREATE TABLE `withdrawals` (
  `withdrawal_id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `amount_points` int(11) NOT NULL,
  `method` varchar(50) NOT NULL COMMENT 'e.g., PayPal, Bank, Voucher',
  `details` text NOT NULL COMMENT 'e.g., email address, bank info (encrypt recommended)',
  `status` enum('pending','processing','completed','rejected','cancelled') NOT NULL DEFAULT 'pending',
  `requested_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `processed_at` timestamp NULL DEFAULT NULL,
  `admin_notes` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `withdrawals`
--

INSERT INTO `withdrawals` (`withdrawal_id`, `user_id`, `amount_points`, `method`, `details`, `status`, `requested_at`, `processed_at`, `admin_notes`) VALUES
(1, 1, 100, 'paypal', 'saiyedkhan207@gmail.com', 'pending', '2025-04-14 19:47:38', NULL, NULL);

--
-- Indexes for dumped tables
--

--
-- Indexes for table `activity_log`
--
ALTER TABLE `activity_log`
  ADD PRIMARY KEY (`log_id`),
  ADD KEY `fk_activity_log_user` (`user_id`),
  ADD KEY `idx_activity_log_timestamp` (`timestamp`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`user_id`),
  ADD UNIQUE KEY `username_UNIQUE` (`username`),
  ADD UNIQUE KEY `referral_code_UNIQUE` (`referral_code`),
  ADD KEY `fk_users_referred_by` (`referred_by`);

--
-- Indexes for table `withdrawals`
--
ALTER TABLE `withdrawals`
  ADD PRIMARY KEY (`withdrawal_id`),
  ADD KEY `fk_withdrawals_user` (`user_id`),
  ADD KEY `idx_withdrawals_status` (`status`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `activity_log`
--
ALTER TABLE `activity_log`
  MODIFY `log_id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=27;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `user_id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `withdrawals`
--
ALTER TABLE `withdrawals`
  MODIFY `withdrawal_id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `activity_log`
--
ALTER TABLE `activity_log`
  ADD CONSTRAINT `fk_activity_log_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `users`
--
ALTER TABLE `users`
  ADD CONSTRAINT `fk_users_referred_by` FOREIGN KEY (`referred_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `withdrawals`
--
ALTER TABLE `withdrawals`
  ADD CONSTRAINT `fk_withdrawals_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE ON UPDATE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
