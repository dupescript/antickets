# ANTICKETS Manual Smoke QA Checklist

**Target Branches:** `feat/deploy-restructure` / `main`  
**Environments:** Local XAMPP (PHP 8.2+ / MariaDB 10.4+) & Alwaysdata Free Plan (Apache / PHP 8.2+)  
**Tester:** ______________________ **Date:** ______________ **Environment:** ☐ Local XAMPP ☐ Alwaysdata

---

## 0. Preflight & Environment Sanity

- [ ] **Database imported:** `user.sql` imported cleanly into target MySQL/MariaDB database (check tables: `login`, `events`, `ticket_types`, `orders`, `attendees`, `notifications`, `password_resets`, `support_messages`, `support_replies`, `event_surveys`, `reservations`).
- [ ] **Local / server config in place:** `includes/config.local.php` (copied from `includes/config.local.example.php`) contains valid DB credentials and Gmail SMTP App Password (never committed to Git).
- [ ] **Uploads directory writable:** `uploads/` exists and allows event poster uploads (`755` on Alwaysdata).
- [ ] **Apache / `.htaccess` blocking works** (direct HTTP GET checks — expect `403` / `404` or redirect, **never** file contents or directory index):
  - [ ] `/includes/config.php` and `/includes/config.local.php` return `403` / blocked.
  - [ ] `/docs/` and `/docs/qa-codebase-report.md` are blocked on production (note: built-in `php -S` ignores `.htaccess`, test this on Apache / Alwaysdata).
  - [ ] `/user.sql` returns `403` / blocked.
  - [ ] `/.git/config` returns `403` / blocked.
  - [ ] Dropping a harmless test `.php` file temporarily into `/uploads/` does **not** execute PHP (`uploads/.htaccess`), then delete test file.
- [ ] **Zero PHP errors / leading output:** DevTools Console + Network show `200`/`302` cleanly with no PHP `Warning: session_start(): Cannot modify header information` or uncaught exceptions.

---

## 1. Public Discovery & Static Pages

| Step | Route / Action | Expected Result | Pass |
| :--- | :--- | :--- | :---: |
| 1.1 | Open `/` (`index.php`) | Redirects cleanly to `homelogin.php`; hero banner, logo, and featured/upcoming events load with no broken images. | ☐ |
| 1.2 | Click carousel arrows & dots on `homelogin.php` | Slides transition smoothly; active dot updates cleanly without horizontal shift. | ☐ |
| 1.3 | Use top navbar search on `homelogin.php` & open `event.php` | Navigates to `event.php` with filtered results; category pills and date filter update listings accurately; zero XSS alert when searching `<script>alert(1)</script>` or selecting malicious category query param. | ☐ |
| 1.4 | Open an event (`eventdetails.php?id=<id>`) | Event poster/banner, date, venue, seating map image, ticket tier price list (`tabular-nums` aligned), and CTA button render cleanly. | ☐ |
| 1.5 | Open `about.php`, `contact.php`, `faqs.php`, `privacy.php`, `terms.php` | All header/footer links resolve (`200`), layout is centered with clean reading width, and logo/back buttons work. | ☐ |
| 1.6 | Submit support inquiry via `contact.php` | Form submits cleanly with CSRF validation; confirmation message appears and row lands in `support_messages` (visible in Admin Support Messages). | ☐ |

---

## 2. Customer Registration, Auth, Verification & Profile

