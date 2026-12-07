# ANTICKETS UI, Accessibility & Motion QA Report

**Audit Date:** 2026-12-07  
**Branch:** `feat/deploy-restructure`  
**Standards Applied:** `break-ui`, `fix-layout-shift`, `emil-design-eng`, `animation-performance`, `improve-animations`, `design-taste-frontend` (`taste-skill`), `design-motion-principles`  
**Scope:** `homelogin.php`, `event.php`, `eventdetails.php`, `seatselection.php`, `includes/seatselection_concert.php`, `includes/seatselection_sports.php`, `payment.php`, `about.php`, `contact.php`, `faqs.php`, `privacy.php`, and `admin/*.php`

> **Constraint Note:** Every snippet below is pure CSS/HTML/ARIA and preserves all existing PHP logic, CSRF tokens, and form field `name` attributes. Findings were verified directly from source CSS/HTML (`375px` mobile and `1440px` desktop widths inferred from CSS rules and breakpoints).

---

## Executive Overview (Design Engineering Before / After)

| Before | After | Why |
| --- | --- | --- |
| `transition: .2s` / `transition: 0.2s` across 30+ selectors | `transition: transform 180ms cubic-bezier(0.23, 1, 0.32, 1), background-color 180ms ease` | Avoid implicit `transition: all`; list composite/color properties and use responsive `ease-out` |
| `.carousel-dot.active { width: 25px; }` (`homelogin.php:824`) | `.carousel-dot.active { transform: scaleX(2.4); }` or fixed container | Animating `width` triggers layout recalculation; `transform` stays on the compositor |
| Missing `prefers-reduced-motion` on 23 of 24 audited pages | Shared `@media (prefers-reduced-motion: reduce)` rule on every page | Required accessibility gate for vestibular safety across all pages |
| `.pill-input` / `.form-control` / `.nav-search input` at `12px–13px` | `font-size: 16px` on `<input>` / `<select>` / `<textarea>` at `@media (max-width: 850px)` | Inputs under `16px` trigger forced auto-zoom on iOS Safari at `375px` |
| Missing `tabular-nums` on all `₱` prices and KPI stats | `font-variant-numeric: tabular-nums;` on `.stat-info h2`, prices, tables | Prevents horizontal digit jitter and aligns multi-row currency/KPI columns |
| `admin/admindashboard.php` 6-col grid (`3` span-2 + `2` span-3 cards) | Balanced 4-col (`repeat(4, minmax(0, 1fr))`) or uniform 3-col grid | Eliminates uneven `3+2` card weights and oversized `65px` icon circles |
| `includes/seatselection_*.php` `<img>` without dimensions + `26px` SVG tap zones | Explicit `aspect-ratio` on `.map-wrap` + `width`/`height` + legend-linked tap fallback | Prevents CLS jump over `position: absolute` SVG and fixes sub-`44px` mobile taps |

---

## 1. Layout & Layout Shift (`break-ui`, `fix-layout-shift`)

### 1.1 Seat Selection Mobile Overflow, Clipped Nav & Sub-44px Touch Targets
- **Files & Selectors:**
  - `includes/seatselection_concert.php`: `.navbar` (`305`), `.legend-item` (`216–227`), `.map-wrap` (`231–233`), `.seat-block` (`235, 340–346`), `.booking-bar` (`240–252, 297–300`), `.search-box` (`310`)
  - `includes/seatselection_sports.php`: `.navbar` (`305`), `.legend-item` (`215–226`), `.map-wrap` (`230–232`), `.seat-block` (`235`), `.booking-bar` (`240–252, 297–300`), `.search-box` (`310`)
