# ANTICKETS Full Codebase QA & Security Audit Report

**Audit Date:** 2026-12-07  
**Branch Audited:** `feat/deploy-restructure` (`34eb11e`)  
**Target Runtime:** PHP 8.2+ / MariaDB 10.4+ on Linux (Alwaysdata Free Plan) & Local XAMPP  
**Scope:** Root `*.php` (26 files), `admin/*.php` (15 files), `includes/*.php` (9 files), `.htaccess`, and `user.sql`

> **Note on Verification Method:** Every finding below was verified directly against the current PHP source files and `user.sql`. Local `php -l` CLI execution was not run on this host because `php.exe` is not installed; static analysis of PHP 8.2 semantics, paths, SQL queries, and output buffering was performed across all 50 project PHP files.

---

## Executive Summary

| Severity | Count | Key Themes |
| :--- | :---: | :--- |
| **CRITICAL** | 5 | Mass `login` table overwrite (`WHERE username = 0`) in `profile.php`; broken `₱0.00` checkout pricing + dead inventory decrement + latent fatal `bind_param()->execute()` chain in `payment.php`; reflected `<script>` XSS in `event.php`; leading `\r\n` / BOM before `<?php` breaking sessions & redirects in 9 `admin/` files; PHP 8.2 fatal `mysqli_sql_exception` in `eventsurvey.php`. |
| **HIGH** | 6 | Broken password change & plaintext password writes in `profile.php` + pass-the-hash fallback in `login.php`; broken password-reset email delivery (`forgot.php` / `admin_topbar_action.php` / `form.php`); `UNAVAILABLE` tiers still sold & single-row `attendees` insert; GET event deletion (`admin/delete_event.php`) & missing CSRF tokens; session fixation & pre-guard DB connections; `HTTP_HOST` header injection in emailed links. |
| **MEDIUM** | 4 | Cached `static $conn` close-poisoning hazard (`$conn->close()`); broken link in `form.php` & stale path in `includes/mail_config.example.php`; runtime DDL & `VARCHAR` date comparisons; unguarded `eticket.php` dummy fallback & stale `$_SESSION['email_verified']`. |
| **LOW** | 3 | Raw integer interpolation in `admin/manage_attendees.php`; PHP 8.2 nullable `strtotime()` / `htmlspecialchars()` calls; PII & plaintext passwords in `user.sql` plus stale `AGENTS.md` / `CLAUDE.md`. |

### Audit Area Scorecard
1. **Broken Paths After Refactor & Linux Case Sensitivity:** All active `require`/`include`, `assets/images/`, `uploads/`, `admin/` ↔ root links, and SQL table names match exact Linux casing on disk. Only two minor path issues exist: a legacy `eventnotloggedin.php` link in `form.php:258` and `/PHPMailer/src/...` in `includes/mail_config.example.php:30-32`.
2. **DB Connection Safety:** No current page queries `$conn` or includes `admin/admin_topbar.php` *after* calling `$conn->close()`. However, 22 files call `$conn->close()` / `$db_conn->close()` on the shared `static $conn` instance returned by `antickets_db_connect()`, which leaves a closed `mysqli` object cached in `includes/config.php:28`.
3. **Auth & Admin Guards:** `require_admin()` is present in all 15 `admin/*.php` files before any SQL mutations or HTML rendering, **but** 9 admin files have a leading `\r\n` blank line before `<?php` (breaking `session_start()` and `header()` redirects when `output_buffering = Off`), and all 14 DB-backed admin pages open a MySQL connection *before* calling `require_admin()`.
4. **Checkout & Inventory:** `admin/ticketinventory.php` column names were previously updated to match `ticket_types`, **but** `payment.php` queries `WHERE ticket_name = ? AND id = ?` (wrong column `id` instead of `event_id`, and `"SVIP, 101"` instead of `"SVIP"`), resulting in `₱0.00` orders, zero inventory decrements (`$conn->connect_error === false` is always `false`), and a latent PHP fatal error (`->bind_param(...)->execute()`).
5. **Account & Mail Flow:** `create.php` and `reset_password.php` hash passwords, **but** `profile.php` has a critical `"sssi"` `bind_param` bug (`WHERE username = 0`), fails `old_password` verification for hashed users, and writes new passwords in plaintext. Admin-approved password resets never email the link to the user.
6. **PHP 8.2 Compatibility:** Leading whitespace/BOMs, `mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT)` uncaught exception on missing `event_surveys`, latent `Call to a member function execute() on bool` in `payment.php:56`, and uncast nullable arguments to `strtotime()`/`htmlspecialchars()`.

