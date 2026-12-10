-- CRUST HOUSE menu import for an existing CRUST FOOD installation.
-- Run once after database/database.sql. Re-running does not duplicate products or sizes.
-- The poster's unreadable price rows are intentionally omitted for manual verification:
-- Crown Crust, Calzone, Labnani, and Spicy Chicken Wings.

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

START TRANSACTION;

INSERT INTO `categories` (`name`,`description`,`sort_order`,`status`) VALUES
('Pasta','Pasta from the CRUST HOUSE poster',3,'active'),
('Shawarma','Shawarma and rolls from the CRUST HOUSE poster',4,'active'),
('Chicken','Chicken, wings and nuggets',5,'active'),
('Regular Deals','CRUST HOUSE regular deals',7,'active'),
('Family Deals','CRUST HOUSE family deals',8,'active'),
('Student Deals','CRUST HOUSE student deals',9,'active')
ON DUPLICATE KEY UPDATE
  `description` = VALUES(`description`),
  `sort_order` = VALUES(`sort_order`),
  `status` = 'active';

-- Retain historical/sample rows, but remove demo-only categories from the customer menu.
UPDATE `categories`
SET `status` = 'inactive'
WHERE `name` IN ('Zinger','Fried Chicken','Snacks','Drinks','Deals and Combos');

-- Reuse matching starter rows so existing order references remain intact.
UPDATE `food_items` f
JOIN `categories` old_cat ON old_cat.id = f.category_id AND old_cat.name = 'Zinger'
JOIN `categories` new_cat ON new_cat.name = 'Burgers'
SET f.category_id = new_cat.id,
    f.name = 'Zinger Burger',
    f.description = 'Crispy zinger burger.',
    f.price = 350,
    f.image = 'burger.jpg',
    f.is_available = 1,
    f.is_featured = 1
WHERE f.name = 'Zinger Burger';

UPDATE `food_items` f
JOIN `categories` c ON c.id = f.category_id AND c.name = 'Fries'
SET f.name = 'Plain Fries',
    f.description = 'Plain fries. Select a size.',
    f.price = 150,
    f.image = 'fries.jpg',
    f.is_available = 1,
    f.is_featured = 1
WHERE f.name = 'Regular Fries';

UPDATE `food_items` f
JOIN `categories` old_cat ON old_cat.id = f.category_id AND old_cat.name = 'Fried Chicken'
JOIN `categories` new_cat ON new_cat.name = 'Chicken'
SET f.category_id = new_cat.id,
    f.name = 'Fried Chicken',
    f.description = 'Fried chicken pieces. Select a quantity.',
    f.price = 250,
    f.image = 'chicken.jpg',
    f.is_available = 1,
    f.is_featured = 1
WHERE f.name = '2 Piece Fried Chicken';

UPDATE `food_items` f
JOIN `categories` old_cat ON old_cat.id = f.category_id AND old_cat.name = 'Snacks'
JOIN `categories` new_cat ON new_cat.name = 'Chicken'
SET f.category_id = new_cat.id,
    f.name = 'Nuggets',
    f.description = 'Chicken nuggets. Select a quantity.',
    f.price = 280,
    f.image = 'chicken.jpg',
    f.is_available = 1,
    f.is_featured = 0
WHERE f.name = 'Chicken Nuggets (6 pcs)';

UPDATE `food_items` f
JOIN `categories` c ON c.id = f.category_id AND c.name = 'Shawarma'
SET f.name = 'Bhari Roll (Large, 2 pcs)'
WHERE f.name = 'Bhari Roll (2 pcs)';

UPDATE `food_items`
SET `is_available` = 0, `is_featured` = 0
WHERE `name` IN (
  'Classic Beef Burger','Chicken Cheese Burger','Double Decker Burger',
  'Margherita Pizza','Pepperoni Pizza','BBQ Chicken Pizza','Spicy Zinger Combo',
  'Family Bucket','Cheesy Fries','Soft Drink 500ml','Mineral Water 500ml',
  'Deal 1 - Solo','Deal 2 - Duo','Deal 3 - Family'
);

UPDATE `food_items` f
JOIN `categories` c ON c.id = f.category_id AND c.name = 'Pasta'
SET f.name = 'Al Fariido Pasta',
    f.description = 'Al Fariido Pasta. Select a size.'
