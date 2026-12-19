CREATE DATABASE IF NOT EXISTS `dodora_db`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `dodora_db`;

CREATE TABLE IF NOT EXISTS `users` (
  `id` VARCHAR(64) NOT NULL PRIMARY KEY,
  `name` VARCHAR(150) NOT NULL,
  `email` VARCHAR(190) NOT NULL UNIQUE,
  `password_hash` VARCHAR(255) NOT NULL,
  `role` ENUM('admin', 'customer') NOT NULL DEFAULT 'customer',
  `phone` VARCHAR(50) NOT NULL DEFAULT '',
  `address` TEXT NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `user_sessions` (
  `token` VARCHAR(128) NOT NULL PRIMARY KEY,
  `user_id` VARCHAR(64) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `expires_at` DATETIME NOT NULL,
  KEY `idx_user_sessions_user` (`user_id`),
  CONSTRAINT `fk_user_sessions_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `products` (
  `id` VARCHAR(64) NOT NULL PRIMARY KEY,
  `handle` VARCHAR(190) NOT NULL UNIQUE,
  `name` VARCHAR(190) NOT NULL,
  `tagline` VARCHAR(255) NOT NULL DEFAULT '',
  `full_title` VARCHAR(255) NOT NULL DEFAULT '',
  `category` ENUM('bath', 'hair', 'skin', 'bundle') NOT NULL DEFAULT 'bath',
  `step` ENUM('mandi', 'lembap', 'rambut', 'bundle') NOT NULL DEFAULT 'mandi',
  `description_json` LONGTEXT NOT NULL,
  `netto_json` TEXT NOT NULL,
  `bpom_json` TEXT NOT NULL,
  `images_json` LONGTEXT NOT NULL,
  `sort_order` INT NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `product_variants` (
  `id` VARCHAR(80) NOT NULL PRIMARY KEY,
  `product_id` VARCHAR(64) NOT NULL,
  `title` VARCHAR(120) NOT NULL,
  `price` INT NOT NULL DEFAULT 0,
  `compare_price` INT NULL,
  `available` TINYINT(1) NOT NULL DEFAULT 1,
  `sort_order` INT NOT NULL DEFAULT 0,
  KEY `idx_variants_product` (`product_id`),
  CONSTRAINT `fk_variants_product`
    FOREIGN KEY (`product_id`) REFERENCES `products` (`id`)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `orders` (
  `id` VARCHAR(64) NOT NULL PRIMARY KEY,
  `customer_email` VARCHAR(190) NOT NULL,
  `customer_name` VARCHAR(150) NOT NULL,
  `phone` VARCHAR(50) NOT NULL,
  `address` TEXT NOT NULL,
  `notes` TEXT NULL,
  `created_at` VARCHAR(64) NOT NULL,
  `subtotal` INT NOT NULL DEFAULT 0,
  `shipping_cost` INT NOT NULL DEFAULT 0,
  `total` INT NOT NULL DEFAULT 0,
  `courier` VARCHAR(120) NOT NULL,
  `payment_method` VARCHAR(120) NOT NULL,
  `tracking_number` VARCHAR(120) NOT NULL,
  `status` ENUM('confirmed', 'processing', 'shipped', 'delivered', 'cancelled') NOT NULL DEFAULT 'confirmed',
  KEY `idx_orders_email` (`customer_email`),
  KEY `idx_orders_tracking` (`tracking_number`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `order_items` (
  `id` INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `order_id` VARCHAR(64) NOT NULL,
  `variant_id` VARCHAR(80) NOT NULL,
  `product_id` VARCHAR(64) NOT NULL,
  `handle` VARCHAR(190) NOT NULL,
  `name` VARCHAR(190) NOT NULL,
  `variant_title` VARCHAR(120) NOT NULL,
  `price` INT NOT NULL,
  `qty` INT NOT NULL,
  `image` LONGTEXT NOT NULL,
  KEY `idx_order_items_order` (`order_id`),
  CONSTRAINT `fk_order_items_order`
    FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `order_timeline` (
  `id` INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `order_id` VARCHAR(64) NOT NULL,
  `status` ENUM('confirmed', 'processing', 'shipped', 'delivered', 'cancelled') NOT NULL,
  `title` VARCHAR(255) NOT NULL,
  `note` TEXT NOT NULL,
  `timestamp` VARCHAR(64) NOT NULL,
  KEY `idx_order_timeline_order` (`order_id`),
  CONSTRAINT `fk_order_timeline_order`
    FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `cart_items` (
  `id` INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `cart_token` VARCHAR(128) NOT NULL,
  `variant_id` VARCHAR(80) NOT NULL,
  `product_id` VARCHAR(64) NOT NULL,
  `handle` VARCHAR(190) NOT NULL,
  `name` VARCHAR(190) NOT NULL,
  `variant_title` VARCHAR(120) NOT NULL,
  `price` INT NOT NULL,
  `qty` INT NOT NULL,
  `image` LONGTEXT NOT NULL,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uniq_cart_variant` (`cart_token`, `variant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `site_config` (
  `config_key` VARCHAR(100) NOT NULL PRIMARY KEY,
  `config_value` LONGTEXT NOT NULL,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