- **What Breaks at `375px` & Cold Load:**
  1. **Navbar horizontal overflow:** Neither `seatselection_concert.php` nor `seatselection_sports.php` has a mobile navbar breakpoint (`@media (max-width: 950px)` only touches `.select-area` and `.booking-bar`). At `375px`, `.nav-right` (logo + `HOME` + `EVENTS` + `235px` `.search-box` + `.nav-user-btn`) exceeds `375px` and clips/scrolls horizontally.
  2. **Legend clipping:** `.legend-item { white-space: nowrap; }` (`line 220`) overflows on `375px` when a tier has a long name like `VIP Floor Standing — ₱18,000`.
  3. **Map CLS jump (`Mis-tap` / `Jump`):** `.map-wrap img` has no `width`/`height` attributes and `.map-wrap` has no `aspect-ratio`, so `.map-wrap` collapses to `0px` height before the PNG loads and shifts `.booking-bar` down ~280px–420px.
  4. **Unusable SVG tap zones on `375px`:** Small blocks like `VIP Floor Standing` (`width="26" height="40"` inside a `645px` viewBox) scale down to **~12px × 19px** on a `375px` phone, well below the `44px` minimum tap target.
  5. **Uneven 2+2+1 mobile `.booking-bar`:** `grid-template-columns: 1fr 1fr` leaves the 5th child (`.btn-proceed`) orphaned in column 1 at `50%` width.
- **Ready-to-Apply Fix (`includes/seatselection_concert.php` & `includes/seatselection_sports.php`):**
  ```css
  /* Reserve map height before PNG loads (use 645 / 515 for concert, 498 / 395 for sports) */
  .map-wrap {
      position: relative;
      width: 100%;
      max-width: 650px;
      margin: 0 auto;
      aspect-ratio: 645 / 515; /* 498 / 395 in seatselection_sports.php */
      background: #E8EFF6;
      border-radius: 10px;
      overflow: hidden;
  }
  .map-wrap img { width: 100%; height: 100%; object-fit: contain; display: block; }

  .legend-item {
      white-space: normal;
      min-width: 0;
      overflow-wrap: anywhere;
      min-height: 44px;
      cursor: pointer; /* Allow tapping legend rows on mobile as accessible fallback */
  }

  @media (max-width: 850px) {
      .navbar { height: auto; padding: 12px 16px; }
      .nav-right { flex-wrap: wrap; gap: 10px; width: 100%; justify-content: space-between; }
      .search-box { width: 100%; order: 4; font-size: 16px; }
  }

  @media (max-width: 600px) {
      .select-area { padding: 16px; gap: 18px; }
      .booking-bar { grid-template-columns: 1fr 1fr; padding: 18px 16px; }
      .booking-bar > div:last-child { grid-column: 1 / -1; }
  }
  ```

---

### 1.2 Checkout Page (`payment.php`) Mobile Grid Crowding & Navbar Wrapping
- **File & Selectors:** `payment.php` — `.navbar-inner` (`883–903`), `.pay-tiles` (`545–550`), `.card-row` (`597–601`), `.ticket-meta-grid`, `.customer-preview div` (`735–738`), `<img id="qrPayImage">` (`1045`), `.mini-cover img` (`1079`)
- **What Breaks:**
  1. At `375px`, `.pay-tiles { grid-template-columns: repeat(3, 1fr); }` squeezes 3 payment tiles into ~100px each, wrapping `"Debit Card"` / `"QR Payment"` awkwardly.
  2. `.card-row { grid-template-columns: 1fr 1fr; }` cramps `Expiration` + `CVV` on `375px`.
  3. `.customer-preview strong` has no `overflow-wrap: anywhere` or `min-width: 0`, so a long email like `bartholomew.fitzgerald@northwind-industries-holdings.example.com` breaks out of `.ticket-card`.
  4. `.navbar-inner` keeps `.logo`, `HOME`, `EVENTS`, and `.login-btn` on a single row at `375px` (`min-height: 68px`), causing crowding or horizontal scroll.
- **Ready-to-Apply Fix (`payment.php` inside `@media (max-width: 600px)` + `.customer-preview`):**
  ```css
  .customer-preview div { gap: 12px; align-items: flex-start; }
  .customer-preview strong { min-width: 0; overflow-wrap: anywhere; text-align: right; }
  .mini-cover { width: 64px; height: 64px; flex-shrink: 0; }
  .mini-cover img { width: 100%; height: 100%; object-fit: cover; }

  @media (max-width: 600px) {
      .navbar-inner { flex-wrap: wrap; padding: 10px 16px; }
      .pay-tiles { grid-template-columns: 1fr; }
      .pay-tile { flex-direction: row; justify-content: flex-start; min-height: 48px; padding: 12px 16px; }
      .card-row { grid-template-columns: 1fr; }
  }
  ```

