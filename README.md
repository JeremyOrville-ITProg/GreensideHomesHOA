# Greenside Homes HOA Portal

The portal is a PHP MVC application backed by MySQL. `Views/index.html` now
redirects to the PHP app when served by Apache; opening it directly as a file
only shows a note because browsers do not execute PHP from `file://`.

## Run locally without Apache

1. Start **MySQL** in the XAMPP Control Panel. Apache is not needed.
2. Import `Model/schema.sql` into MySQL if you have not already imported it.
   The script creates the `greenside_hoa` database and its tables. When the
   app connects to an existing database, it adds any missing registration
   columns automatically; existing accounts default to homeowner.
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
- Community posts with owner/admin editing and archiving, one reaction per
  user/post, and administrator announcements with resident notifications.
- Fee creation, private receipt submission, payment verification, expense
  recording, payment history, and notifications.
- Role checks, CSRF validation, PDO prepared statements, file type and size
  validation, and authenticated receipt access.

Resident registrations remain pending until an administrator approves them.
Administrators can manage fees, expenses, payment reviews, resident approvals,
and publish announcements.

## PayMongo testing environment

1. Create a PayMongo account and open the Developers section in Test mode.
2. Copy `.env.example` to `.env` and set `PAYMONGO_SECRET_KEY` to a test secret key beginning with `sk_test_`.
3. Start the portal on port 8080:

   ```sh
   ./start_portal.sh
   ```

4. Expose the local server for webhook delivery, for example with ngrok:

   ```sh
   ngrok http 8080
   ```

5. In PayMongo Developer settings, create a webhook for `checkout_session.payment.paid`, using:

   ```text
   https://YOUR-PUBLIC-TUNNEL/index.php?action=paymongo-webhook
   ```

6. Copy the webhook signing secret into `.env` as `PAYMONGO_WEBHOOK_SECRET`, then restart the PHP server.
7. Open a bill in the resident portal, choose **Pay with PayMongo (Test)**, and complete the hosted checkout using PayMongo sandbox details.

Keep test and live keys separate. Never commit `.env`, live secret keys, or webhook secrets.
