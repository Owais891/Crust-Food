-- =====================================================================
-- CRUST FOOD - Optional Additional Sample Data
-- Run this AFTER database.sql if you want extra demo records.
-- This is OPTIONAL — database.sql already includes core seed data.
-- =====================================================================

USE `crust_food_db`;

-- Sample customers (passwords are bcrypt hashes of "customer123")
-- NOTE: These hashes were generated for the password "customer123"
INSERT IGNORE INTO `customers` (`name`,`email`,`phone`,`password`,`address`,`status`) VALUES
('Ahmed Raza','ahmed@example.com','0300-1112233','$2y$10$E5.p3Q4nQ7tR2sQwY8m9YOoJdRqXm9YOoJdRqXm9YOoJdRqXm9YO','House 12, Block A, Karachi','active'),
('Sana Khan','sana@example.com','0300-2223344','$2y$10$E5.p3Q4nQ7tR2sQwY8m9YOoJdRqXm9YOoJdRqXm9YOoJdRqXm9YO','Flat 5, Gulshan, Karachi','active'),
('Bilal Hussain','bilal@example.com','0300-3334455','$2y$10$E5.p3Q4nQ7tR2sQwY8m9YOoJdRqXm9YOoJdRqXm9YOoJdRqXm9YO','House 8, DHA, Karachi','active');

-- IMPORTANT: Customer password hashes above are placeholders.
-- To create a working customer account, register via the customer website
-- at http://localhost/crust-food/customer/register.php

-- Sample recipes (link food items to ingredients for auto-deduction)
-- Recipe for Classic Beef Burger (food_id = 1)
INSERT IGNORE INTO `recipes` (`food_id`,`yield`) VALUES (1, 1.000);
INSERT IGNORE INTO `recipe_ingredients` (`recipe_id`,`item_id`,`quantity`,`unit`)
SELECT r.id, ii.id, 1.000, 'pieces' FROM recipes r, inventory_items ii
WHERE r.food_id = 1 AND ii.name = 'Patty';
INSERT IGNORE INTO `recipe_ingredients` (`recipe_id`,`item_id`,`quantity`,`unit`)
SELECT r.id, ii.id, 0.050, 'kg' FROM recipes r, inventory_items ii
WHERE r.food_id = 1 AND ii.name = 'Cheese';

-- Recipe for Margherita Pizza (food_id = 4)
INSERT IGNORE INTO `recipes` (`food_id`,`yield`) VALUES (4, 1.000);
INSERT IGNORE INTO `recipe_ingredients` (`recipe_id`,`item_id`,`quantity`,`unit`)
SELECT r.id, ii.id, 0.300, 'kg' FROM recipes r, inventory_items ii
WHERE r.food_id = 4 AND ii.name = 'Flour';
INSERT IGNORE INTO `recipe_ingredients` (`recipe_id`,`item_id`,`quantity`,`unit`)
SELECT r.id, ii.id, 0.150, 'kg' FROM recipes r, inventory_items ii
WHERE r.food_id = 4 AND ii.name = 'Cheese';
INSERT IGNORE INTO `recipe_ingredients` (`recipe_id`,`item_id`,`quantity`,`unit`)
SELECT r.id, ii.id, 0.010, 'packets' FROM recipes r, inventory_items ii
WHERE r.food_id = 4 AND ii.name = 'Yeast';
INSERT IGNORE INTO `recipe_ingredients` (`recipe_id`,`item_id`,`quantity`,`unit`)
SELECT r.id, ii.id, 0.030, 'liters' FROM recipes r, inventory_items ii
WHERE r.food_id = 4 AND ii.name = 'Oil';

-- Recipe for Zinger Burger (food_id = 7)
INSERT IGNORE INTO `recipes` (`food_id`,`yield`) VALUES (7, 1.000);
INSERT IGNORE INTO `recipe_ingredients` (`recipe_id`,`item_id`,`quantity`,`unit`)
SELECT r.id, ii.id, 1.000, 'pieces' FROM recipes r, inventory_items ii
WHERE r.food_id = 7 AND ii.name = 'Zingers';

-- Recipe for Regular Fries (food_id = 11)
INSERT IGNORE INTO `recipes` (`food_id`,`yield`) VALUES (11, 1.000);
INSERT IGNORE INTO `recipe_ingredients` (`recipe_id`,`item_id`,`quantity`,`unit`)
SELECT r.id, ii.id, 0.150, 'kg' FROM recipes r, inventory_items ii
WHERE r.food_id = 11 AND ii.name = 'Fries';
INSERT IGNORE INTO `recipe_ingredients` (`recipe_id`,`item_id`,`quantity`,`unit`)
SELECT r.id, ii.id, 0.020, 'liters' FROM recipes r, inventory_items ii
WHERE r.food_id = 11 AND ii.name = 'Oil';

-- Sample expense
INSERT INTO `expenses` (`category_id`,`title`,`description`,`amount`,`expense_date`,`payment_method`) VALUES
(1,'December Rent','Monthly shop rent for December 2024',80000,'2024-12-01','bank_transfer'),
(2,'Electricity Bill','November electricity bill',18000,'2024-12-01','cash'),
(4,'Staff Salaries','Salaries for November 2024',203000,'2024-11-30','bank_transfer');

-- Sample attendance for today
INSERT IGNORE INTO `attendance` (`employee_id`,`date`,`check_in`,`check_out`,`status`)
SELECT id, CURDATE(), '10:00:00', '18:00:00', 'present' FROM employees WHERE status = 'active';

-- =====================================================================
-- END OF SAMPLE DATA
-- =====================================================================
