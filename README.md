# SmartPark Solutions

A PHP web application for finding, reserving and paying for parking. Users search parking locations,
book a spot, and manage their bookings; administrators manage users and parking locations.

## Requirements

- PHP 8.0 or newer with the `pdo_sqlite` extension (check with `php -m | grep -i sqlite`)
- No Composer packages and no separate database server. Data is stored in `data/smartpark.sqlite`.
  Bootstrap 5 is loaded from a CDN, so the browser needs internet access.

## Seed the database

**Do this before you run the site for the first time.** `data/seed.php` creates the database file if needed and fills it
with sample data. Run it from the command line in the project folder:

```bash
php data/seed.php
```

It adds:

| What | Details |
|---|---|
| **Parking locations** | 1,000+ sample locations across all 50 states and DC (9–14 per large city, 5 per smaller city), with hourly rates from $1.50 to $18.00 and a position on the Find Parking map. Addresses are made up. |
| **Administrators** | `admin` (Site Administrator) and `bsmith` (Brad Smith) |
| **Vehicles** | 1–2 sample vehicles (make, model, color, license plate) for every user who has none |
| **Reservations** | About 160 sample reservations (only added while there are none), so the administrator's vehicle views have data. Several are at the first five locations, and 10 all-day reservations are in progress when the seed runs so **Parked now** has vehicles to show |
| **Regular users** | `demo` (Demo Driver), `pjones` (Paul Jones), and 20 more (`ejohnson`, `lwilliams`, `obrown`, and so on) |

Expected output on a fresh database:

```
Seed complete.
  Users added:     22 (total 24)
  Vehicles added:  36 (total 36)
  Reservations added: 160 (total 160)
  Locations added: 1004 (total 1007, 51 states/DC covered by the seed list)
```

The script is safe to run more than once. Accounts that already exist are left unchanged, locations
are only added while the table holds fewer than 1,000 rows, vehicles are only added for users who have none,
and sample reservations are only added when there are no reservations yet. The location data uses a fixed random seed,
so every run produces the same locations.

**Start over:** stop the server, delete `data/smartpark.sqlite`, run `php data/seed.php`, then start the server again.

### Seeded accounts

Log in with the username or the email address (not case-sensitive).

| Name | Username | Password | Role |
|---|---|---|---|
| Site Administrator | `admin` | `Admin1234!` | Administrator |
| Brad Smith | `bsmith` | `mysecret` | Administrator |
| Demo Driver | `demo` | `Park1234!` | User |
| Paul Jones | `pjones` | `acrobat` | User |
| 20 other users | first initial + last name, e.g. `ejohnson` | `Welcome123!` | User |

The seeded users' emails are `<username>@smartpark.com` for the four named accounts and
`<username>@example.com` for the other 20. These passwords are for development and grading only.
Change them before the site is used for anything real.

## Run the site

From the project folder:

```bash
php -S 0.0.0.0:8000 router.php
```

Then open <http://localhost:8000> (in GitHub Codespaces, open the forwarded port 8000).
`router.php` blocks web access to the `data/` and `includes/` folders (the database and the seed script). Use it instead of plain `php -S`,
because the database holds password hashes.

Seed the database first (previous section), then start the server. If you skip the seed, the first request
still creates the database tables, upgrades an older database if needed, and creates only the default
administrator and demo accounts, so the site would have just three sample locations and no vehicles.

## Testing

`SMARTPARK_CRUD_TESTING_GUIDE.md` is a step-by-step guide for independent testers (seed first, then run, then test as `bsmith` and `pjones`), and
`SmartPark_CRUD_Checklist.xlsx` is the matching checklist to record results.

## Troubleshooting

**`no such column: username` (or `role`) when running the seed or loading a page**
The project's `includes/` folder is an older copy than `data/seed.php`. The seed script and the pages
need the current `includes/db.php` and `includes/functions.php`, which upgrade the database
(adding `username` and `role` columns). Copy the latest `includes/` folder, `index.php`, `book.php`,
`payment.php`, `confirmation.php`, `bookings.php`, `login.php`, `register.php`, `locations.php`, `location_form.php`,
`users.php`, `user_form.php`, `vehicles.php`, `vehicle_form.php`, `location_vehicles.php` and the `css/` folder into the
project (all of these changed together), then run `php data/seed.php` again. No data is lost: the upgrade
keeps existing users and locations.

## Roles

| | User | Administrator |
|---|---|---|
| Find parking, book, pay, My Bookings, Notifications | Yes | Yes |
| Add, view, update and delete **your own** vehicles | Yes | Yes |
| View, add, update and delete **any user's** vehicles | No | Yes |
| Open a parking location to see the vehicles parked there | No | Yes |
| View the Locations list | Yes (read-only) | Yes |
| Add, update and delete locations | No | Yes |
| View users | Own account only | All users |
| Create, update and delete users | No | Yes |

Roles are checked on the server for every request. The site also refuses to delete your own account
or to demote the last remaining administrator.

## Pages

| Page | Purpose |
|---|---|
| `login.php`, `logout.php` | Sign in and out |
| `register.php` | Self-registration for new visitors (linked from the login page). New accounts are always regular Users and are signed in right after registering |
| `index.php` | Find Parking: search and browse locations on a map and list (12 per page) |
| `book.php` → `payment.php` → `confirmation.php` | Reserve a spot, pay, and confirm |
| `vehicles.php`, `vehicle_form.php` | Vehicles list and add/update form. Users see and manage only their own; administrators see everyone's, can filter by user (`vehicles.php?user=ID`) and search by plate, make, model, color or owner |
| `location_vehicles.php` | Administrator page for one parking location (click its name, or **Open**, on the Locations page): the vehicles **parked now**, upcoming reservations, or all reservations, each with owner, plate and times |
| `bookings.php`, `edit_booking.php`, `notifications.php` | My Bookings (each shows its vehicle, with Edit and Cancel), the edit screen (change vehicle, date, start time or duration; the location is fixed) and Notifications |
| `locations.php`, `location_form.php` | Locations list (search, 25 per page) and the admin add/update form |
| `users.php`, `user_form.php` | Users list and the admin add/update form |
| `data/seed.php` | Command-line seed script, next to the database (it refuses to run from a browser) |
| `includes/` | Database setup and shared helper functions (`vehicles.php` holds the vehicle and reservation helpers) |

## Vehicles

- A reservation needs a vehicle. On the booking page choose one of your vehicles, or use **Add a new vehicle**;
  what you entered so far is kept and you return to the booking with the new vehicle selected.
- A vehicle has a make, model, color (from a list) and license plate (stored upper-case). The same plate can't be
  added twice for one owner.
- A user can't delete a vehicle that is on a current or upcoming reservation (cancel the reservation first).
  An administrator can; the reservation keeps a copy of the vehicle details and the lot view shows "Vehicle deleted".
- Deleting a user also deletes their vehicles and reservations. Deleting a location keeps its reservations.

## Notes

- Reservations (with their vehicle) are stored in the SQLite database. Bookings made before this
  version were kept only in the session and are not carried over. Notifications are still stored in the
  PHP session, so they reset when the session ends. Users, locations, vehicles and reservations
  are stored in the SQLite database.
- To reset a forgotten password, an administrator can edit the user and set a new one.
