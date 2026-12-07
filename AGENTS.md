# AGENTS.md

**ANTICKETS** — ticketing app built as standalone PHP pages on XAMPP (PHP 8.2 + MariaDB 10.4). No framework, Composer, build step, or git. Most pages open their own `mysqli` connection and inline CSS/JS. `PHPMailer/` is vendored.

## Run and verify

- This checkout is **not** deployed to Apache. `C:\xampp\htdocs` contains only a `PROJECT-...zip`; `http://localhost/PROJECT/` returns 404.
- Run from the repo root with PHP's built-in server (start the XAMPP MySQL service first):
  `& C:\xampp\php\php.exe -S localhost:8000 -t .`
  then open `http://localhost:8000/homelogin.php` (verified working).
- To use Apache instead, junction/copy this folder to `C:\xampp\htdocs\PROJECT`; then `http://localhost/PROJECT/` works.
- Full paths are required — `php` and `mysql` are not on PATH: `C:\xampp\php\php.exe`, `C:\xampp\mysql\bin\mysql.exe`.
- DB: `user` on localhost, user `root`, empty password (`config.php`). phpMyAdmin: `http://localhost/phpmyadmin/`.
- Seeded admin login: `admin` / `1234` (plaintext row in `login`).
- Syntax check: `& C:\xampp\php\php.exe -l .\file.php`. All root PHP files currently lint clean.
- There are **no automated tests**: `npm test` intentionally exits 1; Playwright/Axe are in `package.json` but no JS test files or `node_modules` exist.
- `QA_OpenCode_anticket.txt` describes a QA pass, but no `qa-results/`, reports, or screenshots are present.
- `user.sql` is a data dump with **no `DROP TABLE`**; importing into the existing DB collides. Use it to provision a fresh DB, not reset one.
- `CLAUDE.md` is stale on deployment path and schema (it mentions `users`/`categories`); prefer this file.

## Data model

- Accounts are in **`login`** — `usertype` (`admin`/`user`), `status`, `email_verified`; not `users` (unused legacy table with 3 columns).
- `events.event_date` and `event_time` are VARCHAR, not DATE/TIME; code parses them with `strtotime`.
- Ticket tiers/prices/inventory are in **`ticket_types`** (`ticket_name`, `total_quantity`, `available_quantity`, `sold_quantity`, `status`). `eventdetails.php` and the seat maps fall back to hardcoded tier prices when an event has no rows.
- Checkout writes **`orders`**, **`attendees`**, and **`notifications`**. It trusts client-posted `unit_price`/`quantity` and does not decrement `ticket_types` inventory.
- Also present: `password_resets`, `reservations`, `support_messages`, `support_replies`.
- `create_event.php`, `edit_event.php`, and `manage_attendees.php` create/alter tables at runtime; the live schema can drift from `user.sql`.
- `ticketinventory.php` still reads legacy column names (`name`, `quantity_available`, `quantity_sold`) that do not exist on `ticket_types`; verify before trusting its totals.

## Auth and session quirks

- Login sets `$_SESSION['id']`, `username`, `email`, `usertype`, `email_verified`. Older pages also test `user_id`/`user`; accept the same trio when adding guards.
- `login.php` accepts `password_verify()` **or plaintext** equality. Signup and reset store plaintext; migrating requires a deliberate backward-compatible change.
- Email verification is optional to browse/log in but required before payment (`payment.php`). SMTP credentials are hardcoded in `mail_config.php`; verification URLs derive from the current host.
- **Admin pages have no auth guard** — `admindashboard.php`, `usermanagement.php`, etc. can be opened directly. `login.php` only redirects admins after login; `create_event.php` has an explicit TODO for the missing check. Add a shared guard if a task requires it.
- Password reset: `login.php` → `forgot.php` creates a pending `password_resets` row for admin approval. `form.php` is an unlinked older variant that emails the link directly. `reset_password.php` only accepts status `approved`.

## Page map

- Public: the real home is `homelogin.php`; `homenotloggedin.php` just redirects there. Browse `event.php` → `eventdetails.php` → `seatselection.php` (sports vs concert include).
- Purchase: `payment.php` → `payment_success.php` or `eticket.php`; history in `activetickets.php` / `eventhistory.php`.
- Admin: `admindashboard.php`, `eventmanagement.php` (+ `create_event.php`/`edit_event.php`/`delete_event.php`), `ticketinventory.php`, `manage_attendees.php`, `usermanagement.php`, `sales.php`, `viewuser.php`, `view_ticket_buyers.php`, `supportmessages.php`, `adminaccount.php`.
- `admin_topbar.php` is included inside admin pages and expects `$conn` in scope. `admin_topbar_action.php` handles reset-request actions.
- `manageusers.php` is empty; `usermanagement.php` is the real page. `1.php` is an orphaned duplicate events page.
- Uploaded event images live in `uploads/`; `events.image` stores the filename.

## Conventions

- Preserve procedural PHP plus inline `<style>`/`<script>`. Do not add a framework, Composer, or shared bootstrap unless asked.
- Nearly every page duplicates its own `mysqli` connection; `config.php` is required only by `login.php`/`create.php`. Follow the local pattern unless consolidating config is the task.
- Typical preamble: `session_start()`, `date_default_timezone_set("Asia/Manila")`, local `mysqli` with `utf8mb4`, and a local `e()` HTML-escape helper. Some pages guard `e()` with `function_exists`; do not redeclare it when including.
- Leave `PHPMailer/`, `mail_config.php`, and `verification.php` alone unless the task targets them.
- This is not a git repo; there is no branch/PR/commit workflow.
