-- CRUST FOOD POS quantity, cancellation, and audit migration
-- Import once in phpMyAdmin or via mysql. Safe for existing order data.

ALTER TABLE `orders`
  MODIFY `status` ENUM('pending','confirmed','preparing','ready','served','out_for_delivery','completed','delivered','cancelled')
  NOT NULL DEFAULT 'pending',
  ADD COLUMN IF NOT EXISTS `edit_revision` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `inventory_deducted`;

ALTER TABLE `order_items`
  ADD COLUMN IF NOT EXISTS `original_quantity` INT NOT NULL DEFAULT 1 AFTER `quantity`,
  ADD COLUMN IF NOT EXISTS `cancelled_quantity` INT NOT NULL DEFAULT 0 AFTER `original_quantity`,
  ADD COLUMN IF NOT EXISTS `item_status` ENUM('active','cancelled','removed') NOT NULL DEFAULT 'active' AFTER `cancelled_quantity`;

UPDATE `order_items`
SET `original_quantity` = CASE
      WHEN `original_quantity` = 1 AND `quantity` >= 1 THEN `quantity`
      ELSE `original_quantity`
    END,
    `cancelled_quantity` = CASE
      WHEN `cancelled_quantity` IS NULL THEN GREATEST(`original_quantity` - `quantity`, 0)
      ELSE GREATEST(`cancelled_quantity`, 0)
    END,
    `item_status` = CASE
      WHEN `quantity` <= 0 THEN 'cancelled'
      ELSE 'active'
    END;

CREATE TABLE IF NOT EXISTS `order_modifications` (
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
  CONSTRAINT `fk_mod_order` FOREIGN KEY (`order_id`) REFERENCES `orders`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_mod_user` FOREIGN KEY (`changed_by`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