---

### 1.3 Admin 75px Mobile Sidebar Rail & Overflowing Tables / Popovers (`admin/*.php`)
- **Files & Selectors:**
  - `admin/admindashboard.php` (`891–958`), `admin/adminaccount.php` (`865–905`), `admin/create_event.php` (`1350–1390`), `admin/edit_event.php` (`660–675`), `admin/eventmanagement.php` (`1080–1120`), `admin/sales.php` (`872–912`), `admin/ticketinventory.php` (`505–516`), `admin/usermanagement.php` (`744–785`), `admin/viewuser.php` (`1368–1408`), `admin/view_ticket_buyers.php` (`702–742`)
  - `admin/manage_attendees.php` (`92–145, 232`)
- **What Breaks at `375px`:**
  1. **75px permanent rail:** 10 of 12 admin UI pages keep `.sidebar { width: 75px; }` and `.main { margin-left: 75px; }` on `375px` phones, leaving only `300px` for the entire admin page (`260px` after padding). Only `admin/supportmessages.php` (`166–171`) properly slides the sidebar off-canvas (`transform: translateX(-100%)`, `.main { margin-left: 0; }`).
  2. **Clipped notification popover:** `admin/admindashboard.php:951–954` sets `.notification-menu { width: 290px; right: -65px; }`, which clips beyond the viewport at `375px`.
  3. **Missing table scroll wrapper & stacked sidebar (`admin/manage_attendees.php:93, 141, 232`):** `<table class="attendees-table">` has `min-width: 760px` (`line 144`) with **no `.table-wrapper` (`overflow-x: auto`)**, causing `.main-workspace` to expand/clip rounded row borders; meanwhile `.sidebar { width: 100%; }` pushes the entire attendee list below a full-height nav stack on mobile.
  4. **`admin/usermanagement.php:823` breaks mobile table scrolling:** `@media (max-width: 600px)` sets `.table-wrapper { overflow: visible; }` while the table has `min-width`, causing horizontal page overflow on `375px`.
  5. **Missing `min-width: 0` on card text containers:** Long user emails/titles in `admin/viewuser.php`, `admin/usermanagement.php`, `admin/eventmanagement.php`, and `admin/admindashboard.php` lack `min-width: 0; overflow-wrap: anywhere;` inside flex/grid items.
- **Ready-to-Apply Fix (`admin/manage_attendees.php` + shared admin mobile pattern):**
  ```html
  <!-- admin/manage_attendees.php: wrap <table class="attendees-table"> -->
  <div class="table-wrapper" style="width:100%; overflow-x:auto; -webkit-overflow-scrolling:touch;">
      <table class="attendees-table" id="attendeesTable">...</table>
  </div>
  ```
  ```css
  /* admin/admindashboard.php & sibling admin pages (align with admin/supportmessages.php) */
  @media (max-width: 850px) {
      .sidebar { width: 250px; transform: translateX(-100%); z-index: 300; }
      .sidebar.open { transform: translateX(0); }
      .main { margin-left: 0; }
  }
  @media (max-width: 600px) {
      .notification-menu { width: min(320px, calc(100vw - 24px)); right: -12px; }
      .table-wrapper { width: 100%; overflow-x: auto !important; -webkit-overflow-scrolling: touch; }
  }
  ```

---

### 1.4 Missing Image Dimensions & Aspect Ratios (`CLS` Prevention)
- **Files & Selectors:**
  - `homelogin.php`: `.logo img` (`1408`), `.featured-image img` (`751–757`), `.event-image img` (`892–898`)
  - `event.php`: `.logo img` (`1028`), `.event-image img` (`1403`)
  - `eventdetails.php`: `.banner-image img` (`981`), `.map-container img` (`1046–1048`)
  - `includes/seatselection_concert.php` (`306, 339`) & `includes/seatselection_sports.php` (`306, 339`)
  - `about.php` (`327, 416`), `contact.php` (`447, 559`), `faqs.php` (`281, 365`), `privacy.php` (`270, 374`)
  - `admin/*.php` sidebar logos (`antickets_logo.png`) & `admin/eventmanagement.php:1674` thumbnails
