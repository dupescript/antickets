-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 07, 2026 at 08:54 AM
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
-- Database: `user`
--

-- --------------------------------------------------------

--
-- Table structure for table `attendees`
--

CREATE TABLE `attendees` (
  `id` int(11) NOT NULL,
  `event_id` int(11) NOT NULL,
  `name` varchar(255) NOT NULL,
  `email` varchar(255) NOT NULL,
  `ticket_type` varchar(100) NOT NULL,
  `ticket_no` varchar(100) NOT NULL,
  `status` varchar(50) DEFAULT 'UNUSED'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `attendees`
--

INSERT INTO `attendees` (`id`, `event_id`, `name`, `email`, `ticket_type`, `ticket_no`, `status`) VALUES
(1, 2, 'fafasf', 'zhaun@gmail.com', 'SVIP, 101', 'ANT-5976', 'UNUSED'),
(2, 3, 'fafasf', 'zhaun@gmail.com', 'SVIP, Courtside Row C', 'ANT-2975', 'UNUSED'),
(3, 3, 'fafasf', 'zhaun@gmail.com', 'SVIP, Courtside Row A', 'ANT-2662', 'UNUSED'),
(4, 3, 'fafasf', 'zhaun@gmail.com', 'SVIP, Courtside Row A', 'ANT-7746', 'UNUSED'),
(5, 3, 'Ashley', 'hajsjs@gmail.com', 'Upper Box, 501', 'ANT-7955', 'UNUSED'),
(6, 3, 'fafasf', 'zhaun@gmail.com', 'Upper Box, 501', 'ANT-9581', 'UNUSED'),
(7, 3, 'Isaac Ignacio', 'korkiporki78@gmail.com', 'SVIP, Courtside Row A', 'ANT-6784', 'UNUSED'),
(8, 3, 'Marielle L. Seraspi', 'marielleseraspi3@gmail.com', 'SVIP, Courtside Row C', 'ANT-6260', 'UNUSED'),
(9, 3, 'a', 'nyahbritanico@gmail.com', 'SVIP, Courtside Row A', 'ANT-7758', 'UNUSED'),
(10, 3, 'alyssa mones borromeo', 'borromeoyssa@gmail.com', 'SVIP, Courtside Row A', 'ANT-5778', 'UNUSED');

-- --------------------------------------------------------

--
-- Table structure for table `events`
--

CREATE TABLE `events` (
  `id` int(11) NOT NULL,
  `title` varchar(255) NOT NULL,
  `category` varchar(100) DEFAULT NULL,
  `event_date` varchar(50) DEFAULT NULL,
  `event_time` varchar(50) DEFAULT NULL,
  `venue` varchar(255) DEFAULT NULL,
  `artist` varchar(255) DEFAULT NULL,
  `ticket_category` varchar(100) DEFAULT NULL,
  `capacity` int(11) DEFAULT 0,
  `price` decimal(10,2) DEFAULT 0.00,
  `image` varchar(255) DEFAULT NULL,
  `status` varchar(50) DEFAULT 'ACTIVE',
  `is_featured` tinyint(1) DEFAULT 0,
  `description` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `events`
--

INSERT INTO `events` (`id`, `title`, `category`, `event_date`, `event_time`, `venue`, `artist`, `ticket_category`, `capacity`, `price`, `image`, `status`, `is_featured`, `description`) VALUES
(3, 'antickets', 'Sports', '2026-12-12', '09:10', 'Montalban', 'fsafasf', 'SVIP', 9, 11.00, '8da19ac76aacf9b9033fd73f3ea366c1.png', 'Available', 0, 'hello');

-- --------------------------------------------------------

--
-- Table structure for table `event_surveys`
--

CREATE TABLE `event_surveys` (
  `id` int(11) NOT NULL,
  `event_id` int(11) NOT NULL DEFAULT 0,
  `user_id` int(11) NOT NULL,
  `overall_satisfaction` int(11) NOT NULL,
  `rating_location` int(11) NOT NULL DEFAULT 0,
  `rating_organization` int(11) NOT NULL DEFAULT 0,
  `rating_ticket_process` int(11) NOT NULL DEFAULT 0,
  `rating_venue` int(11) NOT NULL DEFAULT 0,
  `rating_experience` int(11) NOT NULL DEFAULT 0,
  `feedback` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `login`
--

CREATE TABLE `login` (
  `id` int(11) NOT NULL,
  `fullname` varchar(100) NOT NULL,
  `username` varchar(50) NOT NULL,
  `email` varchar(100) NOT NULL,
  `email_verified` tinyint(1) NOT NULL DEFAULT 0,
  `verify_token` varchar(64) DEFAULT NULL,
  `verify_token_expires` datetime DEFAULT NULL,
  `password` varchar(255) NOT NULL,
  `profile_pic` varchar(255) DEFAULT NULL,
  `usertype` varchar(20) NOT NULL DEFAULT 'user',
  `status` varchar(20) NOT NULL DEFAULT 'ACTIVE',
  `last_login` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `login`
--

INSERT INTO `login` (`id`, `fullname`, `username`, `email`, `email_verified`, `verify_token`, `verify_token_expires`, `password`, `profile_pic`, `usertype`, `status`, `last_login`) VALUES
(1, 'zhaun', 'admin', 'admin@gmail.com', 1, NULL, NULL, '1234', NULL, 'admin', 'ACTIVE', '2026-12-07 15:34:57'),
(2, 'fafasf', 'zhaun', 'zhaun213@gmail.com', 0, NULL, NULL, '1234', NULL, 'user', 'ACTIVE', '2026-12-07 15:46:02'),
(3, 'Ashley', 'aly', 'hajsjs@gmail.com', 1, NULL, NULL, '1234', NULL, 'user', 'ACTIVE', '2026-12-07 15:45:28'),
(9, 'test test', 'test', 'bowada1307@dcodesign.com', 1, NULL, NULL, '1234', NULL, 'user', 'ACTIVE', '2026-12-05 16:18:41'),
(11, 'Isaac Ignacio', 'Isaac ignacio', 'korkiporki78@gmail.com', 1, NULL, NULL, '123456789', NULL, 'user', 'ACTIVE', '2026-12-05 16:53:07'),
(15, 'ralphclaros', 'ralph', 'renzoclaros17@gmail.com', 1, NULL, NULL, '12345', NULL, 'user', 'ACTIVE', NULL),
(16, 'CJTRIS', 'CJ', 'zhaunjames176@gmail.com', 1, NULL, NULL, 'mACEDA09', NULL, 'user', 'ACTIVE', NULL),
(17, 'claro', 'enxo', 'rcclaros5425qc@students.fatima.edu.ph', 0, 'bbebacedf5f474ae49c621db03fbb3f9', NULL, '123', NULL, 'user', 'ACTIVE', NULL),
(20, 'Aqwerty', 'fafafafa', 'irignacio7507qc@student.fatima.edu.ph', 1, NULL, NULL, 'Isaac123456789!', NULL, 'user', 'ACTIVE', '2026-12-06 22:55:03'),
(21, 'Ashley Paragas', 'shley', 'shleyparagas@gmail.com', 1, NULL, NULL, 'Ligaya05_', NULL, 'user', 'ACTIVE', '2026-12-06 22:56:13'),
(22, 'Jaybe Lacson', 'Jb', 'jaybesantiago27@gmail.com', 1, NULL, NULL, 'Jaybe_2007', NULL, 'user', 'ACTIVE', NULL),
(23, 'Marielle L. Seraspi', 'bombaclut', 'marielleseraspi3@gmail.com', 1, NULL, NULL, 'Yeyeyeyeyeye_5', NULL, 'user', 'ACTIVE', '2026-12-06 23:03:42'),
(24, 'Jaybe Lacson', 'Jaybe', 'jaybelacson@gmail.com', 0, 'c6503a6b3ad256996febbdb66db1023c', NULL, 'Jb_03272007', NULL, 'user', 'ACTIVE', NULL),
(25, 'testing numone', 'test_1', 'test_1@gmail.com', 0, 'e3010edc853d8c9660ff8f586fe5bf01', NULL, 'Testingl@ang1', NULL, 'user', 'ACTIVE', NULL),
(26, 'admin admin', 'admin123', 'admintest@gmail.com', 0, '121e328d7efdce270c13ad07fa1878e0', NULL, '@dmiN123', NULL, 'user', 'ACTIVE', NULL),
(27, 'alyssa mones borromeo', 'alyssamonesborromeo', 'borromeoyssa@gmail.com', 1, NULL, NULL, 'Br8terdays_', NULL, 'user', 'ACTIVE', '2026-12-06 23:27:37'),
(28, 'a', 'ruffamae', 'nyahbritanico@gmail.com', 1, NULL, NULL, 'Abcdefg1!', NULL, 'user', 'ACTIVE', '2026-12-06 23:23:08'),
(29, 'kenneth malquerido', 'kenpogi', 'kennethtadeomalquerido@gmail.com', 1, NULL, NULL, 'Kenneth47!', NULL, 'user', 'ACTIVE', '2026-12-07 15:40:07');

-- --------------------------------------------------------

--
-- Table structure for table `notifications`
--

CREATE TABLE `notifications` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `title` varchar(150) NOT NULL,
  `message` text NOT NULL,
  `type` varchar(50) NOT NULL DEFAULT 'info',
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `notifications`
--

INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES
(1, 11, 'Ticket purchase confirmed', 'You successfully booked 4 ticket(s) for antickets. Ref: ANT-6784', 'ticket', 0, '2026-12-05 08:54:53'),
(2, 19, 'Password changed', 'Your account password was changed from your profile.', 'security', 0, '2026-12-05 12:29:19'),
(3, 23, 'Ticket booking submitted', 'Your booking for antickets was submitted and is pending payment verification. Ref: ANT-6260', 'ticket', 0, '2026-12-06 15:05:46'),
(4, 28, 'Ticket booking submitted', 'Your booking for antickets was submitted and is pending payment verification. Ref: ANT-7758', 'ticket', 0, '2026-12-06 15:27:00'),
(5, 27, 'Ticket purchase confirmed', 'You successfully booked 1 ticket(s) for antickets. Ref: ANT-5778', 'ticket', 0, '2026-12-06 15:28:17');

-- --------------------------------------------------------

--
-- Table structure for table `orders`
--

CREATE TABLE `orders` (
  `id` int(11) NOT NULL,
  `event_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `ticket_no` varchar(50) DEFAULT NULL,
  `pay_method` varchar(50) DEFAULT NULL,
  `payment_status` varchar(20) NOT NULL DEFAULT 'Paid',
  `payment_ref` varchar(100) DEFAULT NULL,
  `ticket_type` varchar(100) DEFAULT NULL,
  `quantity` int(11) NOT NULL DEFAULT 1,
  `total_price` decimal(10,2) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `orders`
--

INSERT INTO `orders` (`id`, `event_id`, `user_id`, `ticket_no`, `pay_method`, `payment_status`, `payment_ref`, `ticket_type`, `quantity`, `total_price`, `created_at`) VALUES
(2, 3, 2, 'ANT-2975', 'Credit Card', 'Paid', NULL, 'SVIP, Courtside Row C', 2, 11828.00, '2026-10-27 13:51:10'),
(3, 3, 2, 'ANT-2662', 'Credit Card', 'Paid', NULL, 'SVIP, Courtside Row A', 1, 5914.00, '2026-10-27 13:53:07'),
(4, 3, 2, 'ANT-7746', 'Credit Card', 'Paid', NULL, 'SVIP, Courtside Row A', 1, 5914.00, '2026-10-27 14:01:36'),
(5, 3, 3, 'ANT-7955', 'QR Payment', 'Paid', NULL, 'Upper Box, 501', 1, 12.32, '2026-12-05 04:20:34'),
(6, 3, 2, 'ANT-9581', 'QR Payment', 'Pending', 'QR-59D6C581DC', 'Upper Box, 501', 1, 12.32, '2026-12-05 06:43:21'),
(7, 3, 11, 'ANT-6784', 'Debit Card', 'Paid', NULL, 'SVIP, Courtside Row A', 4, 49.28, '2026-12-05 08:54:53'),
(8, 3, 23, 'ANT-6260', 'QR Payment', 'Pending', 'QR-F96BB43C36', 'SVIP, Courtside Row C', 4, 49.28, '2026-12-06 15:05:46'),
(9, 3, 28, 'ANT-7758', 'QR Payment', 'Pending', 'QR-94B33B320B', 'SVIP, Courtside Row A', 1, 12.32, '2026-12-06 15:27:00'),
(10, 3, 27, 'ANT-5778', 'Credit Card', 'Paid', NULL, 'SVIP, Courtside Row A', 1, 12.32, '2026-12-06 15:28:17');

-- --------------------------------------------------------

--
-- Table structure for table `password_resets`
--

CREATE TABLE `password_resets` (
  `id` int(11) NOT NULL,
  `email` varchar(100) NOT NULL,
  `token` varchar(255) NOT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'pending',
  `expires_at` datetime NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `password_resets`
--

INSERT INTO `password_resets` (`id`, `email`, `token`, `status`, `expires_at`, `created_at`) VALUES
(1, 'zhaun@gmail.com', '0f8616b6481f0ec10468a7468af157cc2945f88bb17bd49f4ecff50564158c42', 'approved', '2026-10-11 07:11:50', '2026-10-11 06:11:50'),
(2, 'zhaunjames176@gmail.com', '8fed18782ddb16494836a86ce0aac6a080385aa2213bc6fc2f14cac0c902cdab', 'pending', '2026-12-05 21:22:45', '2026-12-05 20:22:45'),
(3, 'profiletest999@gmail.com', 'bb4391e2d54519a963fcf78f4b93833e', 'acknowledged', '2026-12-05 20:29:19', '2026-12-05 20:29:19');

-- --------------------------------------------------------

--
-- Table structure for table `reservations`
--

CREATE TABLE `reservations` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `event_id` int(11) NOT NULL,
  `status` varchar(50) DEFAULT 'confirmed',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `support_messages`
--

CREATE TABLE `support_messages` (
  `id` int(11) NOT NULL,
  `name` varchar(120) NOT NULL,
  `email` varchar(150) NOT NULL,
  `subject` varchar(200) NOT NULL DEFAULT '',
  `message` text NOT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'Open',
  `admin_note` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `support_messages`
--

INSERT INTO `support_messages` (`id`, `name`, `email`, `subject`, `message`, `status`, `admin_note`, `created_at`, `updated_at`) VALUES
(1, 'i got  t his', 'korkiporki78@gmail.com', 'problem', 'problem', 'Resolved', NULL, '2026-12-05 09:01:13', '2026-12-05 09:20:50'),
(2, 'qwerty', 'irignacio7507qc@student.fatima.edu.ph', '1234', 'problem', 'Open', NULL, '2026-12-06 14:55:45', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `support_replies`
--

CREATE TABLE `support_replies` (
  `id` int(11) NOT NULL,
  `message_id` int(11) NOT NULL,
  `sender` varchar(100) NOT NULL DEFAULT 'Admin',
  `reply` text NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `support_replies`
--

INSERT INTO `support_replies` (`id`, `message_id`, `sender`, `reply`, `created_at`) VALUES
(1, 1, 'Admin', 'test', '2026-12-05 09:16:57');

-- --------------------------------------------------------

--
-- Table structure for table `ticket_types`
--

CREATE TABLE `ticket_types` (
  `id` int(11) NOT NULL,
  `event_id` int(11) NOT NULL,
  `ticket_name` varchar(100) NOT NULL,
  `total_quantity` int(11) NOT NULL DEFAULT 0,
  `available_quantity` int(11) NOT NULL DEFAULT 0,
  `sold_quantity` int(11) NOT NULL DEFAULT 0,
  `price` decimal(10,2) NOT NULL DEFAULT 0.00,
  `status` varchar(20) NOT NULL DEFAULT 'Available'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `ticket_types`
--

INSERT INTO `ticket_types` (`id`, `event_id`, `ticket_name`, `total_quantity`, `available_quantity`, `sold_quantity`, `price`, `status`) VALUES
(4, 3, 'SVIP', 3, 3, 0, 11.00, 'UNAVAILABLE'),
(5, 3, 'Upper Box', 3, 3, 0, 11.00, 'UNAVAILABLE'),
(6, 3, 'Lower Box', 3, 3, 0, 11.00, 'UNAVAILABLE');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `name` varchar(255) NOT NULL,
  `email` varchar(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Indexes for dumped tables
--

--
-- Indexes for table `attendees`
--
ALTER TABLE `attendees`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `event_surveys`
--
ALTER TABLE `event_surveys`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `event_id` (`event_id`);

--
-- Indexes for table `events`
--
ALTER TABLE `events`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `login`
--
ALTER TABLE `login`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `email` (`email`);

--
-- Indexes for table `notifications`
--
ALTER TABLE `notifications`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `is_read` (`is_read`);

--
-- Indexes for table `orders`
--
ALTER TABLE `orders`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `password_resets`
--
ALTER TABLE `password_resets`
  ADD PRIMARY KEY (`id`),
  ADD KEY `email` (`email`),
  ADD KEY `token` (`token`);

--
-- Indexes for table `reservations`
--
ALTER TABLE `reservations`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `event_id` (`event_id`);

--
-- Indexes for table `support_messages`
--
ALTER TABLE `support_messages`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `support_replies`
--
ALTER TABLE `support_replies`
  ADD PRIMARY KEY (`id`),
  ADD KEY `message_id` (`message_id`);

--
-- Indexes for table `ticket_types`
--
ALTER TABLE `ticket_types`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `attendees`
--
ALTER TABLE `attendees`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=14;

--
-- AUTO_INCREMENT for table `event_surveys`
--
ALTER TABLE `event_surveys`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `events`
--
ALTER TABLE `events`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `login`
--
ALTER TABLE `login`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=31;

--
-- AUTO_INCREMENT for table `notifications`
--
ALTER TABLE `notifications`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `orders`
--
ALTER TABLE `orders`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=14;

--
-- AUTO_INCREMENT for table `password_resets`
--
ALTER TABLE `password_resets`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `reservations`
--
ALTER TABLE `reservations`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `support_messages`
--
ALTER TABLE `support_messages`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `support_replies`
--
ALTER TABLE `support_replies`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `ticket_types`
--
ALTER TABLE `ticket_types`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=17;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `reservations`
--
ALTER TABLE `reservations`
  ADD CONSTRAINT `reservations_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `login` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `reservations_ibfk_2` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
