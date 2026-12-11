-- CRUST HOUSE menu/contact refresh for an existing installation.
-- Run after database/crust_house_menu.sql. This preserves order/customer history.

SET @has_is_active = (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'food_items'
      AND COLUMN_NAME = 'is_active'
);
SET @add_is_active_sql = IF(
    @has_is_active = 0,
    'ALTER TABLE food_items ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1 AFTER is_available',
    'SELECT 1'
);
PREPARE add_is_active_stmt FROM @add_is_active_sql;
EXECUTE add_is_active_stmt;
DEALLOCATE PREPARE add_is_active_stmt;

START TRANSACTION;

INSERT INTO `settings` (`key_name`, `value`) VALUES
('restaurant_name', 'CRUST HOUSE'),
('restaurant_tagline', 'Something Special'),
('footer_text', 'CRUST HOUSE. All rights reserved.'),
('restaurant_phone', '0313-0538880'),
('restaurant_address', 'Main Bazaar Maini, Swabi, Khyber Pakhtunkhwa, Pakistan')
ON DUPLICATE KEY UPDATE `value` = VALUES(`value`);

UPDATE `food_items` f
JOIN `categories` c ON c.id = f.category_id
SET f.name = 'Al Fariido Pasta',
    f.description = 'Al Fariido Pasta. Select a size.'
WHERE c.name = 'Pasta' AND f.name = 'Al Farido Pasta';

-- Keep old sample products and their historical references, but hide them
-- from the customer menu independently of recipe-based stock availability.
UPDATE `food_items` f
JOIN `categories` c ON c.id = f.category_id
SET f.is_active = 0
WHERE (c.name = 'Burgers' AND f.name IN ('Classic Beef Burger', 'Chicken Cheese Burger', 'Double Decker Burger'))
   OR (c.name = 'Pizza' AND f.name IN ('Margherita Pizza', 'Pepperoni Pizza', 'BBQ Chicken Pizza'))
   OR (c.name = 'Fries' AND f.name = 'Cheesy Fries')
   OR (c.name = 'Zinger' AND f.name = 'Spicy Zinger Combo')
   OR (c.name = 'Fried Chicken' AND f.name = 'Family Bucket')
   OR (c.name = 'Drinks' AND f.name IN ('Soft Drink 500ml', 'Mineral Water 500ml'))
   OR (c.name = 'Deals and Combos' AND f.name IN ('Deal 1 - Solo', 'Deal 2 - Duo', 'Deal 3 - Family'));

-- Assign bundled photographs to existing active menu items.
UPDATE `food_items` f
JOIN `categories` c ON c.id = f.category_id
SET f.image = CASE c.name
    WHEN 'Zinger' THEN 'menu-zinger-burger.jpg'
    WHEN 'Fried Chicken' THEN 'menu-fried-chicken.jpg'
    WHEN 'Fries' THEN 'menu-plain-fries.jpg'
    WHEN 'Snacks' THEN 'menu-nuggets.jpg'
    ELSE f.image
END
WHERE (c.name = 'Zinger' AND f.name = 'Zinger Burger')
   OR (c.name = 'Fried Chicken' AND f.name = '2 Piece Fried Chicken')
   OR (c.name = 'Fries' AND f.name = 'Regular Fries')
   OR (c.name = 'Snacks' AND f.name = 'Chicken Nuggets (6 pcs)');

UPDATE `food_items` f
JOIN `categories` c ON c.id = f.category_id
SET f.price = CASE f.name
    WHEN 'Tower Burger' THEN 550
    WHEN 'Mighty Burger' THEN 600
    ELSE f.price
END
WHERE c.name = 'Burgers' AND f.name IN ('Tower Burger', 'Mighty Burger');

UPDATE `food_items` f
JOIN `categories` c ON c.id = f.category_id
SET f.price = CASE f.name
    WHEN 'Zinger Shawarma' THEN 300
    WHEN 'Zinger Paratha Roll' THEN 350
    ELSE f.price
