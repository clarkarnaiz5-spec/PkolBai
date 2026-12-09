# Pickleball Court Scheduling System

A PHP + MySQL (PDO) web app for booking pickleball courts and joining Open Play tournaments.
Runs on XAMPP. Three roles: **Main Admin**, **Court Admin** (court owner – can own several venues) and **Player**.

---

## 1. Folder structure

```text
pickleball/
├── index.php, login.php, logout.php, register.php   Public pages
├── config.php            Database login, system settings, loads includes/
│
├── admin/                Main Admin pages
├── court_admin/          Court Admin pages (My Courts + the pages of the court being managed)
├── user/                 Player pages
│
├── includes/             Shared PHP code (not reachable from the browser)
│   ├── helpers.php         Output, database shortcuts, login and role checks, validation
│   ├── ui.php              Icons, logo, sidebar, popups, action menus, footer, alerts
│   ├── layout.php          Page frame for logged-in pages: sidebar + top bar (page_start / page_end)
│   ├── forms.php           Form checks and markup: venue forms, Add / Edit Court popup, hours, courts table
│   ├── venues.php          Venues and owners: ownership checks, add / edit / publish, courts, suspension
│   ├── schedule.php        Opening hours, overnight times, Day/Night pricing
│   ├── booking.php         Reservation rules and double-booking checks
│   ├── payments.php        GCash / cash payment details and screenshots
│   ├── court_media.php     Court logo and cover photo uploads
│   ├── tournaments.php     Open Play tournaments and registrations
│   └── player_events.php   Open Play events created by players
│
├── assets/
│   ├── css/style.css     All styles
│   ├── js/app.js         All scripts
│   └── img/              Logo, favicon, default court images
│
├── uploads/
│   ├── courts/           Court logos and cover photos (public)
│   └── payments/         GCash screenshots (private)
│
└── database/
    ├── schema.sql        All tables (new install)
    ├── seed.sql          First Main Admin account (new install)
    └── migrations/       Updates for an existing database, run in number order
```

---

## 2. Install (new computer, empty database)

1. Copy the `pickleball` folder to `C:\xampp\htdocs\pickleball`.
2. Start **Apache** and **MySQL** in the XAMPP Control Panel.
3. Open `http://localhost/phpmyadmin` → **Import**:
   1. `database/schema.sql`
   2. `database/seed.sql`
4. If your MySQL login is not `root` with no password, edit the top of `config.php`.
5. Open `http://localhost/pickleball/` and log in as **admin@pickle.test / Admin@123**.
   This is a demo password. There is no change-password page for the Main Admin yet,
   so replace it before the system is used for real.

---

## 3. Update an existing database

Use this when you already have a `pickleball` database with data you want to keep.
**Never import `schema.sql` into an existing database.**

1. **Back up first:** phpMyAdmin → select `pickleball` → **Export** → **Go**. Keep the `.sql` file.
2. phpMyAdmin → select `pickleball` → **Import**, in this order:
   1. `database/migrations/001_hours_and_images.sql`
   2. `database/migrations/002_open_play_and_gcash.sql`
   3. `database/migrations/003_player_open_play.sql`
   4. `database/migrations/004_multiple_courts_per_owner.sql` – one Court Admin can own many venues
      (copies every existing Court Admin → venue link into `venues.owner_id`; nothing else changes)

Import only the ones you have not imported before. Each file checks what already exists, so importing one twice by mistake does no harm.
If your database is already up to date, they change nothing.

**Restore a backup:** phpMyAdmin → select `pickleball` → **Operations** → *Drop the database*,
then create an empty `pickleball` database and **Import** your backup file.

---

## 4. Roles and pages

| Role | Starts at | Menu |
|---|---|---|
| Main Admin | `admin/dashboard.php` | Dashboard, Users, Courts, Reservations, Settings |
| Court Admin | `court_admin/dashboard.php` | Dashboard, My Courts, and for the court being managed: Court Settings, Reservations, Open Play |
| Player | `user/find_court.php` | Find Court, Open Play, My Open Play, My Reservations |

* Players sign up at `register.php`. Only the Main Admin creates Court Admin accounts
  (Courts → *Add Pickleball Court* → Owner: new or existing Court Admin).
* **Multiple courts per owner.** A Court Admin adds more venues on **My Courts → Add New Court** (no new account
  needed). Each venue has its own name, address, courts, photos, day/night rates, opening hours, GCash,
  publication status, monthly system fee and suspension. The sidebar switcher (or *Manage Court*) chooses which
  venue the Dashboard, Court Settings, Reservations and Open Play pages show.
* Every protected page starts with `require_role()` / `require_court_admin()` / `require_court_owner()`.
  Opening another role's page sends you back to your own.
* A venue id from the URL (`?venue=`) or a form is used only if `venues.owner_id` is the logged-in account.
  Another owner's id is refused with "Access denied" and nothing is shown or changed.

---

## 5. Database

| Table | Holds |
|---|---|
| `venues` | A pickleball venue: `owner_id` (its Court Admin), name, location, prices, opening hours, logo/cover, GCash details, `status` (available = Published / unavailable = Unpublished), `system_status` (active / suspended) |
| `users` | All accounts. `role` = admin / court_admin / user |
| `courts` | The individual courts of a venue (Court 1, Court 2 …) |
| `reservations` | A player's booking of one court, including the player's payment |
| `tournaments` | Open Play events: created by the Court Admin (`organizer_id` empty) or by a player (`organizer_id` = the player, `reservation_id` = their court booking) |
| `tournament_courts` | Which courts a tournament uses |
| `tournament_registrations` | One row per player per tournament, including payment |
| `venue_payments` | The venue's monthly system fee to the Main Admin |
| `settings` | Main Admin settings (Main Admin GCash for the monthly fee) |