WHERE f.name = 'Al Farido Pasta';

INSERT INTO `food_items` (`category_id`,`name`,`description`,`price`,`image`,`prep_time`,`is_available`,`is_featured`)
SELECT c.id, m.name, m.description, m.price, m.image, m.prep_time, 1, m.is_featured
FROM (
  SELECT 'Burgers' category, 'Patty Burger' name, 'Patty burger.' description, 270 price, 'burger.jpg' image, 12 prep_time, 0 is_featured
  UNION ALL SELECT 'Burgers','Special Burger','Special burger.',400,'burger.jpg',12,1
  UNION ALL SELECT 'Burgers','Tower Burger','Tower burger.',450,'burger.jpg',14,0
  UNION ALL SELECT 'Burgers','Mighty Burger','Mighty burger.',550,'burger.jpg',14,1
  UNION ALL SELECT 'Pizza','Crust House Special','Crust House Special pizza. Select a size.',700,'pizza.jpg',20,1
  UNION ALL SELECT 'Pizza','Chicken Tikka','Chicken Tikka pizza. Select a size.',500,'pizza.jpg',20,1
  UNION ALL SELECT 'Pizza','Hot & Spicy','Hot & Spicy pizza. Select a size.',500,'pizza.jpg',20,0
  UNION ALL SELECT 'Pizza','Malai Boti','Malai Boti pizza. Select a size.',500,'pizza.jpg',20,0
  UNION ALL SELECT 'Pizza','Cheese Lava','Cheese Lava pizza. Select a size.',500,'pizza.jpg',20,0
  UNION ALL SELECT 'Pizza','Fajita','Fajita pizza. Select a size.',500,'pizza.jpg',20,0
  UNION ALL SELECT 'Pizza','Extra Topping','Pizza topping add-on. Select a pizza size.',150,'pizza.jpg',0,0
  UNION ALL SELECT 'Pasta','Al Fariido Pasta','Al Fariido Pasta. Select a size.',500,'pasta.jpg',18,1
  UNION ALL SELECT 'Pasta','Crust House Special Pasta','Crust House Special Pasta. Select a size.',600,'pasta.jpg',18,1
  UNION ALL SELECT 'Shawarma','Shawarma','Shawarma. Select a size.',170,'shawarma.jpg',10,1
  UNION ALL SELECT 'Shawarma','Cheese Shawarma','Cheese Shawarma.',250,'shawarma.jpg',10,0
  UNION ALL SELECT 'Shawarma','Chicken Paratha Roll','Chicken Paratha Roll.',280,'shawarma.jpg',12,0
  UNION ALL SELECT 'Shawarma','Zinger Shawarma','Zinger Shawarma.',280,'shawarma.jpg',12,1
  UNION ALL SELECT 'Shawarma','Paratha Roll','Paratha Roll.',300,'shawarma.jpg',12,0
  UNION ALL SELECT 'Shawarma','Zinger Paratha Roll','Zinger Paratha Roll.',300,'shawarma.jpg',12,0
  UNION ALL SELECT 'Shawarma','Bhari Roll (Large, 2 pcs)','Bhari Roll (Large, 2 pcs).',500,'shawarma.jpg',15,0
  UNION ALL SELECT 'Chicken','Hot Wings','Hot Wings. Select a quantity.',300,'chicken.jpg',12,1
  UNION ALL SELECT 'Fries','Masala Fries','Masala Fries. Select a size.',200,'fries.jpg',8,0
  UNION ALL SELECT 'Fries','Loaded Fries','Loaded Fries.',400,'fries.jpg',10,1
  UNION ALL SELECT 'Fries','Pizza Fries','Pizza Fries. Select a size.',600,'fries.jpg',12,1
  UNION ALL SELECT 'Regular Deals','Deal 1','1 Zinger Burger, 3 wings and 1 drink.',550,'burger.jpg',15,1
  UNION ALL SELECT 'Regular Deals','Deal 2','2 Zinger Burgers, 6 wings and 2 drinks.',1099,'burger.jpg',18,1
  UNION ALL SELECT 'Regular Deals','Deal 3','3 Zinger Burgers, 10 wings and 1 L drink.',1699,'chicken.jpg',20,1
  UNION ALL SELECT 'Regular Deals','Deal 4','1 large pizza, 1 Patty Burger, 10 wings and 1.5 L drink.',2999,'pizza.jpg',25,1
  UNION ALL SELECT 'Regular Deals','Deal 5','2 large pizzas and 1.5 L drink.',3499,'pizza.jpg',25,1
  UNION ALL SELECT 'Family Deals','Family Deal 1','5 Zinger Burgers, 1 Crust House Special large pizza, 20 wings and 2 x 1.5 L drinks. Poster original price Rs 4,950; deal price Rs 4,799.',4799,'pizza.jpg',30,1
  UNION ALL SELECT 'Family Deals','Family Deal 2','2 Zinger Burgers, 4 chicken pieces, 10 family fries and 1.5 L drink. Poster original price Rs 3,000; deal price Rs 2,899.',2899,'chicken.jpg',25,1
  UNION ALL SELECT 'Family Deals','Family Deal 3','1 Special large pizza, 4 Zinger Burgers, 10 wings and 1.5 L drink. Poster original price Rs 3,800; deal price Rs 3,699.',3699,'pizza.jpg',30,1
  UNION ALL SELECT 'Student Deals','Student Deal 1','2 Zinger Burgers, 2 Chicken Burgers, 10 wings and 1 L drink. Poster original price Rs 2,010; deal price Rs 1,899.',1899,'burger.jpg',20,1
  UNION ALL SELECT 'Student Deals','Student Deal 2','1 Zinger Burger, 1 Chicken Burger, 5 wings, 2 regular fries and 1.5 L drink. Poster original price Rs 1,000; deal price Rs 999.',999,'fries.jpg',18,1
  UNION ALL SELECT 'Student Deals','Student Deal 3','4 Zinger Burgers, 2 wings and 1.5 L drink. Poster original price Rs 2,270; deal price Rs 2,199.',2199,'burger.jpg',20,1
) AS m
JOIN `categories` c ON c.name = m.category
LEFT JOIN `food_items` existing ON existing.category_id = c.id AND existing.name = m.name
WHERE existing.id IS NULL;

