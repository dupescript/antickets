# ANTICKETS

[![PHP](https://img.shields.io/badge/PHP-8.2+-777BB4?style=flat-square&logo=php&logoColor=white)](https://www.php.net/)
[![MariaDB / MySQL](https://img.shields.io/badge/MariaDB%20%2F%20MySQL-10.4+-003545?style=flat-square&logo=mariadb&logoColor=white)](https://mariadb.org/)
[![PHPMailer](https://img.shields.io/badge/Email-PHPMailer%20SMTP-EA4335?style=flat-square&logo=gmail&logoColor=white)](https://github.com/PHPMailer/PHPMailer)

A full-stack event ticketing web application built with procedural PHP and MySQL/MariaDB. Supports concert and sports seat maps, ticket tiers, email verification via Gmail SMTP, e-ticket generation, order history, and a role-guarded admin dashboard.

---

## Features

### Customer Portal
- **Event Discovery**: Browse upcoming concerts and sports events (`homelogin.php`, `event.php`, `eventdetails.php`).
- **Interactive Seat Selection**: Category-specific concert and sports arena seat maps with tier pricing (`seatselection.php`).
- **Checkout & E-Tickets**: Verified checkout flow with order confirmation, QR e-tickets, active tickets, and past event history (`payment.php`, `payment_success.php`, `eticket.php`, `activetickets.php`, `eventhistory.php`).
- **Account & Security**: User registration, Gmail SMTP email verification (required before payment), profile management, password reset requests, and support messaging (`create.php`, `login.php`, `verify_account.php`, `profile.php`, `forgot.php`, `reset_password.php`, `contact.php`).

### Admin Portal (`admin/`)
- **Dashboard & Analytics**: Overview metrics, sales tracking, and recent order notifications (`admin/admindashboard.php`, `admin/sales.php`).
- **Event & Inventory Management**: Create, edit, and delete events with poster uploads (`uploads/`) and ticket tier inventory (`admin/eventmanagement.php`, `admin/create_event.php`, `admin/edit_event.php`, `admin/delete_event.php`, `admin/ticketinventory.php`).
- **Attendee & User Operations**: Check-in management, ticket buyer lists, user accounts, password reset approvals, and support replies (`admin/manage_attendees.php`, `admin/view_ticket_buyers.php`, `admin/usermanagement.php`, `admin/viewuser.php`, `admin/supportmessages.php`, `admin/adminaccount.php`).
- **Access Control**: All admin pages enforce session-based `require_admin()` via `includes/admin_guard.php`.

---

## Tech Stack

- **Backend**: PHP 8.2+ (`mysqli`, native PHP sessions)
- **Database**: MariaDB 10.4+ / MySQL 8.0+
- **Frontend**: HTML5, CSS3, Vanilla JavaScript
- **Email**: Vendored `PHPMailer` over Gmail SMTP (STARTTLS `587` / SSL `465`)
- **Web Server**: Apache with `.htaccess` hardening

---

## Project Structure

```text
antickets/
├── index.php                  # Root entrypoint (redirects to homelogin.php)
├── .htaccess                  # Apache routing & sensitive file protection
├── user.sql                   # Database schema and initial seed data
├── admin/                     # Admin dashboard, events, inventory, users, sales, support
│   ├── admindashboard.php
│   ├── eventmanagement.php
│   ├── create_event.php
│   ├── edit_event.php
│   ├── delete_event.php
│   ├── ticketinventory.php
│   ├── manage_attendees.php
│   ├── usermanagement.php
│   ├── viewuser.php
│   ├── view_ticket_buyers.php
│   ├── sales.php
│   ├── supportmessages.php
│   ├── adminaccount.php
│   ├── admin_topbar.php
│   └── admin_topbar_action.php
├── includes/                  # Shared non-routable config & helpers (HTTP-blocked)
│   ├── .htaccess
│   ├── config.php             # Single cached mysqli connection + env/local config loader
│   ├── config.local.example.php
│   ├── mail_config.php        # PHPMailer SMTP helper
│   ├── mail_config.example.php
│   ├── verification.php       # Email verification & proxy-aware base URL helper
│   ├── admin_guard.php        # Admin session guard
│   ├── ticket_tiers.php       # Shared tier & seat-plan definitions
│   ├── seatselection_concert.php
│   └── seatselection_sports.php
├── assets/
│   └── images/                # Logos, seating maps, and static UI images
├── uploads/                   # Uploaded event posters (PHP execution blocked via .htaccess)
├── PHPMailer/                 # Vendored PHPMailer library
├── docs/                      # Internal QA and design notes
└── *.php                      # Public & customer pages (homelogin, event, seatselection, payment, etc.)
```

---

## Local Setup (XAMPP / Windows)

1. **Start MySQL** in the XAMPP Control Panel.
2. **Create and import the database**:
   - Open `http://localhost/phpmyadmin/`.
   - Create a database named `user`.
   - Import `user.sql` into `user` (**note:** `user.sql` contains `@example.com` synthetic demo data only; never import or commit real user records).
3. **Configure DB, Canonical App URL, and Gmail SMTP (optional for local dev)**:
   - Copy `includes/config.local.example.php` to `includes/config.local.php` (never edit tracked `includes/mail_config.php`).
   - Keep local DB defaults (`localhost`, `root`, `""`, `user`, `3306`) and add your Gmail address + 16-character Google App Password (`ANTICKETS_SMTP_USER` / `ANTICKETS_SMTP_PASS`).
4. **Run the app**:
   - Using PHP's built-in server from the repo root:
     ```powershell
     & C:\xampp\php\php.exe -S localhost:8000 -t .
     ```
     Then open `http://localhost:8000/`.
   - Or copy/junction the folder to `C:\xampp\htdocs\PROJECT` and open `http://localhost/PROJECT/`.

---

## Production Deployment (Alwaysdata Free Plan)

> **Note**: Static/serverless hosts (such as Vercel) do not natively run stateful PHP + MySQL + local `uploads/` storage, and free shared hosts like InfinityFree block outbound SMTP ports (`25`, `465`, `587`). **Alwaysdata's Free Plan** supports PHP 8.x, MariaDB/MySQL, persistent `uploads/`, `.htaccess`, and outbound Gmail SMTP on port `587`.

1. **Provision Database**:
   - In Alwaysdata Admin → **Databases → MySQL**, create a database and user.
   - Import `user.sql` via phpMyAdmin.
2. **Upload Application Files**:
   - Upload root `*.php` files, `.htaccess`, `admin/`, `includes/`, `assets/`, `PHPMailer/`, and `uploads/` to `/home/<account>/www/`.
   - Exclude `.git/`, `user.sql`, `docs/`, `package.json`, and `node_modules/`.
   - Ensure `uploads/` has writable permissions (`755`).
3. **Create Server Config**:
   - Create `/home/<account>/www/includes/config.local.php` from `includes/config.local.example.php` with your Alwaysdata MySQL host (`mysql-<account>.alwaysdata.net`), DB credentials, and Gmail SMTP App Password:
     ```php
     <?php
     define('ANTICKETS_DB_HOST', 'mysql-youraccount.alwaysdata.net');
     define('ANTICKETS_DB_USER', 'youraccount_user');
     define('ANTICKETS_DB_PASS', 'your_db_password');
     define('ANTICKETS_DB_NAME', 'youraccount_antickets');
     define('ANTICKETS_DB_PORT', '3306');

     // Strongly recommended in production to avoid Host-header link derivation:
     define('ANTICKETS_APP_URL', 'https://youraccount.alwaysdata.net');
     // Enable only if running behind a trusted reverse proxy terminating HTTPS:
     // define('ANTICKETS_TRUST_PROXY', true);

     define('ANTICKETS_SMTP_HOST', 'smtp.gmail.com');
     define('ANTICKETS_SMTP_USER', 'your_email@gmail.com');
     define('ANTICKETS_SMTP_PASS', 'your_16_char_app_password');
     define('ANTICKETS_SMTP_PORT', 587);
     define('ANTICKETS_SMTP_SECURE', 'tls');
     define('ANTICKETS_FROM_EMAIL', ANTICKETS_SMTP_USER);
     define('ANTICKETS_FROM_NAME', 'ANTICKETS');
     ```
4. **Secure the Default Demo Admin Account**:
   - `user.sql` seeds a demo-only admin account (`admin` / `1234`).
   - Immediately log in at `/login.php` (which auto-upgrades the demo password to a `password_hash()` bcrypt digest) and change the password in `admin/adminaccount.php`.

---

## Security Notes

- **Never commit credentials:** `includes/mail_config.php` is a fail-closed loader with zero default credentials. Keep all real DB and SMTP secrets exclusively inside git-ignored `includes/config.local.php` or environment variables.
- **Canonical URLs & Proxy Headers:** Set `ANTICKETS_APP_URL` in production so password-reset and verification links do not rely on `HTTP_HOST`. Forwarded headers (`X-Forwarded-Proto` / `X-Forwarded-Host`) are ignored unless `ANTICKETS_TRUST_PROXY` is explicitly enabled.
- **Web Server Hardening:** Direct HTTP access to `includes/`, `docs/`, `user.sql`, `.git/`, and PHP execution inside `uploads/` are blocked via `.htaccess`. Because `.htaccess` requires Apache with `AllowOverride All`, also add a server-level deny rule for `/includes` and `/docs` in your Apache/vhost config when possible.
- **Demo Data Only:** `user.sql` contains synthetic `@example.com` demo rows only.
- Always rotate Gmail App Passwords if credentials are ever exposed in commit history.
