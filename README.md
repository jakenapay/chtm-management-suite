# CHTM Management Suite

The Hotel Reservation and POS systems in one app. There's one **master login**, then a screen to **choose a system**, then that system's **own login**.

```
index.php (master login) ──► portal.php (choose system)
                                 ├──► hotel/index.php  (hotel login: Admin / Staff / Customer)
                                 └──► pos/index.php    (POS login: admin / staff)
```

Plain PHP + MySQL (PDO). It needs no Composer and no build step. The Tailwind CSS is already compiled into `assets/css/app.css`, so it also works offline.

## Run it with Laragon

1. Copy this whole folder to `C:\Users\<you>\laragon\www\russie`.
2. Open Laragon and click **Start All** (Apache or Nginx, plus MySQL).
3. Open **http://localhost/russie/install.php** and click **Install databases**.
   (Laragon's auto virtual host **http://russie.test/install.php** also works.)
4. Go to **http://localhost/russie/** and sign in with `admin` / `admin123`.

## Run it with XAMPP

Use the same steps, but copy the folder to `C:\xampp\htdocs\russie` and start Apache and MySQL in the XAMPP Control Panel.

If your MySQL root password isn't empty, change it in `config.php`.

## Default accounts

| Where | Role | Login | Password |
|---|---|---|---|
| Master portal | admin | `admin` | `admin123` |
| Hotel | Admin | `admin@test.com` | `admin123` |
| Hotel | Staff | `staff@test.com` | `staff123` |
| Hotel | Customer | `customer@test.com` | `customer123` |
| POS | admin | `admin` | `admin123` |
| POS | staff (cashier) | `staff` | `staff123` |

## Databases

`install.php` runs `database/schema.sql`. You can also import that file yourself in phpMyAdmin or HeidiSQL. It creates:

* `suite_portal_db`: master portal users and theme settings
* `suite_hotel_db`: users, rooms, reservations (same tables as the original `hotel_db`)
* `suite_pos_db`: users, categories, products, transactions, transaction_items, activity_logs, notifications (same tables as the original `pos_db`)

The databases are named `suite_*` so your old `hotel_db` and `pos_db` are not touched.
**Reset databases** on the installer page wipes the suite databases and puts the sample data back.

## Features

**Master portal**: sign in, choose a system, and manage portal users and settings (admin only).
Signing out of a system takes you back to the chooser. Signing out of the portal signs you out of everything.

**Hotel Reservation**
* Admin: dashboard (total bookings, customers in-house, arrivals today, revenue, bookings by room type), add, edit and remove rooms and set them to maintenance, and manage users.
* Staff: list of reservations with filter and search, check-in, check-out, cancel, and walk-in bookings for customers.
* Customer: sign up, book a room, see and cancel own reservations.
* **Booking steps** (customers, and staff for walk-ins): dates + guest count, then room type. The system finds a room of that type that is free for all nights and **locks it for 15 minutes**. Then guest details, then cash payment (total, cash received, change).
  * No free room, or someone else locked it first: "No availability" page with *another room type*, *change dates* or *cancel booking*.
  * Cash less than the total: payment fails and the room lock is released. Paying again locks it again.
* **Double-booking prevention**: rooms are locked in the database while they are checked and saved.
* **Booking summary** page (guest, stay, total, cash received, change), viewed in the app.

**Point of Sale**
* Admin dashboard: today's revenue and number of transactions, stock alerts, a 7-day revenue chart, notifications, and recent sales.
* POS terminal: product search, category filters, a cart with +/- buttons, Cash, GCash or Card payment, and live change.
* Sales are checked on the server: prices come from the database, stock is locked during the sale, and underpaying is rejected.
* Products: saving an existing product name adds stock (same as the original), you can archive products, and set a low-stock threshold.
* Manage admin and staff accounts, reset passwords, see the activity log (logins, sales, voids, restocks), and view sales reports by date range with top sellers.
* Admins can void a sale. This puts the stock back.
* Printable receipt with the 12% VAT breakdown.

**Themes**: each admin opens **Settings** to pick an accent colour and Light, Dark or Match device mode. The portal admin sets the portal theme, the hotel Admin sets the hotel theme, and the POS admin sets the POS theme. The theme also applies to that system's login page. Receipts always print in light mode.

**Security** (the originals had none of this): all queries use prepared statements, passwords are hashed with bcrypt, forms have CSRF tokens, output is escaped, and every page checks the user's role.

## Changing the design

Tailwind classes live in the PHP files. After you change them, rebuild the CSS (this needs Node.js):

```
npm install
npm run build
```
