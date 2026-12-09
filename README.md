# Greenside Homes HOA Portal

The portal is a PHP MVC application backed by MySQL. `Views/index.html` now
redirects to the PHP app when served by Apache; opening it directly as a file
only shows a note because browsers do not execute PHP from `file://`.

## Run locally without Apache

1. Start **MySQL** in the XAMPP Control Panel. Apache is not needed.
2. Import `Model/schema.sql` into MySQL if you have not already imported it.
   The script creates the `greenside_hoa` database and its tables. When the
   app connects to an existing database, it adds missing registration
   columns, the lot registration-code table, and expense receipt-sharing
   permissions automatically; existing accounts default to homeowner and
   existing expense receipts remain admin-only.
3. Double-click `start_portal.bat`. It starts PHP's built-in development
   server and opens the portal at `http://127.0.0.1:8080/`. Keep its console
   window open for as long as you want the portal available; press Ctrl+C in
   that window to stop the server. If PHP fails to start, the console remains
   open and displays the error instead of closing immediately.
4. If this is a fresh database, create the first administrator in a separate
   terminal from the project folder:

   ```powershell
   C:\xampp\php\php.exe tools\create_admin.php
   ```

   The administrator must be created before residents can be approved. The
   command-line tool only creates an administrator when none exists.

The subdivision lot inventory is read from `Assets/greenside_houses.csv` and
synchronized into the `subdivision_lots` table when the application connects
to the database. Resident accounts reference their lot through
`users.subdivision_lot_id`; the admin site map uses the lot geometry in
`Assets/greenside_map.html`, lists linked resident accounts, and filters by
block, occupancy, account approval, and dues status. Selecting a lot opens an
admin-only details page with its occupancy, dues, concerns, and linked resident
accounts.

To load the sample community posts, bills, residents, payments, and map dues
statuses, import `Model/seed_demo.sql` into the `greenside_hoa` database after
the schema and an application connection (which synchronizes the lot inventory
and user/lot relationship). The demo creates a sample homeowner account for
each lot without an existing approved or pending resident account, so all
inventory lots appear occupied. It uses block and lot addresses that match the
subdivision inventory and recreates its sample users and portal content.
Use the seeder only to reset a disposable demo database; it clears existing
accounts and portal content, including any administrator created separately.

The local XAMPP defaults are `127.0.0.1:3306`, database `greenside_hoa`, user
`root`, and a blank password. Configure `HOA_DB_HOST`, `HOA_DB_PORT`,
`HOA_DB_NAME`, `HOA_DB_USER`, and `HOA_DB_PASSWORD` in the PHP
environment to override them. Use a dedicated MySQL account with a password
outside local development.

The built-in PHP server is for local development only, not public/production
hosting. `router.php` exposes the app and front-end assets while blocking
direct web access to application source and private upload directories.

## Features

- Resident registration, administrator approval, and password-hash sign-in.
- Lot-bound, single-use registration codes issued by approved homeowners for
  their own lot or administrators for any lot; codes expire after 24 hours and
  do not replace the existing approval steps.
- Community posts with owner/admin editing and archiving, one reaction per
  user/post, and administrator announcements with resident notifications.
- Community request tracking with administrator assignment, target dates,
  status history, update notes, and notifications for residents and assignees.
- Fee creation, private receipt submission, payment verification, expense
  recording with explicit resident receipt sharing, resident charge-to-receipt
  timelines, and an administrator payment-decision audit history.
- Community financial transparency on the bills page, including month-to-date
  verified collections, expenses by category, aggregate overdue dues, and
  recent expense records. Residents see no individual account balances, and
  can access only expense receipts explicitly shared by an administrator.
- Role checks, CSRF validation, PDO prepared statements, file type and size
  validation, and authenticated receipt access.

Resident registrations remain pending until an administrator approves them.
Administrators can manage fees, expenses, payment reviews, resident approvals,
community requests, and publish announcements.
Announcements can target all residents, homeowners, tenants, or one block; require
an acknowledgment or RSVP by a deadline; link directly to a fee; and report response
counts. Residents who still need to act receive in-app reminders within three days
of the deadline and on the deadline when they next open the portal.
Residents can open **Transaction history** on the bills page to review each fee,
its due date, payment attempts, review outcome, notes, and uploaded proof.
Administrators can review the latest 100 verified or rejected payments in the
**Payment decision history** on the Fees & payments page.
Administrators can review expense receipts and optionally share an uploaded
receipt with approved residents when recording an expense; receipts stay
admin-only by default. Resident-facing financial summaries exclude demo
payments and show overdue dues only as community-wide totals.
Residents can open a community post to review its request status and activity
history. Administrators can open **Request tracking** from the admin navigation
or the community board; **Manage Post** opens in a dedicated dialog.

## Capstone payment demo

The resident bill dialog's **Submit demo payment** button creates a pending
simulated payment without contacting PayMongo or charging money. It adds a
`DEMO` reference to payment history and appears in the administrator's payment
review queue. Demo payments are excluded from verified collection totals.
Existing simulated demo payments that were marked verified are reset to
pending on the next database connection. The receipt-upload workflow remains
available for payments made outside the portal.

This simulation is for capstone demonstrations only and must not be used to
record real payments. A real deployment requires a verified payment provider
or administrator-reviewed proof of payment.
