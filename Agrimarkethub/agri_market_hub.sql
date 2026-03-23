-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Mar 12, 2026 at 08:24 AM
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
-- Database: `agri_market_hub`
--

-- --------------------------------------------------------

--
-- Table structure for table `cart`
--

CREATE TABLE `cart` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `farmer_product_id` int(11) NOT NULL,
  `quantity` decimal(10,2) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `farmer_products`
--

CREATE TABLE `farmer_products` (
  `id` int(11) NOT NULL,
  `farmer_id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `image` varchar(255) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `stock` decimal(10,2) DEFAULT NULL,
  `status` enum('available','sold_out','hidden') NOT NULL DEFAULT 'available',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `farmer_products`
--

INSERT INTO `farmer_products` (`id`, `farmer_id`, `product_id`, `image`, `description`, `stock`, `status`, `created_at`, `updated_at`) VALUES
(15, 2, 5, '[\"product_2_1772289709_0.webp\"]', 'Beans are highly nutritious, edible seeds from the Fabaceae legume family, available in numerous varieties like black, kidney, and pinto beans', 200.00, 'available', '2026-02-28 14:41:49', '2026-02-28 14:41:49'),
(16, 2, 1, '[\"product_2_1772289775_0.jpg\",\"product_2_1772289832_0.jpg\"]', 'Maize also known as corn in North American English, is a tall stout grass that produces cereal grain.', 299.00, 'available', '2026-02-28 14:42:55', '2026-03-01 13:08:54'),
(17, 2, 9, '[\"product_2_1772289910_0.jpg\"]', 'Millet flour is a nutritious, gluten-free, and nutrient-dense, light-yellow powder made from ground millet seeds, popular for its mild, nutty flavor.', 100.00, 'available', '2026-02-28 14:45:10', '2026-02-28 14:45:10'),
(18, 2, 3, '[\"product_2_1772290004_0.jpg\"]', 'Often grown organically, these sweet bananas are enjoyed raw, in smoothies, or dried as snacks.', 120.00, 'available', '2026-02-28 14:46:44', '2026-02-28 14:46:44'),
(19, 2, 8, '[\"product_2_1772290092_0.jpg\"]', 'Yellow beans are a highly popular, nutritious, and staple legume in Uganda, known for their, mild flavor, creamy texture, and, high market demand.', 229.00, 'available', '2026-02-28 14:48:12', '2026-03-01 13:08:54'),
(20, 2, 2, '[\"product_2_1772369379_0.jpg\"]', 'Carrots (Daucus carota) are highly nutritious, low-calorie root vegetables packed with beta-carotene (Vitamin A), fiber, and antioxidants, aiding eye health and immunity.', 56.00, 'available', '2026-03-01 12:49:39', '2026-03-01 12:49:39'),
(21, 4, 5, '[\"product_4_1772369725_0.jpg\",\"product_4_1772369742_0.jpg\"]', '', 198.00, 'available', '2026-03-01 12:55:25', '2026-03-03 11:53:09'),
(22, 4, 1, '[\"product_4_1772369813_0.webp\"]', '', 98.00, 'available', '2026-03-01 12:56:53', '2026-03-01 13:08:54'),
(23, 4, 4, '[\"product_4_1772369895_0.jpg\"]', 'Milk is a highly nutritious, primarily white liquid produced by mammary glands of mammals, serving as a key source of calcium, protein, potassium, and vitamins A, D, and \r\n for bone health and muscle repair', 115.00, 'available', '2026-03-01 12:58:15', '2026-03-01 13:08:54'),
(24, 4, 11, '[\"product_4_1772370253_0.jpg\"]', '', 193.00, 'available', '2026-03-01 13:04:13', '2026-03-03 11:53:09');

-- --------------------------------------------------------

--
-- Table structure for table `login_attempts`
--

CREATE TABLE `login_attempts` (
  `id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `attempt_time` timestamp NOT NULL DEFAULT current_timestamp(),
  `success` tinyint(1) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `login_attempts`
--

INSERT INTO `login_attempts` (`id`, `user_id`, `ip_address`, `attempt_time`, `success`) VALUES
(1, 1, '::1', '2026-02-27 17:47:37', 1),
(2, NULL, '::1', '2026-02-27 17:55:37', 0),
(3, NULL, '::1', '2026-02-27 17:55:43', 0),
(4, 1, '::1', '2026-02-27 17:56:05', 0),
(5, 1, '::1', '2026-02-27 17:56:25', 1),
(6, 2, '::1', '2026-02-27 17:57:06', 1),
(7, 1, '::1', '2026-02-27 18:44:56', 1),
(8, 1, '::1', '2026-02-28 05:35:51', 1),
(9, 2, '::1', '2026-02-28 06:02:17', 1),
(10, 1, '::1', '2026-02-28 06:16:51', 1),
(11, 2, '::1', '2026-02-28 06:41:14', 1),
(12, 1, '::1', '2026-02-28 12:37:59', 1),
(13, 2, '::1', '2026-02-28 12:44:20', 1),
(14, 3, '::1', '2026-02-28 12:51:13', 1),
(15, 3, '::1', '2026-02-28 12:58:53', 1),
(16, 1, '::1', '2026-02-28 13:00:38', 1),
(17, 2, '::1', '2026-02-28 13:04:22', 1),
(18, 1, '::1', '2026-02-28 14:16:42', 1),
(19, 2, '::1', '2026-02-28 14:23:40', 1),
(20, 1, '::1', '2026-02-28 14:30:21', 1),
(21, 2, '::1', '2026-02-28 14:39:52', 1),
(22, 2, '::1', '2026-03-01 12:46:58', 1),
(23, 1, '::1', '2026-03-01 12:51:25', 1),
(24, 4, '::1', '2026-03-01 12:52:41', 1),
(25, 1, '::1', '2026-03-01 13:00:14', 1),
(26, 4, '::1', '2026-03-01 13:03:03', 1),
(27, 3, '::1', '2026-03-01 13:06:10', 1),
(28, 2, '::1', '2026-03-01 13:10:02', 1),
(29, 4, '::1', '2026-03-01 13:12:13', 1),
(30, 3, '::1', '2026-03-03 11:51:37', 1),
(31, 2, '::1', '2026-03-03 11:53:38', 1),
(32, 1, '::1', '2026-03-03 11:55:30', 1);

-- --------------------------------------------------------

--
-- Table structure for table `orders`
--

CREATE TABLE `orders` (
  `id` int(11) NOT NULL,
  `order_number` varchar(50) NOT NULL,
  `buyer_id` int(11) NOT NULL,
  `farmer_id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `farmer_product_id` int(11) NOT NULL,
  `quantity` decimal(10,2) NOT NULL,
  `total_price` decimal(10,2) NOT NULL,
  `status` enum('pending','processing','ready_for_pickup','delivered','cancelled') NOT NULL DEFAULT 'pending',
  `payment_status` enum('pending','paid') NOT NULL DEFAULT 'pending',
  `buyer_notes` text DEFAULT NULL,
  `farmer_notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `orders`
--

INSERT INTO `orders` (`id`, `order_number`, `buyer_id`, `farmer_id`, `product_id`, `farmer_product_id`, `quantity`, `total_price`, `status`, `payment_status`, `buyer_notes`, `farmer_notes`, `created_at`, `updated_at`) VALUES
(4, 'ORD-20260301-69A43A663865F', 3, 4, 4, 23, 5.00, 5000.00, 'pending', 'pending', NULL, NULL, '2026-03-01 13:08:54', '2026-03-01 13:08:54'),
(5, 'ORD-20260301-69A43A663B69C', 3, 4, 1, 22, 2.00, 5000.00, 'pending', 'pending', NULL, NULL, '2026-03-01 13:08:54', '2026-03-01 13:08:54'),
(6, 'ORD-20260301-69A43A663DE66', 3, 2, 1, 16, 1.00, 2500.00, 'pending', 'pending', NULL, NULL, '2026-03-01 13:08:54', '2026-03-01 13:08:54'),
(7, 'ORD-20260301-69A43A663FA53', 3, 2, 8, 19, 1.00, 4500.00, 'pending', 'pending', NULL, NULL, '2026-03-01 13:08:54', '2026-03-01 13:08:54'),
(8, 'ORD-20260301-69A43A66414A5', 3, 4, 11, 24, 5.00, 10000.00, 'pending', 'pending', NULL, NULL, '2026-03-01 13:08:54', '2026-03-01 13:08:54'),
(9, 'ORD-20260301-69A43B10521C8', 2, 4, 5, 21, 1.00, 3000.00, 'pending', 'pending', NULL, NULL, '2026-03-01 13:11:44', '2026-03-01 13:11:44'),
(10, 'ORD-20260303-69A6CBA58A2DD', 3, 4, 5, 21, 1.00, 3000.00, 'pending', 'pending', NULL, NULL, '2026-03-03 11:53:09', '2026-03-03 11:53:09'),
(11, 'ORD-20260303-69A6CBA58C3D0', 3, 4, 11, 24, 2.00, 4000.00, 'pending', 'pending', NULL, NULL, '2026-03-03 11:53:09', '2026-03-03 11:53:09');

-- --------------------------------------------------------

--
-- Table structure for table `products`
--

CREATE TABLE `products` (
  `id` int(11) NOT NULL,
  `name` varchar(255) NOT NULL,
  `price` decimal(10,2) NOT NULL,
  `category` varchar(100) DEFAULT NULL,
  `unit` varchar(50) NOT NULL DEFAULT 'kg',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `products`
--

INSERT INTO `products` (`id`, `name`, `price`, `category`, `unit`, `created_at`, `updated_at`) VALUES
(1, 'Fresh Maize', 2500.00, 'grains', 'kg', '2026-02-27 18:42:34', '2026-02-27 19:05:49'),
(2, 'Organic Carrots', 2000.00, 'vegetables', 'bunch', '2026-02-27 18:42:34', '2026-02-28 14:37:43'),
(3, 'Sweet Bananas', 2000.00, 'fruits', 'bunch', '2026-02-27 18:42:34', '2026-02-28 06:28:24'),
(4, 'Fresh Milk', 1000.00, 'dairy', 'liter', '2026-02-27 18:42:34', '2026-02-28 14:38:08'),
(5, 'Beans', 3000.00, 'grains', 'kg', '2026-02-27 18:59:50', '2026-02-27 18:59:50'),
(8, 'yellow Beans', 4500.00, 'seeds', 'kg', '2026-02-27 19:56:23', '2026-02-28 14:36:08'),
(9, 'Millet', 5000.00, 'flour', 'kg', '2026-02-27 20:12:17', '2026-02-28 14:34:22'),
(11, 'Green Bananas (Matooke)', 2000.00, 'fruits', 'kg', '2026-03-01 13:02:44', '2026-03-01 13:02:44');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `email` varchar(100) DEFAULT NULL,
  `phone_number` varchar(20) NOT NULL,
  `password` varchar(255) NOT NULL,
  `recovery_email` varchar(100) DEFAULT NULL,
  `recovery_phone` varchar(20) DEFAULT NULL,
  `user_type` enum('admin','farmer','buyer') NOT NULL,
  `profile_picture` varchar(255) DEFAULT 'default.jpg',
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `last_login` timestamp NULL DEFAULT NULL
) ;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `username`, `email`, `phone_number`, `password`, `recovery_email`, `recovery_phone`, `user_type`, `profile_picture`, `is_active`, `created_at`, `updated_at`, `last_login`) VALUES
(1, 'admin1', 'admin@agrimarkethub.com', '+256700000001', '$2y$10$wu9bcxzJHvSKrAYhEdMT0e0MFCgzQVOHHvywZv0xsSJebM.v7/uaq', 'admin.recovery@gmail.com', '+256700000002', 'admin', 'profile_1_1772288298.jpeg', 1, '2026-02-27 17:31:56', '2026-03-03 11:55:30', '2026-03-03 11:55:30'),
(2, 'Jordan Farms', 'jordan.farm@email.com', '+256700000003', '$2y$10$Zx63UCSPu/b2Ctb2QX9wae4gm3pQYYtUqfy5VE2WB7G81DDsDXDyu', 'jordan.recovery@gmail.com', '+256700000004', 'farmer', 'profile_2_1772288846.png', 1, '2026-02-27 17:31:56', '2026-03-03 11:53:38', '2026-03-03 11:53:38'),
(3, 'buyer_sarah', 'sarah.buyer@email.com', '+256700000005', '$2y$10$kmUcPSftfkOGjadrJAjfo.OmCJeCHT0VHcm2AcvcCdN9xzuusAxNK', 'sarah.recovery@gmail.com', '+256700000006', 'buyer', 'default.jpg', 1, '2026-02-27 17:31:56', '2026-03-03 11:51:37', '2026-03-03 11:51:37'),
(4, 'jbest', 'jordanbest4a@gmail.com', '0776587642', '$2y$10$iJZeh4FaQpFX0pouad2b6.PLhQQQKMY/j6gpnca2Yiag.pXPQUDIm', 'jordanbest@gmail.com', '0701303306', 'farmer', 'profile_4_1772369966.jpg', 1, '2026-02-27 17:59:15', '2026-03-01 13:12:13', '2026-03-01 13:12:13');

--
-- Triggers `users`
--
DELIMITER $$
CREATE TRIGGER `validate_recovery_contacts_before_insert` BEFORE INSERT ON `users` FOR EACH ROW BEGIN
    -- Check if recovery email is same as primary email (if both provided)
    IF NEW.recovery_email IS NOT NULL AND NEW.email IS NOT NULL AND NEW.recovery_email = NEW.email THEN
        SIGNAL SQLSTATE '45000' 
        SET MESSAGE_TEXT = 'Recovery email must be different from primary email';
    END IF;
    
    -- Check if recovery phone is same as primary phone
    IF NEW.recovery_phone IS NOT NULL AND NEW.recovery_phone = NEW.phone_number THEN
        SIGNAL SQLSTATE '45000' 
        SET MESSAGE_TEXT = 'Recovery phone must be different from primary phone';
    END IF;
END
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `validate_recovery_contacts_before_update` BEFORE UPDATE ON `users` FOR EACH ROW BEGIN
    -- Check if recovery email is same as primary email (if both provided)
    IF NEW.recovery_email IS NOT NULL AND NEW.email IS NOT NULL AND NEW.recovery_email = NEW.email THEN
        SIGNAL SQLSTATE '45000' 
        SET MESSAGE_TEXT = 'Recovery email must be different from primary email';
    END IF;
    
    -- Check if recovery phone is same as primary phone
    IF NEW.recovery_phone IS NOT NULL AND NEW.recovery_phone = NEW.phone_number THEN
        SIGNAL SQLSTATE '45000' 
        SET MESSAGE_TEXT = 'Recovery phone must be different from primary phone';
    END IF;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `user_sessions`
--

CREATE TABLE `user_sessions` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `session_token` varchar(255) NOT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `expires_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `user_sessions`
--

INSERT INTO `user_sessions` (`id`, `user_id`, `session_token`, `ip_address`, `user_agent`, `created_at`, `expires_at`) VALUES
(5, 1, '01b96e1f72f1aa638c1dc30b58f7c76b947d8c6f19ea972766b1bcc631c23b87', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/136.0.0.0 Safari/537.36', '2026-02-27 18:44:56', '2026-03-29 16:44:56'),
(13, 3, '60490a87af0a622459705e781637dee1c31e93bd2d3de6933d3748caef38406c', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/136.0.0.0 Safari/537.36', '2026-02-28 12:58:53', '2026-03-30 10:58:53'),
(19, 2, 'da393831b8a729dc85a1234e31e7ac124aa98da4ba1ce65b1a7a9f69ed355edb', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/136.0.0.0 Safari/537.36', '2026-02-28 14:39:52', '2026-03-30 12:39:52'),
(25, 3, 'dfb6d94efbe491c901b1be77c8fe3e11e729b2684e56d3b1ef58024e42102529', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/136.0.0.0 Safari/537.36', '2026-03-01 13:06:10', '2026-03-31 11:06:10'),
(27, 4, '29114b38fb2d661fc106fd3208582743e4189a3f3e29e2482744ef319b3b9419', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/136.0.0.0 Safari/537.36', '2026-03-01 13:12:13', '2026-03-31 11:12:13'),
(30, 1, 'b021ed3adb7065d849f9d1368ab2d85de1023f77e129fe5249b07b27fd40efa6', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/136.0.0.0 Safari/537.36', '2026-03-03 11:55:30', '2026-04-02 09:55:30');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `cart`
--
ALTER TABLE `cart`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_user_product` (`user_id`,`farmer_product_id`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `farmer_product_id` (`farmer_product_id`);

--
-- Indexes for table `farmer_products`
--
ALTER TABLE `farmer_products`
  ADD PRIMARY KEY (`id`),
  ADD KEY `farmer_id` (`farmer_id`),
  ADD KEY `product_id` (`product_id`),
  ADD KEY `status` (`status`);

--
-- Indexes for table `login_attempts`
--
ALTER TABLE `login_attempts`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `orders`
--
ALTER TABLE `orders`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `order_number` (`order_number`),
  ADD KEY `buyer_id` (`buyer_id`),
  ADD KEY `farmer_id` (`farmer_id`),
  ADD KEY `product_id` (`product_id`),
  ADD KEY `farmer_product_id` (`farmer_product_id`),
  ADD KEY `status` (`status`);

--
-- Indexes for table `products`
--
ALTER TABLE `products`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_category` (`category`),
  ADD KEY `idx_price` (`price`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `phone_number` (`phone_number`),
  ADD UNIQUE KEY `email` (`email`);

--
-- Indexes for table `user_sessions`
--
ALTER TABLE `user_sessions`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `session_token` (`session_token`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `idx_token` (`session_token`),
  ADD KEY `idx_expires` (`expires_at`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `cart`
--
ALTER TABLE `cart`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=14;

--
-- AUTO_INCREMENT for table `farmer_products`
--
ALTER TABLE `farmer_products`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=25;

--
-- AUTO_INCREMENT for table `login_attempts`
--
ALTER TABLE `login_attempts`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=33;

--
-- AUTO_INCREMENT for table `orders`
--
ALTER TABLE `orders`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=12;

--
-- AUTO_INCREMENT for table `products`
--
ALTER TABLE `products`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=12;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `user_sessions`
--
ALTER TABLE `user_sessions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=31;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `cart`
--
ALTER TABLE `cart`
  ADD CONSTRAINT `cart_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `cart_ibfk_2` FOREIGN KEY (`farmer_product_id`) REFERENCES `farmer_products` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `farmer_products`
--
ALTER TABLE `farmer_products`
  ADD CONSTRAINT `farmer_products_ibfk_1` FOREIGN KEY (`farmer_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `farmer_products_ibfk_2` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `login_attempts`
--
ALTER TABLE `login_attempts`
  ADD CONSTRAINT `login_attempts_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `orders`
--
ALTER TABLE `orders`
  ADD CONSTRAINT `orders_ibfk_1` FOREIGN KEY (`buyer_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `orders_ibfk_2` FOREIGN KEY (`farmer_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `orders_ibfk_3` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `orders_ibfk_4` FOREIGN KEY (`farmer_product_id`) REFERENCES `farmer_products` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `user_sessions`
--
ALTER TABLE `user_sessions`
  ADD CONSTRAINT `user_sessions_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