- **Cause:** `<img>` tags lack explicit HTML `width` and `height` attributes (or CSS `aspect-ratio` on containers like `.map-container` and `.map-wrap`). On slow connections, browsers allocate `0×0` until image headers arrive.
- **Ready-to-Apply Fix:** Add intrinsic `width` and `height` attributes matching the source images (e.g., `width="140" height="44"` on navbar logos, `width="645" height="515"` / `width="498" height="395"` on seating maps, `width="400" height="210"` on event cards) and set `aspect-ratio` on `.map-container` (`eventdetails.php`) and `.map-wrap` (`seatselection_*.php`).

---

## 2. Unslop & Accessibility (`taste-skill`, `emil-design-eng`)

### 2.1 Typography Mixing (`Lora` + `DM Sans` + `Fredoka`) & Missing `tabular-nums`
- **Files & Selectors:**
  - `Lora` serif headings mixed with `DM Sans` UI across `homelogin.php`, `event.php`, `eventdetails.php`, `payment.php`, `about.php`, `contact.php`, `faqs.php`, `privacy.php`, and `admin/*.php` (especially numeric KPI `.stat-info h2` in `admin/admindashboard.php:743` and `admin/ticketinventory.php:428`).
  - **Third outlier font (`Fredoka`):** `includes/seatselection_concert.php:71`, `includes/seatselection_sports.php:70`, and `admin/manage_attendees.php:65, 99, 121, 132` load `'Fredoka'` (plus `#2c5a73` / `#fff3dc` mismatched palette in `manage_attendees.php`), breaking visual system cohesion.
  - **Missing `tabular-nums`:** Zero occurrences across the entire codebase on prices (`₱`), quantities, order IDs, KPI totals, and table columns.
- **Ready-to-Apply Fix:**
  ```css
  /* Standardize on DM Sans across UI controls/KPIs (retire Fredoka in seatselection & manage_attendees) */
  .stat-info h2,
  .bar-value,
  .price-item span,
  .total-summary strong,
  .orders-table td,
  .inventory-table td,
  .attendees-table td,
  .event-price {
      font-family: "DM Sans", sans-serif;
      font-variant-numeric: tabular-nums;
  }
  ```

---

### 2.2 Uneven `3+2` Admin Grid, Oversized Icon Badges & Heavy Shadows
- **Files & Selectors:**
  - `admin/admindashboard.php`: `.stats-grid` (`671–676`: `repeat(6, 1fr)` with 3 `.stat-card` `span 2` + 2 `.stat-card.wide` `span 3`), `.stat-icon` (`695–704`: `65px × 65px`), `.dropdown-menu` (`409`: `0 12px 35px rgba(58,31,22,0.15)`)
  - `admin/ticketinventory.php`: `.stat-icon` (`412–421`: `54px × 54px`)
  - `payment.php`: `.verify-modal-card` (`802`: `0 24px 60px rgba(16, 42, 67, .28)`)
  - `homelogin.php`: `.event-card:hover` (`882`: `0 15px 35px rgba(17,30,58,.09)`), `.hero-intro::before` (`466–475`: `340px` legacy red ring)
- **Issues:**
  - The 3+2 asymmetric dashboard row makes the bottom 2 KPI cards 50% wider than the top 3 for identical data density.
  - `65px` circular icons and `24px–60px` blur shadows feel bloated and template-heavy; subtle `1px solid var(--border)` borders with compact `42px–44px` square-rounded (`10px`) icon containers read cleaner.
  - Pill buttons/badges (`border-radius: 25px` on `.view-orders-btn` in `admindashboard.php:796`, `border-radius: 20px` on `.status` / `.status-badge` in `ticketinventory.php:478`, `border-radius: 999px` in `supportmessages.php:147`) can be tightened to consistent `8px` (`buttons`) / `6px` (`status tags`) tokens.