---

## CRITICAL Findings

### [CRIT-01] Wrong `bind_param` Type Specifier Overwrites All Accounts in `login` (Including `admin`)
- **File:** `profile.php:133-135`
- **Code:**
  ```php
  $update_stmt = $conn->prepare("UPDATE login SET fullname = ?, email = ?, email_verified = COALESCE(?, email_verified) WHERE username = ?");
  $update_stmt->bind_param("sssi", $fullname, $email, $new_email_verified, $username);
  ```
- **Mechanism & Impact:** The 4th parameter (`$username` in `WHERE username = ?`) is bound with type `"i"` (integer) instead of `"s"` (`"ssis"`). Whenever a logged-in user updates their profile name or email without changing their password, PHP casts `$username` (e.g., `'zhaun'`) to `0`, executing `WHERE username = 0`. In MariaDB/MySQL, comparing a `VARCHAR` column to integer `0` coerces every non-numeric username (`'admin'`, `'zhaun'`, `'aly'`, etc.) to `0` (`'admin' = 0` evaluates to `TRUE`). A single profile save **overwrites `fullname` and `email` on every user row in `login`, including the `admin` account**, corrupting the user table and allowing an attacker to hijack the admin's email address.
- **Concrete Fix:** Change `"sssi"` to `"ssis"` on `profile.php:134`, and preferably scope both `UPDATE` statements (`profile.php:130-135`) by primary key (`WHERE id = ?` bound as `"i"` with `$user_id`) rather than `username`.

---

### [CRIT-02] Broken Checkout Price Lookup (`₱0.00` Orders), Dead Inventory Decrement, and Latent PHP Fatal Crash
- **Files:** `payment.php:34-57`, `includes/seatselection_concert.php:408-412`, `includes/seatselection_sports.php:421-425`
- **Code (`payment.php:34-57`):**
  ```php
  $pt_stmt = $conn->prepare("SELECT price, available_quantity, total_quantity FROM ticket_types WHERE ticket_name = ? AND id = ?");
  $pt_stmt->bind_param("si", $ticket_type, $event_id);
  ...
  if ($conn->connect_error === false && $available_qty > 0) {
      $new_avail = $available_qty - $quantity;
      $conn->prepare("UPDATE ticket_types SET available_quantity = ? WHERE ticket_name = ? AND id = ?")
          ->bind_param("iii", $new_avail, $ticket_type, $event_id)
          ->execute();
  }
  ```
- **Mechanism & Impact:**
  1. **Wrong `WHERE` column & tier name mismatch (`payment.php:34-38`):** Queries `id = ?` (`ticket_types.id` primary key) instead of `event_id = ?`, and compares `ticket_name` against `$ticket_type`, which seat selection posts as `"<Tier>, <Section>"` (e.g., `"SVIP, 101"`), whereas `ticket_types.ticket_name` stores `"SVIP"`. Furthermore, there is no fallback to `events.price` when an event has no `ticket_types` rows. Consequently, `$pt_row` fails to match, **`$unit_price` becomes `0.00` (all tickets check out for `₱0.00`)**, and `$quantity` is clamped to `1` (`max(1, min($qty, 0))`).
  2. **Inventory never decrements (`payment.php:52`):** `$conn->connect_error` is `null` (not `false`) when `mysqli` connects cleanly, so `$conn->connect_error === false` is **always `false`**. `available_quantity` is never decremented and `sold_quantity` is never incremented, leaving `admin/ticketinventory.php` counts permanently stale and allowing unlimited overselling of sold-out (`available_quantity = 0`) events.
  3. **Top-level GET mutation & latent fatal crash (`payment.php:52-56`):** The decrement block sits at top-level page load (outside `if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['complete_payment']))`), so fixing the `if` condition alone would decrement stock on every GET/refresh before payment—and immediately crash PHP with **`Fatal error: Uncaught Error: Call to a member function execute() on bool`** because `mysqli_stmt::bind_param()` returns `bool`, not `mysqli_stmt` (while also binding string `$ticket_type` as `"i"`).
