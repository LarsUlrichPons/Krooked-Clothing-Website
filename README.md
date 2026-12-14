# KROOKED — Clothing Store

A full-stack online store for a clothing brand, built with plain **PHP, MySQL and vanilla JavaScript** (no frameworks). It has a customer storefront and a separate admin area for managing products, orders and customers.

This started as a freshman-year college project and was rebuilt from scratch as a portfolio piece: real accounts, saved addresses, order tracking, a manual GCash/COD payment flow, and a back office.

> **Screenshots** — add yours to `docs/screenshots/` and link them here:
>
> | Storefront | Product page | Checkout |
> |---|---|---|
> | `![Shop](docs/screenshots/shop.png)` | `![Product](docs/screenshots/product.png)` | `![Checkout](docs/screenshots/checkout.png)` |
>
> | Account | Admin dashboard | Admin orders |
> |---|---|---|
> | `![Account](docs/screenshots/account.png)` | `![Dashboard](docs/screenshots/admin-dashboard.png)` | `![Orders](docs/screenshots/admin-orders.png)` |

---

## Features

### Storefront
- Product grid with category filter, live search and a hover photo swap
- Product page with photo gallery, color swatches, size picker and a clear stock message for the selected size
- Cart that is saved in the browser (up to 10 of one item), with a pop-up for "added to cart", "maximum reached" and "out of stock"
- Responsive design, with a bottom navigation bar on phones

### Accounts
- Sign up with a **6-digit e-mail code**, sign in, forgot password and reset
- First-time **account setup** (name, phone, delivery address) that can be skipped
- Account page: edit details, profile photo, saved addresses (with a default), change password, log out
- **My Purchase** with status tabs: All, Pending, Preparing, Delivering, Completed, Cancelled; unpaid COD orders can be cancelled and the stock goes back
- Clear pop-up notifications for sign in, sign out, saved changes and errors

### Checkout and payment
- 4-step checkout: address, courier, payment, review
- The **default address is filled in automatically**, with a picker for other saved addresses
- **Cash on Delivery** or **GCash** (QR code, reference number and a receipt screenshot that is stored privately)
- Prices, stock and shipping fees are re-checked on the server; nothing the browser sends about money is trusted

### Admin (`/admin`)
- **Dashboard:** revenue, orders, payments to review, pending orders, customers, a 7-day sales chart, best sellers, recent orders and a **low-stock alert** with quick restock
- **Orders:** filter by status or "to review", view the GCash receipt, approve or reject payments, move orders to preparing, delivering and completed, cancel and restock
- **Products:** add, edit and delete products with sizes, stock per size, colors and photo upload; quick "add stock"
- **Customers:** search, see orders and spend, **lock or unlock** accounts (a locked account cannot sign in or order)
- Separate admin sign-in, with its own CSS and JavaScript

---

## Tech stack

| Part | Technology |
|---|---|
| Backend | PHP 8.1+ (procedural, `mysqli` with prepared statements) |
| Database | MySQL / MariaDB (InnoDB, foreign keys, JSON columns) |
| Frontend | HTML, CSS, vanilla JavaScript (no build step, no libraries) |
| Local server | XAMPP (Apache + MySQL) |

---

## Getting started (XAMPP)

**Requirements:** XAMPP with **PHP 8.1 or newer**.

