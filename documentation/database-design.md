# CRUST FOOD - Database Design

## Overview

- **Database name**: `crust_food_db`
- **Engine**: InnoDB (transaction support, foreign keys)
- **Charset**: `utf8mb4` (full Unicode/emoji support)
- **Tables**: 31

---

## Entity Relationship Summary

```
roles ──< users
roles ──< role_permissions >── permissions

categories ──< food_items ──< food_item_sizes
                    │
                    ├──< recipes ──< recipe_ingredients >── inventory_items
                                                                    │
inventory_categories ──< inventory_items ──< inventory_transactions
                                    
customers ──< orders ──< order_items >── food_items
                │
                ├──< order_status_history
                ├──< payments ──< payment_refunds
                └──< deliveries ──< delivery_assignments >── employees

tables ──< reservations
orders >── tables (optional, for dine-in)

suppliers ──< purchases ──< purchase_items >── inventory_items

employees ──< attendance

expense_categories ──< expenses

settings (key-value)
activity_logs (audit trail)
```

---

## Table Reference

### 1. `roles`
User roles for access control.
| Column | Type | Description |
|--------|------|-------------|
| id | INT UNSIGNED PK | |
| name | VARCHAR(50) | super_admin, restaurant_admin, manager, cashier, kitchen_staff, delivery_staff, customer |
| description | VARCHAR(255) | |

### 2. `permissions`
Granular permissions per module.
| Column | Type | Description |
|--------|------|-------------|
| id | INT UNSIGNED PK | |
| name | VARCHAR(100) | e.g. `orders.manage`, `inventory.manage` |
| module | VARCHAR(50) | e.g. `orders`, `inventory` |

### 3. `role_permissions`
Many-to-many between roles and permissions.

### 4. `users`
Admin/staff accounts (NOT customers).
| Column | Type | Description |
|--------|------|-------------|
| id | INT UNSIGNED PK | |
| role_id | FK → roles | |
| name | VARCHAR(100) | Full name |
| email | VARCHAR(150) | Unique |
| username | VARCHAR(80) | Unique |
| password | VARCHAR(255) | bcrypt hash |
| phone | VARCHAR(30) | |
| avatar | VARCHAR(255) | |
| status | ENUM | active, inactive |
| reset_token | VARCHAR(255) | Password reset token |
| reset_expires | DATETIME | Token expiry |
| last_login | DATETIME | |

### 5. `categories`
Food categories (Burgers, Pizza, etc.)
| Column | Type | Description |
|--------|------|-------------|
| id | INT UNSIGNED PK | |
| name | VARCHAR(100) | Unique |
| description | VARCHAR(255) | |
| image | VARCHAR(255) | |
| sort_order | INT | Display order |
| status | ENUM | active, inactive |

### 6. `food_items`
| Column | Type | Description |
|--------|------|-------------|
| id | INT UNSIGNED PK | |
| category_id | FK → categories | |
| name | VARCHAR(150) | |
| description | TEXT | |
| price | DECIMAL(10,2) | |
| image | VARCHAR(255) | |
| prep_time | INT | Minutes |
| is_available | TINYINT(1) | |
| is_featured | TINYINT(1) | |

### 7. `food_item_sizes`
Size-specific prices for products such as pizzas, pasta and fries.
| Column | Type | Description |
|--------|------|-------------|
| id | INT UNSIGNED PK | |
| food_id | FK → food_items | Cascades on product deletion |
| size_name | VARCHAR(40) | Display label, e.g. `Large (13")` |
| price | DECIMAL(10,2) | Server-authoritative price for this size |
| is_available | TINYINT(1) | |
| sort_order | INT | |

### 8. `customers`
Customer accounts for the public website.
| Column | Type | Description |
|--------|------|-------------|
| id | INT UNSIGNED PK | |
| name | VARCHAR(120) | |
| email | VARCHAR(150) | Unique |
| phone | VARCHAR(30) | |
| password | VARCHAR(255) | bcrypt hash |
| address | TEXT | |
| status | ENUM | active, inactive |