-- Assign a distinct bundled photograph to every active and retained starter product.
UPDATE `food_items` f
JOIN `categories` c ON c.id = f.category_id
JOIN (
  SELECT 'Burgers' category,'Patty Burger' product,'menu-patty-burger.jpg' image
  UNION ALL SELECT 'Burgers','Zinger Burger','menu-zinger-burger.jpg'
  UNION ALL SELECT 'Burgers','Special Burger','menu-special-burger.jpg'
  UNION ALL SELECT 'Burgers','Tower Burger','menu-tower-burger.jpg'
  UNION ALL SELECT 'Burgers','Mighty Burger','menu-mighty-burger.jpg'
  UNION ALL SELECT 'Burgers','Classic Beef Burger','menu-classic-beef-burger.png'
  UNION ALL SELECT 'Burgers','Chicken Cheese Burger','menu-chicken-cheese-burger.jpg'
  UNION ALL SELECT 'Burgers','Double Decker Burger','menu-double-decker-burger.jpg'
  UNION ALL SELECT 'Pizza','Crust House Special','menu-crust-house-special-pizza.jpg'
  UNION ALL SELECT 'Pizza','Chicken Tikka','menu-chicken-tikka-pizza.jpg'
  UNION ALL SELECT 'Pizza','Hot & Spicy','menu-hot-spicy-pizza.jpg'
  UNION ALL SELECT 'Pizza','Malai Boti','menu-malai-boti-pizza.jpg'
  UNION ALL SELECT 'Pizza','Cheese Lava','menu-cheese-lava-pizza.jpg'
  UNION ALL SELECT 'Pizza','Fajita','menu-fajita-pizza.jpg'
  UNION ALL SELECT 'Pizza','Extra Topping','menu-extra-topping-pizza.png'
  UNION ALL SELECT 'Pizza','Margherita Pizza','menu-margherita-pizza.jpg'
  UNION ALL SELECT 'Pizza','Pepperoni Pizza','menu-pepperoni-pizza.jpg'
  UNION ALL SELECT 'Pizza','BBQ Chicken Pizza','menu-bbq-chicken-pizza.jpg'
  UNION ALL SELECT 'Pasta','Al Fariido Pasta','menu-al-farido-pasta.jpg'
  UNION ALL SELECT 'Pasta','Crust House Special Pasta','menu-crust-house-special-pasta.jpg'
  UNION ALL SELECT 'Shawarma','Shawarma','menu-shawarma.jpg'
  UNION ALL SELECT 'Shawarma','Cheese Shawarma','menu-cheese-shawarma.jpg'
  UNION ALL SELECT 'Shawarma','Chicken Paratha Roll','menu-chicken-paratha-roll.jpg'
  UNION ALL SELECT 'Shawarma','Zinger Shawarma','menu-zinger-shawarma.jpg'
  UNION ALL SELECT 'Shawarma','Paratha Roll','menu-paratha-roll.jpg'
  UNION ALL SELECT 'Shawarma','Zinger Paratha Roll','menu-zinger-paratha-roll.jpg'
  UNION ALL SELECT 'Shawarma','Bhari Roll (Large, 2 pcs)','menu-bhari-roll.jpg'
  UNION ALL SELECT 'Chicken','Fried Chicken','menu-fried-chicken.jpg'
  UNION ALL SELECT 'Chicken','Hot Wings','menu-hot-wings.jpg'
  UNION ALL SELECT 'Chicken','Nuggets','menu-nuggets.jpg'
  UNION ALL SELECT 'Fries','Plain Fries','menu-plain-fries.jpg'
  UNION ALL SELECT 'Fries','Masala Fries','menu-masala-fries.jpg'
  UNION ALL SELECT 'Fries','Loaded Fries','menu-loaded-fries.jpg'
  UNION ALL SELECT 'Fries','Pizza Fries','menu-pizza-fries.jpg'
  UNION ALL SELECT 'Fries','Cheesy Fries','menu-cheesy-fries.jpg'
  UNION ALL SELECT 'Regular Deals','Deal 1','menu-regular-deal-1.jpg'
  UNION ALL SELECT 'Regular Deals','Deal 2','menu-regular-deal-2.jpg'
  UNION ALL SELECT 'Regular Deals','Deal 3','menu-regular-deal-3.jpg'
  UNION ALL SELECT 'Regular Deals','Deal 4','menu-regular-deal-4.jpg'
  UNION ALL SELECT 'Regular Deals','Deal 5','menu-regular-deal-5.jpg'
  UNION ALL SELECT 'Family Deals','Family Deal 1','menu-family-deal-1.jpg'
  UNION ALL SELECT 'Family Deals','Family Deal 2','menu-family-deal-2.jpg'
  UNION ALL SELECT 'Family Deals','Family Deal 3','menu-family-deal-3.jpg'
  UNION ALL SELECT 'Student Deals','Student Deal 1','menu-student-deal-1.jpg'
  UNION ALL SELECT 'Student Deals','Student Deal 2','menu-student-deal-2.jpg'
  UNION ALL SELECT 'Student Deals','Student Deal 3','menu-student-deal-3.jpg'
  UNION ALL SELECT 'Zinger','Spicy Zinger Combo','menu-spicy-zinger-combo.jpg'
  UNION ALL SELECT 'Fried Chicken','Family Bucket','menu-family-bucket.jpg'
  UNION ALL SELECT 'Drinks','Soft Drink 500ml','menu-soft-drink.jpg'
  UNION ALL SELECT 'Drinks','Mineral Water 500ml','menu-mineral-water.jpg'
  UNION ALL SELECT 'Deals and Combos','Deal 1 - Solo','menu-deal-1-solo.jpg'
  UNION ALL SELECT 'Deals and Combos','Deal 2 - Duo','menu-deal-2-duo.jpg'
  UNION ALL SELECT 'Deals and Combos','Deal 3 - Family','menu-deal-3-family.jpg'
) AS m ON m.category = c.name AND m.product = f.name
SET f.image = m.image;

