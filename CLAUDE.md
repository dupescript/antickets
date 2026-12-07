# ANTICKETS Project Guide

**Event ticketing & management platform.** Users browse/filter events, create tickets, manage profiles. Admins manage events and attendees. Email notifications via PHPMailer.

## Stack

- **Backend:** PHP (procedural), MySQL (`user` database)
- **Server:** XAMPP localhost
- **Email:** PHPMailer (SMTP)
- **Database:** `user` (localhost, root, no password)

## Architecture

```
├── config.php             → DB connection (used by some files)
├── homelogin.php          → Logged-in home; fetch events
├── homenotloggedin.php    → Public landing
├── event.php              → Browse events with category filter
├── eventmanagement.php    → User's event management
├── admindashboard.php     → Admin: event/attendee/user management
├── create_event.php       → Create event form submission
├── edit_event.php         → Edit event
├── delete_event.php       → Delete event
├── create.php             → Generic create handler
├── manage_attendees.php   → Admin attendee tracking
├── usermanagement.php     → Admin user controls
├── login.php              → Auth handler
├── account.php            → User profile/registration
├── profile.php            → User profile page
├── logout.php             → Session destroy
├── forgot.php             → Password reset flow
├── reset_password.php     → Password reset handler
├── form.php               → Generic form handler
└── PHPMailer/             → Email library
    └── src/ + language/
```

## Database

Table structure inferred from queries: `events`, `users` (with username), possibly `attendees`, `categories`.

## Key Notes

- **Config duplicated:** `config.php` and inline connections in multiple files. Consolidate to `config.php` only if touching DB layer.
- **Credentials in code:** DB username/password hardcoded. Move to environment variables if security tightens.
- **Sessions:** Used for auth (`$_SESSION['username']`). Check session handling in login/logout paths.
- **Email:** PHPMailer included but config not visible. Check admindashboard.php or create_event.php for SMTP setup.
- **File uploads:** `uploads/` folder stores images (admin profile photos, event images by timestamp).
- **No git:** Not a git repo; changes here are file-only.

## Development Workflow

1. **Edit files directly** in `C:\xampp\htdocs\PROJECT\`
2. **Test in browser** via `http://localhost/PROJECT/`
3. **DB changes:** Use phpMyAdmin or MySQL CLI against `user` database
4. **Email testing:** Verify PHPMailer config matches your SMTP settings

## When Refactoring

- Preserve existing patterns (procedural PHP, inline queries)
- Don't abstract unless fixing a bug or consolidating config duplication
- Keep upload directory structure as-is
- Test all auth flows after changes

---

**Last reviewed:** 2026-10-18
