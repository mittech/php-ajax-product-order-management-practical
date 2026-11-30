# AJAX-Based Product & Order Management System

A single-page **Product & Order Management System** built with **Core PHP (OOP)**, **MySQL (PDO)**, **HTML5**, **CSS3**, and **Vanilla JavaScript (Fetch API)**. All operations—creating products, building orders via drag-and-drop or button clicks, editing saved orders, and deleting records—execute asynchronously via JSON APIs without reloading the page.

---

## Tech Stack

- **Backend:** Core PHP 8.x (OOP, PSR-12 style, PSR-4 style autoloader)
- **Database:** MySQL / MariaDB (InnoDB, foreign keys, transactions, PDO prepared statements)
- **Frontend:** HTML5, CSS3, Vanilla ES Modules (`<script type="module">`), Fetch API (`async`/`await`), Native HTML5 Drag-and-Drop
- **API Format:** JSON responses with standard HTTP status codes (`200`, `201`, `400`, `404`, `405`, `422`, `500`)

---

## Folder Structure

```text
php-ajax-product-order-management-practical/
├── index.php                     # Single-page UI entry point
├── README.md                     # Setup, architecture, and workflow documentation
├── config/
│   └── database.php              # MySQL/PDO connection configuration
├── database/
│   └── schema.sql                # Database and normalized tables schema
├── app/
│   ├── Core/
│   │   ├── ApiException.php      # Domain/HTTP exception with status code & field errors
│   │   ├── Database.php          # Shared PDO connection manager
│   │   ├── Response.php          # Centralized JSON response emitter
│   │   └── Validator.php         # Centralized backend input validation
│   ├── Helpers/
│   │   └── functions.php         # Autoloader, request JSON parser, API wrapper, logger
│   ├── Models/
│   │   ├── Product.php           # Products table queries
│   │   ├── Order.php             # Orders table queries
│   │   └── OrderItem.php         # Order items table queries
│   └── Services/
│       ├── ProductService.php    # Product business logic
│       └── OrderService.php      # Transactional order creation, update, and snapshot logic
├── api/
│   ├── products/
│   │   ├── list.php              # GET  - List all products
│   │   ├── create.php            # POST - Create a product
│   │   └── delete.php            # POST - Delete a product
│   └── orders/
│       ├── list.php              # GET  - List all completed orders
│       ├── details.php           # GET  - Fetch order header + item snapshots (?id=...)
│       ├── create.php            # POST - Save a new order
│       ├── update.php            # POST - Update an existing order
│       └── delete.php            # POST - Delete an order
├── assets/
│   ├── css/
│   │   └── style.css             # Responsive dashboard styles, drop zone, modals, toasts
│   └── js/
│       ├── api.js                # Fetch client, INR formatter, toast & modal helpers
│       ├── products.js           # Product form validation, catalog rendering, drag source
│       ├── order-builder.js      # Drop target, qty controls, live summary, save/update
│       └── orders.js             # Orders table, edit/delete actions, app bootstrap
└── storage/
    └── logs/
        └── .htaccess             # Blocks direct HTTP access to server log files
```

---

## Setup & Installation

### 1. Prerequisites

- PHP 8.1+ with `pdo_mysql` and `mbstring` enabled
- MySQL 8.0+ or MariaDB 10.4+
- Apache (e.g., WAMP/XAMPP) or PHP's built-in development server

### 2. Configure Database Connection

Edit `config/database.php` if your MySQL host, port, database name, username, or password differ from the defaults. It supports environment variables (`DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`) with these defaults:

- **Host:** `127.0.0.1`
- **Port:** `3306`
- **Database:** `product_order_management`
- **Username:** `root`
- **Password:** `""` (empty)

### 3. Import the Database Schema

Run `database/schema.sql` using the MySQL CLI or phpMyAdmin:

**PowerShell (WAMP example):**
```powershell
Get-Content "database\schema.sql" -Raw | C:\wamp64\bin\mysql\mysql9.1.0\bin\mysql.exe -u root
```

**MySQL CLI (Linux/macOS/Git Bash):**
```bash
mysql -u root -p < database/schema.sql
```