**Relationships**

```text
venues ─┬─< courts ─┬─< reservations >── users (player)
        │           ├─< tournament_courts >── tournaments
        │           └─< tournament_registrations >── users (player)
        ├─< tournaments ─< tournament_registrations
        │       ├── users (player organizer, optional)
        │       └── reservations (court booking of a player event)
        ├─< venue_payments
        └── users (owner = Court Admin; one owner has many venues)
```

Player payments (`reservations`, `tournament_registrations`) and the venue's monthly fee
(`venue_payments`) are kept separate.

---

## 6. Main rules

* **Hours and pricing** – each venue sets its own opening/closing time (it may close after midnight
  or be open 24 hours). Day price runs 6:00 AM – 6:00 PM, night price every other hour. A booking
  that crosses both is priced hour by hour.
* **Overnight bookings** – `start_at` / `end_at` store the real date-times
  (e.g. Oct 20 11:00 PM → Oct 21 4:00 AM). Overlaps are checked on these inside a locked transaction.
* **No double booking** – checked per court. Courts used by a scheduled tournament cannot be booked.
* **Published / Unpublished** – players only see venues that are Published and not suspended (Find Court,
  Open Play, homepage). A new venue added by an owner starts Unpublished unless they choose Published.
* **Suspended venue** – players cannot book or register. The Court Admin can still log in and view
  records but cannot change that venue. Only the Main Admin suspends or reactivates. Suspending one venue
  never affects the owner's other venues.
* **Monthly system fee** – recorded per venue (`venue_payments`), so each venue is Paid / Unpaid on its own.
* **Cancellation** – a player can cancel within 60 minutes of booking or registering (and before the start).
* **Payments** – stay *Unpaid* (shown as *Pending verification* after a GCash reference or screenshot is sent)
  until the Court Admin marks them *Paid*. Uploading a screenshot never marks a payment Paid.
* **Open Play** – registration is refused when full, closed, past the deadline, already started,
  a duplicate, or overlapping the player's own booking. Capacity is checked on the server.
* **Open Play page (players)** – compact cards with search and filters (court/location, date, available
  slots, skill), 9 per page. *View Details* opens a popup with the court photos, details and joined players;
  *Join Open Play* opens a confirmation popup (preferred court, payment method) and registers through the
  same server checks as before (full, duplicate, closed, deadline, started, own schedule).
* **Create Open Play** is a 4-step popup: 1 Information (title, description, date, start / end time),
  2 Court (only published, bookable courts; search by name or location; courts that are closed or booked at
  that time cannot be chosen – `user/open_play_courts.php` checks this), 3 Player settings (players, fee,
  skill, instructions; deadline and GCash under *More options*), 4 Review & court rental payment.
  The old `user/open_play_create.php` link opens this popup.
* **My Open Play** – tabs *Created by Me* (Participants popup, Manage, Edit, Cancel), *Joined Open Play*
  (View Details, confirmation, GCash payment, Leave within 1 hour) and *Completed*.
* **Player-organized Open Play** (My Open Play → Create Open Play) – the player picks one bookable court
  and a time. The court is booked as a normal reservation in their name (same hours, prices and overlap
  checks) and the event is saved in the same transaction.
  * Two separate payments: the **court rental** (organizer → court, verified by the Court Admin) and the
    optional **player fee** (each player → organizer, verified by the organizer).
  * Only the organizer edits the event, opens/closes registration, removes players and marks fees paid.
    Court, date and time cannot be edited: cancel and create a new event instead.
  * Cancelling the event also cancels the court booking if it is less than 1 hour old; otherwise the
    booking stays. The booking cannot be cancelled on its own while the event is scheduled.
  * If the Court Admin cancels the booking, the event is cancelled too. Court Admins see player events
    read-only on their Open Play page, and the booking is labelled on Reservations.

Settings such as booking limits and upload sizes are at the top of `config.php`.

**Screen layout** – every role uses the same frame: a left sidebar (slides in on phones), cards for totals,
tables with search, filters and pages, status badges, ⋯ action menus, tabs for secondary information and
popups for adding / editing (Add New Court, Edit Court, Edit court, Create tournament, Record payment …).
Popups only close with Cancel, × or Esc (Esc asks first if something was typed). Important actions ask for
confirmation, buttons show a spinner and a form cannot be sent twice.

---

## 7. Security

Prepared statements everywhere, `password_hash` / `password_verify`, a CSRF token on every form,
escaped output, a new session ID at login, and the account's role and status re-checked on every request.
Uploads are checked by extension, real file type and size, saved under random names, and scripts
cannot run inside `uploads/`. GCash screenshots are shown only to the player who sent them and that
venue's Court Admin.

---

## 8. Troubleshooting

| Problem | Fix |
|---|---|
| *Database connection failed* | Start MySQL in XAMPP. Check `DB_USER` / `DB_PASS` in `config.php`. Make sure the `pickleball` database exists. |
| *Table ... doesn't exist* | New install: import `database/schema.sql`. Existing database: import the migrations in order. |
| *Unknown column ...* | Your database is older than the code. Back up, then import the migrations in order. |
| *Table ... already exists* when importing `schema.sql` | You already have a database. Use the migrations instead. |
| Logo / cover / screenshot does not save | Make sure `uploads/courts/` and `uploads/payments/` are writable. |
| Page looks unstyled | Open the site through `http://localhost/pickleball/`, not by double-clicking the file. |
