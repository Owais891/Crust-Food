-- Apply once to an existing CRUST FOOD installation.
-- This preserves historical order tax values and keeps the legacy tax column.
UPDATE `settings` SET `value` = '0.00' WHERE `key_name` = 'tax_percent';
UPDATE `settings` SET `value` = '0' WHERE `key_name` = 'tax_enabled';

ALTER TABLE `orders`
  MODIFY COLUMN `status` ENUM(
    'pending',
    'confirmed',
    'preparing',
    'ready',
    'out_for_delivery',
    'completed',
    'delivered',
    'cancelled'
  ) NOT NULL DEFAULT 'pending';
