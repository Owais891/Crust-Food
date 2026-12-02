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

### 5. Configure Database Connection (if needed)

If your MySQL has a different password, edit `config/database.php`:
```php
define('DB_HOST', 'localhost');
define('DB_NAME', 'crust_food_db');
define('DB_USER', 'root');
define('DB_PASS', '');    // <-- change this if you set a MySQL password
```

> Default XAMPP has no MySQL password (empty string), so no change is usually needed.

### 6. Set the Admin Password (IMPORTANT)

The database ships with a placeholder password hash. You must set the real password once:

1. Open browser → http://localhost/crust-food/auth/setup_admin.php
2. Click the **"Set Admin Password Now"** button
3. You'll see a success message: password is now `Admin@2024`
4. **Delete `auth/setup_admin.php`** from the server for security

### 7. Access the System

| URL | Purpose |
|-----|---------|
| http://localhost/crust-food/ | Customer website |
| http://localhost/crust-food/auth/login.php | Admin login |

### 8. Login

- **Username**: `admin`
- **Password**: `Admin@2024`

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
| restaurant_name | CRUST FOOD | Restaurant name |
| currency | PKR | Currency code |
| currency_symbol | Rs | Display symbol |
| tax_percent | 5.00 | Tax percentage |
| tax_enabled | 1 | Enable/disable tax |
| delivery_charge | 150.00 | Delivery fee |
| opening_time | 11:00 | Opening hour |
| closing_time | 23:59 | Closing hour |

---

## Post-Installation Checklist

- [ ] XAMPP Apache and MySQL running
- [ ] Project copied to htdocs
- [ ] Database imported successfully
- [ ] `config/database.php` credentials correct
- [ ] `auth/setup_admin.php` run once (then deleted)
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
