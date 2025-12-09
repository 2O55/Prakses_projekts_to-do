-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 09, 2025 at 10:35 AM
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
-- Database: `todo_app`
--

DELIMITER $$
--
-- Procedures
--
CREATE DEFINER=`root`@`localhost` PROCEDURE `GenerateTaskReport` (IN `p_user_id` INT, IN `p_period` VARCHAR(20), IN `p_save_report` TINYINT(1))   BEGIN
    DECLARE v_date_from DATETIME;
    DECLARE v_total INT DEFAULT 0;
    DECLARE v_completed INT DEFAULT 0;
    DECLARE v_active INT DEFAULT 0;
    DECLARE v_incomplete INT DEFAULT 0;
    DECLARE v_username VARCHAR(100);
    
    SELECT username INTO v_username
    FROM users
    WHERE id = p_user_id;
    
    CASE p_period
        WHEN 'today' THEN 
            SET v_date_from = CURDATE();
        WHEN 'week' THEN 
            SET v_date_from = DATE_SUB(NOW(), INTERVAL 7 DAY);
        WHEN 'month' THEN 
            SET v_date_from = DATE_SUB(NOW(), INTERVAL 30 DAY);
        WHEN 'all' THEN 
            SET v_date_from = '1970-01-01';
        ELSE 
            SET v_date_from = DATE_SUB(NOW(), INTERVAL 7 DAY);
    END CASE;
    
    SELECT COUNT(*) INTO v_total
    FROM tasks
    WHERE user_id = p_user_id 
      AND created_at >= v_date_from;
    
    SELECT COUNT(*) INTO v_completed
    FROM tasks
    WHERE user_id = p_user_id 
      AND completed_at IS NOT NULL
      AND created_at >= v_date_from;
    
    SELECT COUNT(*) INTO v_active
    FROM tasks
    WHERE user_id = p_user_id 
      AND completed_at IS NULL
      AND (deadline IS NULL OR deadline >= NOW())
      AND created_at >= v_date_from;
    
    SELECT COUNT(*) INTO v_incomplete
    FROM tasks
    WHERE user_id = p_user_id 
      AND completed_at IS NULL
      AND deadline IS NOT NULL
      AND deadline < NOW()
      AND created_at >= v_date_from;
    
    IF p_save_report = 1 THEN
        INSERT INTO saved_reports (
            user_id, username, period, total_tasks, 
            completed_tasks, active_tasks, incomplete_tasks, created_at
        ) VALUES (
            p_user_id, v_username, p_period, v_total,
            v_completed, v_active, v_incomplete, NOW()
        );
    END IF;
    
    SELECT 
        v_total AS total_tasks,
        v_completed AS completed_tasks,
        v_active AS active_tasks,
        v_incomplete AS incomplete_tasks;
     
END$$

--
-- Functions
--
CREATE DEFINER=`root`@`localhost` FUNCTION `CheckSimilarReportExists` (`p_user_id` INT, `p_period` VARCHAR(20), `p_hours_threshold` INT) RETURNS INT(11) DETERMINISTIC READS SQL DATA BEGIN
    DECLARE v_count INT DEFAULT 0;
    
    SELECT COUNT(*) INTO v_count
    FROM saved_reports
    WHERE user_id = p_user_id
      AND period = p_period
      AND created_at >= DATE_SUB(NOW(), INTERVAL p_hours_threshold HOUR);
    
    RETURN v_count;
END$$

