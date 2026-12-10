# CRUST FOOD - User Guide

A practical guide to using every module of the CRUST FOOD Restaurant Management System.

---

## Table of Contents
1. [Logging In](#1-logging-in)
2. [Dashboard](#2-dashboard)
3. [Orders](#3-orders)
4. [Kitchen Display System](#4-kitchen-display-system-kds)
5. [Food Menu & Categories](#5-food-menu--categories)
6. [Tables](#6-tables)
7. [Customers](#7-customers)
8. [Payments](#8-payments)
9. [Inventory & Recipes](#9-inventory--recipes)
10. [Suppliers & Purchases](#10-suppliers--purchases)
11. [Employees & Attendance](#11-employees--attendance)
12. [Expenses](#12-expenses)
13. [Delivery](#13-delivery)
14. [Reports](#14-reports)
15. [Users & Settings](#15-users--settings)
16. [Customer Website](#16-customer-website)

---

## 1. Logging In

1. Go to http://localhost/crust-food/auth/login.php
2. Enter:
   - **Username/email**: `crusthouse@gmail.com`
   - **Password**: use the password provided by the system administrator
3. Click **Sign In**

### Forgot Password
1. Click **Forgot password?** on the login page
2. Enter your account email
3. A reset link is generated (displayed on screen since XAMPP has no mail server)
4. Click the link to set a new password

### Change Password
1. Click your name (top-right) → **Change Password**
2. Enter current password, new password, confirm
3. Click **Update Password**

---

## 2. Dashboard

The dashboard is the first page after login. It shows:

### Stat Cards (top row)
- Total Sales (all completed orders)
- Today's Revenue
- Total Orders, Pending Orders, Completed Orders
- Total Customers, Employees
- Estimated Profit (sales minus expenses)

### Secondary Stats
- Low-stock items count
- Available tables
- Cancelled orders
- Total expenses

### Charts
- **Daily Sales** (last 7 days, line chart)
- **Order Status** (doughnut chart)
- **Monthly Revenue** (bar chart, last 6 months)
- **Top Selling Items** (horizontal bar chart)

### Recent Activity
- Recent Orders list
- Recent Payments list

---

## 3. Orders

### Create a New Order
1. Go to **Orders** → **Add Order**
2. Left panel: click food items to add them to the order
   - Use category tabs to filter
   - Click an item's **Add** button
3. Right panel: your current order
   - Adjust quantities with +/- buttons
   - Remove items with the trash icon
4. Fill in order details:
   - **Order Type**: Dine-In, Takeaway, or Delivery
   - **Table**: select if Dine-In
   - **Street Address and City or Village**: if Delivery
   - **Customer Name & Phone**
   - **Special Instructions** (optional)
   - **Payment Method**
5. The subtotal, delivery charge (for delivery orders), and total update live. No tax or discount is added to new orders.
6. Click **Create Order**

### View & Update Order Status
1. Go to **Orders** → click **View** on any order
2. See full order details, items, totals, payment info, and status timeline
3. Click status buttons to advance:
   - Delivery: Pending → Confirmed → Preparing → Ready for Delivery → Out for Delivery → Delivered
   - Dine-in / takeaway: Pending → Confirmed → Preparing → Ready → Completed
4. Customer orders include a secure, printable receipt link.
5. To cancel: click **Cancel**, enter a reason

### Order Status Flow
```
Delivery: Pending → Confirmed → Preparing → Ready for Delivery → Out for Delivery → Delivered
Dine-in / takeaway: Pending → Confirmed → Preparing → Ready → Completed
                                      ↓
                              Cancelled (with reason)
```

> **Important**: Ingredients are deducted from inventory when an order is completed or delivered.

### Print Receipt
- On the order view page, click **Print Receipt**
- A printable receipt opens in a new layout
- Use the browser's print dialog (Ctrl+P / Cmd+P)

### Filter & Search Orders
- Filter by Status, Type, Date range
- Search by order number, customer name, or phone

---

## 4. Kitchen Display System (KDS)

Designed for kitchen staff. Shows only orders that need attention.

1. Go to **Kitchen (KDS)** in the sidebar
2. You'll see cards for each active order (confirmed, preparing, ready)
3. Each card shows:
   - Order number and type
   - Elapsed time since order placed
   - Items with quantities
   - Special instructions (red box)
4. Action buttons (depend on current status):
   - **Confirmed** → click "Start Preparing"
   - **Preparing** → click "Mark Ready"
   - **Ready** → click "Complete"
5. The board **auto-refreshes every 10 seconds** via AJAX

### Color Coding
- Gray border = Pending
- Blue border = Confirmed
- Yellow background = Preparing
- Green background = Ready

---

## 5. Food Menu & Categories

### Manage Categories
1. Go to **Categories**
2. **Add Category**: name, description, sort order, status
3. Edit/Delete existing categories

### Manage Food Items
1. Go to **Food Menu** → **Add Food Item**
2. Fill in:
   - Category (dropdown)
   - Name, Description
   - Price (in PKR)
   - Image (upload)
   - Preparation time (minutes)
   - Available (toggle)
   - Featured (toggle — shows on homepage)
3. Click **Save**

Items without an uploaded image show a bundled Pexels stock thumbnail in the Food Menu list
([Pexels license](https://www.pexels.com/license/)). Uploading an image for an item replaces its stock thumbnail.
Availability is automatic: a food item is available when it has a recipe and all recipe ingredients have stock.
If any ingredient reaches zero, the item becomes unavailable; replenishing stock makes it available again.
Items without a recipe remain unavailable until ingredients are added to their recipe.

### Filter & Search
- Filter by category, availability, featured status
- Search by name

---

## 6. Tables

### Visual Table View
1. Go to **Tables**
2. Top: 4 stat cards (Available, Occupied, Reserved, Cleaning)
3. Visual grid of table tiles (color-coded by status)
4. Below: detailed table list

### Add a Table
1. Click **Add Table**
2. Enter: Table Number (e.g., T-09), Capacity, Location, Status
3. Save

### Table Status
- **Available** — ready for customers
- **Occupied** — currently in use (auto-set when a dine-in order is created)
- **Reserved** — held for a reservation
- **Cleaning** — being cleaned

---

## 7. Customers

### View Customers
1. Go to **Customers**
2. See total count, active count, new this month, total revenue
3. Search by name, email, or phone
4. Filter by status

### Customer Profile
1. Click **View** on a customer
2. See: contact info, registration date, order history, total spent

### Add Customer (Admin)
1. Click **Add Customer**
2. Fill in details (password auto-generated if left blank)
3. Save

> Customers can also self-register via the customer website.

---

## 8. Payments

### Record a Payment
1. Go to **Payments** → **Add Payment**
2. Select the order (shows the due amount)
3. Enter amount, method (Cash/Card/Bank Transfer/JazzCash/EasyPaisa)
4. Set status (default: Paid)
5. Add a reference number (optional)
6. Save

> Recording a payment also updates the linked order's payment status.

### Refund a Payment
1. Go to payment detail page
2. Click **Refund**
3. Enter refund amount and reason
4. The payment status changes to "Refunded" and the order's payment status updates

### Print Payment Receipt
- On payment detail, click **Print**

---

## 9. Inventory & Recipes

This is one of the most important modules.

### Inventory Dashboard
1. Go to **Inventory**
2. Top stats: Total Items, Total Value, Low-stock count, Out-of-stock count
3. Four tabs:
   - **Items** — all inventory items with stock levels
   - **Categories** — Frozen Items, Dough Ingredients
   - **Recipes** — food-to-ingredient mappings
   - **Stock Movements** — full transaction log

### Add Inventory Item
1. Items tab → **Add Item**
2. Fill: category, name, unit (kg/pieces/packets/etc.), quantity, min quantity, unit cost, expiry date
3. Save

### Adjust Stock
1. Click **Adjust** on any item
2. Choose action:
   - **Add Stock** (purchase) — increases quantity
   - **Remove Stock** (usage/damage) — decreases quantity
   - **Adjustment** — correction
3. Enter quantity and reason
4. Save — this creates a stock movement record

### View Stock History
- Click the history icon on any item to see all movements

### Low-Stock Alerts
- Items at or below their min_quantity are highlighted red
- A badge count appears in the navbar notifications

### Recipes (CRITICAL for auto-deduction)
Recipes tell the system which ingredients each food item uses.

1. Go to **Inventory** → **Recipes** tab
2. Click **Add Recipe** → select a food item
3. Add ingredients:
   - Select an inventory item
   - Enter quantity needed per serving
   - Select unit
4. Add all ingredients (e.g., a burger might use: 1 patty, 0.05 kg cheese, 1 bun)
5. Save

**How it works**: When an order containing that food item is marked **Completed**, the system:
1. Looks up the recipe
2. Multiplies each ingredient quantity by the order item quantity
3. Checks if enough stock exists
4. Deducts the ingredients from inventory
5. Logs stock movements (type: usage)
6. Sets `inventory_deducted = 1` to prevent double deduction

> If any ingredient is insufficient, the order cannot be completed — an error shows which item is short.

---

## 10. Suppliers & Purchases

### Suppliers
1. Go to **Suppliers** → **Add Supplier**
2. Enter: name, contact person, phone, email, address
3. Save
4. View a supplier to see their purchase history and outstanding balance

### Create a Purchase Order
1. Go to **Purchases** → **Add Purchase**
2. Select supplier
3. Add items:
   - Select inventory item
   - Enter quantity and unit cost
   - Subtotal auto-calculates
   - Click **Add Row** for more items
4. Total auto-calculates
5. Enter any notes
6. Save — status starts as **Pending**

### Receive Stock
When a purchase order is delivered:
1. Go to the purchase detail page
2. Click **Receive Stock**
3. The system:
   - Adds quantities to inventory
   - Creates stock movement records (type: purchase)
   - Updates the supplier's outstanding balance
   - Marks the purchase as **Received**

---

## 11. Employees & Attendance

### Add Employee
1. Go to **Employees** → **Add Employee**
2. Fill: name, role (Manager/Cashier/Chef/etc.), phone, email, salary, joining date
3. Upload avatar (optional)
4. Save

### Mark Attendance
1. Go to **Employees** → **Attendance**
2. Select a date (default: today)
3. For each employee, enter:
   - Check-in time
   - Check-out time
   - Status (Present/Absent/Late/Half Day/Leave)
   - Note (optional)
4. Click **Save Attendance**
5. To view past dates, change the date picker

### Employee Profile
- Click **View** on an employee
- See: info, attendance summary (this month), recent attendance, salary

---

## 12. Expenses

### Add Expense
1. Go to **Expenses** → **Add Expense**
2. Select category (Rent, Electricity, Salaries, etc.)
3. Enter: title, description, amount, date, payment method
4. Upload receipt (optional)
5. Save

### Expense Categories
1. Go to **Expenses** → **Categories** (link at top of expenses page)
2. Add/edit/delete categories

### View Reports
- The expenses page shows: total, this month, this week, today
- Filter by category and date range

---

## 13. Delivery

### Assign a Rider
1. Go to **Delivery**
2. Find a delivery with status "Waiting for Assignment"
3. Click **View** → select a rider from the dropdown → **Assign**
4. The order status advances to "Out for Delivery"

### Update Delivery Status
Riders update status through the delivery flow:
- Waiting → Assigned → Picked Up → On the Way → Delivered
- Or → Failed (with reason)

When marked **Delivered**, the linked order is automatically set to **Completed**.

### Rider Dashboard
- Go to **Delivery** → **Rider Dashboard**
- Simplified view for delivery staff
- Quick action buttons to update status

---

## 14. Reports

1. Go to **Reports**
2. Select a report type from the tabs:
   - **Sales** — daily/weekly/monthly sales with chart
   - **Orders** — order breakdown by type/status
   - **Food Sales** — top-selling items by quantity and revenue
   - **Payments** — payment method breakdown
   - **Inventory** — current stock levels and values
   - **Expenses** — expenses by category
   - **Profit & Loss** — gross sales, discounts, refunds, expenses, net profit
   - **Delivery** — delivery performance by rider

3. Use date filters to narrow the range
4. Click **Export CSV** to download the data as a spreadsheet
5. Click **Print** to print the report

---

## 15. Users & Settings

### Manage System Users
1. Go to **Users** (requires super_admin or restaurant_admin)
2. **Add User**: name, email, username, password, role, status
3. **Edit User**: update info, change role, reset password
4. **Reset Password**: generates a temporary password (shown once)
5. **Delete User**: cannot delete yourself or the last super_admin

### Roles & Permissions
| Role | Access |
|------|--------|
| Super Admin | Everything |
| Restaurant Admin | Everything |
| Manager | Everything except Users & Settings |
| Cashier | Dashboard, Orders, Payments, Customers, Reports |
| Kitchen Staff | Dashboard, Kitchen |
| Delivery Staff | Dashboard, Delivery |
| Customer | Customer website only |

### Settings
1. Go to **Settings**
2. Four tabs:
   - **General**: restaurant name, tagline, currency, hours, footer text
   - **Delivery**: delivery charge
   - **Contact**: phone, email, address
   - **Social Media**: Facebook, Instagram, Twitter URLs
3. Make changes → **Save**

---

## 16. Customer Website

Accessible at http://localhost/crust-food/

### Browse & Order
1. Visit the homepage
2. Browse categories or featured items
3. Click **Add** on any food item to add to cart
4. Click the **Cart** icon (top-right)
5. Adjust quantities, then **Proceed to Checkout**

### Checkout
1. Choose order type: Dine-In, Takeaway, or Delivery
2. Fill delivery address (if delivery) or table number (if dine-in)
3. Select payment method
4. Add special instructions (optional)
5. Click **Place Order**
6. You'll be redirected to your orders page

### Track an Order
1. Go to **Track Order** in the nav
2. Enter your order number (e.g., ORD-20241202-AB12)
3. See the status timeline and estimated time

### Customer Account
- **Register**: name, email, phone, password, address
- **Login**: email + password
- **Profile**: update info, change password
- **My Orders**: view all your past orders

---

## Tips

- **Keyboard shortcuts**: Ctrl+P to print any receipt or report
- **Mobile responsive**: the entire system works on tablets and phones
- **Notifications**: the bell icon (top-right) shows pending orders and low-stock alerts
- **Search**: use the search bar in the navbar to find orders by number
- **Auto-refresh**: the Kitchen Display refreshes every 10 seconds automatically

---

## Need More Help?

- See [installation.md](installation.md) for setup help
- See [database-design.md](database-design.md) for schema details
- See [README.md](../README.md) for troubleshooting