- **Concrete Fix:**
  1. Parse the base tier name before querying: `$tier_name = trim(explode(',', (string)$ticket_type, 2)[0]);`.
  2. Query `SELECT id, price, available_quantity, total_quantity, status FROM ticket_types WHERE event_id = ? AND ticket_name = ? LIMIT 1` (`bind_param("is", $event_id, $tier_name)`). Fallback to `events.price` *only* when the event has zero rows in `ticket_types`; otherwise reject unknown, `UNAVAILABLE`, or sold-out (`available_quantity < $quantity`) tiers.
  3. Remove lines 51–57 from page load. Inside the verified `complete_payment` POST handler (`payment.php:155+`), wrap the order insert + stock update in `$conn->begin_transaction()` and run an atomic conditional update:
     ```php
     $dec = $conn->prepare("UPDATE ticket_types SET available_quantity = available_quantity - ?, sold_quantity = sold_quantity + ? WHERE event_id = ? AND ticket_name = ? AND UPPER(IFNULL(status, 'AVAILABLE')) = 'AVAILABLE' AND available_quantity >= ?");
     $dec->bind_param("iiisi", $order_qty, $order_qty, $order_event_id, $tier_name, $order_qty);
     $dec->execute();
     if ($dec->affected_rows !== 1) { /* rollback and show sold-out error */ }
     ```

---

### [CRIT-03] Reflected XSS Inside `<script>` Block + Missing `HttpOnly` / `Secure` / `SameSite` Session Cookie Flags
- **File:** `event.php:98, 1534` (plus session initialization across all pages)
- **Code:**
  ```php
  // event.php:98
  $selected_category = strtoupper($_GET['category'] ?? 'ALL');
  // event.php:1534
  let currentCategory = '<?php echo $selected_category; ?>';
  ```
- **Mechanism & Impact:** `$_GET['category']` is transformed only with `strtoupper()`—which leaves quotes (`'`), semicolons, parentheses, and uppercase HTML/JS tokens (`</SCRIPT>`) intact—and echoed unescaped into an inline `<script>` string literal. Because no page sets `session.cookie_httponly`, `session.cookie_secure`, or `session.cookie_samesite` before `session_start()`, injected JavaScript can read `document.cookie` (`PHPSESSID`) and hijack user or admin sessions.
- **Concrete Fix:**
  1. In `event.php:1534`, encode with `json_encode`:
     ```php
     let currentCategory = <?php echo json_encode($selected_category, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
     ```
     (and optionally restrict `$selected_category` to known categories or `ALL`).
  2. Configure secure session cookie parameters in a shared bootstrap (or before `session_start()`):
     ```php
     session_set_cookie_params([
         'lifetime' => 0,
         'path' => '/',
         'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
         'httponly' => true,
         'samesite' => 'Lax',
     ]);
     ```

---

### [CRIT-04] Leading Blank Lines (`\r\n`) and UTF-8 BOMs Before `<?php` Break `session_start()` and `require_admin()` Redirects on Strict PHP Hosts
- **Files:**
  - Leading `\r\n` on line 1 before `<?php`: `admin/adminaccount.php:1`, `admin/admindashboard.php:1`, `admin/create_event.php:1`, `admin/edit_event.php:1`, `admin/eventmanagement.php:1`, `admin/sales.php:1`, `admin/usermanagement.php:1`, `admin/viewuser.php:1`, `admin/view_ticket_buyers.php:1`
  - Leading UTF-8 BOM (`0xEF 0xBB 0xBF`) before `<?php`: `includes/seatselection_concert.php:1`, `includes/seatselection_sports.php:1`
- **Mechanism & Impact:** Local XAMPP masks leading bytes because `php.ini` typically sets `output_buffering = 4096`. On Linux hosts where `output_buffering = Off` (or smaller), PHP emits the leading `\r\n` on line 1 *before* `ob_start()` (line 3), `session_start()` (line 4), and `require_admin()` (lines 15–19) execute. As a result, `session_start()` fails (`Headers already sent` — `$_SESSION` stays empty, locking out legitimate admins) and `header("Location: ../homelogin.php...")` inside `require_admin()` fails to send the `302` redirect header.
- **Concrete Fix:** Remove the leading blank line on all 9 `admin/*.php` files and save `includes/seatselection_concert.php` and `includes/seatselection_sports.php` as UTF-8 **without BOM** so byte 0 is `<?php`.

---

