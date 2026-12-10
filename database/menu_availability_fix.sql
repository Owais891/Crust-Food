-- Refresh existing customer-visible products using the recipe-less ordering policy.
-- Recipe-backed products still require positive ingredient stock.

START TRANSACTION;

UPDATE food_items f
JOIN categories c ON c.id = f.category_id AND c.status = 'active'
SET f.is_available = CASE
    WHEN NOT EXISTS (
        SELECT 1
        FROM recipes r
        JOIN recipe_ingredients ri ON ri.recipe_id = r.id
        WHERE r.food_id = f.id
    )
    OR NOT EXISTS (
        SELECT 1
        FROM recipes r
        JOIN recipe_ingredients ri ON ri.recipe_id = r.id
        JOIN inventory_items ii ON ii.id = ri.item_id
        WHERE r.food_id = f.id
          AND ii.quantity <= 0
    )
    THEN 1
    ELSE 0
END
WHERE f.is_active = 1;

COMMIT;
