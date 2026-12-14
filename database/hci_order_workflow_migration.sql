-- CRUST FOOD HCI workflow migration
-- Adds the explicit accepted KDS state without changing historical orders.

ALTER TABLE `orders`
  MODIFY `status`
  ENUM('pending','accepted','confirmed','preparing','ready','served','out_for_delivery','completed','delivered','cancelled')
  NOT NULL DEFAULT 'pending';