| Step | Route / Action | Expected Result | Pass |
| :--- | :--- | :--- | :---: |
| 2.1 | Register a new test user on `create.php` | Live username check (`check_username.php`) works; account created with hashed password; verification email arrives via Gmail SMTP (`includes/verification.php`). | ☐ |
| 2.2 | Click verification link (`verify_account.php?token=...`) | Verification link uses exact host (`localhost` / `alwaysdata.net`) and marks `login.email_verified = 1`. | ☐ |
| 2.3 | Test `login.php` & `logout.php` | Valid user logs in and receives session cookie (`HttpOnly`, `SameSite=Lax`, `Secure` on HTTPS). Invalid password shows error; `logout.php` clears session and redirects cleanly. | ☐ |
| 2.4 | Test Forgot Password flow (`forgot.php` -> Admin -> `reset_password.php`) | Submitting email on `forgot.php` creates pending row in `password_resets` and shows confirmation. Admin approves in notification bell (`admin/admin_topbar_action.php`), email with `reset_password.php?token=...` is sent, and resetting password lets user log in with the new password (old reset link cannot be reused). | ☐ |
| 2.5 | Test `account.php` / `profile.php` (**CRIT-01 Regression Check**) | Update logged-in user's `fullname` / `email` without changing password -> **verify in DB / Admin User Management that ONLY this user's row changed** and `admin` + other users remain untouched! Then update password and re-login with new password. | ☐ |
| 2.6 | Open `eventsurvey.php` logged out, then logged in | Logged-out access redirects to `login.php`; logged-in submission saves cleanly to `event_surveys` without DB errors. | ☐ |

---

## 3. Seat Selection, Checkout & E-Tickets

| Step | Route / Action | Expected Result | Pass |
| :--- | :--- | :--- | :---: |
| 3.1 | Click **Get Tickets** on a **Concert** event -> `seatselection.php` | Loads `includes/seatselection_concert.php`; map image reserves space cleanly (no jump over SVG overlay); clicking or pressing `Tab` + `Enter`/`Space` on a seat section highlights it and updates tier/price/total. | ☐ |
| 3.2 | Click **Get Tickets** on a **Sports** event -> `seatselection.php` | Loads `includes/seatselection_sports.php`; seat sections & legend selection update tier/price/total accurately. | ☐ |
| 3.3 | Attempt checkout with **unverified email** on `payment.php` | Checkout blocks payment until email is verified (`email_verified = 1`). | ☐ |
| 3.4 | Complete checkout with **verified user** on `payment.php` (**CRIT-02 Regression Check**) | Check DevTools POST / DB before & after: unit price comes from server `ticket_types` (cannot submit `₱0.00` or tampered `unit_price`), `orders` + `attendees` + `notifications` rows are created, and `ticket_types.available_quantity` decrements while `sold_quantity` increments. | ☐ |
| 3.5 | Attempt buying more tickets than `available_quantity` or an `UNAVAILABLE` tier | Order is blocked cleanly with an out-of-stock/unavailable error; inventory never goes negative. | ☐ |
| 3.6 | Inspect `payment_success.php`, `eticket.php`, `activetickets.php`, `eventhistory.php` | Real order/e-ticket details and QR code render; ticket appears under `activetickets.php` (upcoming) / `eventhistory.php` (past). | ☐ |

---

## 4. Admin Portal & Security Guards (`admin/`)

