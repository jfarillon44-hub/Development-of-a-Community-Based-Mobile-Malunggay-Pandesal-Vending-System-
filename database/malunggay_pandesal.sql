-- ============================================================================
-- Community-Based Mobile Malunggay Pandesal Vending System
-- with GPS Tracking, Online Ordering, and Audio Announcements
-- Tagline: "Init nga Pandesal, Duol sa Imong Panimalay!"
-- Database Schema & Seed Data for phpMyAdmin (MySQL / MariaDB)
-- ============================================================================

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+08:00";

CREATE DATABASE IF NOT EXISTS `malunggay_pandesal_db`
  DEFAULT CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `malunggay_pandesal_db`;

-- ----------------------------------------------------------------------------
-- 1. Users Table (Customers, Vendors, Administrators)
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `notifications`;
DROP TABLE IF EXISTS `sales_records`;
DROP TABLE IF EXISTS `payments`;
DROP TABLE IF EXISTS `announcements`;
DROP TABLE IF EXISTS `vendor_location_updates`;
DROP TABLE IF EXISTS `order_details`;
DROP TABLE IF EXISTS `orders`;
DROP TABLE IF EXISTS `product_inventory`;
DROP TABLE IF EXISTS `products`;
DROP TABLE IF EXISTS `vendors`;
DROP TABLE IF EXISTS `users`;

