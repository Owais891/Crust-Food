-- Remove pending payment records and payment statuses.
-- Pending orders with an existing paid/refunded payment are synchronized to it;
-- otherwise their payment status becomes failed.
START TRANSACTION;

DELETE FROM payments
WHERE status = 'pending';

UPDATE orders AS o
SET payment_status = CASE
    WHEN EXISTS (
        SELECT 1 FROM payments p
        WHERE p.order_id = o.id AND p.status = 'paid'
    ) THEN 'paid'
    WHEN EXISTS (
        SELECT 1 FROM payments p
        WHERE p.order_id = o.id AND p.status = 'refunded'
    ) THEN 'refunded'
    ELSE 'failed'
END
WHERE o.payment_status = 'pending';

COMMIT;

ALTER TABLE payments
    MODIFY COLUMN status ENUM('paid','failed','refunded') NOT NULL DEFAULT 'paid';

ALTER TABLE orders
    MODIFY COLUMN payment_status ENUM('paid','failed','refunded') NOT NULL DEFAULT 'failed';