### [CRIT-05] Uncaught PHP 8.2 `mysqli_sql_exception` Crashes Survey Submissions + Unauthenticated `user_id = 1` Attribution
- **Files:** `eventsurvey.php:8-39`, `homelogin.php:93-106`, `event.php:123-138`, `eventdetails.php:117-133`, `user.sql`
- **Code (`eventsurvey.php:9, 25-26`):**
  ```php
  $user_id = $_SESSION['id'] ?? $_SESSION['user_id'] ?? 1;
  ...
  $stmt = $conn->prepare("INSERT INTO event_surveys (...) VALUES (..., NOW())");
  if ($stmt) { ... }
  ```
- **Mechanism & Impact:**
  1. `event_surveys` does not exist in `user.sql` and has no `CREATE TABLE IF NOT EXISTS` in `eventsurvey.php`. In PHP 8.1+, `mysqli` defaults to `MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT`, so `$conn->prepare()` on a missing table throws an **uncaught `mysqli_sql_exception`** (HTTP 500 fatal error) instead of returning `false` to trigger the `else` fallback on line 35.
  2. `eventsurvey.php` has no authentication guard and defaults unauthenticated visitors to `$user_id = 1` (the seeded `admin` account in `user.sql:112`).
  3. `homelogin.php:96`, `event.php:126`, and `eventdetails.php:120` query `INNER JOIN reservations r ON e.id = r.event_id` to prompt past-event surveys, whereas checkout (`payment.php:179`) inserts into `orders` and never writes to `reservations`—so survey notifications never appear for real buyers.
- **Concrete Fix:** Add the `event_surveys` table to `user.sql` (or wrap `eventsurvey.php:25-39` in `try/catch (mysqli_sql_exception $e)`), require login on `eventsurvey.php` (never default `$user_id` to `1`), and join `orders` (`WHERE o.user_id = ? AND o.payment_status = 'Paid'`) instead of `reservations` for past-event survey prompts.

---

## HIGH Findings

### [HIGH-01] Password Change Fails for Hashed Users & Writes Plaintext; `login.php` Allows Pass-the-Hash and Trims Passwords
- **Files:** `profile.php:112-135`, `login.php:19, 31-32`, `create.php:20, 55-58`
- **Mechanism & Impact:**
  - **Broken verification (`profile.php:113`):** Checks `if ($old_password !== ($user['password'] ?? ''))` using literal string inequality instead of `password_verify()`. Every user registered via `create.php:58` or reset via `reset_password.php:61` (whose DB password is a `$2y$...` bcrypt hash) receives `"Incorrect old password."` and cannot change their password.
  - **Plaintext storage (`profile.php:130-131`):** Legacy accounts that pass line 113 have `$new_password` saved directly to `login.password` in **plaintext** without `password_hash()`.
  - **Pass-the-Hash fallback (`login.php:32`):** `$is_valid = password_verify($password, $db_password) || ($password === $db_password);` allows an attacker who obtains a `$2y$...` password hash (e.g., via DB backup leak) to log in directly by submitting the raw bcrypt hash string into the password field, because `$password === $db_password` evaluates `true` even for hashed rows. Legacy plaintext rows are also never upgraded to bcrypt on login.
  - **Password `trim()` mismatch (`login.php:19`):** `login.php:19` applies `trim($_POST["password"])`, while `create.php:20` and `reset_password.php:50` hash untrimmed `$_POST['password']`, locking out users whose passwords start or end with a space. (Also in `create.php:55-58`, `password_hash()` is called *after* `mysqli_stmt_bind_param()`, which only works by PHP by-reference side effect and should be reordered for clarity.)
- **Concrete Fix:**
  - In `login.php` and `profile.php`, distinguish bcrypt/argon hashes via `$is_hashed = str_starts_with($db_password, '$2y$') || str_starts_with($db_password, '$argon2');`, run `password_verify()` when `$is_hashed` is true, and only allow `hash_equals($db_password, $password)` for legacy unhashed rows—immediately upgrading legacy rows with `password_hash($password, PASSWORD_DEFAULT)` on successful login.
  - Hash `$new_password = password_hash($new_password, PASSWORD_DEFAULT)` before `UPDATE login` in `profile.php:130`, and remove `trim()` from `login.php:19`.

---

