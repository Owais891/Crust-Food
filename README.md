# CRUST FOOD - Restaurant Management System

A complete, professional, web-based Restaurant Management System built with **PHP 8+**, **MySQL**, **Bootstrap 5**, and **Chart.js**. Features a full admin panel with 14+ modules and a beautiful customer-facing website.

![CRUST FOOD](https://img.shields.io/badge/CRUST-FOOD-F5C400?style=for-the-badge&logoColor=black) ![PHP](https://img.shields.io/badge/PHP-8+-777BB4?style=for-the-badge) ![MySQL](https://img.shields.io/badge/MySQL-8+-4479A1?style=for-the-badge) ![Bootstrap](https://img.shields.io/badge/Bootstrap-5-7952B3?style=for-the-badge)

---

## Table of Contents

1. [Features](#features)
2. [Tech Stack](#tech-stack)
3. [Quick Start (XAMPP)](#quick-start-xampp)
4. [Default Login](#default-login)
5. [Project Structure](#project-structure)
6. [Modules](#modules)
7. [Database](#database)
8. [Security](#security)
9. [Customization](#customization)
10. [Documentation](#documentation)
11. [Troubleshooting](#troubleshooting)

---

## Features

### Admin Panel
- **Dashboard** - Real-time stats, sales charts, top items, recent orders
- **Orders** - POS-style order creation, status tracking, printable receipts
- **Kitchen Display System (KDS)** - Real-time order board with AJAX polling
- **Food Menu** - Full CRUD with image uploads, featured items, availability toggle
- **Categories** - Manage food categories
- **Tables** - Visual table management with status tracking
- **Customers** - Customer profiles, order history, spending analytics
- **Payments** - Record payments, refunds, multiple payment methods
- **Inventory** - Stock tracking, low-stock alerts, expiry dates, stock movements
- **Recipes** - Ingredient management with **automatic inventory deduction** on order completion
- **Suppliers** - Supplier management with outstanding balance tracking
- **Purchases** - Purchase orders with stock receiving
- **Employees** - Staff management with attendance tracking
- **Expenses** - Expense tracking with categories and receipts
- **Delivery** - Rider assignment, delivery tracking, rider dashboard
- **Reports** - 8 report types with charts and CSV export
- **Users** - System user management with role-based access
- **Settings** - Restaurant config, tax, delivery charges, currency

### Customer Website
- Beautiful black & yellow branded homepage
- Browse menu by category, search food items
- Food detail pages with related items
- Session-based shopping cart
- Checkout with dine-in / takeaway / delivery options
- Order tracking by order number (guests) or account
- Customer registration & login
- Order history
- Contact page

---

## Tech Stack

| Layer | Technology |
|-------|-----------|
| Frontend | HTML5, CSS3, JavaScript, Bootstrap 5, Chart.js, Font Awesome 6 |
| Backend | PHP 8+ (Object-Oriented, PDO) |
| Database | MySQL 8+ / MariaDB 10.4+ |
| Server | Apache (XAMPP) |
| Auth | PHP Sessions, password_hash(), CSRF tokens |

---

## Quick Start (XAMPP)

### Step 1 - Install XAMPP
Download and install [XAMPP](https://www.apachefriends.org/) with PHP 8+.

### Step 2 - Copy Project
Copy the entire `crust-food` folder into your XAMPP htdocs directory:
```
C:\xampp\htdocs\crust-food\       (Windows)
/Applications/XAMPP/htdocs/crust-food/   (macOS)
/opt/lampp/htdocs/crust-food/     (Linux)
```

### Step 3 - Start Apache & MySQL
Open the XAMPP Control Panel and start **Apache** and **MySQL**.

### Step 4 - Import Database
1. Open phpMyAdmin: http://localhost/phpmyadmin
2. Click the **Import** tab
3. Choose file: `database/database.sql`
4. Click **Go**

This creates the `crust_food_db` database with all 30 tables and seed data.

### Step 5 - Set Admin Password (IMPORTANT)
Open this URL in your browser **once**:
```
http://localhost/crust-food/auth/setup_admin.php
```
Click the button to set the admin password to `Admin@2024`.

**After running, delete `auth/setup_admin.php` for security.**

### Step 6 - Access the System
- **Admin Panel**: http://localhost/crust-food/auth/login.php
- **Customer Website**: http://localhost/crust-food/

---

## Default Login

| Role | Username | Password |
|------|----------|----------|
| Super Admin | `admin` | `Admin@2024` |

> If login fails, run `auth/setup_admin.php` once (see Step 5 above).

### Database Configuration
Default XAMPP settings (edit in `config/database.php` if needed):
```php
DB_HOST = 'localhost'
DB_NAME = 'crust_food_db'
DB_USER = 'root'
DB_PASS = ''   // empty by default in XAMPP
```

---

## Project Structure

```
crust-food/
├── index.php                  # Root router → customer site
├── .htaccess                  # URL rewrite + security rules
├── README.md
│
├── config/
│   ├── database.php           # PDO database connection
│   ├── app.php                # App config, base URL, paths
│   └── constants.php          # Status labels, enums, colors
│
├── includes/
│   ├── header.php             # Admin layout header
│   ├── footer.php             # Admin layout footer
│   ├── sidebar.php            # Admin sidebar navigation
│   ├── navbar.php             # Admin top navbar
│   ├── auth_check.php         # Session check for admin
│   ├── role_check.php         # Permission-based access control
│   ├── functions.php          # Core helper functions
│   └── inventory_functions.php # Recipe-based stock deduction
│
├── auth/
│   ├── login.php              # Admin/staff login
│   ├── logout.php
│   ├── forgot-password.php
│   ├── profile.php            # Profile + change password
│   ├── change-password.php
│   └── setup_admin.php        # One-time admin password reset
│
├── admin/
│   ├── dashboard/             # Dashboard with charts
│   ├── orders/                # Order management (CRUD + POS)
│   ├── kitchen/               # Kitchen Display System
│   ├── food-menu/             # Food items CRUD
│   ├── categories/            # Category CRUD
│   ├── tables/                # Table management
│   ├── customers/             # Customer management
│   ├── payments/              # Payment management
│   ├── inventory/             # Inventory + recipes + movements
│   ├── suppliers/             # Supplier management
│   ├── purchases/             # Purchase orders
│   ├── employees/             # Employee + attendance
│   ├── expenses/              # Expense tracking
│   ├── delivery/              # Delivery management
│   ├── reports/               # 8 report types + CSV export
│   ├── users/                 # System user management
│   └── settings/              # Restaurant configuration
│
├── customer/
│   ├── index.php              # Home page
│   ├── menu.php               # Food menu with filters
│   ├── food-details.php       # Single food item
│   ├── cart.php               # Shopping cart
│   ├── checkout.php           # Place order
│   ├── orders.php             # Order history
│   ├── tracking.php           # Track order by number
│   ├── login.php / register.php / logout.php
│   ├── profile.php
│   ├── contact.php
│   ├── header.php / footer.php
│
├── api/
│   ├── orders/                # (extensible)
│   ├── menu/                  # Cart endpoints (add/update/count)
│   ├── inventory/             # (extensible)
│   ├── kitchen/
│   │   └── poll.php           # AJAX polling for KDS
│   └── payments/              # (extensible)
│
├── assets/
│   ├── css/                   # style, dashboard, admin, responsive
│   ├── js/                    # main, validation
│   ├── images/                # logo, food, banners, products
│   └── fonts/
│
├── uploads/                   # User-uploaded files
│   ├── food/                  # Food images
│   ├── employees/             # Employee avatars
│   ├── customers/
│   ├── receipts/
│   └── expenses/              # Expense receipts
│
├── database/
│   └── database.sql           # Complete schema + seed data
│
└── documentation/
    ├── installation.md
    ├── database-design.md
    └── user-guide.md
```

---

## Modules

### 1. Dashboard
Real-time statistics calculated from the database:
- Total sales, today's revenue, order counts by status
- Total customers, employees, available tables, low-stock items
- Monthly revenue, total expenses, estimated profit
- **Charts**: Daily sales (line), Order status (doughnut), Monthly revenue (bar), Top-selling items (horizontal bar)
- Recent orders and payments lists

### 2. Orders
- POS-style order creation with live total calculation
- Support for dine-in, takeaway, and delivery
- Multiple food items per order with quantities and notes
- Discount (fixed or percent), tax (configurable), delivery charges
- Order status workflow: pending → confirmed → preparing → ready → completed
- Cancellation with recorded reason
- Printable receipt
- **Automatic inventory deduction** when order is marked completed (based on recipes)

### 3. Kitchen Display System (KDS)
- Real-time board of active orders (AJAX polling every 10 seconds)
- Color-coded by status (confirmed=blue, preparing=yellow, ready=green)
- Shows order number, type, elapsed time, items, special instructions
- One-click status progression buttons
- Accessible to kitchen staff role

### 4. Inventory Management
- Two categories: **Frozen Items** and **Dough Ingredients**
- Pre-seeded with all items from the spec (Toppings, Cheese, Sausages, Pepperoni, Zingers, Patty, Nuggets, Drumettes, Fries, Kebab Seekh, 9 Piece Cuts, Yeast, Elka, Sugar, Nido Milk, Salt, Eggs, Oil, Flour)
- Track quantity, unit, min quantity, unit cost, expiry date
- Stock movements log (purchase, usage, damage, adjustment)
- Low-stock alerts and highlighting
- **Recipe system**: link food items to ingredients; when an order completes, ingredients are automatically deducted
- Prevents negative stock with validation
- Prevents double-deduction using the `inventory_deducted` flag

### 5. Reports
8 report types with date filters, charts, and CSV export:
1. Sales Report (daily/weekly/monthly)
2. Orders Report
3. Food Sales Report
4. Payment Report
5. Inventory Report
6. Expense Report
7. Profit & Loss Report
8. Delivery Report

---

## Database

- **Database name**: `crust_food_db`
- **30 tables** with proper foreign keys, indexes, and timestamps
- Character set: `utf8mb4` (full Unicode support)
- Storage engine: InnoDB (transaction support)

See `documentation/database-design.md` for the full schema and `database/database.sql` for the complete SQL.

### Seed Data Included
- 7 user roles with permissions
- Default admin account
- 8 food categories (Burgers, Pizza, Zinger, Fried Chicken, Fries, Snacks, Drinks, Deals)
- 8 restaurant tables
- 19 inventory items (11 frozen + 8 dough ingredients)
- 18 sample food items
- 2 suppliers
- 5 employees
- 8 expense categories
- Restaurant settings (name, currency PKR, tax 5%, delivery charge Rs 150)

---

## Security

- **PDO prepared statements** throughout (SQL injection prevention)
- **password_hash() / password_verify()** for all passwords
- **CSRF tokens** on every POST form
- **Output escaping** via `e()` helper (XSS prevention)
- **Session security**: HttpOnly cookies, SameSite, session regeneration on login
- **Role-based access control** with 7 roles and granular permissions
- **Secure file uploads** with extension and size validation
- **Server-side validation** on all forms (never trust frontend alone)
- **Protected config/includes** directories via .htaccess

---

## Customization

### Change Restaurant Name / Currency / Tax
Admin Panel → Settings:
- Restaurant name, tagline, phone, email, address
- Currency (default: PKR), currency symbol
- Tax percentage (default: 5%), delivery charge (default: Rs 150)
- Opening/closing hours
- Social media links

### Change Brand Colors
Edit CSS variables in `assets/css/style.css`:
```css
:root {
    --crust-yellow: #F5C400;
    --crust-black: #111111;
    /* ... */
}
```

### Add New Food Items
Admin Panel → Food Menu → Add Food Item

### Configure Recipes (for auto inventory deduction)
Admin Panel → Inventory → Recipes tab → Select food item → Add ingredients with quantities

---

## Documentation

Detailed guides in the `documentation/` folder:
- **[installation.md](documentation/installation.md)** - Step-by-step XAMPP setup
- **[database-design.md](documentation/database-design.md)** - Full schema reference
- **[user-guide.md](documentation/user-guide.md)** - How to use every module

---

## Troubleshooting

### Database connection failed
- Ensure MySQL is running in XAMPP
- Check `config/database.php` credentials match your setup
- Verify `crust_food_db` database was imported

### Login fails (invalid password)
- Run `http://localhost/crust-food/auth/setup_admin.php` once
- This resets the admin password to `Admin@2024`
- Delete `setup_admin.php` afterward

### Pages show 404
- Ensure Apache mod_rewrite is enabled
- Check the project is in `htdocs/crust-food/`

### Images don't upload
- Ensure `uploads/` folder and subfolders are writable
- Check `upload_max_filesize` and `post_max_size` in `php.ini`

### Charts don't appear
- Check browser console for JavaScript errors
- Ensure internet connection (Chart.js loads from CDN)

---

## License

This project is provided as-is for the CRUST FOOD restaurant. Feel free to customize for your needs.

---

**CRUST FOOD** - Premium Fast Food Restaurant Management System
