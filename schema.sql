-- =====================================================================
--  KROOKED storefront: complete database (schema + demo data)
--
--  HOW TO USE
--    phpMyAdmin -> Import -> choose this file -> Go.
--    It creates the database `krooked_storefront`, all tables and demo data.
--
--  WARNING: importing this file again DELETES the existing tables and every
--  account, address and order in them, then restores the demo data.
--
--  DEMO LOGINS (change or delete these before putting the site anywhere public)
--    Admin     admin@krooked.local    Admin123!      -> /admin/login.php
--    Customer  demo@krooked.local     Customer123!   (has saved addresses + order history)
--    Customer  jamie@krooked.local    Customer123!
--    Locked    locked@krooked.local   Customer123!   (shows the "account locked" feature)
--
--  TABLES
--    products      the catalog (sizes, stock, colors and photos are JSON)
--    users         customer + admin accounts (role column), lock flag
--    auth_codes    one-time 6-digit codes for e-mail verification / password reset
--    addresses     saved delivery addresses (one default per customer)
--    orders        one row per order (status, payment status, delivery details)
--    order_items   the items of each order, copied at purchase time
-- =====================================================================

CREATE DATABASE IF NOT EXISTS `krooked_storefront`
  CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
USE `krooked_storefront`;

-- Start clean (children first, because of the foreign keys). The last four are tables from the very first version.
DROP TABLE IF EXISTS `order_items`;
DROP TABLE IF EXISTS `orders`;
DROP TABLE IF EXISTS `addresses`;
DROP TABLE IF EXISTS `auth_codes`;
DROP TABLE IF EXISTS `users`;
DROP TABLE IF EXISTS `products`;
DROP TABLE IF EXISTS `storefront_product_options`;
DROP TABLE IF EXISTS `storefront_products`;
DROP TABLE IF EXISTS `product_options`;
DROP TABLE IF EXISTS `categories`;

-- ---------------------------------------------------------------------
--  Products
--  categories / sizes / colors / stock / images are JSON so a product stays in one row.
--  stock  = {"S":15,"M":15,"L":15}   (units per size)
--  colors = [["Black","#111111"]]    (name + hex swatch)
--  images = ["images/products/a.jpg","images/products/b.jpg"]  first = main photo, second = hover photo
-- ---------------------------------------------------------------------
CREATE TABLE `products` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `categories` json NOT NULL,
  `price` decimal(10,2) NOT NULL,
  `sizes` json NOT NULL,
  `stock` json NOT NULL,
  `colors` json NOT NULL,
  `image` varchar(500) DEFAULT NULL,
  `images` json DEFAULT NULL,
  `description` text NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------------------------------------------------------------------
--  Users (customers and admins)
--  password_hash comes from PHP password_hash(); plain passwords are never stored.
-- ---------------------------------------------------------------------
CREATE TABLE `users` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `email` varchar(255) NOT NULL,
  `full_name` varchar(120) DEFAULT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `password_hash` varchar(255) NOT NULL,
  `role` enum('customer','admin') NOT NULL DEFAULT 'customer',
  `avatar` varchar(255) DEFAULT NULL,                 -- profile photo path
  `email_verified_at` datetime DEFAULT NULL,          -- NULL until the 6-digit code is confirmed
  `locked_at` datetime DEFAULT NULL,                  -- set by an admin: the account cannot sign in
  `setup_completed_at` datetime DEFAULT NULL,         -- NULL until the first-time setup is finished or skipped
  `last_login_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- One-time codes for "verify e-mail" (signup) and "forgot password" (reset). Only a hash of the code is stored.
CREATE TABLE `auth_codes` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `purpose` enum('signup','reset') NOT NULL,
  `code_hash` varchar(255) NOT NULL,
  `attempts` tinyint(3) unsigned NOT NULL DEFAULT 0,  -- the code is burned after 5 wrong tries
  `expires_at` datetime NOT NULL,
  `used_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_auth_codes_user` (`user_id`, `purpose`),
  CONSTRAINT `fk_auth_codes_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------------------------------------------------------------------
