# 📦 Warehouse Management System

A comprehensive warehouse management Single Page Application (SPA) built with **Laravel 12** and **Vue 3**.

## Features

-   ✅ **Complete Authentication** - Laravel Sanctum with role-based access (SuperAdmin, Admin, Sales)
-   ✅ **Product Management** - Categories, subcategories, and product product
-   ✅ **Stock Tracking** - Real-time stock levels with transaction history
-   ✅ **Sales & Purchases** - Full order management system
-   ✅ **Warranty Tracking** - Product warranty management
-   ✅ **Lending System** - Equipment lending with return tracking
-   ✅ **Delivery Tracking** - Shipment status by PO/Project
-   ✅ **Dashboard Analytics** - ApexCharts visualization (Bar, Pie, Line charts)
-   ✅ **Modern SPA** - Vue 3 with Vue Router and Pinia
-   🚀 **Excel Import/Export** - (Routes ready, implementation pending)
-   🚀 **Image Upload** - (Structure ready, implementation pending)

## Tech Stack

**Backend:**

-   Laravel 12
-   Laravel Sanctum (Authentication)
-   MySQL Database
-   Laravel Excel (Ready)

**Frontend:**

-   Vue 3 (Composition API)
-   Vue Router 4
-   Pinia (State Management)
-   Axios
-   ApexCharts
-   Vite

## Quick Start

### Prerequisites

-   PHP 8.2+
-   Composer
-   Node.js 22.12+ or 24 LTS
-   MySQL
-   Laragon (Recommended)

### Installation

1. **Clone & Navigate**

```bash
cd c:\laragon\www\warehouse-app
```

2. **Install Dependencies**

```bash
composer install
npm install --legacy-peer-deps
```

3. **Configure Environment**

```bash
# Copy .env.example if needed
copy .env.example .env

# Generate application key if not done
php artisan key:generate
```

4. **Setup Database**

```bash
# Make sure MySQL is running
# Create database: warehouse_db

# Run migrations with seed data
php artisan migrate:fresh --seed
```

5. **Run Development Servers**

**Terminal 1 - Laravel:**

```bash

php artisan serve --host=127.0.0.1 --port=8000
php artisan serve
# Runs on http://localhost:8000
```

**Terminal 2 - Vite:**

```bash
npm run dev
# Compiles Vue assets
```

6. **Access Application**

Open browser: **http://localhost:8000**

## Administrator setup

There are no shared demo credentials. Configure the first administrator using
the bootstrap environment settings described under Security during development.

## Database Structure

The application includes **15 database tables**:

-   Users (with roles)
-   Categories (with subcategories)
-   Products & Product Images
-   Current Stocks & Stock Transactions
-   Sales & Sale Items
-   Purchases & Purchase Items
-   Sales People
-   Warranties
-   Lendings & Lending Returns
-   Deliveries & Delivery Items

## Project Structure

```
warehouse-app/
├── app/Models/          # 15 Eloquent models
├── app/Http/Controllers/Api/
├── database/migrations/ # 15 migrations
├── resources/js/
│   ├── pages/          # Vue pages
│   ├── layouts/        # Dashboard layout
│   ├── router/         # Vue Router config
│   ├── stores/         # Pinia stores
│   └── services/       # API service
└── routes/
    ├── api.php         # API endpoints
    └── web.php         # SPA routes
```

## API Endpoints

### Public

-   `POST /api/login`
-   `GET /api/guest/products`

### Protected (Requires Auth)

-   `/api/products` - Product management
-   `/api/categories` - Category management
-   `/api/sales` - Sales transactions
-   `/api/purchases` - Purchase orders
-   `/api/stock-transactions` - Stock operations
-   `/api/warranties` - Warranty tracking
-   `/api/lendings` - Lending management
-   `/api/deliveries` - Delivery status
-   `/api/dashboard/*` - Dashboard data

### SuperAdmin Only

-   `/api/users` - User management

## Development Notes

### Completed

-   ✅ Full database schema
-   ✅ All Eloquent models with relationships
-   ✅ Authentication with Sanctum
-   ✅ API route structure
-   ✅ Vue SPA with routing
-   ✅ Dashboard with charts
-   ✅ Landing page
-   ✅ Login system

### In Progress / TODO

-   🔄 Product CRUD interface
-   🔄 Stock management UI
-   🔄 Sales/Purchase forms
-   🔄 Category management
-   🔄 Excel import/export controllers
-   🔄 Image upload functionality
-   🔄 Warranty management UI
-   🔄 Lending system UI
-   🔄 Delivery tracking UI
-   🔄 User management (SuperAdmin)

## Troubleshooting

### Vite Build Errors

```bash
# Clear node modules and reinstall
rm -rf node_modules
npm install --legacy-peer-deps
```

### Database Issues

```bash
# Reset database
php artisan migrate:fresh --seed
```

### Permission Errors

```bash
# Fix storage permissions
php artisan storage:link
```

## License

MIT License

## Support

For issues or questions, refer to the `walkthrough.md` file for detailed documentation.

## Security during development

