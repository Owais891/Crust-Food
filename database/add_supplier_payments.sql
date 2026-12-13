-- Apply once to an existing CRUST FOOD installation.
-- Supplier purchase paid totals remain in purchases.paid; this table preserves payment history.
CREATE TABLE IF NOT EXISTS `supplier_payments` (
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
