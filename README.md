# Company Management System (Render & Aiven Cloud Ready)

A modern, responsive Company Management System built with PHP 8.2, Apache, Bootstrap 4, and AdminLTE. Fully configured and deployed for high availability on **Render Web Services (Docker)** and **Aiven Cloud MySQL (SSL)**.

---

## 🚀 Live App Endpoints & Repository

| Resource | URL / Location |
| :--- | :--- |
| **GitHub Repository** | [https://github.com/1234Adityarajput/Company-Management-System-Demo](https://github.com/1234Adityarajput/Company-Management-System-Demo) |
| **Live App Website (Render)** | `https://company-management-system-demo.onrender.com/index.php` *(or your Render Web Service URL)* |
| **Admin Login Panel** | `https://company-management-system-demo.onrender.com/admin/login.php` |
| **1-Click DB Setup & Health** | `https://company-management-system-demo.onrender.com/db_setup.php` |

---

## 🔐 1. Admin Login Credentials (Portal Access)

| Field | Value |
| :--- | :--- |
| **Admin Login URL** | `/admin/login.php` |
| **Username** | `admin` |
| **Password** | `admin123` |
| **Role** | Administrator (Full Permissions) |

*Note: The login screen features a 1-click **"Fill Form"** button and eye toggle for instant testing.*

---

## ☁️ 2. Aiven Cloud MySQL Credentials & Environment Variables

Configure these environment variables in your **Render Web Service Dashboard** (`Environment` tab):

| Variable Name | Recommended Value | Description |
| :--- | :--- | :--- |
| `DB_SERVER` *(or `DB_HOST`)* | `mysql-1a85412b-maheshchouhanmsk12-c513.a.aivencloud.com` | Aiven Cloud MySQL Host |
| `DB_PORT` | `26284` | Aiven 5-digit custom port |
| `DB_USERNAME` *(or `DB_USER`)*| `avnadmin` | Default Admin User |
| `DB_PASSWORD` *(or `DB_PASS`)*| `[Your Aiven Service Password]` | Aiven Service Password from Console |
| `DB_NAME` | `defaultdb` *(or `company_website_db`)* | Database Name |
| `DB_SSL` | `true` | Required for Aiven SSL (`MYSQLI_CLIENT_SSL`) |
| `PORT` | `10000` | Render internal port |
| `BASE_URL` | *(Optional, auto-detected)* | e.g. `https://company-management-system-demo.onrender.com` |

---

## 🛠️ Step-by-Step Render Deployment Guide

1. **Connect Repository:**
   - Go to [Render Dashboard](https://dashboard.render.com).
   - Click **New +** -> **Web Service**.
   - Select your GitHub repo: `1234Adityarajput/Company-Management-System-Demo`.

2. **Configure Runtime:**
   - **Environment:** Docker
   - **Dockerfile Path:** `./Dockerfile`
   - **Docker Context:** `.`
   - **Instance Type:** Free

3. **Add Environment Variables:**
   - Add `DB_SERVER`, `DB_PORT`, `DB_USERNAME`, `DB_PASSWORD`, `DB_NAME`, and `DB_SSL=true`.
   - Click **Create Web Service**.

4. **1-Click Database Setup:**
   - Once the build succeeds, visit: `https://<your-service>.onrender.com/db_setup.php`
   - Verify connection status and click **"1-Click Import Database"**.
   - After import, click **"Proceed to Admin Login"** and sign in with `admin` / `admin123`.

---

## 🗄️ Database Tables Initialized

The database includes all necessary tables with inline primary keys compatible with MySQL 8.4:
- `clients` — Client companies, logos, and descriptions.
- `contacts` — Company address, email, phone, and social media links.
- `messages` — Customer contact form submissions and inquiries.
- `services` — Company services offered with thumbnail images and descriptions.
- `system_info` — Site branding, title, banner, logo, and welcome message.
- `testimonials` — Client reviews, client names, and avatars.
- `users` — Administrator authentication accounts.

---

## 🔧 Key Technical Architecture & Fixes

1. **PHP 8.2 Compatibility:** Safe property initialization inside `__construct()`, null-safe query result checks.
2. **Aiven SSL Connection:** `mysqli_init()` with `MYSQLI_CLIENT_SSL` flags and connection pooling.
3. **Render Reverse Proxy Port Stripping:** Apache configured to listen dynamically on `$PORT` without appending internal `:10000` to redirects (`UseCanonicalName Off`, `UseCanonicalPhysicalPort Off`).
4. **Direct File Routing:** Landing page and login redirects use direct file routes (`admin/login.php`, `admin/index.php`) to eliminate Apache trailing slash redirects.
5. **Modern Glassmorphic Login:** Redesigned UI with password eye toggle, credential auto-fill, and database health indicator.
6. **Session Cache Purging:** Real-time database reflection without stale browser session locks.