This creates the `product_order_management` database and three normalized InnoDB tables:
1. `products` (`id`, `name`, `price`, `created_at`, `updated_at`)
2. `orders` (`id`, `order_number` unique, `total_products`, `total_quantity`, `grand_total`, `created_at`, `updated_at`)
3. `order_items` (`id`, `order_id`, `product_id`, `product_name`, `unit_price`, `quantity`, `row_total`, `created_at`, `updated_at`)

### 4. Run the Application Locally

- **Via WAMP / Apache:**  
  Open `http://localhost/php-ajax-product-order-management-practical/`
- **Via PHP Built-in Server:**  
  Run from the project root:
  ```bash
  php -S localhost:8000
  ```
  Then open `http://localhost:8000/`.

> **Note:** Because JavaScript uses native ES Modules (`<script type="module">`), always open the app over `http://` (Apache or `php -S`), not via `file://`.

---

## How the Code Works (Working Flow)

### 1. Application Bootstrap (`assets/js/orders.js`)
When `index.php` finishes loading (`DOMContentLoaded`), `orders.js` initializes:
1. `initProducts()` (`assets/js/products.js`) — binds product form validation/submission, catalog click delegation, and drag-source events.
2. `initOrderBuilder()` (`assets/js/order-builder.js`) — binds HTML5 drag-and-drop drop-zone handlers, quantity controls, and Create/Update order submission.
3. `initOrders()` (`assets/js/orders.js`) — binds Edit and Delete actions on the completed orders table.
4. `Promise.all([loadProducts(), loadOrders()])` — fetches products and orders concurrently via Fetch API without blocking the page.

### 2. Creating & Listing Products (`products.js` -> `api/products/*`)
1. User enters **Product Name** (2–150 characters) and **Product Price** (numeric `> 0`, up to `99999999.99`) in the top form.
2. `products.js` validates inputs on the frontend and displays inline errors beside each field if invalid.
3. On valid submit, a loading spinner activates and the button is disabled (preventing double clicks) while `POST api/products/create.php` runs.
4. Backend `Validator::validateProductInput()` re-validates the payload and `ProductService::createProduct()` inserts the record via PDO prepared statements.
5. On `201 Created`, the form resets, a success toast appears, and `loadProducts()` refreshes the Product Catalog table via `GET api/products/list.php` without reloading the page.
6. Clicking **Delete** on a product opens a confirmation modal and calls `POST api/products/delete.php`. Because `order_items.product_id` uses `ON DELETE SET NULL`, previously completed orders keep their saved `product_name` and `unit_price` snapshots.

### 3. Building an Order (`order-builder.js`)
1. **Adding products:** Users can either drag any product row from the Product Catalog into `#order-drop-zone` (which highlights with `.drag-over`) or click **Add to Order** (ideal for mobile/keyboard users).
2. **Duplicate prevention:** If the same product is added again, `addProductToOrder()` increments its existing row quantity instead of inserting a duplicate row.
3. **Quantity & Totals:**
   - Unit price is read-only and cannot be edited in the order.
   - Quantity can be changed via the `-` / `+` buttons or by typing a positive integer (`1–100000`). Invalid inputs (`0`, negatives, decimals, empty) trigger inline row validation and disable submission until fixed.
   - Every addition, quantity change, or removal immediately recalculates the row total (`unit_price * quantity`) and the **Order Summary** (`Total Products`, `Total Items`, `Grand Total`).

### 4. Completing an Order (`api/orders/create.php` -> `OrderService::createOrder`)
1. Clicking **Complete Order** sends `{ items: [{ product_id, quantity }] }` to `POST api/orders/create.php` (frontend prices and totals are **not** sent/trusted).
2. `Validator::validateOrderItems()` ensures at least one item, valid positive integer quantities, and no duplicate `product_id` entries.
3. Inside a MySQL transaction (`$db->beginTransaction()`):
   - `Product::findByIds()` fetches authoritative product names and prices from MySQL.
   - `OrderService` computes every `row_total`, `total_products`, `total_quantity`, and `grand_total` on the server.
   - `Order::create()` inserts the order and assigns its unique sequential order number (`ORD-1001`, `ORD-1002`, etc.).
   - `OrderItem::insertMany()` stores `product_id`, `product_name` snapshot, `unit_price` snapshot, `quantity`, and `row_total`.
   - On success, `$db->commit()` commits the transaction; on any failure, `$db->rollBack()` reverts all changes.
