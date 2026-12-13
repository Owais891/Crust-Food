-- Apply once after add_supplier_payments.sql on existing installations.
ALTER TABLE `supplier_payments`
  ADD COLUMN `supplier_id` INT UNSIGNED DEFAULT NULL AFTER `id`;

UPDATE `supplier_payments` sp
JOIN `purchases` p ON p.`id` = sp.`purchase_id`
SET sp.`supplier_id` = p.`supplier_id`;

ALTER TABLE `supplier_payments`
  MODIFY COLUMN `supplier_id` INT UNSIGNED NOT NULL,
  MODIFY COLUMN `purchase_id` INT UNSIGNED DEFAULT NULL,
  DROP FOREIGN KEY `fk_supplier_pay_purchase`;

ALTER TABLE `supplier_payments`
  ADD KEY `idx_supplier_pay_supplier` (`supplier_id`);

ALTER TABLE `supplier_payments`
  ADD CONSTRAINT `fk_crust_supplier_payment_supplier`
    FOREIGN KEY (`supplier_id`) REFERENCES `suppliers`(`id`) ON DELETE RESTRICT ON UPDATE CASCADE;

ALTER TABLE `supplier_payments`
  ADD CONSTRAINT `fk_crust_supplier_payment_purchase`
    FOREIGN KEY (`purchase_id`) REFERENCES `purchases`(`id`) ON DELETE SET NULL ON UPDATE CASCADE;
