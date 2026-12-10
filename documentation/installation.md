# CRUST FOOD - Installation Guide

## Prerequisites

- [XAMPP](https://www.apachefriends.org/) 8.0+ (includes Apache, MySQL, PHP 8+)
- A modern web browser (Chrome, Firefox, Edge)

---

## Installation Steps

### 1. Install XAMPP

1. Download XAMPP from https://www.apachefriends.org/
2. Run the installer with default options
3. On Windows, install to `C:\xampp`
4. On macOS, install to `/Applications/XAMPP`
5. On Linux, install to `/opt/lampp`

### 2. Copy the Project

Copy the entire `crust-food` folder to your XAMPP htdocs directory:

| OS | Path |
|----|------|
| Windows | `C:\xampp\htdocs\crust-food\` |
| macOS | `/Applications/XAMPP/htdocs/crust-food/` |
| Linux | `/opt/lampp/htdocs/crust-food/` |

### 3. Start Apache and MySQL

1. Open **XAMPP Control Panel**
2. Click **Start** next to **Apache**
3. Click **Start** next to **MySQL**
4. Both should show green "Running" status

### 4. Import the Database

#### Option A: Via phpMyAdmin (recommended)
1. Open browser → http://localhost/phpmyadmin
2. Click the **Import** tab at the top
3. Click **Choose File** and select `crust-food/database/database.sql`
4. Leave all other options as default
5. Click **Go** at the bottom
6. You should see "Import has been successfully finished"

#### Option B: Via MySQL command line
```bash
mysql -u root < crust-food/database/database.sql
```

### 5. Import the CRUST HOUSE menu

After importing the base schema, run `database/crust_house_menu.sql` against
`crust_food_db` (phpMyAdmin → select the database → Import, or
`mysql -u root crust_food_db < database/crust_house_menu.sql`). This adds the
poster menu and size-price options without deleting existing orders.

Then run `database/crust_house_menu_refresh.sql` once against the same database.
It adds a separate customer-listing switch, corrects the prices and deal details
that are readable in the poster, adds the three pizzas with only their listed
Medium/Large/XL sizes, adds Spicy Chicken Wings, and updates the restaurant
name, tagline, phone, address, and footer branding. Existing sample menu rows
are retained and hidden from customers; order history is not deleted. Back up
the database before running either menu script on an existing installation.

For an existing installation, run `database/menu_availability_fix.sql` after
deploying the updated code to refresh availability values for listed products.
This does not change product prices, sizes, images, orders, or customer data.

Recipe-backed products remain controlled by the existing inventory system and
are unavailable when an ingredient has no stock. Products without recipes are
orderable but inventory is not deducted for them; configure recipes and stock
in the admin inventory pages to enable stock tracking.

The poster does not show Small prices for Crown Crust, Calzone, or Labnani.
Those items have no Small option rather than an invented price. Their dedicated
product photos are not available yet, so the menu uses its built-in image
fallback until an admin uploads photos.

For an existing installation, back up the database and run
`database/order_tax_and_delivery_status.sql` once in phpMyAdmin. Do not
re-import `database/database.sql` into an existing installation because it
recreates tables. The migration disables the unused legacy tax settings,
preserves historical order amounts, and adds the Delivered order status.

### 6. Configure Database Connection (if needed)

If your MySQL has a different password, edit `config/database.php`:
```php
define('DB_HOST', 'localhost');
define('DB_NAME', 'crust_food_db');
define('DB_USER', 'root');
define('DB_PASS', '');    // <-- change this if you set a MySQL password
```

> Default XAMPP has no MySQL password (empty string), so no change is usually needed.

### 7. Admin Login

The database seeds the Super Admin account. If an existing installation needs
the seeded credentials restored, run `php auth/setup_admin.php` from the project
directory. This reset utility is available only from the command line.

### 8. Access the System

| URL | Purpose |
|-----|---------|
| http://localhost/crust-food/ | Customer website |
| http://localhost/crust-food/auth/login.php | Admin login |

### 9. Login

- **Username/email**: `crusthouse@gmail.com`
- **Password**: use the password provided by the system administrator

---

## Folder Permissions

Ensure these folders are writable by the web server:
- `uploads/food/`
- `uploads/employees/`
- `uploads/expenses/`
- `uploads/receipts/`

On Linux/macOS:
```bash
chmod -R 755 uploads/
```

---

## Configuration Options

All settings are editable via Admin Panel → Settings, or directly in the `settings` database table:

| Setting Key | Default | Description |
|-------------|---------|-------------|
| restaurant_name | CRUST HOUSE | Restaurant name |
| currency | PKR | Currency code |
| currency_symbol | Rs | Display symbol |
| delivery_charge | 150.00 | Delivery fee |
| opening_time | 11:00 | Opening hour |
| closing_time | 23:59 | Closing hour |

The legacy `tax_percent` and `tax_enabled` keys are retained only for
compatibility. New orders do not include tax.

---

## Post-Installation Checklist

- [ ] XAMPP Apache and MySQL running
- [ ] Project copied to htdocs
- [ ] Database imported successfully
- [ ] `config/database.php` credentials correct
- [ ] Admin login verified
- [ ] Can log in to admin panel at `/auth/login.php`
- [ ] Customer website loads at `/`
- [ ] Can add a food item with an image
- [ ] Can create an order in admin
- [ ] Kitchen display shows active orders
- [ ] Can register a customer account
- [ ] Customer can add items to cart and checkout

---

## Alternative: Using a Different Server

This project works on any PHP 8+ / MySQL server:

### LAMP (Linux)
```bash
sudo apt install apache2 mysql-server php php-mysql php-gd libapache2-mod-php
sudo cp -r crust-food /var/www/html/
sudo chown -R www-data:www-data /var/www/html/crust-food/uploads
```

### LEMP (Nginx)
Configure Nginx with PHP-FPM. Point root to the `crust-food/` folder and enable `try_files` for clean URLs.

---

## Need Help?

See:
- [database-design.md](database-design.md) for schema details
- [user-guide.md](user-guide.md) for using each module
- [README.md](../README.md) troubleshooting section
