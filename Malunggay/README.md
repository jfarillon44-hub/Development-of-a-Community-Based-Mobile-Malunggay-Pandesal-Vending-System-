# Community-Based Mobile Malunggay Pandesal Vending System
**Tagline:** *“Init nga Pandesal, Duol sa Imong Panimalay!”*

A native PHP 8+ (HTML/CSS/Vanilla JS + MySQL) web application with **GPS Tracking**, **Online Ordering**, and **Audio Announcements**.

## Quick Setup in XAMPP & phpMyAdmin

1. Start **Apache** and **MySQL** in the **XAMPP Control Panel**.
2. Open **phpMyAdmin** (`http://localhost/phpmyadmin`).
3. Click **Import**, choose `database/malunggay_pandesal.sql`, and click **Go** (or **Import**).
   - This creates the database `malunggay_pandesal_db`, all 11 tables, foreign keys, and sample seed data.
4. Open the application in your browser:
   - `http://localhost/Malunggay/`

*(Default database credentials in `config/database.php`: host `127.0.0.1`, user `root`, password `""`, database `malunggay_pandesal_db`.)*

## Demo Accounts (Password: `password123`)

| Role | Email | Password | Capabilities |
| :--- | :--- | :--- | :--- |
| **Customer** | `customer@malunggay.local` | `password123` | View live GPS map & distance, listen to audio alerts, browse menu, place orders, track status |
| **Mobile Vendor** | `vendor@malunggay.local` | `password123` | Share live GPS / route presets, manage stock, process order queue, broadcast TTS/voice audio alerts |
| **Administrator** | `admin@malunggay.local` | `password123` | KPI dashboard, 7-day sales chart, user/vendor/product/order/announcement management, CSV & print reports |

## Key Implemented Modules (Aligned with Capstone Outline Section 3.6 & 3.9)
- **Customer Module** (`customer/dashboard.php`)
- **Vendor Module** (`vendor/dashboard.php`)
- **Administrator Module** (`admin/dashboard.php`, `users.php`, `products.php`, `orders.php`, `announcements.php`, `reports.php`)
- **GPS & Map Module** (`api/location.php` + Leaflet.js with offline canvas fallback)
- **Audio Announcement Module** (`api/announcements.php` + Web Audio chime + Web Speech TTS + MediaRecorder/file upload)