--  Saved delivery addresses (the default one is filled in at checkout)
-- ---------------------------------------------------------------------
CREATE TABLE `addresses` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `label` varchar(40) NOT NULL DEFAULT '',
  `full_name` varchar(120) NOT NULL,
  `phone` varchar(11) NOT NULL,
  `street` varchar(200) NOT NULL,
  `barangay` varchar(120) NOT NULL,
  `city` varchar(120) NOT NULL,
  `postal` varchar(4) NOT NULL,
  `is_default` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_addresses_user` (`user_id`),
  CONSTRAINT `fk_addresses_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------------------------------------------------------------------
--  Orders
--  status          pending -> processing (preparing) -> shipped (delivering) -> completed, or cancelled
--  payment_status  unpaid (COD) | pending_review (GCash receipt waiting) | paid | rejected
-- ---------------------------------------------------------------------
CREATE TABLE `orders` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `order_no` varchar(24) NOT NULL,
  `user_id` int(10) unsigned NOT NULL,
  `status` enum('pending','processing','shipped','completed','cancelled') NOT NULL DEFAULT 'pending',
  `payment_status` enum('unpaid','pending_review','paid','rejected') NOT NULL DEFAULT 'unpaid',
  `payment_method` varchar(30) NOT NULL,
  `shipping_method` varchar(40) NOT NULL,
  `shipping_fee` decimal(10,2) NOT NULL,
  `subtotal` decimal(10,2) NOT NULL,
  `total` decimal(10,2) NOT NULL,
  `ship_name` varchar(120) NOT NULL,
  `ship_phone` varchar(11) NOT NULL,
  `ship_street` varchar(200) NOT NULL,
  `ship_barangay` varchar(120) NOT NULL,
  `ship_city` varchar(120) NOT NULL,
  `ship_postal` varchar(4) NOT NULL,
  `gcash_name` varchar(120) DEFAULT NULL,
  `gcash_ref` varchar(16) DEFAULT NULL,
  `receipt_path` varchar(255) DEFAULT NULL,            -- GCash screenshot, served only through receipt.php
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_orders_no` (`order_no`),
  KEY `idx_orders_user` (`user_id`, `id`),
  CONSTRAINT `fk_orders_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Items keep their own copy of the name, price and photo, so old orders stay correct if a product changes or is deleted.
