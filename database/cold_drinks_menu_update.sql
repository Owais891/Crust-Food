-- CRUST FOOD: hide unlisted-style drink duplicates and add Cold Drink sizes.
-- Safe to run once on an existing installation.

START TRANSACTION;

UPDATE categories
SET status = 'active'
WHERE name = 'Drinks';

UPDATE food_items f
JOIN categories c ON c.id = f.category_id
SET f.is_active = 0
WHERE c.name = 'Drinks';

INSERT INTO food_items
  (category_id, name, description, price, image, prep_time, is_available, is_active, is_featured)
SELECT c.id,
       'Cold Drink',
       'Chilled cold drink. Select an available bottle size.',
       80,
       'menu-soft-drink.jpg',
       2,
       1,
       1,
       0
FROM categories c
WHERE c.name = 'Drinks'
  AND NOT EXISTS (
      SELECT 1 FROM food_items existing
      WHERE existing.category_id = c.id AND existing.name = 'Cold Drink'
  );

UPDATE food_items f
JOIN categories c ON c.id = f.category_id
SET f.description = 'Chilled cold drink. Select an available bottle size.',
    f.price = 80,
    f.image = 'menu-soft-drink.jpg',
    f.prep_time = 2,
    f.is_available = 1,
    f.is_active = 1
WHERE c.name = 'Drinks' AND f.name = 'Cold Drink';

INSERT INTO food_item_sizes (food_id, size_name, price, is_available, sort_order)
SELECT f.id, s.size_name, s.price, 1, s.sort_order
FROM food_items f
JOIN categories c ON c.id = f.category_id
JOIN (
    SELECT '300ml' AS size_name, 80.00 AS price, 1 AS sort_order
    UNION ALL SELECT '500ml', 120.00, 2
    UNION ALL SELECT '1 Litre', 150.00, 3
    UNION ALL SELECT '1.5 Litre', 200.00, 4
    UNION ALL SELECT '2.5 Litre', 250.00, 5
) s
WHERE c.name = 'Drinks' AND f.name = 'Cold Drink'
ON DUPLICATE KEY UPDATE
    price = VALUES(price),
    is_available = 1,
    sort_order = VALUES(sort_order);

COMMIT;