### [HIGH-02] Broken Password Reset Delivery Workflow & Weak Reset Password Policy
- **Files:** `forgot.php:52-57`, `admin/admin_topbar_action.php:11-19`, `admin/admindashboard.php:31-40`, `admin/eventmanagement.php:42-51`, `form.php:38-45`, `reset_password.php:20, 53-55`, `user.sql:203`
- **Mechanism & Impact:**
  1. **Approved resets never reach the user:** The linked "Forgot Password?" page (`forgot.php:52`) inserts a `password_resets` row with `status = 'pending'` and sends no email. When an admin clicks **Approve** in the topbar (`admin/admin_topbar_action.php:15`), it runs `UPDATE password_resets SET status = 'approved' WHERE id = ? AND status = 'pending'` **without sending any email containing `reset_password.php?token=...`**. The user has no way in the UI or via email to ever obtain the reset link (and the 1-hour `expires_at` timer starts at submission time rather than approval time).
  2. **Unlinked `form.php` sends unusable links:** `form.php:38` inserts `(email, token, expires_at)` without specifying `status`, which defaults to `'pending'` (`user.sql:203`), and immediately emails `reset_password.php?token=...`. When the user clicks the emailed link, `reset_password.php:20` (`WHERE token = ? AND status = 'approved'`) rejects it as invalid/expired.
  3. **Weak password policy on reset (`reset_password.php:53`):** Accepts any 4-character password (`strlen($new_password) < 4`), bypassing the 8-character upper/lower/digit/special requirement enforced in `create.php:28` and `profile.php:121`.
- **Concrete Fix:** Upon `reset_action === 'approve'` in `admin/admin_topbar_action.php`, update `status = 'approved', expires_at = DATE_ADD(NOW(), INTERVAL 1 HOUR)`, look up the row's `email` and `token`, and send the reset link (`antickets_app_base_url() . '/reset_password.php?token=' . urlencode($token)`) via `antickets_send_mail()`. Remove the duplicate unguarded `reset_id` blocks in `admin/admindashboard.php:31` and `admin/eventmanagement.php:42`, retire `form.php` (or redirect it to `forgot.php`), and enforce the strong password regex in `reset_password.php:53`.

---

### [HIGH-03] `UNAVAILABLE` / Sold-Out Tiers Still Purchasable, No Concurrent Seat Locking, Single `attendees` Row for Multi-Ticket Orders, and Weak Ticket Numbers
- **Files:** `includes/seatselection_concert.php:25`, `includes/seatselection_sports.php:23`, `eventdetails.php:63`, `payment.php:156, 184-187`
- **Mechanism & Impact:**
  - **`UNAVAILABLE` status ignored:** `admin/ticketinventory.php:93-100` toggles `ticket_types.status` between `'AVAILABLE'` and `'UNAVAILABLE'` (and in `user.sql:300-302`, all three tiers for `event_id = 3` are `'UNAVAILABLE'`). However, `seatselection_concert.php:25`, `seatselection_sports.php:23`, `eventdetails.php:63`, and `payment.php:34` never filter on `status` or `available_quantity > 0`, allowing customers to buy disabled or sold-out tiers.
  - **Double-booking / overselling:** Seat selection does not check existing `orders` or lock capacity, allowing concurrent buyers to overbook sections.
  - **Missing attendee rows (`payment.php:184-187`):** Checkout executes `INSERT INTO attendees` once per order regardless of `$order_qty` (1–4 tickets), so an order for 4 tickets generates only 1 check-in record in `admin/manage_attendees.php`.
  - **Predictable, colliding ticket numbers (`payment.php:156`):** `$ticket_no = "ANT-" . rand(1000, 9999);` has a keyspace of only 9,000 values with no uniqueness check against `orders.ticket_no` / `attendees.ticket_no` (birthday-paradox collisions become likely after ~110 tickets).
- **Concrete Fix:** Include `status, available_quantity` in `seatselection_*.php` and `eventdetails.php` queries and disable tiers where `strtoupper($dt['status']) !== 'AVAILABLE'` or `$dt['available_quantity'] <= 0`; insert `$order_qty` attendee rows (with distinct per-seat ticket numbers such as `ANT-<8-hex>-1`..`N` generated via `bin2hex(random_bytes(4))` and verified unique).

---

### [HIGH-04] Destructive `GET` Endpoint (`admin/delete_event.php`) and Missing CSRF Tokens Across Admin & Customer Forms
- **Files:**
  - Destructive `GET` without CSRF: `admin/delete_event.php:10-35`
  - Admin `POST` handlers without CSRF: `admin/admin_topbar_action.php:12`, `admin/admindashboard.php:31`, `admin/eventmanagement.php:42`, `admin/supportmessages.php:17`, `admin/manage_attendees.php:24`
  - Customer `POST` handlers without CSRF: `payment.php:103, 129`, `profile.php:58, 79`, `logout.php:2`, `contact.php:14`, `eventsurvey.php:15`, `forgot.php:22`, `form.php:16`, `reset_password.php:49`, `create.php:12`, `login.php:6`