CREATE TABLE `order_items` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `order_id` int(10) unsigned NOT NULL,
  `product_id` int(10) unsigned NOT NULL,
  `name` varchar(255) NOT NULL,
  `size` varchar(20) NOT NULL,
  `color` varchar(60) NOT NULL DEFAULT '',
  `price` decimal(10,2) NOT NULL,
  `qty` smallint(5) unsigned NOT NULL,
  `image` varchar(500) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  KEY `idx_items_order` (`order_id`),
  CONSTRAINT `fk_items_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- =====================================================================
--  DEMO DATA
-- =====================================================================

-- Products. Stock already reflects the demo orders below (cancelled orders are put back).
-- Two sizes are low on purpose so the admin "Low stock alert" has something to show.
INSERT INTO `products`
  (`id`, `name`, `categories`, `price`, `sizes`, `stock`, `colors`, `image`, `images`, `description`)
VALUES
  (1, 'Krooked Graphic Tee', '["mens"]', 499.00, '["S","M","L"]', '{"S":15,"M":14,"L":15}',
   '[["Black","#111111"]]', NULL, '["images/products/greater-the-leap-tee.jpg","images/products/greater-the-leap-tee.-backjpg.jpg"]', 'The Greater the leap the greater the reward'),
  (2, 'Krooked Graphic Tee', '["mens","womens"]', 499.00, '["S","M","L"]', '{"S":15,"M":14,"L":15}',
   '[["Creme","#ede7de"]]', NULL, '["images/products/good-times-men.jpg","images/products/good-times-women.jpg"]', 'Good times are on the horizon'),
  (3, 'Krooked Graphic Tee', '["mens","womens"]', 499.00, '["S","M","L"]', '{"S":13,"M":15,"L":15}',
   '[["Creme","#ede7de"]]', NULL, '["images/products/operation-on-zero-men.jpg","images/products/operation-on-zero-women.jpg"]', 'Operating on a zero policy'),
  (4, 'Krooked Graphic Tee', '["mens"]', 499.00, '["S","M","L"]', '{"S":15,"M":0,"L":14}',
   '[["Blue","#2563eb"]]', NULL, '["images/products/run-it-back-front.jpg","images/products/run-it-back-back.jpg"]', 'Run it back'),
  (5, 'Krooked Graphic Tee', '["mens","womens"]', 499.00, '["S","M","L"]', '{"S":15,"M":14,"L":15}',
   '[["Creme","#ede7de"]]', NULL, '["images/products/greatness-men.jpg","images/products/greatness-women.jpg"]', 'Inspired by greatness'),
  (6, 'Krooked Graphic Tee', '["womens"]', 499.00, '["S","M","L"]', '{"S":14,"M":15,"L":2}',
   '[["Creme","#ede7de"]]', NULL, '["images/products/ignite-front.jpg","images/products/ignite-back.jpg"]', 'Ignite the spirit'),
  (7, 'Krooked Graphic Tee', '["mens"]', 499.00, '["S","M","L"]', '{"S":15,"M":15,"L":15}',
   '[["Red","#dc2626"]]', NULL, '["images/products/monogchrome-front.jpg","images/products/monogchrome-back.jpg"]', 'Monogcrome'),
  (8, 'Krooked Windbreaker', '["windbreaker"]', 999.00, '["S","M","L"]', '{"S":15,"M":14,"L":14}',
   '[["Black","#111111"]]', NULL, '["images/products/windbreaker-front.jpg","images/products/windbreaker-back.jpg"]', 'Port black');

-- Accounts (the passwords are bcrypt hashes of the demo passwords listed at the top)
INSERT INTO `users`
  (`id`, `email`, `full_name`, `phone`, `password_hash`, `role`, `email_verified_at`, `locked_at`, `setup_completed_at`, `last_login_at`)
VALUES
  (1, 'admin@krooked.local',  'Store Admin',    NULL,          '$2a$10$t4KIw9GpDxZJRHH37RN14.dePV7EIx0ejDNUd0ONwa675kt6MDF5W', 'admin',    NOW(), NULL,  NOW(), NULL),
  (2, 'demo@krooked.local',   'Demo Customer',  '09171234567', '$2a$10$cIG46.ShJpRddCEPb7dC2.SkawRHMIcrXmJFMX6Zv2Os3f5MQYA9y',  'customer', NOW(), NULL,  NOW(), NULL),
  (3, 'jamie@krooked.local',  'Jamie Cruz',     '09181234567', '$2a$10$cIG46.ShJpRddCEPb7dC2.SkawRHMIcrXmJFMX6Zv2Os3f5MQYA9y',  'customer', NOW(), NULL,  NOW(), NULL),
  (4, 'locked@krooked.local', 'Locked Example', '09191234567', '$2a$10$cIG46.ShJpRddCEPb7dC2.SkawRHMIcrXmJFMX6Zv2Os3f5MQYA9y',  'customer', NOW(), NOW(), NOW(), NULL);

-- Saved addresses (the demo customer has two, so the checkout address picker shows up)
INSERT INTO `addresses`
  (`user_id`, `label`, `full_name`, `phone`, `street`, `barangay`, `city`, `postal`, `is_default`)
VALUES
  (2, 'Home', 'Demo Customer', '09171234567', '123 Sampaguita Street', 'Barangay 1',  'Quezon City', '1100', 1),
  (2, 'Work', 'Demo Customer', '09171234567', '45 Rizal Avenue',       'Poblacion',    'Makati City', '1210', 0),
  (3, 'Home', 'Jamie Cruz',    '09181234567', '7 Mabini Street',       'San Roque',    'Manila',      '1000', 1);

-- Orders in every status. Dates are relative to the import, so the dashboard chart is never empty.
-- (GCash demo orders have no receipt image attached.)
INSERT INTO `orders`
  (`id`, `order_no`, `user_id`, `status`, `payment_status`, `payment_method`, `shipping_method`, `shipping_fee`, `subtotal`, `total`,
   `ship_name`, `ship_phone`, `ship_street`, `ship_barangay`, `ship_city`, `ship_postal`, `gcash_name`, `gcash_ref`, `created_at`)
VALUES
  (1, 'KR-DEMO-0001', 2, 'completed',  'paid',           'Cash on Delivery', 'J&T Express',   45.00, 1498.00, 1543.00,
   'Demo Customer', '09171234567', '123 Sampaguita Street', 'Barangay 1', 'Quezon City', '1100', NULL, NULL, DATE_SUB(NOW(), INTERVAL 5 DAY)),
  (2, 'KR-DEMO-0002', 2, 'completed',  'paid',           'GCash',            'Flash Express', 38.00,  998.00, 1036.00,
   'Demo Customer', '09171234567', '123 Sampaguita Street', 'Barangay 1', 'Quezon City', '1100', 'Demo Customer', '1234567890123', DATE_SUB(NOW(), INTERVAL 3 DAY)),
  (3, 'KR-DEMO-0003', 3, 'pending',    'pending_review', 'GCash',            'Ninja Van',     45.00,  998.00, 1043.00,
   'Jamie Cruz', '09181234567', '7 Mabini Street', 'San Roque', 'Manila', '1000', 'Jamie Cruz', '9876543210987', DATE_SUB(NOW(), INTERVAL 1 DAY)),
  (4, 'KR-DEMO-0004', 3, 'processing', 'unpaid',         'Cash on Delivery', 'J&T Express',   45.00,  499.00,  544.00,
   'Jamie Cruz', '09181234567', '7 Mabini Street', 'San Roque', 'Manila', '1000', NULL, NULL, DATE_SUB(NOW(), INTERVAL 2 DAY)),
  (5, 'KR-DEMO-0005', 2, 'shipped',    'unpaid',         'Cash on Delivery', 'Ninja Van',     45.00,  499.00,  544.00,
   'Demo Customer', '09171234567', '45 Rizal Avenue', 'Poblacion', 'Makati City', '1210', NULL, NULL, DATE_SUB(NOW(), INTERVAL 1 DAY)),
  (6, 'KR-DEMO-0006', 3, 'cancelled',  'unpaid',         'Cash on Delivery', 'J&T Express',   45.00,  499.00,  544.00,
   'Jamie Cruz', '09181234567', '7 Mabini Street', 'San Roque', 'Manila', '1000', NULL, NULL, DATE_SUB(NOW(), INTERVAL 4 DAY)),
  (7, 'KR-DEMO-0007', 2, 'pending',    'pending_review', 'GCash',            'Flash Express', 38.00,  999.00, 1037.00,
   'Demo Customer', '09171234567', '123 Sampaguita Street', 'Barangay 1', 'Quezon City', '1100', 'Demo Customer', '5555555555555', NOW());

INSERT INTO `order_items` (`order_id`, `product_id`, `name`, `size`, `color`, `price`, `qty`, `image`)
VALUES
  (1, 1, 'Krooked Graphic Tee - The Greater the leap the greater the reward', 'M', 'Black', 499.00, 1, 'images/products/greater-the-leap-tee.jpg'),
  (1, 8, 'Krooked Windbreaker - Port black',                                  'L', 'Black', 999.00, 1, 'images/products/windbreaker-front.jpg'),
  (2, 3, 'Krooked Graphic Tee - Operating on a zero policy',                  'S', 'Creme', 499.00, 2, 'images/products/operation-on-zero-men.jpg'),
  (3, 4, 'Krooked Graphic Tee - Run it back',                                 'L', 'Blue',  499.00, 1, 'images/products/run-it-back-front.jpg'),
  (3, 5, 'Krooked Graphic Tee - Inspired by greatness',                       'M', 'Creme', 499.00, 1, 'images/products/greatness-men.jpg'),
  (4, 2, 'Krooked Graphic Tee - Good times are on the horizon',               'M', 'Creme', 499.00, 1, 'images/products/good-times-men.jpg'),
  (5, 6, 'Krooked Graphic Tee - Ignite the spirit',                           'S', 'Creme', 499.00, 1, 'images/products/ignite-front.jpg'),
  (6, 7, 'Krooked Graphic Tee - Monogcrome',                                  'L', 'Red',   499.00, 1, 'images/products/monogchrome-front.jpg'),
  (7, 8, 'Krooked Windbreaker - Port black',                                  'M', 'Black', 999.00, 1, 'images/products/windbreaker-front.jpg');