1. **Copy the project** into your web folder, for example `C:\xampp\htdocs\krooked\`.
2. **Start Apache and MySQL** in the XAMPP Control Panel.
3. **Create the database:** open `http://localhost/phpmyadmin`, click **Import**, choose `schema.sql` and press **Go**. This creates the `krooked_storefront` database, all tables and demo data.
4. **Set the database connection:** copy `storefront_db_connect.example.php` to `storefront_db_connect.php` and edit the values if yours differ (XAMPP's defaults are usually fine).
5. **Open the store:** `http://localhost/krooked/`
6. **Open the admin:** `http://localhost/krooked/admin/login.php`

### Demo accounts

| Role | E-mail | Password |
|---|---|---|
| Admin | `admin@krooked.local` | `Admin123!` |
| Customer (has addresses and orders) | `demo@krooked.local` | `Customer123!` |
| Customer | `jamie@krooked.local` | `Customer123!` |
| Locked customer (cannot sign in) | `locked@krooked.local` | `Customer123!` |

The demo data also includes seven sample orders in every status, so the dashboard has something to show right away. Two sizes are low on purpose to demonstrate the low-stock alert.

### Sign-up codes on localhost
There is no mail server on a local machine, so the 6-digit codes are written to **`dev_codes.log`** in the project folder instead of being e-mailed. Open that file, copy the newest code and type it in. (On a real domain the code path switches to e-mail; wire it to SMTP or an e-mail service first.)

### Things you can adjust
| Setting | Where |
|---|---|
| Courier prices | `SHIPPING_FEES` in `place_order.php` (and the radio buttons in `checkout.php`) |
| Most of one item per order | `MAX_PER_ITEM` in `js/main.js` (and the check in `place_order.php`) |
| Low-stock level | `LOW_STOCK_AT` in `admin/_lib.php` |
| Brand name, links | top of `shared.php` |

---

## Project structure

```
├── index.php, shop.php, product.php, checkout.php   store pages
├── account.php             customer account (profile, addresses, orders, setup)
├── auth.php                sign up / sign in / codes / password reset (JSON endpoint)
├── place_order.php         creates an order (server-side checks, stock, receipt)
├── receipt.php             shows a GCash receipt only to its owner or an admin
├── shared.php              page frame, product loading, helpers
├── account_lib.php         profile, address and order helpers
├── storefront_db_connect.example.php
├── schema.sql              whole database + demo data
├── css/style.css           storefront styles
├── js/main.js              storefront scripts
├── images/                 product and brand images
├── uploads/                created automatically (profile photos, receipts)
└── admin/
    ├── login.php  index.php  orders.php  products.php  customers.php
    ├── _layout.php  _lib.php
    ├── css/admin.css
    └── js/admin.js
```

---

## How it works

**Placing an order**
1. The cart lives in the browser (`localStorage`) and only sends product ids, sizes, colors and quantities.
2. `place_order.php` checks the session and CSRF token, then **locks the product rows** inside a database transaction, checks the stock, takes the price from the database and adds the shipping fee itself.
3. It saves the order and items, deducts the stock, stores the GCash receipt and commits. If anything fails, everything is rolled back.
4. A COD order starts as "unpaid"; a GCash order starts as "payment under review" until an admin approves it.

**Order lifecycle:** `pending → processing → shipped → completed` (or `cancelled`, which puts the stock back). A GCash order must be marked paid before it can be prepared or shipped, and completing a COD order marks it paid.

### Security notes
- Prepared statements everywhere (no string-built SQL with user data)
- Passwords stored with `password_hash()`; verification codes are stored hashed, expire after 10 minutes and are burned after 5 wrong tries
- CSRF tokens and same-origin checks on state-changing requests
- Sign-in throttling and no account-existence leak on "forgot password"
- Prices, stock and shipping fees are never trusted from the browser
- Uploads are checked by real file type and image content; GCash receipts live in a folder the web server blocks and are only served by `receipt.php` to the owner or an admin
- Admin pages require `role = 'admin'`; locked accounts are signed out and cannot sign in or order
- Output is escaped with `htmlspecialchars` to prevent XSS

---

## Known limitations and ideas

- **No real payment gateway.** GCash payments are verified by hand from the receipt screenshot. A gateway such as PayMongo or HitPay would allow automatic confirmation through webhooks.
- **No real e-mail.** Codes are logged locally; production would need SMTP or an e-mail service.
- Orders require an account (no guest checkout).
- Demo GCash orders have no receipt image attached.
- Ideas: customer e-mail/SMS on status changes, product reviews, discount codes, order tracking numbers, automated tests.

---

## Notes

Made for learning and as a portfolio project. The demo passwords are public, so **change or remove them before putting the site anywhere public**. Product photos and branding belong to the original brand project.