- **Mechanism & Impact:**
  - `admin/delete_event.php` permanently deletes an event from `events` and `unlink()`s its poster image from `uploads/` on a plain `GET` request (`?id=<int>`). Note that `admin/eventmanagement.php:117` already implements POST + CSRF event deletion, leaving `admin/delete_event.php` an unreferenced hazard that can be triggered via top-level cross-site navigation.
  - Cross-site form submissions can force a logged-in admin to approve password resets (`admin_topbar_action.php`), send spoofed support emails (`supportmessages.php`), or toggle attendee check-ins (`manage_attendees.php`), and can force a logged-in customer to execute unauthorized purchases (`payment.php`) or change their profile email (`profile.php`).
- **Concrete Fix:** Delete `admin/delete_event.php` (since `admin/eventmanagement.php` handles deletion securely via POST + CSRF), and add a shared CSRF helper (`antickets_csrf_token()` / `antickets_verify_csrf()`) in `includes/` enforced on every `POST` handler across `admin/` and root customer pages.

---

### [HIGH-05] Session Fixation, Pre-Guard DB Connections in `admin/`, and Misrouted Unauthenticated Admin Redirects
- **Files:** `login.php:42-61`, `includes/admin_guard.php:16-28`, and all 14 DB-backed `admin/*.php` files
- **Mechanism & Impact:**
  1. **Session fixation (`login.php:42-48`):** `login.php` does not call `session_regenerate_id(true)` upon successful authentication, allowing pre-login session IDs to persist into authenticated user/admin sessions.
  2. **DB connection opened before auth check (`admin/*.php`):** Every admin file calls `require_once __DIR__ . '/../includes/config.php'; $conn = antickets_db_connect();` *before* `require_admin();`. Unauthenticated bots requesting `/admin/*.php` still open a MySQL connection on Alwaysdata (where free-tier `max_user_connections` is tightly capped) before being redirected.
  3. **Admin guard redirect & stale role trust (`includes/admin_guard.php:18-27`):** `require_admin()` redirects unauthenticated visitors to `../homelogin.php?redirect=...` instead of `../login.php?redirect=...` (`homelogin.php` ignores `?redirect=`, and `login.php:55` regex `/^[A-Za-z0-9_]+\.php.../` rejects `admin/...` paths anyway). Furthermore, `require_admin()` checks only `$_SESSION['usertype']` without verifying that the admin account is still `ACTIVE` in `login`.
- **Concrete Fix:** Call `session_regenerate_id(true);` at `login.php:37` right after credential verification; move `require_once __DIR__ . '/../includes/admin_guard.php'; require_admin();` *above* `antickets_db_connect()` in all `admin/*.php` files; and point `admin_guard.php` to `../login.php`.

---

### [HIGH-06] Host Header Injection in Verification & Password Reset Email URLs
- **File:** `includes/verification.php:14-25`
- **Code:**
  ```php
  $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
  ```
- **Mechanism & Impact:** `antickets_app_base_url()` trusts the client-supplied `Host` HTTP header (`$_SERVER['HTTP_HOST']`) when building verification links (`create.php`, `profile.php`, `payment.php`) and password reset links (`form.php`). If the web server routes unmatched `Host` headers to the application VirtualHost, an unauthenticated request with a forged `Host` header can cause the server to email a victim a reset/verification link pointing to an external domain, exposing the secret token if clicked.
- **Concrete Fix:** Support an explicit canonical `ANTICKETS_APP_URL` constant in `includes/config.local.php` (e.g., `define('ANTICKETS_APP_URL', 'https://<account>.alwaysdata.net');`) returned directly by `antickets_app_base_url()` when defined, and validate `$_SERVER['HTTP_HOST']` against `/^[A-Za-z0-9.\-]+(:\d+)?$/` (or an allowlist) in local fallback mode.

---

## MEDIUM Findings

