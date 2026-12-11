-- Apply once to an existing CRUST FOOD installation missing size options.
-- Safe to rerun; this only creates the missing table and preserves all data.
USE `crust_food_db`;

CREATE TABLE IF NOT EXISTS `food_item_sizes` (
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
