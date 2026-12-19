# KROOKED — Clothing Store

![Status](https://img.shields.io/badge/Status-Completed-success)
![Platform](https://img.shields.io/badge/Platform-Web-blue)
![Frontend](https://img.shields.io/badge/Frontend-HTML%20%7C%20CSS%20%7C%20JavaScript-orange)
![Backend](https://img.shields.io/badge/Backend-PHP%208.1-777BB4)
![Database](https://img.shields.io/badge/Database-MySQL%20%7C%20MariaDB-4479A1)

> **KROOKED** — A clothing e-commerce platform designed to provide a complete online shopping experience, from product discovery and checkout to order management and administration.

KROOKED is a full-stack e-commerce application developed using **PHP, MySQL, HTML, CSS, and Vanilla JavaScript**, without relying on external frameworks.

The platform features a customer-facing storefront and a dedicated administrative dashboard for managing products, orders, payments, and customer accounts.

---

## Academic Background

| Details | Description |
|:---|:---|
| Project Type | Project-Based Learning (PBL) |
| Academic Year | 2023–2024 |
| Year Level | First Year |
| Project | Krooked Clothing E-Commerce Website |
| Status | Completed |

KROOKED was developed as a Project-Based Learning (PBL) web application project during **Academic Year 2023–2024**.

The project demonstrates the practical application of backend development, database management, user authentication, transaction processing, security practices, and responsive user interface design in building a functional full-stack e-commerce platform.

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
- **Shopping Cart:** Browser-based cart persistence using `localStorage`, with a maximum quantity of 10 per item.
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
| Browser Storage | `localStorage` |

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
git clone [https://github.com/LarsUlrichPons/Krooked-Clothing-Website](https://github.com/LarsUlrichPons/Krooked-Clothing-Website)
