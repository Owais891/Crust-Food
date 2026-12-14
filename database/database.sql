-- =====================================================================
-- CRUST FOOD - Restaurant Management System
-- Database: crust_food_db
-- Engine: MySQL 8+ / MariaDB 10.4+
-- =====================================================================
-- HOW TO IMPORT:
-- 1. Open phpMyAdmin (http://localhost/phpmyadmin)
-- 2. Click "Import" tab
-- 3. Choose this file and click "Go"
-- OR run: mysql -u root -p < database.sql
-- =====================================================================

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET time_zone = "+00:00";
SET FOREIGN_KEY_CHECKS = 0;

CREATE DATABASE IF NOT EXISTS `crust_food_db`
  DEFAULT CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `crust_food_db`;

DROP TABLE IF EXISTS `supplier_payments`;

-- =====================================================================
-- 1. ROLES
-- =====================================================================
DROP TABLE IF EXISTS `roles`;
CREATE TABLE `roles` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(50) NOT NULL,
  `description` VARCHAR(255) DEFAULT NULL,
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_role_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 2. PERMISSIONS
-- =====================================================================
DROP TABLE IF EXISTS `permissions`;
CREATE TABLE `permissions` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(100) NOT NULL,
  `module` VARCHAR(50) DEFAULT NULL,
  `description` VARCHAR(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_perm_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 3. ROLE_PERMISSIONS
-- =====================================================================
DROP TABLE IF EXISTS `role_permissions`;
CREATE TABLE `role_permissions` (
  `role_id` INT UNSIGNED NOT NULL,
  `permission_id` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`role_id`,`permission_id`),
  KEY `idx_rp_perm` (`permission_id`),
  CONSTRAINT `fk_rp_role` FOREIGN KEY (`role_id`) REFERENCES `roles`(`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_rp_perm` FOREIGN KEY (`permission_id`) REFERENCES `permissions`(`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 4. USERS  (admin / staff accounts)
-- =====================================================================
DROP TABLE IF EXISTS `users`;
CREATE TABLE `users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `role_id` INT UNSIGNED NOT NULL,
  `name` VARCHAR(100) NOT NULL,
  `email` VARCHAR(150) DEFAULT NULL,
  `username` VARCHAR(80) NOT NULL,
  `password` VARCHAR(255) NOT NULL,
  `phone` VARCHAR(30) DEFAULT NULL,
  `avatar` VARCHAR(255) DEFAULT NULL,
  `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
  `reset_token` VARCHAR(255) DEFAULT NULL,
  `reset_expires` DATETIME DEFAULT NULL,
  `last_login` DATETIME DEFAULT NULL,
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_user_email` (`email`),
  UNIQUE KEY `uniq_user_username` (`username`),
  KEY `idx_user_role` (`role_id`),
  CONSTRAINT `fk_user_role` FOREIGN KEY (`role_id`) REFERENCES `roles`(`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 5. CATEGORIES  (food categories)
-- =====================================================================
DROP TABLE IF EXISTS `categories`;
CREATE TABLE `categories` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(100) NOT NULL,
  `description` VARCHAR(255) DEFAULT NULL,
  `image` VARCHAR(255) DEFAULT NULL,
  `sort_order` INT NOT NULL DEFAULT 0,
  `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_cat_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 6. FOOD_ITEMS
-- =====================================================================
DROP TABLE IF EXISTS `food_item_sizes`;
DROP TABLE IF EXISTS `food_items`;
CREATE TABLE `food_items` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `category_id` INT UNSIGNED NOT NULL,
  `name` VARCHAR(150) NOT NULL,
  `description` TEXT DEFAULT NULL,
  `price` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `image` VARCHAR(255) DEFAULT NULL,
  `prep_time` INT NOT NULL DEFAULT 15 COMMENT 'preparation time in minutes',
  `is_available` TINYINT(1) NOT NULL DEFAULT 1,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `is_featured` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_food_cat` (`category_id`),
  KEY `idx_food_featured` (`is_featured`),
  CONSTRAINT `fk_food_cat` FOREIGN KEY (`category_id`) REFERENCES `categories`(`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `food_item_sizes` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `food_id` INT UNSIGNED NOT NULL,
  `size_name` VARCHAR(40) NOT NULL,
  `price` DECIMAL(10,2) NOT NULL,
  `is_available` TINYINT(1) NOT NULL DEFAULT 1,
  `sort_order` INT NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_food_size` (`food_id`,`size_name`),
  CONSTRAINT `fk_food_size_item` FOREIGN KEY (`food_id`) REFERENCES `food_items`(`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 7. CUSTOMERS
-- =====================================================================
DROP TABLE IF EXISTS `customers`;
CREATE TABLE `customers` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(120) NOT NULL,
  `email` VARCHAR(150) DEFAULT NULL,
  `phone` VARCHAR(30) NOT NULL,
  `address` TEXT DEFAULT NULL,
  `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
  `reset_token` VARCHAR(255) DEFAULT NULL,
  `reset_expires` DATETIME DEFAULT NULL,
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_cust_email` (`email`),
  KEY `idx_cust_phone` (`phone`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 8. ORDERS
-- =====================================================================
DROP TABLE IF EXISTS `orders`;
CREATE TABLE `orders` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_number` VARCHAR(30) NOT NULL,
  `customer_id` INT UNSIGNED DEFAULT NULL,
  `customer_name` VARCHAR(150) DEFAULT NULL,
  `customer_phone` VARCHAR(30) DEFAULT NULL,
  `order_type` ENUM('dine_in','takeaway','delivery') NOT NULL,
  `table_id` INT UNSIGNED DEFAULT NULL,
  `delivery_address` TEXT DEFAULT NULL,
  `delivery_charge` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `subtotal` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `discount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `discount_type` ENUM('fixed','percent') NOT NULL DEFAULT 'fixed',
  `tax` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `total` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `payment_method` VARCHAR(40) DEFAULT NULL,
  `payment_status` ENUM('paid','failed','refunded') NOT NULL DEFAULT 'failed',
  `status` ENUM('pending','accepted','confirmed','preparing','ready','served','out_for_delivery','completed','delivered','cancelled') NOT NULL DEFAULT 'pending',
  `cancel_reason` VARCHAR(255) DEFAULT NULL,
  `special_instructions` TEXT DEFAULT NULL,
  `inventory_deducted` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'prevents double deduction',
  `edit_revision` INT UNSIGNED NOT NULL DEFAULT 0,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_order_no` (`order_number`),
  KEY `idx_order_customer` (`customer_id`),
  KEY `idx_order_status` (`status`),
  KEY `idx_order_type` (`order_type`),
  KEY `idx_order_created` (`created_at`),
  KEY `idx_order_table` (`table_id`),
  CONSTRAINT `fk_order_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_order_table` FOREIGN KEY (`table_id`) REFERENCES `tables`(`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 9. ORDER_ITEMS
-- =====================================================================
DROP TABLE IF EXISTS `order_items`;
CREATE TABLE `order_items` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_id` INT UNSIGNED NOT NULL,
  `food_id` INT UNSIGNED NOT NULL,
  `food_name` VARCHAR(150) NOT NULL,
  `price` DECIMAL(10,2) NOT NULL,
  `quantity` INT NOT NULL DEFAULT 1,
  `original_quantity` INT NOT NULL DEFAULT 1,
  `cancelled_quantity` INT NOT NULL DEFAULT 0,
  `item_status` ENUM('active','cancelled','removed') NOT NULL DEFAULT 'active',
  `subtotal` DECIMAL(10,2) NOT NULL,
  `notes` VARCHAR(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_oi_order` (`order_id`),
  KEY `idx_oi_food` (`food_id`),
  CONSTRAINT `fk_oi_order` FOREIGN KEY (`order_id`) REFERENCES `orders`(`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_oi_food` FOREIGN KEY (`food_id`) REFERENCES `food_items`(`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 10. ORDER_STATUS_HISTORY
-- =====================================================================
DROP TABLE IF EXISTS `order_status_history`;
CREATE TABLE `order_status_history` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_id` INT UNSIGNED NOT NULL,
  `status` VARCHAR(40) NOT NULL,
  `note` VARCHAR(255) DEFAULT NULL,
  `changed_by` INT UNSIGNED DEFAULT NULL,
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_osh_order` (`order_id`),
  CONSTRAINT `fk_osh_order` FOREIGN KEY (`order_id`) REFERENCES `orders`(`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `order_modifications` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_id` INT UNSIGNED NOT NULL,
  `revision` INT UNSIGNED NOT NULL DEFAULT 1,
  `reason` VARCHAR(255) NOT NULL,
  `before_snapshot` JSON NOT NULL,
  `after_snapshot` JSON NOT NULL,
  `changed_by` INT UNSIGNED DEFAULT NULL,
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_order_revision` (`order_id`,`revision`),
  KEY `idx_mod_order` (`order_id`),
  CONSTRAINT `fk_mod_order` FOREIGN KEY (`order_id`) REFERENCES `orders`(`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_mod_user` FOREIGN KEY (`changed_by`) REFERENCES `users`(`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 11. TABLES  (restaurant tables)
-- =====================================================================
DROP TABLE IF EXISTS `tables`;
CREATE TABLE `tables` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `table_number` VARCHAR(20) NOT NULL,
  `capacity` INT NOT NULL DEFAULT 4,
  `location` VARCHAR(80) DEFAULT NULL,
  `status` ENUM('available','occupied','reserved','cleaning') NOT NULL DEFAULT 'available',
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_table_no` (`table_number`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 12. RESERVATIONS
-- =====================================================================
DROP TABLE IF EXISTS `reservations`;
CREATE TABLE `reservations` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `table_id` INT UNSIGNED DEFAULT NULL,
  `customer_name` VARCHAR(150) NOT NULL,
  `customer_phone` VARCHAR(30) NOT NULL,
  `party_size` INT NOT NULL DEFAULT 1,
  `reservation_date` DATE NOT NULL,
  `reservation_time` TIME NOT NULL,
  `status` ENUM('pending','confirmed','seated','cancelled','no_show') NOT NULL DEFAULT 'pending',
  `note` TEXT DEFAULT NULL,
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_resv_table` (`table_id`),
  KEY `idx_resv_date` (`reservation_date`),
  CONSTRAINT `fk_resv_table` FOREIGN KEY (`table_id`) REFERENCES `tables`(`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 13. PAYMENTS
-- =====================================================================
DROP TABLE IF EXISTS `payments`;
CREATE TABLE `payments` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `payment_number` VARCHAR(30) NOT NULL,
  `order_id` INT UNSIGNED NOT NULL,
  `amount` DECIMAL(10,2) NOT NULL,
  `method` ENUM('cash','card','bank_transfer','jazzcash','easypaisa') NOT NULL,
  `status` ENUM('paid','failed','refunded') NOT NULL DEFAULT 'paid',
  `reference` VARCHAR(150) DEFAULT NULL,
  `received_by` INT UNSIGNED DEFAULT NULL,
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_pay_no` (`payment_number`),
  KEY `idx_pay_order` (`order_id`),
  CONSTRAINT `fk_pay_order` FOREIGN KEY (`order_id`) REFERENCES `orders`(`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 14. PAYMENT_REFUNDS
-- =====================================================================
DROP TABLE IF EXISTS `payment_refunds`;
CREATE TABLE `payment_refunds` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `payment_id` INT UNSIGNED NOT NULL,
  `amount` DECIMAL(10,2) NOT NULL,
  `reason` VARCHAR(255) DEFAULT NULL,
  `processed_by` INT UNSIGNED DEFAULT NULL,
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_ref_pay` (`payment_id`),
  CONSTRAINT `fk_ref_pay` FOREIGN KEY (`payment_id`) REFERENCES `payments`(`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 15. INVENTORY_CATEGORIES
-- =====================================================================
DROP TABLE IF EXISTS `inventory_categories`;
CREATE TABLE `inventory_categories` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(100) NOT NULL,
  `description` VARCHAR(255) DEFAULT NULL,
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_invcat_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 16. INVENTORY_ITEMS
-- =====================================================================
DROP TABLE IF EXISTS `inventory_items`;
CREATE TABLE `inventory_items` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `category_id` INT UNSIGNED DEFAULT NULL,
  `name` VARCHAR(150) NOT NULL,
  `unit` VARCHAR(20) NOT NULL DEFAULT 'kg',
  `quantity` DECIMAL(12,3) NOT NULL DEFAULT 0.000,
  `min_quantity` DECIMAL(12,3) NOT NULL DEFAULT 0.000,
  `unit_cost` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `expiry_date` DATE DEFAULT NULL,
  `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_inv_cat` (`category_id`),
  KEY `idx_inv_name` (`name`),
  CONSTRAINT `fk_inv_cat` FOREIGN KEY (`category_id`) REFERENCES `inventory_categories`(`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 17. INVENTORY_TRANSACTIONS  (purchases / usage / damage / adjustments)
-- =====================================================================
DROP TABLE IF EXISTS `inventory_transactions`;
CREATE TABLE `inventory_transactions` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `item_id` INT UNSIGNED NOT NULL,
  `type` ENUM('purchase','usage','damage','adjustment') NOT NULL,
  `quantity` DECIMAL(12,3) NOT NULL COMMENT 'Adjustment quantities are signed; all other transaction types use positive quantities',
  `unit_cost` DECIMAL(10,2) DEFAULT 0.00,
  `reference` VARCHAR(150) DEFAULT NULL COMMENT 'order number or purchase id',
  `note` VARCHAR(255) DEFAULT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_it_item` (`item_id`),
  KEY `idx_it_type` (`type`),
  CONSTRAINT `fk_it_item` FOREIGN KEY (`item_id`) REFERENCES `inventory_items`(`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 18. RECIPES  (one per food item)
-- =====================================================================
DROP TABLE IF EXISTS `recipes`;
CREATE TABLE `recipes` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `food_id` INT UNSIGNED NOT NULL,
  `yield` DECIMAL(10,3) NOT NULL DEFAULT 1.000,
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_recipe_food` (`food_id`),
  CONSTRAINT `fk_recipe_food` FOREIGN KEY (`food_id`) REFERENCES `food_items`(`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 19. RECIPE_INGREDIENTS
-- =====================================================================
DROP TABLE IF EXISTS `recipe_ingredients`;
CREATE TABLE `recipe_ingredients` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `recipe_id` INT UNSIGNED NOT NULL,
  `item_id` INT UNSIGNED NOT NULL,
  `quantity` DECIMAL(12,3) NOT NULL,
  `unit` VARCHAR(20) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_ri_pair` (`recipe_id`,`item_id`),
  KEY `idx_ri_item` (`item_id`),
  CONSTRAINT `fk_ri_recipe` FOREIGN KEY (`recipe_id`) REFERENCES `recipes`(`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_ri_item` FOREIGN KEY (`item_id`) REFERENCES `inventory_items`(`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 20. SUPPLIERS
-- =====================================================================
DROP TABLE IF EXISTS `suppliers`;
CREATE TABLE `suppliers` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(150) NOT NULL,
  `contact_person` VARCHAR(100) DEFAULT NULL,
  `phone` VARCHAR(30) DEFAULT NULL,
  `email` VARCHAR(150) DEFAULT NULL,
  `address` TEXT DEFAULT NULL,
  `outstanding` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_supp_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 21. PURCHASES
-- =====================================================================
DROP TABLE IF EXISTS `purchases`;
CREATE TABLE `purchases` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `purchase_number` VARCHAR(30) NOT NULL,
  `supplier_id` INT UNSIGNED NOT NULL,
  `total` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `paid` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `status` ENUM('pending','received','cancelled') NOT NULL DEFAULT 'pending',
  `note` TEXT DEFAULT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_pur_no` (`purchase_number`),
  KEY `idx_pur_supp` (`supplier_id`),
  CONSTRAINT `fk_pur_supp` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers`(`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `supplier_payments` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `supplier_id` INT UNSIGNED NOT NULL,
  `purchase_id` INT UNSIGNED DEFAULT NULL,
  `amount` DECIMAL(12,2) NOT NULL,
  `method` ENUM('cash','card','bank_transfer','jazzcash','easypaisa') NOT NULL,
  `reference` VARCHAR(150) DEFAULT NULL,
  `recorded_by` INT UNSIGNED DEFAULT NULL,
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_supplier_pay_supplier` (`supplier_id`),
  KEY `idx_supplier_pay_purchase` (`purchase_id`),
  CONSTRAINT `fk_crust_supplier_payment_supplier` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers`(`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_crust_supplier_payment_purchase` FOREIGN KEY (`purchase_id`) REFERENCES `purchases`(`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_supplier_pay_user` FOREIGN KEY (`recorded_by`) REFERENCES `users`(`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 22. PURCHASE_ITEMS
-- =====================================================================
DROP TABLE IF EXISTS `purchase_items`;
CREATE TABLE `purchase_items` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `purchase_id` INT UNSIGNED NOT NULL,
  `item_id` INT UNSIGNED NOT NULL,
  `quantity` DECIMAL(12,3) NOT NULL,
  `unit_cost` DECIMAL(10,2) NOT NULL,
  `subtotal` DECIMAL(12,2) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_pi_pur` (`purchase_id`),
  KEY `idx_pi_item` (`item_id`),
  CONSTRAINT `fk_pi_pur` FOREIGN KEY (`purchase_id`) REFERENCES `purchases`(`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_pi_item` FOREIGN KEY (`item_id`) REFERENCES `inventory_items`(`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 23. EMPLOYEES
-- =====================================================================
DROP TABLE IF EXISTS `employees`;
CREATE TABLE `employees` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(120) NOT NULL,
  `role` VARCHAR(60) NOT NULL,
  `phone` VARCHAR(30) DEFAULT NULL,
  `email` VARCHAR(150) DEFAULT NULL,
  `address` TEXT DEFAULT NULL,
  `salary` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `joining_date` DATE NOT NULL,
  `status` ENUM('active','inactive','terminated') NOT NULL DEFAULT 'active',
  `avatar` VARCHAR(255) DEFAULT NULL,
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_emp_role` (`role`),
  KEY `idx_emp_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 24. ATTENDANCE
-- =====================================================================
DROP TABLE IF EXISTS `attendance`;
CREATE TABLE `attendance` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `employee_id` INT UNSIGNED NOT NULL,
  `date` DATE NOT NULL,
  `check_in` TIME DEFAULT NULL,
  `check_out` TIME DEFAULT NULL,
  `status` ENUM('present','absent','late','half_day','leave') NOT NULL DEFAULT 'present',
  `note` VARCHAR(255) DEFAULT NULL,
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_att_emp_date` (`employee_id`,`date`),
  KEY `idx_att_date` (`date`),
  CONSTRAINT `fk_att_emp` FOREIGN KEY (`employee_id`) REFERENCES `employees`(`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 25. EXPENSE_CATEGORIES
-- =====================================================================
DROP TABLE IF EXISTS `expense_categories`;
CREATE TABLE `expense_categories` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(100) NOT NULL,
  `description` VARCHAR(255) DEFAULT NULL,
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_expcat_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 26. EXPENSES
-- =====================================================================
DROP TABLE IF EXISTS `expenses`;
CREATE TABLE `expenses` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `category_id` INT UNSIGNED DEFAULT NULL,
  `title` VARCHAR(150) NOT NULL,
  `description` TEXT DEFAULT NULL,
  `amount` DECIMAL(10,2) NOT NULL,
  `expense_date` DATE NOT NULL,
  `payment_method` VARCHAR(40) DEFAULT 'cash',
  `receipt` VARCHAR(255) DEFAULT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_exp_cat` (`category_id`),
  KEY `idx_exp_date` (`expense_date`),
  CONSTRAINT `fk_exp_cat` FOREIGN KEY (`category_id`) REFERENCES `expense_categories`(`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 27. DELIVERIES
-- =====================================================================
DROP TABLE IF EXISTS `deliveries`;
CREATE TABLE `deliveries` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_id` INT UNSIGNED NOT NULL,
  `rider_id` INT UNSIGNED DEFAULT NULL,
  `address` TEXT NOT NULL,
  `charge` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `status` ENUM('waiting','assigned','picked_up','on_the_way','delivered','failed') NOT NULL DEFAULT 'waiting',
  `assigned_at` DATETIME DEFAULT NULL,
  `picked_up_at` DATETIME DEFAULT NULL,
  `delivered_at` DATETIME DEFAULT NULL,
  `note` VARCHAR(255) DEFAULT NULL,
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_del_order` (`order_id`),
  KEY `idx_del_rider` (`rider_id`),
  CONSTRAINT `fk_del_order` FOREIGN KEY (`order_id`) REFERENCES `orders`(`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_del_rider` FOREIGN KEY (`rider_id`) REFERENCES `employees`(`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 28. DELIVERY_ASSIGNMENTS  (history log)
-- =====================================================================
DROP TABLE IF EXISTS `delivery_assignments`;
CREATE TABLE `delivery_assignments` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `delivery_id` INT UNSIGNED NOT NULL,
  `rider_id` INT UNSIGNED DEFAULT NULL,
  `status` VARCHAR(40) NOT NULL,
  `note` VARCHAR(255) DEFAULT NULL,
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_da_del` (`delivery_id`),
  CONSTRAINT `fk_da_del` FOREIGN KEY (`delivery_id`) REFERENCES `deliveries`(`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 29. SETTINGS
-- =====================================================================
DROP TABLE IF EXISTS `settings`;
CREATE TABLE `settings` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `key_name` VARCHAR(80) NOT NULL,
  `value` TEXT DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_set_key` (`key_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 30. ACTIVITY_LOGS
-- =====================================================================
DROP TABLE IF EXISTS `activity_logs`;
CREATE TABLE `activity_logs` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED DEFAULT NULL,
  `user_type` ENUM('user','customer') NOT NULL DEFAULT 'user',
  `action` VARCHAR(150) NOT NULL,
  `module` VARCHAR(80) DEFAULT NULL,
  `description` TEXT DEFAULT NULL,
  `ip_address` VARCHAR(45) DEFAULT NULL,
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_log_user` (`user_id`),
  KEY `idx_log_module` (`module`),
  KEY `idx_log_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- SEED DATA
-- =====================================================================

-- ---- ROLES ----
INSERT INTO `roles` (`id`,`name`,`description`) VALUES
(1,'super_admin','Full access to every module'),
(2,'restaurant_admin','Manage the entire restaurant'),
(3,'manager','Manage daily operations'),
(4,'cashier','Handle orders and payments'),
(5,'kitchen_staff','View and update kitchen orders'),
(6,'delivery_staff','Manage assigned deliveries'),
(7,'customer','Customer account (public site)');

-- ---- PERMISSIONS ----
INSERT INTO `permissions` (`id`,`name`,`module`,`description`) VALUES
(1,'dashboard.view','dashboard','View dashboard'),
(10,'users.manage','users','Manage system users'),
(20,'categories.manage','categories','Manage food categories'),
(30,'food.manage','food','Manage food menu'),
(40,'orders.manage','orders','Manage orders'),
(50,'kitchen.view','kitchen','View kitchen display'),
(60,'tables.manage','tables','Manage restaurant tables'),
(70,'customers.manage','customers','Manage customers'),
(80,'payments.manage','payments','Manage payments'),
(90,'inventory.manage','inventory','Manage inventory'),
(100,'suppliers.manage','suppliers','Manage suppliers'),
(110,'purchases.manage','purchases','Manage purchases'),
(120,'employees.manage','employees','Manage employees'),
(130,'expenses.manage','expenses','Manage expenses'),
(140,'delivery.manage','delivery','Manage deliveries'),
(150,'reports.view','reports','View reports'),
(160,'settings.manage','settings','Manage settings');

-- Super admin gets all permissions
INSERT INTO `role_permissions` (`role_id`,`permission_id`)
SELECT 1, id FROM `permissions`;

-- Restaurant admin gets all permissions
INSERT INTO `role_permissions` (`role_id`,`permission_id`)
SELECT 2, id FROM `permissions`;

-- Manager: most except settings/users
INSERT INTO `role_permissions` (`role_id`,`permission_id`)
SELECT 3, id FROM `permissions` WHERE id NOT IN (10,160);

-- Cashier: dashboard, orders, payments, customers, reports
INSERT INTO `role_permissions` (`role_id`,`permission_id`) VALUES
(4,1),(4,40),(4,80),(4,70),(4,150);

-- Kitchen staff: dashboard + kitchen
INSERT INTO `role_permissions` (`role_id`,`permission_id`) VALUES
(5,1),(5,50);

-- Delivery staff: dashboard + delivery
INSERT INTO `role_permissions` (`role_id`,`permission_id`) VALUES
(6,1),(6,140);

-- ---- DEFAULT ADMIN USER ----
-- Username/email: crusthouse@gmail.com
-- Password is stored as a PHP password_hash() hash.
INSERT INTO `users` (`id`,`role_id`,`name`,`email`,`username`,`password`,`phone`,`status`) VALUES
(1,1,'Super Admin','crusthouse@gmail.com','crusthouse@gmail.com','$2y$10$PDe.EWnw9jqVRi6XYDITK.VO.xVQfhRz.3s1W6g5Qd7OlvNDv4mvm','0300-1234567','active');

-- ---- SETTINGS ----
INSERT INTO `settings` (`key_name`,`value`) VALUES
('restaurant_name','CRUST HOUSE'),
('restaurant_tagline','Something Special'),
('restaurant_phone','0313-0538880'),
('restaurant_email','info@crustfood.com'),
('restaurant_address','Main Bazaar Maini, Swabi, Khyber Pakhtunkhwa, Pakistan'),
('currency','PKR'),
('currency_symbol','Rs'),
('tax_percent','0.00'),
('delivery_charge','150.00'),
('tax_enabled','0'),
('opening_time','11:00'),
('closing_time','23:59'),
('footer_text','CRUST HOUSE. All rights reserved.'),
('facebook','https://facebook.com/crustfood'),
('instagram','https://instagram.com/crustfood'),
('twitter','https://twitter.com/crustfood');

-- ---- FOOD CATEGORIES ----
INSERT INTO `categories` (`id`,`name`,`description`,`sort_order`,`status`) VALUES
(1,'Burgers','Juicy grilled burgers',1,'active'),
(2,'Pizza','Wood-fired pizzas',2,'active'),
(3,'Zinger','Crispy zinger burgers',3,'active'),
(4,'Fried Chicken','Crispy fried chicken',4,'active'),
(5,'Fries','Golden crispy fries',5,'active'),
(6,'Snacks','Tasty quick snacks',6,'active'),
(7,'Drinks','Refreshing beverages',7,'active'),
(8,'Deals and Combos','Value combo deals',8,'active');

-- ---- TABLES ----
INSERT INTO `tables` (`id`,`table_number`,`capacity`,`location`,`status`) VALUES
(1,'T-01',2,'Window Side','available'),
(2,'T-02',4,'Main Hall','available'),
(3,'T-03',4,'Main Hall','available'),
(4,'T-04',6,'Family Area','available'),
(5,'T-05',2,'Window Side','available'),
(6,'T-06',4,'Party Area','available'),
(7,'T-07',4,'Balcony','available'),
(8,'T-08',2,'Window Side','available'),
(9,'T-09',2,'Window Side','available');

-- ---- INVENTORY CATEGORIES ----
INSERT INTO `inventory_categories` (`id`,`name`,`description`) VALUES
(1,'Frozen Items','Frozen food items and toppings'),
(2,'Dough Ingredients','Ingredients used for dough preparation');

-- ---- FROZEN ITEMS ----
INSERT INTO `inventory_items` (`category_id`,`name`,`unit`,`quantity`,`min_quantity`,`unit_cost`,`status`) VALUES
(1,'Toppings','kg',5.000,1.000,800.00,'active'),
(1,'Cheese','kg',8.000,2.000,1200.00,'active'),
(1,'Sausages','kg',4.000,1.000,950.00,'active'),
(1,'Pepperoni','kg',3.000,1.000,1500.00,'active'),
(1,'Zingers','pieces',50.000,15.000,90.00,'active'),
(1,'Patty','pieces',60.000,20.000,85.00,'active'),
(1,'Nuggets','pieces',80.000,20.000,45.00,'active'),
(1,'Drumettes','pieces',70.000,20.000,70.00,'active'),
(1,'Fries','kg',10.000,3.000,350.00,'active'),
(1,'Kebab Seekh','pieces',40.000,10.000,65.00,'active'),
(1,'9 Piece Cuts','pieces',30.000,10.000,1200.00,'active');

-- ---- DOUGH INGREDIENTS ----
INSERT INTO `inventory_items` (`category_id`,`name`,`unit`,`quantity`,`min_quantity`,`unit_cost`,`status`) VALUES
(2,'Yeast','packets',20.000,5.000,120.00,'active'),
(2,'Elka','packets',15.000,4.000,90.00,'active'),
(2,'Sugar','kg',12.000,3.000,140.00,'active'),
(2,'Nido Milk','kg',6.000,2.000,1800.00,'active'),
(2,'Salt','kg',8.000,2.000,80.00,'active'),
(2,'Eggs','dozen',15.000,4.000,300.00,'active'),
(2,'Oil','liters',18.000,5.000,550.00,'active'),
(2,'Flour','kg',25.000,5.000,130.00,'active');

-- ---- SAMPLE FOOD ITEMS ----
INSERT INTO `food_items` (`category_id`,`name`,`description`,`price`,`prep_time`,`is_available`,`is_featured`) VALUES
(1,'Classic Beef Burger','Juicy beef patty with lettuce, tomato and cheese',650,12,1,1),
(1,'Chicken Cheese Burger','Grilled chicken patty with melted cheese',550,12,1,1),
(1,'Double Decker Burger','Two beef patties with double cheese',950,15,1,0),
(2,'Margherita Pizza','Classic pizza with tomato, mozzarella and basil',1200,20,1,1),
(2,'Pepperoni Pizza','Loaded with pepperoni and cheese',1450,20,1,1),
(2,'BBQ Chicken Pizza','BBQ sauce, chicken, onions and cheese',1550,22,1,0),
(3,'Zinger Burger','Crispy zinger fillet with mayo and lettuce',500,10,1,1),
(3,'Spicy Zinger Combo','Zinger burger with fries and drink',800,12,1,1),
(4,'2 Piece Fried Chicken','Two pieces of crispy fried chicken',450,15,1,1),
(4,'Family Bucket','8 pieces of fried chicken with dips',1800,20,1,0),
(5,'Regular Fries','Crispy salted fries',200,8,1,1),
(5,'Cheesy Fries','Fries topped with melted cheese',320,10,1,1),
(6,'Chicken Nuggets (6 pcs)','Crispy chicken nuggets with dip',350,10,1,0),
(7,'Soft Drink 500ml','Chilled soft drink',120,2,1,1),
(7,'Mineral Water 500ml','Bottled mineral water',80,1,1,0),
(8,'Deal 1 - Solo','1 burger + fries + drink',850,15,1,1),
(8,'Deal 2 - Duo','2 burgers + 2 fries + 2 drinks',1600,18,1,1),
(8,'Deal 3 - Family','4 burgers + large fries + 4 drinks + bucket',3500,25,1,0);

-- Pizza size prices start at each item's base price and can be adjusted in Food Menu.
INSERT IGNORE INTO `food_item_sizes` (`food_id`,`size_name`,`price`,`sort_order`)
SELECT f.id, s.size_name, f.price, s.sort_order
FROM `food_items` f
CROSS JOIN (
  SELECT 'Small' AS size_name, 0 AS sort_order
  UNION ALL SELECT 'Medium', 1
  UNION ALL SELECT 'Large', 2
) s
WHERE f.name IN ('Margherita Pizza','Pepperoni Pizza','BBQ Chicken Pizza');

-- ---- SAMPLE SUPPLIER ----
INSERT INTO `suppliers` (`id`,`name`,`contact_person`,`phone`,`email`,`address`,`status`) VALUES
(1,'Fresh Foods Suppliers','Ahmed Khan','0301-9876543','sales@freshfoods.pk','Block 8, Karachi','active'),
(2,'Pizza Depot Wholesale','Sara Malik','0321-5556789','orders@pizzadepot.pk','Gulshan, Karachi','active');

-- ---- SAMPLE EMPLOYEES ----
INSERT INTO `employees` (`id`,`name`,`role`,`phone`,`email`,`salary`,`joining_date`,`status`) VALUES
(1,'Bilal Ahmed','Manager','0300-1112233','bilal@crustfood.com',60000,'2023-01-15','active'),
(2,'Usman Tariq','Cashier','0300-2223344','usman@crustfood.com',35000,'2023-03-20','active'),
(3,'Imran Khan','Chef','0300-3334455','imran@crustfood.com',50000,'2023-02-10','active'),
(4,'Ali Raza','Kitchen Staff','0300-4445566','ali@crustfood.com',28000,'2023-05-01','active'),
(5,'Hamza Sheikh','Delivery Rider','0300-5556677','hamza@crustfood.com',30000,'2023-06-12','active');

-- ---- EXPENSE CATEGORIES ----
INSERT INTO `expense_categories` (`id`,`name`,`description`) VALUES
(1,'Rent','Monthly shop rent'),
(2,'Electricity','Electricity bills'),
(3,'Gas','Gas bills'),
(4,'Salaries','Employee salaries'),
(5,'Maintenance','Equipment maintenance'),
(6,'Transportation','Delivery and transport'),
(7,'Utilities','Other utilities'),
(8,'Other Expenses','Miscellaneous expenses');

SET FOREIGN_KEY_CHECKS = 1;
-- =====================================================================
-- END OF DATABASE SCRIPT
-- =====================================================================