Development can continue normally. Use a separate development/test database; the
PHPUnit configuration forces an in-memory SQLite database. Never run
`migrate:fresh` against a database containing records you need to keep.

Browser login uses Laravel/Sanctum sessions, HttpOnly cookies and CSRF protection.
The frontend initializes `/sanctum/csrf-cookie` before login; 2FA is still required.
Old browser tokens are removed from localStorage, so users must sign in again.
Configure `APP_URL`, `SANCTUM_STATEFUL_DOMAINS` and, for a separate frontend origin,
`CORS_ALLOWED_ORIGINS` to match the actual hostnames. HTTPS cookies are Secure;
local HTTP development remains supported.

For a fresh database, set `BOOTSTRAP_ADMIN_EMAIL`, a unique
`BOOTSTRAP_ADMIN_PASSWORD` of at least 16 characters, and `INTERNAL_ALLOWED_EMAILS`.
Remove the bootstrap password from the environment after provisioning. Seeding
does not overwrite existing users or create demo accounts.

To detect legacy demo passwords, run `php artisan security:default-passwords`.
Add `--rotate` to replace matching passwords and revoke their API tokens. New
passwords are written only to `storage/app/private/security/`, never console
output or a public URL. Change them through user management, then delete the
private credentials file.

After frontend changes, run `npm run build` to update the local application.
For a clean dependency installation, use `npm ci --allow-remote=root`: SheetJS is
pinned to the official CDN archive with its integrity recorded in package-lock.
Run `php artisan test`, `npm audit` and `composer audit` before sharing changes.
The application uses the standard local Laravel server, without a public tunnel.

## Local development database

The separate MySQL database is `mdiapp_development`. Its schema was cloned from
`mdiapp` without business records; migration history was retained so future
migrations can run normally. The dedicated MySQL account has privileges only on
the development database. `.env` now uses the same development configuration as
`.env.development`, with debugging enabled and local email logs. The previous
main-database configuration is preserved in `.env.backup`. Both files containing
local credentials are ignored by Git.

Start development explicitly:

```powershell
php artisan serve --env=development --host=127.0.0.1 --port=8010
```

Open `http://127.0.0.1:8010/login`. Local administrator credentials are in
`storage/app/private/security/development-login.txt`. Development 2FA emails are
written to `storage/logs/development.log`; no actual email is sent. Sessions,
cache, compiled views and logs use separate development paths.

Apply new migrations with `php artisan migrate --env=development`. The default
`.env` also points to development, so ordinary Artisan commands use that database.
Keep the explicit `--env=development` option in development scripts. Do not publish
this environment: it enables debugging and uses local email logs.

Run `php scripts/check-development-db.php` immediately after setup to verify the
initial empty business tables and access isolation. PHPUnit uses SQLite in memory
and does not use either MySQL database.

For provisioning on another local machine, `php scripts/setup-development-db.php`
creates a new development database, account and local config, refusing to overwrite
existing ones. Follow with `php artisan db:seed --env=development --force`. The
setup script reads `.env` only to connect to the local MySQL server and inspect
the source schema; its application records are not copied.

## Creating projects

`/dashboard/projects/new` is the project creation page. Existing customers fill
contact information automatically; new customers and new zero-stock products are
saved in the same transaction as the project. Select an active salesperson before
saving. New inventory must still be received through the normal stock workflow.

- Installation creates a linked goods sale, an unpaid payment record and a
  delivery queue entry. Goods leave stock when dispatched, after project approval.
- Investment creates only its dedicated warehouse. Approval requests warehouse
  transfers; stock moves through dispatch and receipt, without a sales record.
- MSA creates a service-only sale and payment record. Planned goods do not enter
  the shipping queue automatically. `POST /api/project-investments/{id}/shipment-requests`
  requires a client ticket/request reference and project item quantities; shipments
  then use the existing delivery workflow. The per-type detail screens are a
  separate development stage.

Apply the project creation migration using `php artisan migrate --env=development`
before using this page in development. Linked project sales cannot be edited or
deleted independently, so their accounting and stock records stay consistent.

## Non-product invoices and payment status

Use **Sales → Buat Sales / Invoice** (`/dashboard/sales/create`), then choose
**Invoice Non-Barang** for services or other charges without products. The same
page offers **Penjualan Barang** for product sales; switching between the options
preserves both drafts until leaving the page. The previous URL
`/dashboard/sales/create-invoice` redirects to the invoice option.
Choose a customer or enter a recipient, select an
active salesperson, set invoice/due dates, and enter charge descriptions and
amounts. Saving creates the invoice and an unpaid payment record in one transaction;
it creates no products, stock movements, warehouses or shipments. The invoice PDF
is available from its Sales row.

Sales displays salesperson, payment status, due date and outstanding balance.
Payment status is calculated from actual paid records independently of transaction
status: **Unpaid/Open** while a balance remains, **Overdue** beginning the day after
the due date, and **Paid** after full settlement. Partial payments reduce the
balance; cancelled payment records do not count as payment. Overdue status is
calculated when loading Sales and does not require a scheduled job. Existing
transactions without a due date remain Open until paid or cancelled.