- **Ready-to-Apply Fix (`admin/admindashboard.php`):**
  ```css
  .stats-grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
      gap: 16px;
  }
  .stat-card,
  .stat-card.wide { grid-column: auto; min-height: 112px; padding: 20px; }
  .stat-icon { width: 44px; height: 44px; min-width: 44px; border-radius: 10px; font-size: 18px; }
  .view-orders-btn { border-radius: 8px; }
  .status { border-radius: 6px; }
  ```

---

### 2.3 Wide / Centered Walls of Text (`homelogin.php`, `faqs.php`, `privacy.php`)
- **Files & Selectors:**
  - `homelogin.php:477–524` (`.hero-intro-inner` centered `h1` + `p`)
  - `faqs.php:150–159` (`.main-container { max-width: 1000px; }` -> ~900px wide FAQ answer lines)
  - `privacy.php:150–172, 256` (`.main-container { max-width: 1000px; }` and `.policy-card { padding: 36px 36px 36px 88px; }` with `position: absolute` `.card-icon` squeezing mobile text)
- **Ready-to-Apply Fix:**
  ```css
  /* faqs.php & privacy.php: comfortable 65ch–72ch reading width + inline mobile icon */
  .main-container { max-width: 820px; }
  .faq-answer,
  .card-text,
  .policy-list { max-width: 68ch; }

  @media (max-width: 768px) {
      .policy-card { padding: 22px 20px; }
      .card-icon { position: static; margin-bottom: 4px; }
  }
  ```

---

### 2.4 Tap Targets Under `44px`, Inputs Under `16px` (iOS Auto-Zoom), & Missing Labels
| Page | Selector / Line | Issue | Concrete Fix |
| --- | --- | --- | --- |
| `homelogin.php`, `event.php`, `eventdetails.php` | `.nav-search` (`41px` height), `.nav-search input` (`12px` font), `.mobile-menu-btn` (`42px`) | Search input `< 16px` zooms iOS; tap targets `< 44px` | `min-height: 44px` on `.nav-search` & `.mobile-menu-btn`; `font-size: 16px` on `.nav-search input` at `@media (max-width: 850px)` |
| `homelogin.php` | `.carousel-dot` (`815`: `8px × 8px`), `.carousel-arrow` (`835`: `41px × 41px`) | Dots and arrows below `44px` touch minimum | `.carousel-arrow { width: 44px; height: 44px; }` and wrap `.carousel-dot` hit area with `padding: 18px 4px; background-clip: content-box;` |
| `event.php` | `.pill-btn` (`561`: `padding: 8px 18px; font-size: 12px` -> ~32px tall) | Category filter buttons under `44px` height | Set `min-height: 44px; padding: 10px 18px;` |
| `includes/seatselection_*.php` | `.search-box` (`310`), `.back-btn` (`175`: `42px`), `<rect class="seat-block">` (`340`) | Search box lacks `<label>`/`aria-label`, `12px` font; `.back-btn` `< 44px`; SVG `<rect>` lacks `role="button"`, `tabindex="0"`, `aria-label` | Add `aria-label="Search events"`, `font-size: 16px` on mobile, `.back-btn { width: 44px; height: 44px; }`, and add `tabindex="0" role="button" aria-label="..."` + `keydown` (`Enter`/` `) in JS |
| `payment.php` | `.pill-input` (`534`: `13px`), Contact inputs (`895–897`), `.back-btn` (`462`: `40px`) | `13px` inputs trigger iOS zoom; `fullname`, `email`, `phone` lack `<label>` / `aria-label`; `.back-btn` `< 44px` | Set `font-size: 16px` on `.pill-input` on `@media (max-width: 850px)`, add visible `<label for="...">` or `aria-label` on `fullname`/`email`/`phone`, and `.back-btn { width: 44px; height: 44px; }` |
| `about.php`, `contact.php`, `faqs.php`, `privacy.php` | `.back-btn` (`40px × 40px`), `contact.php` `.form-control` (`349`: `13px`) | Back buttons `< 44px`; contact inputs `< 16px` | `.back-btn { width: 44px; height: 44px; }`; `@media (max-width: 850px) { .form-control { font-size: 16px; } }` |
| `admin/admin_topbar.php` | `.notification` (`43`: `42px × 42px`), `.topbar-admin` (`56`) | Notification button slightly under `44px` | Set `width: 44px; height: 44px;` |
| `admin/manage_attendees.php` | `.search-input` (`225`), `.nav-bell` (`153`: `40px`), `.status-pill` (`132`: `padding: 3px 12px`) | Search input lacks `<label>`/`aria-label`; bell button lacks `aria-label` and `< 44px`; status pill `< 44px` tall | Add `aria-label="Search attendees"` & `aria-label="Notifications"`, `.nav-bell { min-width: 44px; min-height: 44px; }`, `.status-pill { min-height: 44px; padding: 8px 16px; }` |
| `admin/supportmessages.php` | `<select name="new_status">` (`273`), `<textarea name="reply">` (`258`), `.reply-box textarea` (`161`: `13px`) | Controls lack `<label>`/`aria-label`; `13px` textarea zooms iOS | Add `aria-label="Message status"` and `aria-label="Reply to user"`; set `font-size: 16px` on mobile |
| `admin/eventmanagement.php`, `admin/ticketinventory.php`, `admin/usermanagement.php`, `admin/sales.php` | Filter `<select>` / `<input>` (`13px` font, missing `aria-label` on `ticketinventory.php` event select / `usermanagement.php` search / `sales.php` date filters) | Missing programmatic labels; `< 16px` inputs zoom iOS on mobile | Add `<label for="...">` or `aria-label` on every filter control and `font-size: 16px` inside `@media (max-width: 850px)` |