END
WHERE c.name = 'Shawarma' AND f.name IN ('Zinger Shawarma', 'Zinger Paratha Roll');

UPDATE `food_items` f
JOIN `categories` c ON c.id = f.category_id
SET f.name = 'Bihari Roll (Large 2pcs)',
    f.description = 'Bihari Roll, large size, 2 pieces.'
WHERE c.name = 'Shawarma'
  AND f.name IN ('Bhari Roll (Large, 2 pcs)', 'Bhari Roll (2 pcs)');

UPDATE `food_items` f
JOIN `categories` c ON c.id = f.category_id
SET f.description = CASE CONCAT(c.name, '/', f.name)
    WHEN 'Regular Deals/Deal 1' THEN '1 Zinger Burger, 3 wings and 1 drink.'
    WHEN 'Regular Deals/Deal 2' THEN '2 Zinger Burgers, 6 wings and 2 drinks.'
    WHEN 'Regular Deals/Deal 3' THEN '3 Zinger Burgers, 10 wings and 1 L drink.'
    WHEN 'Regular Deals/Deal 4' THEN '1 large pizza, 1 Patty Burger, 10 wings and 1.5 L drink.'
    WHEN 'Regular Deals/Deal 5' THEN '2 large pizzas and 1.5 L drink.'
    WHEN 'Family Deals/Family Deal 1' THEN '5 Zinger Burgers, 1 Crust House Special large pizza, 20 wings and 2 x 1.5 L drinks. Poster original price Rs 4,950; deal price Rs 4,799.'
    WHEN 'Family Deals/Family Deal 2' THEN '4 Zinger Burgers, 4 chicken pieces, 1 Family Fries and 1 x 1.5 L drink. Poster original price Rs 3,000; deal price Rs 2,899.'
    WHEN 'Family Deals/Family Deal 3' THEN '1 Special large pizza, 4 Zinger Burgers, 10 wings and 1 x 1.5 L drink. Poster original price Rs 3,800; deal price Rs 3,699.'
    WHEN 'Student Deals/Student Deal 1' THEN '2 Zinger Burgers, 2 Chicken Burgers, 10 wings and 1 L drink. Poster original price Rs 1,910; deal price Rs 1,899.'
    WHEN 'Student Deals/Student Deal 2' THEN '1 Zinger Burger, 1 Chicken Burger, 5 wings and 2 regular drinks. Poster original price Rs 1,000; deal price Rs 999.'
    WHEN 'Student Deals/Student Deal 3' THEN '4 Zinger Burgers, 12 wings and 1.5 L drink. Poster original price Rs 2,270; deal price Rs 2,199.'
    ELSE f.description
END,
f.price = CASE CONCAT(c.name, '/', f.name)
    WHEN 'Regular Deals/Deal 1' THEN 550
    WHEN 'Regular Deals/Deal 2' THEN 1099
    WHEN 'Regular Deals/Deal 3' THEN 1699
    WHEN 'Regular Deals/Deal 4' THEN 2999
    WHEN 'Regular Deals/Deal 5' THEN 3499
    WHEN 'Family Deals/Family Deal 1' THEN 4799
    WHEN 'Family Deals/Family Deal 2' THEN 2899
    WHEN 'Family Deals/Family Deal 3' THEN 3699
    WHEN 'Student Deals/Student Deal 1' THEN 1899
    WHEN 'Student Deals/Student Deal 2' THEN 999
    WHEN 'Student Deals/Student Deal 3' THEN 2199
    ELSE f.price
END
WHERE (c.name = 'Regular Deals' AND f.name IN ('Deal 1', 'Deal 2', 'Deal 3', 'Deal 4', 'Deal 5'))
   OR (c.name = 'Family Deals' AND f.name IN ('Family Deal 1', 'Family Deal 2', 'Family Deal 3'))
   OR (c.name = 'Student Deals' AND f.name IN ('Student Deal 1', 'Student Deal 2', 'Student Deal 3'));