### 9. `orders`
| Column | Type | Description |
|--------|------|-------------|
| id | INT UNSIGNED PK | |
| order_number | VARCHAR(30) | Unique (ORD-YYYYMMDD-XXXX) |
| customer_id | FK → customers | Nullable (walk-in orders) |
| customer_name | VARCHAR(150) | Denormalized for convenience |
| customer_phone | VARCHAR(30) | |
| order_type | ENUM | dine_in, takeaway, delivery |
| table_id | FK → tables | For dine-in |
| delivery_address | TEXT | For delivery |
| delivery_charge | DECIMAL(10,2) | |
| subtotal | DECIMAL(10,2) | |
| discount | DECIMAL(10,2) | |
| discount_type | ENUM | fixed, percent |
| tax | DECIMAL(10,2) | Legacy field retained for historical records; new orders store 0 |
| total | DECIMAL(10,2) | Final total |
| payment_method | VARCHAR(40) | |
| payment_status | ENUM | pending, paid, failed, refunded |
| status | ENUM | pending, confirmed, preparing, ready, out_for_delivery, completed, delivered, cancelled |
| cancel_reason | VARCHAR(255) | |
| special_instructions | TEXT | |
| inventory_deducted | TINYINT(1) | Prevents double deduction |
| created_by | INT UNSIGNED | User who created the order |

### 10. `order_items`
| Column | Type | Description |
|--------|------|-------------|
| id | INT UNSIGNED PK | |
| order_id | FK → orders | ON DELETE CASCADE |
| food_id | FK → food_items | |
| food_name | VARCHAR(150) | Denormalized |
| price | DECIMAL(10,2) | Price at time of order |
| quantity | INT | |
| notes | VARCHAR(255) | Selected size or saved deal contents |
| subtotal | DECIMAL(10,2) | price × quantity |
| notes | VARCHAR(255) | Item-specific instructions |

### 11. `order_status_history`
Audit trail of order status changes.

### 12. `tables`
Restaurant tables.
| Column | Type | Description |
|--------|------|-------------|
| id | INT UNSIGNED PK | |
| table_number | VARCHAR(20) | Unique (T-01, T-02, ...) |
| capacity | INT | Seats |
| location | VARCHAR(80) | |
| status | ENUM | available, occupied, reserved, cleaning |

### 13. `reservations`
Table reservations.

### 14. `payments`
| Column | Type | Description |
|--------|------|-------------|
| id | INT UNSIGNED PK | |
| payment_number | VARCHAR(30) | Unique (PAY-YYYYMMDD-XXXX) |
| order_id | FK → orders | |
| amount | DECIMAL(10,2) | |
| method | ENUM | cash, card, bank_transfer, jazzcash, easypaisa |
| status | ENUM | pending, paid, failed, refunded |
| reference | VARCHAR(150) | Transaction reference |
| received_by | INT UNSIGNED | User who received payment |

### 15. `payment_refunds`
Refund records linked to payments.

### 16. `inventory_categories`
Two categories: **Frozen Items** and **Dough Ingredients**.

### 17. `inventory_items`
| Column | Type | Description |
|--------|------|-------------|
| id | INT UNSIGNED PK | |
| category_id | FK → inventory_categories | |
| name | VARCHAR(150) | |
| unit | VARCHAR(20) | kg, grams, liters, ml, pieces, packets, bags, dozen |
| quantity | DECIMAL(12,3) | Current stock |
| min_quantity | DECIMAL(12,3) | Low-stock threshold |
| unit_cost | DECIMAL(10,2) | Cost per unit |
| expiry_date | DATE | Nullable |
| status | ENUM | active, inactive |

### 18. `inventory_transactions`
Stock movement log.
| Column | Type | Description |
|--------|------|-------------|
| id | INT UNSIGNED PK | |
| item_id | FK → inventory_items | |
| type | ENUM | purchase, usage, damage, adjustment |
| quantity | DECIMAL(12,3) | Amount moved |
| unit_cost | DECIMAL(10,2) | |
| reference | VARCHAR(150) | Order number or purchase ID |
| note | VARCHAR(255) | |
| created_by | INT UNSIGNED | |

### 19. `recipes`
One recipe per food item.
| Column | Type | Description |
|--------|------|-------------|
| id | INT UNSIGNED PK | |
| food_id | FK → food_items | Unique |
| yield | DECIMAL(10,3) | Servings produced |

### 20. `recipe_ingredients`
| Column | Type | Description |
|--------|------|-------------|
| id | INT UNSIGNED PK | |
| recipe_id | FK → recipes | |
| item_id | FK → inventory_items | |
| quantity | DECIMAL(12,3) | Amount per serving |
| unit | VARCHAR(20) | |

**Unique constraint**: (recipe_id, item_id) — prevents duplicate ingredients.