---

## 3. Motion & Animation Performance (`animation-performance`, `improve-animations`, `design-motion-principles`)

### 3.1 Missing `prefers-reduced-motion` Across 23 of 24 Pages
- **Observation:** Only `homelogin.php:1383–1391` defines `@media (prefers-reduced-motion: reduce)`. Every other audited file (`event.php`, `eventdetails.php`, `includes/seatselection_concert.php`, `includes/seatselection_sports.php`, `payment.php`, `about.php`, `contact.php`, `faqs.php`, `privacy.php`, and all `admin/*.php`) omits reduced-motion handling.
- **Ready-to-Apply Fix (add inside `<style>` of every page or a shared `includes/ui_base.css`):**
  ```css
  @media (prefers-reduced-motion: reduce) {
      *,
      *::before,
      *::after {
          scroll-behavior: auto !important;
          transition-duration: 0.01ms !important;
          animation-duration: 0.01ms !important;
          animation-iteration-count: 1 !important;
      }
  }
  ```

---

### 3.2 Implicit `transition: all`, Layout-Thrashing `width`, Paint-Heavy Shadows & Sluggish Durations
| File & Line | Selector | Current CSS | Problem | Ready-to-Apply Fix |
| --- | --- | --- | --- | --- |
| `homelogin.php:820–824` | `.carousel-dot`, `.carousel-dot.active` | `transition: .2s;` + `width: 25px;` | Animating `width` triggers layout recalculation; `.2s` implies `transition: all` | `transition: transform 180ms cubic-bezier(0.23, 1, 0.32, 1), background-color 180ms ease;` and `.carousel-dot.active { transform: scaleX(2.4); }` |
| `homelogin.php:756, 897` & `event.php:658` | `.featured-image img`, `.event-image img` | `transition: transform .5s;` / `transition: transform .4s;` | `400ms–500ms` with weak default `ease` feels sluggish on card hover | `transition: transform 240ms cubic-bezier(0.23, 1, 0.32, 1);` |
| `homelogin.php:875` & `event.php:636` | `.event-card` | `transition: transform .25s, box-shadow .25s;` | Animating `box-shadow` repaints the card layer every frame | `transition: transform 200ms cubic-bezier(0.23, 1, 0.32, 1);` (keep static shadow or opacity pseudo-layer) |
| `homelogin.php:434, 734, 844, 1176` & `event.php:436, 570, 943` & `eventdetails.php:420, 788` | `.login-btn`, `.primary-btn`, `.carousel-arrow`, `.pill-btn`, `.footer-link` | `transition: .2s;` (implicit `all`) + no `:active` press | `all` risks animating unintended layout props; buttons lack tactile press state | `transition: transform 160ms cubic-bezier(0.23, 1, 0.32, 1), background-color 160ms ease;` + `:active { transform: scale(0.97); }` |
| `includes/seatselection_*.php:187, 292` | `.back-btn`, `.btn-proceed` | `transition: .2s;` / `transition: background 0.2s;` + no `:active` | Implicit `all` on `.back-btn`; no press feedback on CTA | `transition: transform 160ms cubic-bezier(0.23, 1, 0.32, 1), background-color 160ms ease;` + `.btn-proceed:active { transform: scale(0.97); }` |
| `payment.php:566, 628, 757` | `.pay-tile`, `.btn-pay`, `.download-box` | `transition: .2s;` (implicit `all`) + `box-shadow` on `.pay-tile.selected` | Implicit `all` transitions layout/borders unpredictably | `transition: transform 160ms cubic-bezier(0.23, 1, 0.32, 1), border-color 160ms ease, background-color 160ms ease;` + `.btn-pay:active { transform: scale(0.97); }` |
| `admin/admin_topbar.php:44, 57, 81, 96, 126` & `admin/*.php` | `.notification`, `.topbar-admin`, `.sidebar-menu a`, `.view-orders-btn`, `.status-badge` | `transition: 0.2s;` / `transition: .2s;` (implicit `all`) | High-frequency admin navigation & topbar buttons use `all` | Replace `transition: 0.2s` / `.2s` with `transition: background-color 150ms ease, color 150ms ease, transform 150ms cubic-bezier(0.23, 1, 0.32, 1);` |
| `admin/supportmessages.php:113` | `.sidebar` | `transition: transform .25s ease;` | Built-in `ease` on off-canvas drawer feels less snappy than drawer curve | `transition: transform 240ms cubic-bezier(0.32, 0.72, 0, 1);` |