-- The poster lists these pizzas from Medium upward; no Small price is shown.
INSERT INTO `food_items`
    (`category_id`, `name`, `description`, `price`, `image`, `prep_time`, `is_available`, `is_active`, `is_featured`)
SELECT c.id, p.name, p.description, 1100, p.image, 20, 0, 1, 0
FROM (
    SELECT 'Crown Crust' AS name, 'Crown Crust pizza. No Small price is listed on the supplied menu.' AS description,
           'crown-crust-pizza.jpg' AS image
    UNION ALL SELECT 'Calzone', 'Calzone pizza. No Small price is listed on the supplied menu.', 'calzone-pizza.jpg'
    UNION ALL SELECT 'Labnani', 'Labnani pizza. No Small price is listed on the supplied menu.', 'labnani-pizza.jpg'
) p
JOIN `categories` c ON c.name = 'Pizza'
LEFT JOIN `food_items` existing ON existing.category_id = c.id AND existing.name = p.name
WHERE existing.id IS NULL;

UPDATE `food_items` f
JOIN `categories` c ON c.id = f.category_id AND c.name = 'Pizza'
SET f.image = CASE f.name
    WHEN 'Crown Crust' THEN 'crown-crust-pizza.jpg'
    WHEN 'Calzone' THEN 'calzone-pizza.jpg'
    WHEN 'Labnani' THEN 'labnani-pizza.jpg'
END
WHERE f.name IN ('Crown Crust', 'Calzone', 'Labnani')
  AND (f.image IS NULL OR f.image = '');

INSERT INTO `food_items`
    (`category_id`, `name`, `description`, `price`, `image`, `prep_time`, `is_available`, `is_active`, `is_featured`)
SELECT c.id, 'Spicy Chicken Wings', 'Spicy chicken wings. Select a quantity.', 350,
       'menu-spicy-chicken-wings.jpg', 12, 0, 1, 0
FROM `categories` c
LEFT JOIN `food_items` existing
  ON existing.category_id = c.id AND existing.name = 'Spicy Chicken Wings'
WHERE c.name = 'Chicken' AND existing.id IS NULL;

INSERT INTO `food_item_sizes` (`food_id`, `size_name`, `price`, `sort_order`)
SELECT f.id, s.size_name, s.price, s.sort_order
FROM (
    SELECT 'Pizza' AS category, 'Crown Crust' AS product, 'Medium (9")' AS size_name, 1100 AS price, 1 AS sort_order
    UNION ALL SELECT 'Pizza', 'Crown Crust', 'Large (13")', 1650, 2
    UNION ALL SELECT 'Pizza', 'Crown Crust', 'XL (16")', 2100, 3
    UNION ALL SELECT 'Pizza', 'Calzone', 'Medium (9")', 1100, 1
    UNION ALL SELECT 'Pizza', 'Calzone', 'Large (13")', 1650, 2
    UNION ALL SELECT 'Pizza', 'Calzone', 'XL (16")', 2100, 3
    UNION ALL SELECT 'Pizza', 'Labnani', 'Medium (9")', 1100, 1
    UNION ALL SELECT 'Pizza', 'Labnani', 'Large (13")', 1650, 2
    UNION ALL SELECT 'Pizza', 'Labnani', 'XL (16")', 2100, 3
    UNION ALL SELECT 'Chicken', 'Spicy Chicken Wings', '5 pcs', 350, 0
    UNION ALL SELECT 'Chicken', 'Spicy Chicken Wings', '10 pcs', 650, 1
) s
JOIN `categories` c ON c.name = s.category
JOIN `food_items` f ON f.category_id = c.id AND f.name = s.product
ON DUPLICATE KEY UPDATE
    `price` = VALUES(`price`),
    `sort_order` = VALUES(`sort_order`);

COMMIT;