### 21. `suppliers`
| Column | Type | Description |
|--------|------|-------------|
| id | INT UNSIGNED PK | |
| name | VARCHAR(150) | |
| contact_person | VARCHAR(100) | |
| phone, email, address | | |
| outstanding | DECIMAL(12,2) | Amount owed to supplier |
| status | ENUM | active, inactive |

### 22. `purchases`
| Column | Type | Description |
|--------|------|-------------|
| id | INT UNSIGNED PK | |
| purchase_number | VARCHAR(30) | Unique (PUR-YYYYMMDD-XXXX) |
| supplier_id | FK → suppliers | |
| total | DECIMAL(12,2) | |
| paid | DECIMAL(12,2) | |
| status | ENUM | pending, received, cancelled |

### 23. `purchase_items`
Line items of a purchase order.

### 24. `employees`
| Column | Type | Description |
|--------|------|-------------|
| id | INT UNSIGNED PK | |
| name | VARCHAR(120) | |
| role | VARCHAR(60) | Manager, Cashier, Chef, Kitchen Staff, Delivery Rider, Other Staff |
| phone, email, address | | |
| salary | DECIMAL(10,2) | |
| joining_date | DATE | |
| status | ENUM | active, inactive, terminated |
| avatar | VARCHAR(255) | |

### 25. `attendance`
| Column | Type | Description |
|--------|------|-------------|
| id | INT UNSIGNED PK | |
| employee_id | FK → employees | |
| date | DATE | |
| check_in, check_out | TIME | |
| status | ENUM | present, absent, late, half_day, leave |

**Unique constraint**: (employee_id, date) — one record per employee per day.

### 26. `expense_categories`
Rent, Electricity, Gas, Salaries, Maintenance, Transportation, Utilities, Other.

### 27. `expenses`
| Column | Type | Description |
|--------|------|-------------|
| id | INT UNSIGNED PK | |
| category_id | FK → expense_categories | |
| title | VARCHAR(150) | |
| description | TEXT | |
| amount | DECIMAL(10,2) | |
| expense_date | DATE | |
| payment_method | VARCHAR(40) | |
| receipt | VARCHAR(255) | Uploaded receipt file |

### 28. `deliveries`
| Column | Type | Description |
|--------|------|-------------|
| id | INT UNSIGNED PK | |
| order_id | FK → orders | Unique |
| rider_id | FK → employees | Nullable (until assigned) |
| address | TEXT | |
| charge | DECIMAL(10,2) | |
| status | ENUM | waiting, assigned, picked_up, on_the_way, delivered, failed |
| assigned_at, picked_up_at, delivered_at | DATETIME | |

### 29. `delivery_assignments`
History log of delivery status changes.

### 30. `settings`
Key-value store for restaurant configuration.

### 31. `activity_logs`
Audit trail of user actions.

---

## Key Design Decisions

### 1. Money columns use DECIMAL(10,2)
Never use FLOAT for money — DECIMAL prevents rounding errors.

### 2. Inventory quantity uses DECIMAL(12,3)
Supports fractional quantities (e.g., 0.5 kg of cheese) with 3 decimal places.

### 3. Denormalized fields
`orders.customer_name` and `order_items.food_name` are stored alongside the FK to preserve history even if the customer/food is renamed or deleted.

### 4. Soft prevention of double inventory deduction
The `orders.inventory_deducted` flag ensures ingredients are only deducted once, even if an order's status is updated multiple times.

### 5. Cascading deletes
- Deleting an order cascades to `order_items`, `order_status_history`, `payments`, `deliveries`
- Deleting a food item is RESTRICTED if it has order_items (preserves history)
- Deleting a customer SETS NULL on their orders (orders remain for history)

### 6. Indexes
All foreign keys have indexes. Additional indexes on:
- `orders.status`, `orders.order_type`, `orders.created_at`
- `inventory_items.name`
- `activity_logs.created_at`

---

## Seed Data

The database includes:
- 7 roles with permissions
- 1 default admin user (credentials can be restored via the CLI-only setup_admin.php)
- 8 food categories
- 19 inventory items (11 frozen + 8 dough ingredients)
- 18 sample food items
- 8 restaurant tables
- 2 suppliers
- 5 employees
- 8 expense categories
- Restaurant settings (PKR currency, tax disabled, Rs 150 delivery)

The `orders.tax` column and old tax setting keys remain for backward compatibility with historical orders. New orders store zero tax, and tax is not included in totals or displayed in receipts and reports. Existing installations should apply `database/order_tax_and_delivery_status.sql`.