| Step | Route / Action | Expected Result | Pass |
| :--- | :--- | :--- | :---: |
| 4.1 | **Auth guard check** (logged out AND logged in as regular `user`) | Directly opening `admin/admindashboard.php`, `admin/eventmanagement.php`, `admin/create_event.php`, `admin/edit_event.php`, `admin/delete_event.php`, `admin/ticketinventory.php`, `admin/manage_attendees.php`, `admin/usermanagement.php`, `admin/viewuser.php`, `admin/view_ticket_buyers.php`, `admin/sales.php`, `admin/supportmessages.php`, `admin/adminaccount.php`, `admin/admin_topbar_action.php` redirects/blocks access (`require_admin()`). | ☐ |
| 4.2 | **Admin login & password rotation** | Log in with seeded `admin` / `1234` at `login.php` -> redirects to `admin/admindashboard.php`. On production/Alwaysdata, immediately change the default password via `admin/adminaccount.php` and confirm re-login with the new password. | ☐ |
| 4.3 | **Dashboard & Topbar (`admin/admindashboard.php`)** | Balanced KPI grid cards render with aligned numbers; bell dropdown shows recent orders and pending password reset requests with working Approve/Reject POST actions. | ☐ |
| 4.4 | **Create / Edit / Delete Event** (`eventmanagement.php`, `create_event.php`, `edit_event.php`, `delete_event.php`) | Create event with poster upload (`uploads/`); edit title/tiers/capacity; verify GET request to `delete_event.php?id=...` does **not** delete event; delete via POST button + CSRF deletes cleanly. | ☐ |
| 4.5 | **Inventory & Attendees** (`ticketinventory.php`, `manage_attendees.php`, `view_ticket_buyers.php`) | Ticket counts match `ticket_types` (`available_quantity`, `sold_quantity`, `total_quantity`) after checkout; toggling attendee status (`USED` / `UNUSED`) persists; buyer search filters orders. | ☐ |
| 4.6 | **Users, Sales & Support** (`usermanagement.php`, `viewuser.php`, `sales.php`, `supportmessages.php`) | User list, user profile edit/status toggle, sales charts/totals by date range, and support message replies/status updates all save cleanly without errors. | ☐ |

---

## 5. Responsive (`375px` / `1440px`), Accessibility & Motion Checks

Check in Chrome/Firefox DevTools Device Toolbar (`375×812` mobile & `1440×900` desktop):

- [ ] **No horizontal page overflow at `375px`** on `homelogin.php`, `event.php`, `eventdetails.php`, `seatselection.php`, `payment.php`, `contact.php`, `faqs.php`, `privacy.php`, and all `admin/*.php` pages.
- [ ] **Seatmap usability on `375px`:** Navbar wraps cleanly without clipping; legend items wrap cleanly and act as tap targets; map scrolls inside `.map-scroll` without pushing the page wide.
- [ ] **Checkout on `375px`:** `.pay-tiles` and `.card-row` stack vertically into single columns; long email addresses in `.customer-preview` wrap without breaking card bounds.
- [ ] **Admin mobile drawer (`<= 850px`, `<= 992px` on `manage_attendees.php`):** Sidebar collapses cleanly off-canvas (no `75px` icon rail), opens via hamburger button (`#sidebarToggle`), closes via dark overlay click or `Escape`, and tables scroll inside horizontal wrappers (`manage_attendees.php`, `usermanagement.php`, `eventmanagement.php`, `sales.php`, `view_ticket_buyers.php`).
- [ ] **Touch & Input ergonomics:** Buttons/links/arrows feel comfortably tappable (`>= 44px`), and focusing search/form inputs on mobile Safari/Chrome does **not** trigger unintended auto-zoom (`font-size >= 16px`).
- [ ] **Typography & numbers:** No `'Fredoka'` font remains; prices, KPI cards, and table figures align cleanly (`tabular-nums`).
- [ ] **Reduced motion:** Enabling Emulate CSS media feature `prefers-reduced-motion: reduce` in DevTools immediately removes slide/hover/drawer animations without breaking functionality.

---

## 6. Sign-Off

| Check Area | Local XAMPP | Alwaysdata Production | Notes / Bugs Found |
| :--- | :---: | :---: | :--- |
| Apache `.htaccess` & Config Security | ☐ N/A (`php -S`) | ☐ Pass / ☐ Fail | |
| Public Discovery & Static Pages | ☐ Pass / ☐ Fail | ☐ Pass / ☐ Fail | |
| Auth, SMTP Verification & Profile | ☐ Pass / ☐ Fail | ☐ Pass / ☐ Fail | |
| Seatmaps, Checkout & E-Tickets | ☐ Pass / ☐ Fail | ☐ Pass / ☐ Fail | |
| Admin Portal & Guards | ☐ Pass / ☐ Fail | ☐ Pass / ☐ Fail | |
| Mobile (`375px`) & A11y / Motion | ☐ Pass / ☐ Fail | ☐ Pass / ☐ Fail | |
