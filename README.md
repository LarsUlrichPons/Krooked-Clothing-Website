# KROOKED — Clothing Store

![Status](https://img.shields.io/badge/Status-Completed-success)
![Platform](https://img.shields.io/badge/Platform-Web-blue)
![Frontend](https://img.shields.io/badge/Frontend-HTML%20%7C%20CSS%20%7C%20JavaScript-orange)
![Backend](https://img.shields.io/badge/Backend-PHP%208.1-777BB4)
![Database](https://img.shields.io/badge/Database-MySQL%20%7C%20MariaDB-4479A1)

> **KROOKED** — A clothing e-commerce platform designed to provide a complete online shopping experience, from product discovery and checkout to order management and administration.

KROOKED is a full-stack e-commerce application developed using **PHP, MySQL, HTML, CSS, and Vanilla JavaScript**, without relying on external frameworks.

The platform features a customer-facing storefront and a dedicated administrative dashboard for managing products, orders, payments, and customer accounts.

Originally developed as a freshman-year college project, KROOKED was later **rebuilt and enhanced from scratch as a portfolio project**, introducing improved functionality, account management, secure checkout processing, order tracking, and a comprehensive back-office system.

---

## Academic Background

| Details | Description |
|:---|:---|
| Project Type | Academic Project |
| Original Development | Freshman Year |
| Current Version | Rebuilt from Scratch |
| Platform | Web Application |
| Status | Completed |

KROOKED originated as a freshman-year college project and was later revisited and redeveloped into a more comprehensive full-stack e-commerce application.

The redevelopment focused on strengthening the original concept through practical implementation of backend development, database management, authentication, transaction processing, security practices, and responsive user interface design.

It also demonstrates the progression of programming and software development skills through the transformation of an earlier academic project into a more complete portfolio piece.

---

## Screenshots

### Customer Storefront

| Storefront | Product Page | Checkout |
|:---:|:---:|:---:|
| ![Shop](docs/screenshots/shop.png) | ![Product](docs/screenshots/product.png) | ![Checkout](docs/screenshots/checkout.png) |

### Customer Account & Administration

| Account | Admin Dashboard | Admin Orders |
|:---:|:---:|:---:|
| ![Account](docs/screenshots/account.png) | ![Dashboard](docs/screenshots/admin-dashboard.png) | ![Orders](docs/screenshots/admin-orders.png) |

---

## Features

### Storefront & Product Catalog

- **Product Catalog:** Browse clothing products with category filtering and live keyword search.
- **Product Hover Effects:** Display alternative product images when hovering over product cards.
- **Product Details:** View product galleries, available colors, sizes, pricing, and stock availability.
- **Size-Based Inventory:** Display accurate stock information based on the selected product size.
- **Shopping Cart:** Browser-based cart persistence using localStorage, with a maximum quantity of 10 per item.
- **Cart Notifications:** Interactive notifications for successfully added items, maximum quantity reached, and out-of-stock products.
- **Responsive Design:** Adaptive storefront layout with a dedicated bottom navigation bar for mobile devices.

### Customer Accounts & Authentication

- **Email Verification:** Account registration using a six-digit email verification code.
- **Authentication:** Sign in, forgot password, and password reset functionality.
- **Account Setup:** Optional first-time account setup for personal information, contact number, and delivery address.
- **Profile Management:** Update account details and upload profile photos.
- **Address Management:** Save multiple delivery addresses and designate a default address.
- **Password Management:** Change account passwords and securely manage sessions.
- **Purchase History:** Dedicated My Purchase dashboard with order status filtering.
- **Account Notifications:** Interactive notifications for authentication, profile updates, and errors.

### Checkout & Payment

- **Four-Step Checkout:** Structured checkout process covering delivery address, courier selection, payment method, and order review.
- **Default Address Selection:** Automatically populate the customer's default delivery address.
- **Multiple Payment Methods:**
  - Cash on Delivery (COD)
  - GCash through QR code payment
- **GCash Payment Verification:** Submit payment reference numbers and receipt screenshots for manual administrator verification.
- **Server-Side Validation:** Recheck product prices, stock availability, and shipping fees before processing orders.
- **Order Cancellation:** Allow eligible unpaid COD orders to be cancelled, automatically restoring product inventory.

### Admin Dashboard (`/admin`)

- **Dashboard Overview:** Monitor revenue, total orders, pending orders, customers, and payments requiring review.
- **Sales Analytics:** View a seven-day sales chart, best-selling products, and recent orders.
- **Low-Stock Alerts:** Identify products with low inventory and quickly add stock.
- **Order Management:** Filter orders by status and payment review requirements.
- **Payment Verification:** View GCash receipt submissions and approve or reject payments.
- **Order Processing:** Update order statuses from pending to preparing, delivering, and completed.
- **Inventory Management:** Automatically restore stock when eligible orders are cancelled.
- **Product Management:** Add, edit, and delete products, including product sizes, individual stock quantities, colors, and images.
- **Customer Management:** Search customer accounts, review order history and spending, and lock or unlock accounts.
- **Account Restrictions:** Locked customers cannot sign in or place orders.
- **Separate Admin Interface:** Dedicated authentication, styling, and JavaScript for the administrative dashboard.

---

## Tech Stack

| Layer | Technology |
|:---|:---|
| Backend | PHP 8.1+ |
| Database | MySQL / MariaDB |
| Database Connection | MySQLi with Prepared Statements |
| Frontend | HTML5 |
| Styling | CSS3 |
| Client-Side Scripting | Vanilla JavaScript |
| Local Development Environment | XAMPP |
| Web Server | Apache |
| Browser Storage | localStorage |

---

## Getting Started

### Prerequisites

Make sure you have the following installed:

- [XAMPP](https://www.apachefriends.org/) with PHP 8.1 or newer
- Apache Web Server
- MySQL or MariaDB
- A modern web browser
- A code editor such as [Visual Studio Code](https://code.visualstudio.com/)

### 1. Clone the Repository

```bash
git clone https://github.com/LarsUlrichPons/Krooked-Clothing-Website
```

Alternatively, download the repository and extract it into your XAMPP `htdocs` directory.

### 2. Move the Project into XAMPP

Place the project folder inside:

```text
C:\xampp\htdocs\Krooked-Clothing-Website\
```

### 3. Start Apache and MySQL

Open the XAMPP Control Panel and start:

- Apache
- MySQL

### 4. Create the Database

1. Open `http://localhost/phpmyadmin`.
2. Navigate to the Import tab.
3. Select the project's `schema.sql` file.
4. Click Go to import the database.

This creates the `krooked_storefront` database, including its tables and demonstration data.

### 5. Configure the Database Connection

Copy:

```text
storefront_db_connect.example.php
```

Rename the copied file to:

```text
storefront_db_connect.php
```

Update the database credentials if necessary. The default XAMPP configuration should work for a standard local installation.

### 6. Access the Application

| Page | Local URL |
|:---|:---|
| Customer Storefront | http://localhost/krooked/ |
| Admin Login | http://localhost/krooked/admin/login.php |
| phpMyAdmin | http://localhost/phpmyadmin |

---

## Demo Accounts

The project includes preconfigured accounts for testing the customer and administrative features.

| Role | Email | Password |
|:---|:---|:---|
| Administrator | `admin@krooked.local` | `Admin123!` |
| Customer (with addresses and orders) | `demo@krooked.local` | `Customer123!` |
| Customer | `jamie@krooked.local` | `Customer123!` |
| Locked Customer | `locked@krooked.local` | `Customer123!` |

The demonstration database also includes seven sample orders across different statuses to populate the administrative dashboard.

Two product sizes have intentionally low stock quantities to demonstrate the low-stock alert functionality.

**Note:** These are demonstration credentials. Do not use them for a publicly accessible production deployment.

### Local Email Verification

Since a local XAMPP environment does not include a configured mail server, six-digit verification codes are written to:

```text
dev_codes.log
```

Open this file to retrieve the latest verification code during local testing.

For production deployment, configure SMTP or an external email delivery service to send verification codes through email.

---

## Project Structure

```text
krooked/
│
├── index.php
├── shop.php
├── product.php
├── checkout.php
├── account.php
│
├── auth.php
├── place_order.php
├── receipt.php
├── shared.php
├── account_lib.php
│
├── storefront_db_connect.example.php
├── schema.sql
│
├── css/
│   └── style.css
│
├── js/
│   └── main.js
│
├── images/
│   └── product and brand images
│
├── docs/
│   └── screenshots/
│       ├── shop.png
│       ├── product.png
│       ├── checkout.png
│       ├── account.png
│       ├── admin-dashboard.png
│       └── admin-orders.png
│
├── uploads/
│   └── profile photos and payment receipts
│
└── admin/
    ├── login.php
    ├── index.php
    ├── orders.php
    ├── products.php
    ├── customers.php
    │
    ├── _layout.php
    ├── _lib.php
    │
    ├── css/
    │   └── admin.css
    │
    └── js/
        └── admin.js
```

---

## How It Works

### Order Processing

1. The shopping cart stores selected products in the browser using `localStorage`. It sends product IDs, sizes, colors, and quantities during checkout.
2. `place_order.php` validates the user's session and CSRF token before processing the transaction.
3. The server locks the relevant product rows inside a database transaction and verifies stock availability.
4. Product prices and shipping fees are retrieved and calculated on the server rather than trusted from browser-submitted values.
5. The system creates the order and its associated items, deducts inventory, and stores the submitted GCash receipt when applicable.
6. The database transaction is committed if all operations succeed. Otherwise, the transaction is rolled back.

### Payment Processing

**Cash on Delivery (COD)**

- Orders are initially marked as unpaid.
- Eligible customers can cancel unpaid COD orders.
- Completing a COD order automatically marks its payment as paid.

**GCash**

- Customers submit their payment reference number and receipt screenshot.
- The order remains under payment review until an administrator approves or rejects the submitted payment.
- GCash payments must be approved before the order can proceed to preparation and shipping.

### Order Lifecycle

```text
Pending
   |
   v
Processing
   |
   v
Shipped
   |
   v
Completed
```

Orders can also be cancelled when eligible. Cancellation restores the corresponding product inventory.

---

## Security & Validation

KROOKED implements several security practices to protect customer information, payment submissions, and administrative operations.

- **Prepared Statements:** Uses MySQLi prepared statements to prevent SQL injection.
- **Password Hashing:** Stores passwords using PHP's `password_hash()` and verifies them securely.
- **Verification Code Protection:** Verification codes are hashed, expire after 10 minutes, and are invalidated after five incorrect attempts.
- **CSRF Protection:** Uses CSRF tokens and same-origin checks for state-changing requests.
- **Authentication Throttling:** Implements sign-in throttling to help prevent repeated unauthorized login attempts.
- **Password Recovery Privacy:** Prevents account-existence disclosure during forgot-password requests.
- **Server-Side Validation:** Product prices, stock quantities, and shipping fees are validated on the server.
- **Secure File Uploads:** Checks uploaded files using their actual file type and image content.
- **Private Payment Receipts:** GCash receipt screenshots are stored in a protected directory and served through `receipt.php` only to authorized owners or administrators.
- **Role-Based Access Control:** Administrative pages require an authenticated account with the `admin` role.
- **Account Restrictions:** Locked accounts are signed out and prevented from signing in or placing orders.
- **Output Escaping:** Uses `htmlspecialchars()` to help prevent cross-site scripting (XSS).

---

## Configurable Settings

Several project settings can be adjusted depending on the store's requirements.

| Setting | Location |
|:---|:---|
| Courier Shipping Fees | `SHIPPING_FEES` in `place_order.php` and courier options in `checkout.php` |
| Maximum Quantity Per Item | `MAX_PER_ITEM` in `js/main.js` and validation in `place_order.php` |
| Low-Stock Threshold | `LOW_STOCK_AT` in `admin/_lib.php` |
| Brand Name and Social Links | Top section of `shared.php` |

---

## Known Limitations & Future Improvements

Although KROOKED is a completed portfolio project, some features would require additional services or development before production deployment.

- **Manual GCash Verification:** Payments are verified manually through submitted receipt screenshots. Integration with a payment gateway such as PayMongo or HitPay could automate payment confirmation through webhooks.
- **Email Delivery:** Verification codes are logged locally during development. A production deployment requires SMTP or an external email delivery service.
- **Account-Based Checkout:** Customers must create an account or sign in before placing orders. Guest checkout is not currently supported.
- **Demo Payment Receipts:** Sample GCash orders do not include actual receipt images.
- **Additional Improvements:** Potential enhancements include automated customer email and SMS notifications, product reviews, discount codes, order tracking numbers, and automated testing.

---

## Project Status

![Completed](https://img.shields.io/badge/Project-Completed-brightgreen)

**KROOKED is a completed project and portfolio piece.**

Originally developed as a freshman-year college project, KROOKED was rebuilt from scratch to demonstrate improved full-stack development capabilities and a more complete e-commerce experience.

The project showcases practical implementation of PHP backend development, MySQL database management, authentication, secure transaction processing, inventory management, responsive web design, and administrative operations.

---

## License & Credits

This project was developed for educational purposes.

Product images, branding, and other visual assets are associated with the original KROOKED clothing brand project.