4. The Order Builder resets to empty New Order mode, a toast displays the created order number and total, and `loadOrders()` refreshes the Completed Orders table.

### 5. Viewing, Editing & Deleting Orders (`orders.js` -> `api/orders/*`)
- **Listing:** `GET api/orders/list.php` populates the bottom table with `Order ID` (`order_number`), `Total Products`, `Total Quantity`, `Grand Total`, `Created At`, and `Edit` / `Delete` buttons.
- **Editing an Order:**
  1. Clicking **Edit** calls `GET api/orders/details.php?id=<id>` and loads the saved items, quantities, and unit price snapshots into the Order Builder.
  2. The Order Builder displays an `Editing ORD-XXXX (ID #...)` badge, switches **Complete Order** to **Update Order**, and reveals **Cancel Editing**.
  3. Users can adjust quantities, remove items, or add new catalog products.
  4. Clicking **Update Order** sends `{ order_id, items: [{ product_id, order_item_id, quantity }] }` to `POST api/orders/update.php`.
  5. Inside a transaction, `OrderService::updateOrder()` preserves existing item price snapshots from `order_items` (even if the catalog product price changed or the product was deleted), fetches current catalog prices for newly added products, recalculates totals server-side, updates `order_items` and `orders` while keeping the original `id` and `order_number`, resets the builder, and refreshes the orders table.
- **Cancel Editing:** Resets the Order Builder back to New Order mode without modifying the database.
- **Deleting an Order:** Opens the confirmation modal and sends `POST api/orders/delete.php`. `ON DELETE CASCADE` removes related `order_items`, and if that order was open in the editor, the Order Builder resets automatically.

---

## Backend API Reference

All endpoints return JSON in one of two shapes:

**Success:**
```json
{
  "success": true,
  "message": "Order created successfully.",
  "data": {
    "order_id": 1,
    "order_number": "ORD-1001",
    "total_products": 2,
    "total_quantity": 3,
    "grand_total": 450
  }
}
```

**Validation / Error:**
```json
{
  "success": false,
  "message": "Validation failed.",
  "errors": {
    "name": "Product name is required."
  }
}
```

| Endpoint | Method | Purpose | Request Payload / Query |
|---|---|---|---|
| `api/products/list.php` | `GET` | Fetch all products | — |
| `api/products/create.php` | `POST` | Create a new product | `{"name": "Product A", "price": 100}` |
| `api/products/delete.php` | `POST` | Delete a product | `{"id": 1}` |
| `api/orders/list.php` | `GET` | Fetch all orders | — |
| `api/orders/details.php` | `GET` | Fetch order + item snapshots | `?id=1` |
| `api/orders/create.php` | `POST` | Create a new order | `{"items": [{"product_id": 1, "quantity": 2}]}` |
| `api/orders/update.php` | `POST` | Update an existing order | `{"order_id": 1, "items": [{"product_id": 1, "order_item_id": 1, "quantity": 3}]}` |
| `api/orders/delete.php` | `POST` | Delete an order | `{"id": 1}` |

---

## Error Handling & Security

- **SQL Injection Protection:** Every query uses PDO prepared statements with `PDO::ATTR_EMULATE_PREPARES => false`.
- **Server-Side Price Integrity:** `OrderService` ignores any frontend prices or totals and computes all values from MySQL records.
- **Safe Error Reporting:** `handleApiRequest()` catches `ApiException` (validation/domain errors) and unexpected `PDOException` / `Throwable` exceptions, returning safe JSON messages to clients while logging full stack traces to `storage/logs/app.log`.
- **XSS Prevention:** All dynamic strings rendered in the DOM are escaped via `escapeHtml()` in `assets/js/api.js`.