### [MED-01] Shared `static $conn` Poisoning Hazard When Pages Call `$conn->close()` / `$db_conn->close()`
- **Files:** `includes/config.php:26-31`, `includes/seatselection_concert.php:30`, `includes/seatselection_sports.php:28`, `activetickets.php:56`, `check_username.php:26`, `contact.php:42`, `event.php:142`, `eventdetails.php:136`, `eventhistory.php:57`, `forgot.php:74`, `homelogin.php:137`, `payment.php:265`, `verify_account.php:126`, plus 10 `admin/*.php` footers
- **Mechanism & Impact:** Audit confirmed zero current files query `$conn` or include `admin/admin_topbar.php` *after* calling `$conn->close()`. However, `antickets_db_connect()` caches a single `static $conn = null;` per request and returns it whenever `$conn instanceof mysqli`. Because 22 scripts call `$conn->close()` or `$db_conn->close()` (including mid-request inside `includes/seatselection_concert.php:30` and `includes/seatselection_sports.php:28`), `$conn` becomes a **closed** `mysqli` instance that *still* satisfies `$conn instanceof mysqli` in PHP 8.2. Any subsequent call to `antickets_db_connect()` or footer partial query in the same request will throw `Fatal error: Uncaught Error: mysqli object is already closed`.
- **Concrete Fix:** Remove manual `$conn->close()` / `$db_conn->close()` calls from individual scripts and partials (PHP cleanly closes the single shared `mysqli` handle at request termination), or provide an `antickets_db_close()` helper that closes and resets `static $conn = null`.

---

### [MED-02] Broken Navigation Link (`form.php:258`) and Stale Path in `includes/mail_config.example.php`
- **Files:** `form.php:258`, `includes/mail_config.example.php:30-32`
- **Mechanism & Impact:**
  - `form.php:258` renders `<a href="eventnotloggedin.php" class="nav-link">EVENTS</a>`, which targets a non-existent file (HTTP 404).
  - `includes/mail_config.example.php:30-32` still references `__DIR__ . '/PHPMailer/src/...'` instead of `__DIR__ . '/../PHPMailer/src/...'` after moving into `includes/`. (Live `includes/mail_config.php:53-55` is already updated to `/../PHPMailer/src/...`.)
- **Concrete Fix:** Update `form.php:258` to `event.php` (or delete `form.php` per `[HIGH-02]`), and update `includes/mail_config.example.php:30-32` to `__DIR__ . '/../PHPMailer/src/...'`.

---

### [MED-03] Runtime DDL (`CREATE TABLE` / `ALTER TABLE`) on Live Requests and `VARCHAR` Date Comparisons
- **Files:** `admin/create_event.php:29-78`, `admin/edit_event.php:53`, `admin/manage_attendees.php:13`, `activetickets.php:43`, `eventhistory.php:43`, `homelogin.php:96`, `event.php:127`, `eventdetails.php:121`, `user.sql:66`
- **Mechanism & Impact:**
  - Admin pages execute `CREATE TABLE IF NOT EXISTS` and `ALTER TABLE events ADD COLUMN ...` during normal page loads, causing live schema drift from `user.sql` and risking permission errors if the production DB user does not hold `ALTER` privileges.
  - `events.event_date` is `VARCHAR(50)` (`user.sql:66`), yet SQL queries filter active vs. past events using string comparisons (`e.event_date >= ?`, `e.event_date < CURDATE()`), which break whenever an event date is not stored in zero-padded `YYYY-MM-DD` format.
- **Concrete Fix:** Move all table/column definitions into `user.sql`, remove runtime `ALTER TABLE` statements from page loads, validate `event_date` strictly as `YYYY-MM-DD` on write, and migrate `events.event_date` to `DATE`.

---

### [MED-04] Unauthenticated Dummy Receipt Fallback (`eticket.php`) and Stale `$_SESSION['email_verified']` After Verification
- **Files:** `eticket.php:7-24`, `payment_success.php`, `verify_account.php:44-50`
- **Mechanism & Impact:**
  - `eticket.php:7-24` lacks a login guard and renders a hardcoded `"John Doe / ANT-A1001"` e-ticket when `$_SESSION['last_ticket']` is empty instead of redirecting to `login.php` or loading a real user-owned order from `orders`.
  - `verify_account.php:45-49` sets `login.email_verified = 1` in MySQL without updating `$_SESSION['email_verified'] = 1` when the currently logged-in user matches `$row['id']`.
- **Concrete Fix:** Require login on `eticket.php` and `payment_success.php` (redirecting to `activetickets.php` when `$_SESSION['last_ticket']` is unset, or loading `orders` by `ticket_no` + `user_id = $_SESSION['id']`), and add `if (isset($_SESSION['id']) && (int)$_SESSION['id'] === (int)$row['id']) { $_SESSION['email_verified'] = 1; }` at `verify_account.php:49`.