CREATE TABLE `users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `full_name` VARCHAR(120) NOT NULL,
  `email` VARCHAR(120) NOT NULL,
  `phone` VARCHAR(30) DEFAULT NULL,
  `address` VARCHAR(255) DEFAULT NULL,
  `barangay` VARCHAR(100) DEFAULT 'Barangay Poblacion, Trento',
  `role` ENUM('customer', 'vendor', 'admin') NOT NULL DEFAULT 'customer',
  `password_hash` VARCHAR(255) NOT NULL,
  `status` ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_email` (`email`),
  KEY `idx_users_role` (`role`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. Vendors Table
-- ----------------------------------------------------------------------------
CREATE TABLE `vendors` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `business_name` VARCHAR(150) NOT NULL,
  `vehicle_info` VARCHAR(120) DEFAULT 'E-Bike Pandesal Cart',
  `route_schedule` VARCHAR(255) DEFAULT 'Daily: 5:30 AM - 10:00 AM & 3:00 PM - 6:00 PM',
  `current_status` ENUM('offline', 'active', 'on_route', 'sold_out') NOT NULL DEFAULT 'on_route',
  `is_sharing_location` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_vendors_user` (`user_id`),
  CONSTRAINT `fk_vendors_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. Products Table
-- ----------------------------------------------------------------------------
CREATE TABLE `products` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(120) NOT NULL,
  `description` TEXT DEFAULT NULL,
  `unit_price` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `unit_label` VARCHAR(50) NOT NULL DEFAULT 'per piece',
  `category` VARCHAR(60) NOT NULL DEFAULT 'Malunggay Pandesal',
  `badge_text` VARCHAR(40) DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. Product Inventory / Availability Table
-- ----------------------------------------------------------------------------
CREATE TABLE `product_inventory` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `vendor_id` INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED NOT NULL,
  `available_qty` INT NOT NULL DEFAULT 0,
  `is_available` TINYINT(1) NOT NULL DEFAULT 1,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_vendor_product` (`vendor_id`, `product_id`),
  CONSTRAINT `fk_inv_vendor` FOREIGN KEY (`vendor_id`) REFERENCES `vendors` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_inv_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. Orders Table
-- ----------------------------------------------------------------------------
CREATE TABLE `orders` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_code` VARCHAR(30) NOT NULL,
  `customer_id` INT UNSIGNED NOT NULL,
  `vendor_id` INT UNSIGNED NOT NULL,
  `fulfillment_type` ENUM('pickup', 'delivery', 'reservation') NOT NULL DEFAULT 'delivery',
  `delivery_address` VARCHAR(255) NOT NULL,
  `contact_phone` VARCHAR(30) NOT NULL,
  `notes` TEXT DEFAULT NULL,
  `total_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `payment_method` ENUM('cash_on_delivery', 'cash_on_pickup') NOT NULL DEFAULT 'cash_on_delivery',
  `payment_status` ENUM('unpaid', 'paid') NOT NULL DEFAULT 'unpaid',
  `order_status` ENUM('pending', 'confirmed', 'preparing', 'ready', 'completed', 'cancelled') NOT NULL DEFAULT 'pending',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_orders_code` (`order_code`),
  KEY `idx_orders_customer` (`customer_id`),
  KEY `idx_orders_vendor_status` (`vendor_id`, `order_status`),
  CONSTRAINT `fk_orders_customer` FOREIGN KEY (`customer_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_orders_vendor` FOREIGN KEY (`vendor_id`) REFERENCES `vendors` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. Order Details Table
-- ----------------------------------------------------------------------------
CREATE TABLE `order_details` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_id` INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED NOT NULL,
  `quantity` INT NOT NULL DEFAULT 1,
  `unit_price` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `subtotal` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  PRIMARY KEY (`id`),
  KEY `idx_od_order` (`order_id`),
  CONSTRAINT `fk_od_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_od_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. Vendor Location Updates (GPS Tracking History)
-- ----------------------------------------------------------------------------
CREATE TABLE `vendor_location_updates` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `vendor_id` INT UNSIGNED NOT NULL,
  `latitude` DECIMAL(10,7) NOT NULL,
  `longitude` DECIMAL(10,7) NOT NULL,
  `location_label` VARCHAR(180) DEFAULT NULL,
  `accuracy_m` DECIMAL(8,2) DEFAULT NULL,
  `status_note` VARCHAR(255) DEFAULT NULL,
  `recorded_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_vlu_vendor_time` (`vendor_id`, `recorded_at`),
  CONSTRAINT `fk_vlu_vendor` FOREIGN KEY (`vendor_id`) REFERENCES `vendors` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 8. Announcements / Audio Messages Table
-- ----------------------------------------------------------------------------
CREATE TABLE `announcements` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `vendor_id` INT UNSIGNED NOT NULL,
  `created_by` INT UNSIGNED NOT NULL,
  `title` VARCHAR(150) NOT NULL,
  `message_text` TEXT NOT NULL,
  `announcement_type` ENUM('arrival', 'route_update', 'stock_alert', 'promo', 'general') NOT NULL DEFAULT 'general',
  `audio_mode` ENUM('tts', 'recorded') NOT NULL DEFAULT 'tts',
  `audio_file_path` VARCHAR(255) DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_ann_vendor_active` (`vendor_id`, `is_active`, `created_at`),
  CONSTRAINT `fk_ann_vendor` FOREIGN KEY (`vendor_id`) REFERENCES `vendors` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ann_user` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 9. Payments Table
-- ----------------------------------------------------------------------------
CREATE TABLE `payments` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_id` INT UNSIGNED NOT NULL,
  `amount_paid` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `payment_method` ENUM('cash_on_delivery', 'cash_on_pickup') NOT NULL DEFAULT 'cash_on_delivery',
  `payment_status` ENUM('unpaid', 'paid') NOT NULL DEFAULT 'unpaid',
  `reference_no` VARCHAR(60) DEFAULT NULL,
  `paid_at` DATETIME DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_payments_order` (`order_id`),
  CONSTRAINT `fk_payments_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 10. Sales Records Table
-- ----------------------------------------------------------------------------
CREATE TABLE `sales_records` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_id` INT UNSIGNED NOT NULL,
  `vendor_id` INT UNSIGNED NOT NULL,
  `total_sales` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `items_sold` INT NOT NULL DEFAULT 0,
  `recorded_date` DATE NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_sales_order` (`order_id`),
  KEY `idx_sales_date` (`recorded_date`),
  CONSTRAINT `fk_sales_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_sales_vendor` FOREIGN KEY (`vendor_id`) REFERENCES `vendors` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 11. Notifications Table (Customer & Vendor Alerts)
-- ----------------------------------------------------------------------------
CREATE TABLE `notifications` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `title` VARCHAR(150) NOT NULL,
  `message` TEXT NOT NULL,
  `is_read` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_notif_user_read` (`user_id`, `is_read`),
  CONSTRAINT `fk_notif_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- SEED DATA
-- Password for ALL demo accounts is: password123
-- Hash generated with PHP password_hash('password123', PASSWORD_BCRYPT)
-- ============================================================================

INSERT INTO `users` (`id`, `full_name`, `email`, `phone`, `address`, `barangay`, `role`, `password_hash`, `status`) VALUES
(1, 'Maria Clara Reyes', 'admin@malunggay.local', '09171000001', 'Poblacion Bakery Hub, Trento', 'Barangay Poblacion, Trento', 'admin', '$2y$10$yFbRt5b4UYYgpS1muqQPa.XbOkrLxkEsfnswGYVMWljErAv7HijUK', 'active'),
(2, 'Mang Juan Dela Cruz', 'vendor@malunggay.local', '09172000002', 'Purok 2 Mobile Bakery Base, Trento', 'Barangay Poblacion, Trento', 'vendor', '$2y$10$yFbRt5b4UYYgpS1muqQPa.XbOkrLxkEsfnswGYVMWljErAv7HijUK', 'active'),
(3, 'Ana Santos', 'customer@malunggay.local', '09173000003', 'Purok 1, Near Trento Municipal Hall', 'Barangay Poblacion, Trento', 'customer', '$2y$10$yFbRt5b4UYYgpS1muqQPa.XbOkrLxkEsfnswGYVMWljErAv7HijUK', 'active'),
(4, 'Carlo Mendoza', 'carlo@malunggay.local', '09173000004', 'Near Trento Public Market', 'Barangay Poblacion, Trento', 'customer', '$2y$10$yFbRt5b4UYYgpS1muqQPa.XbOkrLxkEsfnswGYVMWljErAv7HijUK', 'active'),
(5, 'Liza Bautista', 'liza@malunggay.local', '09173000005', 'Beside Trento Central Elementary School', 'Barangay Cuevas, Trento', 'customer', '$2y$10$yFbRt5b4UYYgpS1muqQPa.XbOkrLxkEsfnswGYVMWljErAv7HijUK', 'active');

INSERT INTO `vendors` (`id`, `user_id`, `business_name`, `vehicle_info`, `route_schedule`, `current_status`, `is_sharing_location`) VALUES
(1, 2, 'Mang Juan Malunggay Pandesal Express', 'Green & Gold E-Trike Cart #01', 'Morning: 5:30 AM - 10:00 AM | Afternoon: 3:00 PM - 6:00 PM', 'on_route', 1);

INSERT INTO `products` (`id`, `name`, `description`, `unit_price`, `unit_label`, `category`, `badge_text`, `is_active`) VALUES
(1, 'Classic Malunggay Pandesal', 'Freshly baked soft Filipino bread roll enriched with organic malunggay leaves and toasted breadcrumbs.', 3.00, 'per piece', 'Classic', 'Best Seller', 1),
(2, 'Malunggay Cheese Pandesal', 'Warm malunggay pandesal filled with creamy melted cheddar cheese inside.', 6.00, 'per piece', 'Filled', 'Customer Favorite', 1),
(3, 'Malunggay Pandesal Family Pack (10 pcs)', 'Ten freshly baked classic malunggay pandesal packed warm for the whole family.', 28.00, 'per pack (10 pcs)', 'Bundle', 'Save ₱2', 1),
(4, 'Malunggay Ube Cheese Pandesal', 'Soft malunggay dough swirled with sweet ube halaya and savory cheese filling.', 8.00, 'per piece', 'Specialty', 'Fresh Batch', 1),
(5, 'Malunggay Tuna Pandesal', 'Savory malunggay pandesal stuffed with seasoned tuna flakes, ideal for merienda.', 10.00, 'per piece', 'Filled', 'Merienda Special', 1);

INSERT INTO `product_inventory` (`vendor_id`, `product_id`, `available_qty`, `is_available`) VALUES
(1, 1, 150, 1),
(1, 2, 80, 1),
(1, 3, 25, 1),
(1, 4, 45, 1),
(1, 5, 30, 1);

-- Seed GPS location trail around Trento, Agusan del Sur (Barangay Poblacion)
INSERT INTO `vendor_location_updates` (`vendor_id`, `latitude`, `longitude`, `location_label`, `accuracy_m`, `status_note`, `recorded_at`) VALUES
(1, 8.0408000, 126.0615000, 'Trento Bakery Hub - Poblacion', 12.00, 'Loaded fresh morning batch of Malunggay Pandesal', DATE_SUB(NOW(), INTERVAL 30 MINUTE)),
(1, 8.0431000, 126.0648000, 'Trento Public Market', 10.50, 'Serving morning commuters and marketgoers', DATE_SUB(NOW(), INTERVAL 18 MINUTE)),
(1, 8.0419000, 126.0634000, 'Trento Municipal Hall, Poblacion', 8.00, 'Currently parked near Trento Municipal Hall for 10 mins', DATE_SUB(NOW(), INTERVAL 5 MINUTE));

INSERT INTO `announcements` (`vendor_id`, `created_by`, `title`, `message_text`, `announcement_type`, `audio_mode`, `audio_file_path`, `is_active`, `created_at`) VALUES
(1, 2, 'Arrived at Trento Municipal Hall!', 'Maayong adlaw Trento! Mang Juan Malunggay Pandesal Express is now at Trento Municipal Hall, Poblacion. Init nga pandesal, duol sa imong panimalay! Order online now while stocks last.', 'arrival', 'tts', NULL, 1, DATE_SUB(NOW(), INTERVAL 5 MINUTE)),
(1, 2, 'Fresh Cheese & Ube Batch Available', 'Good news! Freshly baked Malunggay Cheese and Ube Cheese Pandesal are still hot and available for pickup or doorstep delivery in Trento.', 'stock_alert', 'tts', NULL, 1, DATE_SUB(NOW(), INTERVAL 25 MINUTE));

-- Sample Historical & Active Orders
INSERT INTO `orders` (`id`, `order_code`, `customer_id`, `vendor_id`, `fulfillment_type`, `delivery_address`, `contact_phone`, `notes`, `total_amount`, `payment_method`, `payment_status`, `order_status`, `created_at`) VALUES
(1, 'MP-20261125-001', 3, 1, 'delivery', 'Purok 1, Near Trento Municipal Hall', '09173000003', 'Please ring doorbell upon arrival', 60.00, 'cash_on_delivery', 'paid', 'completed', DATE_SUB(NOW(), INTERVAL 2 DAY)),
(2, 'MP-20261126-002', 4, 1, 'pickup', 'Trento Public Market Stop', '09173000004', 'Pickup in 10 mins', 56.00, 'cash_on_pickup', 'paid', 'completed', DATE_SUB(NOW(), INTERVAL 1 DAY)),
(3, 'MP-20261127-003', 5, 1, 'reservation', 'Beside Trento Central Elementary School', '09173000005', 'Keep warm please', 86.00, 'cash_on_delivery', 'paid', 'completed', DATE_SUB(NOW(), INTERVAL 3 HOUR)),
(4, 'MP-20261127-004', 3, 1, 'delivery', 'Purok 1, Near Trento Municipal Hall', '09173000003', 'Extra toasted if available', 52.00, 'cash_on_delivery', 'unpaid', 'preparing', DATE_SUB(NOW(), INTERVAL 12 MINUTE));

INSERT INTO `order_details` (`order_id`, `product_id`, `quantity`, `unit_price`, `subtotal`) VALUES
(1, 1, 10, 3.00, 30.00),
(1, 2, 5, 6.00, 30.00),
(2, 3, 2, 28.00, 56.00),
(3, 3, 2, 28.00, 56.00),
(3, 5, 3, 10.00, 30.00),
(4, 2, 4, 6.00, 24.00),
(4, 3, 1, 28.00, 28.00);

INSERT INTO `payments` (`order_id`, `amount_paid`, `payment_method`, `payment_status`, `reference_no`, `paid_at`) VALUES
(1, 60.00, 'cash_on_delivery', 'paid', 'CASH-001', DATE_SUB(NOW(), INTERVAL 2 DAY)),
(2, 56.00, 'cash_on_pickup', 'paid', 'CASH-002', DATE_SUB(NOW(), INTERVAL 1 DAY)),
(3, 86.00, 'cash_on_delivery', 'paid', 'CASH-003', DATE_SUB(NOW(), INTERVAL 3 HOUR)),
(4, 0.00, 'cash_on_delivery', 'unpaid', NULL, NULL);

INSERT INTO `sales_records` (`order_id`, `vendor_id`, `total_sales`, `items_sold`, `recorded_date`, `created_at`) VALUES
(1, 1, 60.00, 15, DATE(DATE_SUB(NOW(), INTERVAL 2 DAY)), DATE_SUB(NOW(), INTERVAL 2 DAY)),
(2, 1, 56.00, 2, DATE(DATE_SUB(NOW(), INTERVAL 1 DAY)), DATE_SUB(NOW(), INTERVAL 1 DAY)),
(3, 1, 86.00, 5, CURDATE(), DATE_SUB(NOW(), INTERVAL 3 HOUR));

INSERT INTO `notifications` (`user_id`, `title`, `message`, `is_read`, `created_at`) VALUES
(3, 'Order MP-20261127-004 is now Preparing', 'Mang Juan is preparing your fresh Malunggay Pandesal order.', 0, DATE_SUB(NOW(), INTERVAL 10 MINUTE)),
(2, 'New Order MP-20261127-004 Received', 'Ana Santos placed an order worth ₱52.00 for Purok 1, Near Barangay Hall.', 0, DATE_SUB(NOW(), INTERVAL 12 MINUTE));

COMMIT;