CREATE DEFINER=`root`@`localhost` FUNCTION `GetNearestTask` (`p_user_id` INT) RETURNS TEXT CHARSET utf8mb4 COLLATE utf8mb4_general_ci DETERMINISTIC READS SQL DATA BEGIN
    DECLARE v_task_id INT;
    DECLARE v_task_text TEXT;
    DECLARE v_priority VARCHAR(10);
    DECLARE v_deadline DATETIME;
    DECLARE v_result TEXT DEFAULT NULL;
    
    -- Meklēt uzdevumus, kuru termiņš ir šodien, nav pabeigti un nav kavēti
    SELECT 
        id, task_text, priority, deadline
    INTO 
        v_task_id, v_task_text, v_priority, v_deadline
    FROM tasks 
    WHERE user_id = p_user_id 
      AND completed_at IS NULL 
      AND deadline IS NOT NULL 
      AND DATE(deadline) = CURDATE()
      AND deadline >= NOW()
    ORDER BY 
        CASE priority WHEN 'red' THEN 1 WHEN 'orange' THEN 2 WHEN 'green' THEN 3 END ASC,
        deadline ASC
    LIMIT 1;
    
    -- Ja uzdevums atrasts, formatējam rezultātu
    IF v_task_id IS NOT NULL THEN
        SET v_result = CONCAT(
            'ID: ', v_task_id, 
            ' | Teksts: ', v_task_text,
            ' | Prioritāte: ', v_priority,
            ' | Termiņš: ', DATE_FORMAT(v_deadline, '%d/%m/%Y %H:%i')
        );
    END IF;
    
    RETURN v_result;
END$$

DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `audit_log`
--

CREATE TABLE `audit_log` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `role_name` varchar(20) NOT NULL,
  `action_type` varchar(20) NOT NULL,
  `action` text NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `audit_log`
--

INSERT INTO `audit_log` (`id`, `user_id`, `username`, `role_name`, `action_type`, `action`, `created_at`) VALUES
(8, 3, 'Rikters', 'user', 'REGISTER', 'Jauns konts reģistrēts', '2025-11-19 08:02:56'),
(9, 3, 'Rikters', 'admin', 'LOGIN', 'Administrators pieslēdzies', '2025-11-19 08:03:19'),
(10, 3, 'Rikters', 'admin', 'LOGOUT', 'Administrators atslēdzies', '2025-11-19 08:12:15'),
(54, 3, 'Rikters', 'admin', 'LOGIN', 'Administrators pieslēdzies', '2025-11-27 08:36:20'),
(55, 3, 'Rikters', 'admin', 'LOGOUT', 'Administrators atslēdzies', '2025-11-27 08:56:19'),
(56, 25, 'henriks12', 'user', 'REGISTER', 'Jauns konts reģistrēts ar e-pastu: henriksrikters@gmail.com (nav verificēts)', '2025-11-27 08:59:44'),
(57, 25, 'henriks12', 'user', 'EMAIL_VERIFIED', 'E-pasts verificēts: henriksrikters@gmail.com', '2025-11-27 08:59:52'),
(58, 25, 'henriks12', 'user', 'LOGIN', 'Lietotājs pieslēdzies', '2025-11-27 09:00:04'),
(59, 25, 'henriks12', 'user', 'LOGOUT', 'Lietotājs atslēdzies', '2025-11-27 10:05:58'),
(60, 3, 'Rikters', 'admin', 'LOGIN', 'Administrators pieslēdzies', '2025-11-27 10:06:05'),
(61, 25, 'henriks12', 'user', 'LOGIN', 'Lietotājs pieslēdzies', '2025-11-28 08:04:26'),
(62, 25, 'henriks12', 'user', 'LOGIN', 'Lietotājs pieslēdzies', '2025-12-01 07:29:43'),
(63, 25, 'henriks12', 'user', 'LOGIN', 'Lietotājs pieslēdzies', '2025-12-01 08:58:36'),
(64, 25, 'henriks12', 'user', 'LOGIN', 'Lietotājs pieslēdzies', '2025-12-02 08:34:54'),
(65, 25, 'henriks12', 'user', 'LOGIN', 'Lietotājs pieslēdzies', '2025-12-02 09:22:30'),
(66, 25, 'henriks12', 'user', 'LOGIN', 'Lietotājs pieslēdzies', '2025-12-03 08:08:10'),
(67, 25, 'henriks12', 'user', 'LOGIN', 'Lietotājs pieslēdzies', '2025-12-03 09:39:04'),
(68, 25, 'henriks12', 'user', 'LOGIN', 'Lietotājs pieslēdzies', '2025-12-03 11:51:18'),
(69, 25, 'henriks12', 'user', 'LOGIN', 'Lietotājs pieslēdzies', '2025-12-04 07:40:59'),
(70, 25, 'henriks12', 'user', 'LOGIN', 'Lietotājs pieslēdzies', '2025-12-05 07:37:53'),
(71, 25, 'henriks12', 'user', 'LOGIN', 'Lietotājs pieslēdzies', '2025-12-08 15:28:26'),
(72, 25, 'henriks12', 'user', 'LOGIN', 'Lietotājs pieslēdzies', '2025-12-08 16:57:09'),
(73, 25, 'henriks12', 'user', 'LOGIN', 'Lietotājs pieslēdzies', '2025-12-09 07:30:15');

