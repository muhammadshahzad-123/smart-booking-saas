<div align="center">

<img src="public/images/logo.svg" alt="SmartBooking" height="72">

**Multi-tenant appointment booking for service businesses.**

Salons, clinics, studios and consultants each get a branded booking page, staff scheduling and a live availability calendar, all on one platform with strict per-business data isolation.

![Laravel](https://img.shields.io/badge/Laravel-13-FF2D20?logo=laravel&logoColor=white)
![PHP](https://img.shields.io/badge/PHP-8.4-777BB4?logo=php&logoColor=white)
![Vue](https://img.shields.io/badge/Vue-3-4FC08D?logo=vuedotjs&logoColor=white)
![Inertia](https://img.shields.io/badge/Inertia.js-2-9553E9)
![Tailwind](https://img.shields.io/badge/Tailwind_CSS-3-38B2AC?logo=tailwindcss&logoColor=white)
![Vite](https://img.shields.io/badge/Vite-8-646CFF?logo=vite&logoColor=white)
![Tests](https://img.shields.io/badge/tests-40%20passing-brightgreen)

</div>

---

## Features

**For customers**
- Public booking page per business at `/b/{slug}`: pick a service, optional add-ons, a specialist, a date and a free time slot.
- Slots are calculated live from opening hours, existing bookings, service length **plus add-on time**, and never include times that have already passed.
- Personal agenda: upcoming, past and canceled bookings, with self-service cancellation.
- Email notifications and an "Add to Google Calendar" link.

**For business owners**
- Guided onboarding: name your business, get a public URL and default opening hours.
- Services with add-ons, staff roster, weekly availability, booking queue and a drag-and-drop calendar.
- Branding: logo, banner, description and address (protected by password confirmation).
- Dashboard with booking counts, earnings and a 7-day chart.

**For platform admins (super admin)**
- Oversight dashboard, business ledger with suspend/activate, financial overview, activity log and runtime configuration view.

## Screenshots

| | |
| --- | --- |
| ![Landing page](docs/screenshots/01-landing.png) | ![Public booking page](docs/screenshots/02-booking-page.png) |
| **Landing page** | **Public booking page** |
| ![Sign up as customer or business](docs/screenshots/03-register.png) | |
| **Sign up as a customer or a business owner** | |

## Architecture

| Concern | How it works |
| --- | --- |
| Tenancy | Single database. Tenant models use the `BelongsToTenant` trait, which adds a global `TenantScope` (`business_id = users.business_id`) and fills `business_id` on create. A user without a business sees nothing (fails closed). |
| Roles | `customer`, `owner`, `super_admin` on `users.role`. Route middleware: `admin` (owner/super admin) and `super_admin`. |
| Public pages | The booking page and slot API bypass the tenant scope explicitly and filter by business id. Suspended businesses return 404. |
| Double-booking | Slots are re-validated server-side inside a transaction with a row lock on the specialist before a booking is stored. |
| Frontend | Inertia.js + Vue 3 pages in `resources/js/Pages`, Tailwind CSS, FullCalendar and Chart.js. |

```
app/Http/Controllers   request handling (booking, admin suite, super admin, auth)
app/Models             Eloquent models; Scopes/TenantScope.php and Traits/BelongsToTenant.php
app/Http/Middleware    admin / super admin guards, onboarding guard, Inertia shared props
resources/js           Pages, Layouts and Components (Vue 3)
database               migrations and the demo seeder
tests                  PHPUnit feature tests (tenant isolation, onboarding, booking flow)
docker/start.sh        container entrypoint
```

## Getting started

Requirements: PHP 8.4+, Composer, Node 20+ (22 recommended), SQLite (default) or MySQL/PostgreSQL.

```bash
git clone https://github.com/muhammadshahzad-123/smart-booking-saas.git
cd smart-booking-saas

composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite          # only for SQLite
php artisan migrate
php artisan db:seed                     # optional demo data

npm install
npm run dev                             # or: npm run build
php artisan serve
```

Open <http://localhost:8000>.

### Demo accounts

`php artisan db:seed` creates the accounts below (password: `password`, or the value of `DEMO_PASSWORD`).

| Role | Email | Lands on |
| --- | --- | --- |
| Super admin | `admin@example.com` | `/system-control/oversight` |
| Business owner | `owner@example.com` | `/dashboard` |
| Customer | `customer@example.com` | `/my-agenda` |

The seeded business is bookable at `/b/elite-studio`. Demo accounts use well-known passwords, so do not seed them on a real production system.

### Creating your own accounts

Register at `/register` and choose **Run a business** to create an owner account; you are taken straight to onboarding. Existing customers can start a business from `/onboarding`.

## Configuration

| Variable | Default | Purpose |
| --- | --- | --- |
| `APP_KEY` | none | Required. Generate with `php artisan key:generate --show`. |
| `APP_TIMEZONE` | `UTC` | Set to your business timezone (e.g. `Asia/Karachi`). It decides what "today" is and which slots count as past. |
| `SEED_DEMO_DATA` | `false` | `true` seeds demo accounts at container start, enables `/setup-demo` and shows quick-fill logins on the sign-in page. |
| `DEMO_PASSWORD` | `password` | Password of the seeded demo accounts. |
| `MAIL_*` | `log` | Configure a real mailer to send booking emails. |
| `DB_*` | SQLite | Database connection. |

Uploaded logos and banners need the storage link: `php artisan storage:link` (the Docker entrypoint does this for you).

## Deployment (Docker / Render)

`Dockerfile` and `render.yaml` are included. The container runs `docker/start.sh`, which migrates the database, links storage, optionally seeds demo data and serves the app.

1. Set `APP_KEY` (and `APP_TIMEZONE`) in the host's environment variables.
2. Set `SEED_DEMO_DATA=false` for real use (the bundled `render.yaml` keeps it `true` for the public demo).
3. **Build assets before deploying:** run `npm run build` locally and commit `public/build`. The image build reuses `public/build` when it exists, because the Vite config needs `vendor/` which is only installed in the PHP stage.

The default SQLite file lives inside the container; on free hosting tiers it is wiped on each deploy. Use a managed MySQL/PostgreSQL database for persistent data.

## Testing

```bash
php artisan test
```

Covers tenant isolation, registration and onboarding, double-booking protection, add-on aware slots, cross-tenant validation and settings handling.

## Known limitations

- No online payments; "earnings" are the sum of confirmed/completed service prices.
- No automatic reminder emails (booking and status-change emails only).
- One timezone per installation (`APP_TIMEZONE`), not per business.
- Uploads use the local `public` disk.

## Author

**Muhammad Shahzad**, [GitHub](https://github.com/muhammadshahzad-123)