---

## Prioritized Fix Checklist (Ready to Execute)

1. **Mobile Usability & Overflow (P0):**
   - Add responsive navbar, legend wrapping, `aspect-ratio`, `booking-bar` full-width button row, `16px` inputs, and keyboard/ARIA attributes on `includes/seatselection_concert.php` and `includes/seatselection_sports.php`.
   - Stack `.pay-tiles`, `.card-row`, and `.navbar-inner` at `<= 600px` in `payment.php` and add `<label>`/`aria-label` + `16px` mobile inputs.
   - Wrap `.attendees-table` in `.table-wrapper` (`overflow-x: auto`) in `admin/manage_attendees.php`, remove `.table-wrapper { overflow: visible; }` in `admin/usermanagement.php:823`, and replace the `75px` mobile sidebar rail across `admin/*.php` with the off-canvas drawer pattern from `admin/supportmessages.php`.
2. **CLS & Numeric/Font Cohesion (P1):**
   - Add explicit `width`/`height` attributes to all `<img>` tags and `font-variant-numeric: tabular-nums;` to prices, KPIs, and tables.
   - Replace `admin/admindashboard.php` `3+2` 6-col KPI grid with `repeat(auto-fit, minmax(220px, 1fr))`, shrink `65px`/`54px` icon circles to `44px` rounded tiles, and retire `Fredoka` in `seatselection_*.php` and `admin/manage_attendees.php`.
   - Cap `faqs.php` and `privacy.php` prose at `68ch` and un-pin `.card-icon` on mobile.
3. **Motion & Accessibility Polish (P2):**
   - Replace all implicit `transition: .2s` / `0.2s` with explicit composite/color properties (`150ms–200ms cubic-bezier(0.23, 1, 0.32, 1)`), swap `.carousel-dot.active` `width` transition to `scaleX()`, add `:active { transform: scale(0.97); }` on primary buttons, and add `@media (prefers-reduced-motion: reduce)` across all pages.
