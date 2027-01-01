# HomeServices – Premium Home Services Booking Marketplace

An on-demand home service booking marketplace inspired by **Urban Company**, built with **Core PHP**, **MySQL**, **Bootstrap 5**, and **Vanilla JavaScript** running on **Laragon**.

---

## 1. Project Directory & Architecture

```text
HomeServices/
│
├── config/
│   ├── database.php        # Robust PDO singleton connection to MySQL (home_services_db)
│   └── config.php          # Session security, URL resolver, role & status constants
│
├── database/
│   ├── schema.sql          # 10 relational tables, foreign keys, cascade rules & demo seed
│   └── install.php         # 1-click Web & CLI database installer & verification tool
│
├── includes/
│   ├── functions.php       # XSS escaping, CSRF protection, flash alerts, formatters, image upload
│   ├── auth.php            # Role guards, login/logout session handling, provider verification
│   ├── header.php          # Responsive Urban Company navbar with dynamic role dropdowns
│   └── footer.php          # Footer with category links, support contacts, and scripts
│
├── assets/
│   ├── css/
│   │   └── style.css       # Custom Urban Company teal/emerald design system & components
│   ├── js/
│   │   └── main.js         # Auto-closing flash messages, modals, image previews, search debounce
│   └── images/             # Static brand graphics and category icons
│
├── uploads/
│   ├── .htaccess           # Execution prevention security rule (blocks PHP scripts)
│   ├── services/           # Service catalog uploaded photos
│   ├── avatars/            # Customer & Provider avatars
│   └── id_proofs/          # Provider KYC identity verification files
│
├── index.php               # Homepage with hero search, categories, popular services & trust badges
├── services.php            # (Phase 3) Service catalog with category and location filters
├── service-details.php     # (Phase 3) Detailed service page with provider info & booking modal
├── login.php               # (Phase 2) Role-aware authentication with CSRF protection
├── register.php            # (Phase 2) Customer & Provider registration with business onboarding
├── logout.php              # (Phase 2) Secure session termination
│
├── customer/               # (Phase 4) Customer panel (bookings, addresses, reviews)
├── provider/               # (Phase 5) Provider dashboard (services, incoming bookings, earnings)
└── admin/                  # (Phase 6) Admin panel (approvals, users, categories, dispute resolution)
```

---

## 2. Laragon Setup & Installation Guide

### Step 1: Place Project in Laragon Root
The project is located at:
```text
D:\laragon\www\HomeServices   (or C:\laragon\www\HomeServices)
```

### Step 2: Start Laragon Services
1. Open the **Laragon** desktop application.
2. Click the **Start All** button.
3. Ensure both **Apache** (Port 80) and **MySQL** (Port 3306) show green status indicators.

### Step 3: Enable Laragon Auto Virtual Hosts
1. In Laragon, click **Menu** (or right-click the window) → **Preferences** → **General**.
2. Check the box **Auto Virtual Hosts**.
3. The hostname format is `{name}.test`.
4. Laragon will automatically map:
   ```text
   http://homeservices.test
   ```
*(Note: If Windows prompts for Administrator permission to update `hosts`, click **Yes**).*

---

## 3. Database Initialization

### Option A: Via Browser (Recommended)
1. Start Apache & MySQL in Laragon.
2. Open your web browser and visit:
   ```text
   http://homeservices.test/database/install.php
   ```
   *(Or `http://localhost/HomeServices/database/install.php`)*
3. Click **Run Database Setup & Seed Demo Data**.
4. The installer will automatically:
   - Connect to MySQL.
   - Create database `home_services_db`.
   - Build all 10 relational tables.
   - Populate pre-configured seed records (Admin, Providers, Customers, Categories, Services, Bookings, Reviews).

### Option B: Via Command Line (CLI)
Open Laragon Terminal (or PowerShell) in the project directory:
```powershell
php database/install.php
```

### Option C: Via HeidiSQL / phpMyAdmin
1. In Laragon, click **Database** to open HeidiSQL (or visit `http://localhost/phpmyadmin`).
2. Open `database/schema.sql`.
3. Execute the entire SQL script.

---

## 4. Ready-to-Test Seed Accounts

| Role | Email | Password | Details |
| :--- | :--- | :--- | :--- |
| **Admin** | `admin@homeservices.test` | `Admin@123` | Master control & provider approvals |
| **Provider (Electric)** | `rajesh.electric@example.com` | `Provider@123` | SparkPro Electricians (Approved) |
| **Provider (AC)** | `suresh.ac@example.com` | `Provider@123` | CoolBreeze AC Solutions (Approved) |
| **Provider (Pending)**| `vikram.carpenter@example.com` | `Provider@123` | Urban Woodcraft (Tests Approval workflow) |
| **Customer** | `rahul.customer@example.com` | `Customer@123` | Active bookings & saved addresses |
| **Customer 2** | `ananya.customer@example.com` | `Customer@123` | Customer with reviews |

---

## 5. Security Implementations in Phase 1
- **PDO Prepared Statements**: Zero raw SQL concatenation to block SQL injection.
- **Bcrypt Password Hashing**: Hashed using `password_hash($pass, PASSWORD_BCRYPT)`.
- **Cross-Site Request Forgery (CSRF)**: Cryptographic tokens generated per session and validated on mutating endpoints.
- **XSS Protection**: HTML escaping helper `e()` applied on all dynamic variables.
- **Upload Directory Hardening**: `.htaccess` inside `uploads/` disables executing PHP/CGI scripts.
- **Session Hardening**: Configured with `HttpOnly`, `SameSite=Lax`, and session regeneration on privilege elevation.