-- Store each size's authoritative price separately; the base product price remains a fallback.
INSERT IGNORE INTO `food_item_sizes` (`food_id`,`size_name`,`price`,`sort_order`)
SELECT f.id, s.size_name, s.price, s.sort_order
FROM (
  SELECT 'Pizza' category,'Crust House Special' product,'Small (7")' size_name,700 price,0 sort_order
  UNION ALL SELECT 'Pizza','Crust House Special','Medium (9")',1100,1
  UNION ALL SELECT 'Pizza','Crust House Special','Large (13")',1600,2
  UNION ALL SELECT 'Pizza','Crust House Special','XL (16")',2000,3
  UNION ALL SELECT 'Pizza','Chicken Tikka','Small (7")',500,0
  UNION ALL SELECT 'Pizza','Chicken Tikka','Medium (9")',900,1
  UNION ALL SELECT 'Pizza','Chicken Tikka','Large (13")',1400,2
  UNION ALL SELECT 'Pizza','Chicken Tikka','XL (16")',1700,3
  UNION ALL SELECT 'Pizza','Hot & Spicy','Small (7")',500,0
  UNION ALL SELECT 'Pizza','Hot & Spicy','Medium (9")',900,1
  UNION ALL SELECT 'Pizza','Hot & Spicy','Large (13")',1400,2
  UNION ALL SELECT 'Pizza','Hot & Spicy','XL (16")',1700,3
  UNION ALL SELECT 'Pizza','Malai Boti','Small (7")',500,0
  UNION ALL SELECT 'Pizza','Malai Boti','Medium (9")',900,1
  UNION ALL SELECT 'Pizza','Malai Boti','Large (13")',1400,2
  UNION ALL SELECT 'Pizza','Malai Boti','XL (16")',1700,3
  UNION ALL SELECT 'Pizza','Cheese Lava','Small (7")',500,0
  UNION ALL SELECT 'Pizza','Cheese Lava','Medium (9")',900,1
  UNION ALL SELECT 'Pizza','Cheese Lava','Large (13")',1400,2
  UNION ALL SELECT 'Pizza','Cheese Lava','XL (16")',1700,3
  UNION ALL SELECT 'Pizza','Fajita','Small (7")',500,0
  UNION ALL SELECT 'Pizza','Fajita','Medium (9")',900,1
  UNION ALL SELECT 'Pizza','Fajita','Large (13")',1400,2
  UNION ALL SELECT 'Pizza','Fajita','XL (16")',1700,3
  UNION ALL SELECT 'Pizza','Extra Topping','Small (7")',150,0
  UNION ALL SELECT 'Pizza','Extra Topping','Medium (9")',250,1
  UNION ALL SELECT 'Pizza','Extra Topping','Large (13")',350,2
  UNION ALL SELECT 'Pizza','Extra Topping','XL (16")',500,3
  UNION ALL SELECT 'Pasta','Al Fariido Pasta','Small',500,0
  UNION ALL SELECT 'Pasta','Al Fariido Pasta','Large',700,1
  UNION ALL SELECT 'Pasta','Crust House Special Pasta','Small',600,0
  UNION ALL SELECT 'Pasta','Crust House Special Pasta','Large',800,1
  UNION ALL SELECT 'Shawarma','Shawarma','Regular',170,0
  UNION ALL SELECT 'Shawarma','Shawarma','Large',220,1
  UNION ALL SELECT 'Chicken','Fried Chicken','1 pc',250,0
  UNION ALL SELECT 'Chicken','Fried Chicken','5 pcs',1100,1
  UNION ALL SELECT 'Chicken','Fried Chicken','10 pcs',2100,2
  UNION ALL SELECT 'Chicken','Hot Wings','5 pcs',300,0
  UNION ALL SELECT 'Chicken','Hot Wings','10 pcs',600,1
  UNION ALL SELECT 'Chicken','Nuggets','5 pcs',280,0
  UNION ALL SELECT 'Chicken','Nuggets','10 pcs',550,1
  UNION ALL SELECT 'Fries','Plain Fries','Small',150,0
  UNION ALL SELECT 'Fries','Plain Fries','Large',250,1
  UNION ALL SELECT 'Fries','Masala Fries','Small',200,0
  UNION ALL SELECT 'Fries','Masala Fries','Large',300,1
  UNION ALL SELECT 'Fries','Pizza Fries','Small',600,0
  UNION ALL SELECT 'Fries','Pizza Fries','Large',999,1
) AS s
JOIN `categories` c ON c.name = s.category
JOIN `food_items` f ON f.category_id = c.id AND f.name = s.product;

COMMIT;
