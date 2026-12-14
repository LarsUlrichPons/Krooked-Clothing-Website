-- Import in phpMyAdmin to create the storefront database and load these products.
-- Re-importing clears previous storefront product tables and restores this catalog.
-- Categories, sizes, and colors are JSON arrays so each product stays in one row.
-- `images` is a JSON list of photo paths: first = main photo, second = shown on hover,
-- the rest become the thumbnails on the product page.

CREATE DATABASE IF NOT EXISTS `krooked_storefront`
  CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
USE `krooked_storefront`;

DROP TABLE IF EXISTS `storefront_product_options`;
DROP TABLE IF EXISTS `storefront_products`;
DROP TABLE IF EXISTS `product_options`;
DROP TABLE IF EXISTS `products`;
DROP TABLE IF EXISTS `categories`;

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

INSERT INTO `products`
  (`id`, `name`, `categories`, `price`, `sizes`, `stock`, `colors`, `image`, `images`, `description`)
VALUES
  (1, 'Krooked Graphic Tee', '["mens"]', 499.00, '["S","M","L"]', '{"S":15,"M":15,"L":15}',
   '[["Black","#111111"]]', NULL, '["images/products/greater-the-leap-tee.jpg","images/products/greater-the-leap-tee.-backjpg.jpg"]', 'The Greater the leap the greater the reward'),
  (2, 'Krooked Graphic Tee', '["mens","womens"]', 499.00, '["S","M","L"]', '{"S":15,"M":15,"L":15}',
   '[["Creme","#ede7de"]]', NULL, '["images/products/good-times-men.jpg","images/products/good-times-women.jpg"]', 'Good times are on the horizon'),
  (3, 'Krooked Graphic Tee', '["mens","womens"]', 499.00, '["S","M","L"]', '{"S":15,"M":15,"L":15}',
   '[["Creme","#ede7de"]]', NULL, '["images/products/operation-on-zero-men.jpg","images/products/operation-on-zero-women.jpg"]', 'Operating on a zero policy'),
  (4, 'Krooked Graphic Tee', '["mens"]', 499.00, '["S","M","L"]', '{"S":15,"M":15,"L":15}',
   '[["Blue","#2563eb"]]', NULL, '["images/products/run-it-back-front.jpg","images/products/run-it-back-back.jpg"]', 'Run it back'),
  (5, 'Krooked Graphic Tee', '["mens","womens"]', 499.00, '["S","M","L"]', '{"S":15,"M":15,"L":15}',
   '[["Creme","#ede7de"]]', NULL, '["images/products/greatness-men.jpg","images/products/greatness-women.jpg"]', 'Inspired by greatness'),
  (6, 'Krooked Graphic Tee', '["womens"]', 499.00, '["S","M","L"]', '{"S":15,"M":15,"L":15}',
   '[["Creme","#ede7de"]]', NULL, '["images/products/ignite-front.jpg","images/products/ignite-back.jpg"]', 'Ignite the spirit'),
  (7, 'Krooked Graphic Tee', '["mens"]', 499.00, '["S","M","L"]', '{"S":15,"M":15,"L":15}',
   '[["Red","#dc2626"]]', NULL, '["images/products/monogchrome-front.jpg","images/products/monogchrome-back.jpg"]', 'Monogcrome'),
  (8, 'Krooked Windbreaker', '["windbreaker"]', 999.00, '["S","M","L"]', '{"S":15,"M":15,"L":15}',
   '[["Black","#111111"]]', NULL, '["images/products/windbreaker-front.jpg","images/products/windbreaker-back.jpg"]', 'Port black');


   -- ---------- Login / accounts ----------
-- Uses IF NOT EXISTS (no DROP) so re-importing this file to reset products
-- does NOT delete customer accounts.

CREATE TABLE IF NOT EXISTS `users` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `email` varchar(255) NOT NULL,
  `password_hash` varchar(255) NOT NULL,          -- from PHP password_hash(), never plain text
  `role` enum('customer','admin') NOT NULL DEFAULT 'customer',
  `email_verified_at` datetime DEFAULT NULL,      -- NULL until the 6-digit code is confirmed
  `last_login_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- One-time 6-digit codes for "verify email" (signup) and "forgot password" (reset).
CREATE TABLE IF NOT EXISTS `auth_codes` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `purpose` enum('signup','reset') NOT NULL,
  `code_hash` varchar(255) NOT NULL,              -- store a hash of the code, not the code
  `attempts` tinyint(3) unsigned NOT NULL DEFAULT 0,   -- lock out after ~5 wrong tries
  `expires_at` datetime NOT NULL,                 -- e.g. now + 10 minutes
  `used_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_auth_codes_user` (`user_id`, `purpose`),
  CONSTRAINT `fk_auth_codes_user` FOREIGN KEY (`user_id`)
    REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;