-- --------------------------------------------------------

--
-- Table structure for table `roles`
--

CREATE TABLE `roles` (
  `id` int(11) NOT NULL,
  `name` varchar(20) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `roles`
--

INSERT INTO `roles` (`id`, `name`) VALUES
(2, 'admin'),
(1, 'user');

-- --------------------------------------------------------

--
-- Table structure for table `saved_reports`
--

CREATE TABLE `saved_reports` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `username` varchar(100) NOT NULL,
  `period` varchar(20) NOT NULL,
  `total_tasks` int(11) DEFAULT 0,
  `completed_tasks` int(11) DEFAULT 0,
  `active_tasks` int(11) DEFAULT 0,
  `incomplete_tasks` int(11) DEFAULT 0,
  `created_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `saved_reports`
--

INSERT INTO `saved_reports` (`id`, `user_id`, `username`, `period`, `total_tasks`, `completed_tasks`, `active_tasks`, `incomplete_tasks`, `created_at`) VALUES
(4, 25, 'henriks12', 'today', 0, 0, 0, 0, '2025-12-01 10:58:56'),
(5, 25, 'henriks12', 'week', 4, 1, 1, 2, '2025-12-01 11:00:48'),
(6, 25, 'henriks12', 'week', 4, 1, 1, 2, '2025-12-02 11:30:35'),
(8, 25, 'henriks12', 'week', 4, 1, 1, 2, '2025-12-03 13:51:27'),
(9, 25, 'henriks12', 'today', 3, 1, 0, 2, '2025-12-03 14:00:28'),
(11, 25, 'henriks12', 'week', 11, 3, 5, 3, '2025-12-09 10:27:14');

-- --------------------------------------------------------

--
-- Table structure for table `subtasks`
--

CREATE TABLE `subtasks` (
  `id` int(11) NOT NULL,
  `task_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `title` varchar(255) NOT NULL,
  `is_completed` tinyint(1) NOT NULL DEFAULT 0,
  `completed_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `tasks`
--

CREATE TABLE `tasks` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `task_text` text NOT NULL,
  `priority` varchar(10) NOT NULL DEFAULT 'green',
  `deadline` datetime DEFAULT NULL,
  `completed_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `tasks`
--

INSERT INTO `tasks` (`id`, `user_id`, `task_text`, `priority`, `deadline`, `completed_at`, `created_at`) VALUES
(33, 3, 'Mašīna', 'green', NULL, NULL, '2025-11-27 08:36:27'),
(51, 25, 'Mašīna', 'green', NULL, '2025-12-04 09:48:26', '2025-12-04 07:48:23'),
(52, 25, 'Mašīna', 'red', '2025-12-04 09:48:00', '2025-12-04 09:48:51', '2025-12-04 07:48:45'),
(53, 25, 'Mašīna', 'red', '2025-12-04 09:49:00', NULL, '2025-12-04 07:49:05'),
(54, 25, 'Mašīna', 'green', '2025-12-04 23:59:00', NULL, '2025-12-04 07:58:20'),
(56, 25, '2', 'green', NULL, NULL, '2025-12-04 09:19:50'),
(57, 25, '3', 'green', NULL, NULL, '2025-12-04 09:19:52'),
(59, 25, '5', 'red', NULL, NULL, '2025-12-04 09:19:59'),
(61, 25, 'Mašīna23', 'red', '2025-12-18 16:45:00', NULL, '2025-12-05 08:10:43'),
(62, 25, 'Mašīna', 'orange', '2025-12-04 15:42:00', NULL, '2025-12-05 08:11:35'),
(63, 25, 'Mašīna', 'green', NULL, '2025-12-09 09:45:09', '2025-12-09 07:45:02'),
(64, 25, 'Mašīna', 'green', '2025-12-09 12:00:00', NULL, '2025-12-09 07:59:49');

-- --------------------------------------------------------

--
-- Table structure for table `task_history`
--

CREATE TABLE `task_history` (
  `id` int(11) NOT NULL,
  `task_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `action_type` varchar(20) NOT NULL,
  `priority` varchar(10) DEFAULT NULL,
  `deadline` date DEFAULT NULL,
  `old_text` text DEFAULT NULL,
  `new_text` text DEFAULT NULL,
  `description` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `task_history`
--

INSERT INTO `task_history` (`id`, `task_id`, `user_id`, `action_type`, `priority`, `deadline`, `old_text`, `new_text`, `description`, `created_at`) VALUES
(78, 33, 3, 'CREATED', 'green', NULL, NULL, 'Mašīna', 'Uzdevums izveidots', '2025-11-27 08:36:27'),
(127, 51, 25, 'CREATED', 'green', NULL, NULL, 'Mašīna', 'Uzdevums izveidots', '2025-12-04 07:48:23'),
(128, 51, 25, 'COMPLETED', 'green', NULL, 'Mašīna', 'Mašīna', 'Uzdevums pabeigts', '2025-12-04 07:48:26'),
(129, 52, 25, 'CREATED', 'red', '2025-12-04', NULL, 'Mašīna', 'Uzdevums izveidots', '2025-12-04 07:48:45'),
(130, 52, 25, 'COMPLETED', 'red', '2025-12-04', 'Mašīna', 'Mašīna', 'Uzdevums pabeigts (no nepabeigtajiem)', '2025-12-04 07:48:51'),
(131, 53, 25, 'CREATED', 'red', '2025-12-04', NULL, 'Mašīna', 'Uzdevums izveidots', '2025-12-04 07:49:05'),
(132, 53, 25, 'UPDATED', 'red', '2025-12-04', 'Mašīna', 'Mašīna', 'Uzdevums atstāts kā nepabeigts', '2025-12-04 07:49:10'),
(133, 54, 25, 'CREATED', 'green', '2025-12-04', NULL, 'Mašīna', 'Uzdevums izveidots', '2025-12-04 07:58:20'),
(135, 56, 25, 'CREATED', 'green', NULL, NULL, '2', 'Uzdevums izveidots', '2025-12-04 09:19:50'),
(136, 57, 25, 'CREATED', 'green', NULL, NULL, '3', 'Uzdevums izveidots', '2025-12-04 09:19:52'),
(138, 59, 25, 'CREATED', 'red', NULL, NULL, '5', 'Uzdevums izveidots', '2025-12-04 09:19:59'),
(140, 54, 25, 'UPDATED', 'green', '2025-12-04', 'Mašīna', 'Mašīna', 'Uzdevums atstāts kā nepabeigts', '2025-12-05 07:37:59'),
(141, 61, 25, 'CREATED', 'red', '2025-12-18', NULL, 'Mašīna', 'Uzdevums izveidots', '2025-12-05 08:10:43'),
(142, 62, 25, 'CREATED', 'orange', '2025-12-04', NULL, 'Mašīna', 'Uzdevums izveidots', '2025-12-05 08:11:35'),
(143, 62, 25, 'UPDATED', 'orange', '2025-12-04', 'Mašīna', 'Mašīna', 'Uzdevums atstāts kā nepabeigts', '2025-12-05 08:11:56'),
(145, 63, 25, 'CREATED', 'green', NULL, NULL, 'Mašīna', 'Uzdevums izveidots', '2025-12-09 07:45:02'),
(146, 63, 25, 'COMPLETED', 'green', NULL, 'Mašīna', 'Mašīna', 'Uzdevums pabeigts', '2025-12-09 07:45:09'),
(148, 64, 25, 'CREATED', 'green', '2025-12-09', NULL, 'Mašīna', 'Uzdevums izveidots', '2025-12-09 07:59:49'),
(151, 61, 25, 'UPDATED', 'red', '2025-12-18', 'Mašīna', 'Mašīna2', 'Uzdevums rediģēts', '2025-12-09 08:19:55'),
(152, 61, 25, 'UPDATED', 'red', '2025-12-18', 'Mašīna2', 'Mašīna23', 'Uzdevums rediģēts', '2025-12-09 08:20:16');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `email` varchar(255) DEFAULT NULL,
  `email_verified` tinyint(1) DEFAULT 0,
  `verification_token` varchar(64) DEFAULT NULL,
  `password` varchar(255) NOT NULL,
  `role_id` int(11) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `username`, `email`, `email_verified`, `verification_token`, `password`, `role_id`, `created_at`) VALUES
(3, 'Rikters', NULL, 0, NULL, '$2y$10$skTRo7n8qeMn8tQGTZry1OJXM59sXNLhCrPRZc4aq9Ws8//gKd6Pe', 2, '2025-11-19 08:02:56'),
(25, 'henriks12', 'henriksrikters@gmail.com', 1, NULL, '$2y$10$4d.svH3cryWdHqkxzw7YaejUOkHuKzBfimdlM4K7ZBUJ4qtaLA1fu', 1, '2025-11-27 08:59:43');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `audit_log`
--
ALTER TABLE `audit_log`
  ADD PRIMARY KEY (`id`),
  ADD KEY `audit_log_user_id_fk` (`user_id`);

--
-- Indexes for table `roles`
--
ALTER TABLE `roles`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `roles_name_uq` (`name`);

--
-- Indexes for table `saved_reports`
--
ALTER TABLE `saved_reports`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_user_period` (`user_id`,`period`),
  ADD KEY `idx_created_at` (`created_at`);

--
-- Indexes for table `subtasks`
--
ALTER TABLE `subtasks`
  ADD PRIMARY KEY (`id`),
  ADD KEY `subtasks_task_id_fk` (`task_id`),
  ADD KEY `subtasks_user_id_fk` (`user_id`);

--
-- Indexes for table `tasks`
--
ALTER TABLE `tasks`
  ADD PRIMARY KEY (`id`),
  ADD KEY `tasks_user_id_fk` (`user_id`);

--
-- Indexes for table `task_history`
--
ALTER TABLE `task_history`
  ADD PRIMARY KEY (`id`),
  ADD KEY `task_history_task_id_fk` (`task_id`),
  ADD KEY `task_history_user_id_fk` (`user_id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `unique_email` (`email`),
  ADD KEY `users_role_id_fk` (`role_id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `audit_log`
--
ALTER TABLE `audit_log`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=74;

--
-- AUTO_INCREMENT for table `roles`
--
ALTER TABLE `roles`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `saved_reports`
--
ALTER TABLE `saved_reports`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=12;

--
-- AUTO_INCREMENT for table `subtasks`
--
ALTER TABLE `subtasks`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT for table `tasks`
--
ALTER TABLE `tasks`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=65;

--
-- AUTO_INCREMENT for table `task_history`
--
ALTER TABLE `task_history`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=154;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=26;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `audit_log`
--
ALTER TABLE `audit_log`
  ADD CONSTRAINT `audit_log_user_id_fk` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `saved_reports`
--
ALTER TABLE `saved_reports`
  ADD CONSTRAINT `saved_reports_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `subtasks`
--
ALTER TABLE `subtasks`
  ADD CONSTRAINT `subtasks_task_id_fk` FOREIGN KEY (`task_id`) REFERENCES `tasks` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `subtasks_user_id_fk` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `tasks`
--
ALTER TABLE `tasks`
  ADD CONSTRAINT `tasks_user_id_fk` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `task_history`
--
ALTER TABLE `task_history`
  ADD CONSTRAINT `task_history_task_id_fk` FOREIGN KEY (`task_id`) REFERENCES `tasks` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `task_history_user_id_fk` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `users`
--
ALTER TABLE `users`
  ADD CONSTRAINT `users_role_id_fk` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON UPDATE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