---

## LOW Findings

### [LOW-01] Direct Variable Interpolation in SQL Query (`admin/manage_attendees.php:26`)
- **File:** `admin/manage_attendees.php:10, 25-26`
- **Mechanism & Impact:** `$conn->query("UPDATE attendees SET status = IF(UPPER(status) = 'USED', 'UNUSED', 'USED') WHERE id = $aid AND event_id = $event_id");` interpolates `$aid` and `$event_id` directly. Both variables are cast with `intval()` on lines 10 and 25 (so it is not currently injectable), but it bypasses prepared-statement consistency.
- **Concrete Fix:** Use `$stmt = $conn->prepare("UPDATE attendees SET status = IF(UPPER(status) = 'USED', 'UNUSED', 'USED') WHERE id = ? AND event_id = ?"); $stmt->bind_param("ii", $aid, $event_id);`.

---

### [LOW-02] PHP 8.2 Nullable String Deprecation Risk in Raw `strtotime()` / `htmlspecialchars()` Calls
- **Files:** `eticket.php:49`, `event.php:79`, `homelogin.php:79`, `payment.php:256`, `payment_success.php:39, 46`, `admin/manage_attendees.php:229, 249-252`, `admin/supportmessages.php:35`
- **Mechanism & Impact:** In PHP 8.2, passing `null` to `strtotime()` or `htmlspecialchars()` emits `E_DEPRECATED`. Several calls pass array fields directly without `(string)($val ?? '')` or `!empty()` guards, which can emit deprecation notices into HTML output if `display_errors` is enabled on the host.
- **Concrete Fix:** Replace raw `htmlspecialchars($x)` calls with the existing `e($x)` helper (`htmlspecialchars((string)($x ?? ''), ENT_QUOTES, 'UTF-8')`), guard `strtotime((string)($x ?? ''))`, and enforce `ini_set('display_errors', '0')` in production (`includes/config.php`).

---

### [LOW-03] Personal Emails & Plaintext User Passwords Committed in `user.sql` + Stale `AGENTS.md` / `CLAUDE.md`
- **Files:** `user.sql:44-54, 111-129`, `AGENTS.md`, `CLAUDE.md`
- **Mechanism & Impact:** `user.sql` contains real user/student email addresses and plaintext passwords in version control alongside the default `admin` / `1234` account. Additionally, `AGENTS.md` and `CLAUDE.md` still document the pre-refactor flat root file layout.
- **Concrete Fix:** Replace `user.sql` in Git with a clean schema + anonymized/hashed seed data, rotate any real credentials present in the dump, and update `AGENTS.md` to match the `admin/`, `includes/`, and `assets/images/` directory structure.

---

## Recommended Remediation Order

1. **Blockers before merging / going live (`CRIT-01` – `CRIT-05`):**
   - Fix `"sssi"` → `"ssis"` (or `WHERE id = ?`) in `profile.php:134`.
   - Fix `payment.php:34-57` tier price lookup (`event_id = ?`, base tier name parsing, `events.price` fallback) and move atomic inventory decrement (`available_quantity` / `sold_quantity`) into a `complete_payment` transaction.
   - Escape `$selected_category` with `json_encode()` in `event.php:1534` and set `HttpOnly`/`SameSite`/`Secure` session cookie flags.
   - Strip leading `\r\n` from the 9 `admin/*.php` files and UTF-8 BOMs from `includes/seatselection_*.php`.
   - Create `event_surveys` in `user.sql` (and guard `eventsurvey.php` with authentication + `try/catch`).
2. **Auth, Checkout Integrity & Email Hardening (`HIGH-01` – `HIGH-06`):**
   - Fix `profile.php` `password_verify()` + `password_hash()`, harden `login.php` password verification + `session_regenerate_id(true)`, wire email sending into `admin/admin_topbar_action.php` on reset approval, enforce `ticket_types.status = 'AVAILABLE'` on seat maps, insert per-seat `attendees` rows, remove `admin/delete_event.php` + add CSRF tokens, move `require_admin()` above `antickets_db_connect()`, and add `ANTICKETS_APP_URL` to prevent `Host` header poisoning.
3. **Cleanup & Resilience (`MED-01` – `LOW-03`):**
   - Remove premature `$conn->close()` calls on the shared connection, fix `form.php:258` and `includes/mail_config.example.php`, sanitize `user.sql`, and update `AGENTS.md`.
