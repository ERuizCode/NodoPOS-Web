# NodoPOS Web

**Every register is a node: works alone, syncs together.**

NodoPOS Web is the central server and admin panel of **NodoPOS**, a point-of-sale system for businesses with one or many stores. It handles sales, inventory, catalogs, users and multi-store reports from the browser, and exposes a sync API for desktop registers.

> **Status:** under active development.
>
> The offline-first desktop register, **NodoPOS Desktop** (Tauri + Vue + SQLite), lives in its own repository and connects to this server through the sync API.

---

## Features

- **Point of sale in the browser:** barcode and name search, cart, discounts, 16% VAT, multiple payment methods (cash, card, transfer), change calculation and printable receipts (PDF and thermal format).
- **Multi-store and multi-register:** manage several stores, each with its own registers, prices and inventory. The web app works as one more register.
- **Inventory control:** per-store stock based on inventory movements (entries, sales, adjustments, returns, transfers), with low-stock alerts.
- **Cash register management:** opening and closing (cash count) per register and cashier, with cash in/out movements.
- **Physical stock counts:** count a store's shelf (all products or one category), save progress and apply it to adjust stock to what was counted.
- **Transfers between stores:** send goods from one store (they leave its stock) and confirm at the destination what arrived; missing quantities stay recorded.
- **Wholesale price and sale discount:** a product can have a wholesale price from a minimum quantity, and the POS can discount the whole sale (spread over the lines so each line's tax stays right).
- **Parked sales:** put the sale in progress on hold at the POS and resume it later (kept in that browser).
- **Partial returns:** return some units of a sale, refunded in cash from the open session, with a printed return slip.
- **Catalogs:** products, categories, customers and suppliers, with Excel import and export of products.
- **Dynamic roles and permissions:** built-in roles (admin, cashier, warehouse) plus custom roles created from the admin panel with granular permissions.
- **Reports:** sales by day, by store and cashier (per payment method), by product and register closings, exportable to Excel and PDF.
- **Dashboard:** sales, tickets, average ticket and estimated profit for today, 7 days, 30 days or the month, compared with the previous period; sales by hour or by day, payment methods, categories and top products; alerts with a direct action (low stock, registers open over 12 hours, transfers to receive, customer credit), for all stores or one. Stores, registers, users and roles are managed from the admin panel; linked devices (pairing codes, revoke, last sync) from Settings › Devices.
- **Register PIN:** each user can have a 4 to 6 digit PIN, synced as a bcrypt hash so the desktop can log in offline.
- **Sync API:** device pairing, status, pull and push endpoints for NodoPOS Desktop registers ([reference](docs/sync-api.md)).

## Tech stack

| Area             | Technologies                                                                          |
| ---------------- | ------------------------------------------------------------------------------------- |
| **Backend**      | Laravel 13, PHP 8.5, MySQL 8.4                                                        |
| **Frontend**     | Inertia.js, Vue 3 + TypeScript, Tailwind CSS, Vite (official Laravel Vue starter kit) |
| **Auth & roles** | Laravel Fortify, spatie/laravel-permission                                            |
| **i18n**         | laravel-lang, laravel-vue-i18n (Spanish and English)                                  |
| **API**          | Laravel Sanctum (device tokens)                                                       |
| **Documents**    | barryvdh/laravel-dompdf, maatwebsite/excel, picqer/php-barcode-generator              |

## Getting started

### Requirements

- PHP 8.5
- Composer
- Node.js 20+
- MySQL 8.4
- Git

A local environment such as Laragon or Laravel Herd works well on Windows.

### Installation

```bash
git clone https://github.com/ERuizCode/NodoPOS-Web.git
cd NodoPOS-Web

composer install
npm install

cp .env.example .env
php artisan key:generate
```

Set your database credentials in `.env`, then run:

```bash
php artisan migrate --seed
php artisan storage:link
npm run dev
```

In another terminal, start the server (skip this if you use Laragon or Herd):

```bash
php artisan serve
```

The seeders (`RolesAndPermissionsSeeder`, `StoreSeeder`, `AdminSeeder`) create the base roles and permissions, one store, one register and an initial admin user (see `.env.example`).

### Production build

```bash
npm run build
php artisan optimize
```

## Roles

| Role          | Can do                                                                                                                  |
| ------------- | ----------------------------------------------------------------------------------------------------------------------- |
| **Admin**     | Everything: users, roles, stores, registers, products, prices, purchases, reports, settings, cancel sales, link devices |
| **Cashier**   | Open and close their register, sell, cash in/out, search products, register customers, reprint receipts                 |
| **Warehouse** | Products, stock entries and inventory adjustments, no register access                                                   |

Permissions are fixed and defined in code. Roles are dynamic: admins can create custom roles and assign permissions from the panel. The admin role is protected and cannot be deleted.

## Architecture notes

- **MVC with Service classes:** business logic (sales, inventory, cash register) lives in services shared by the web controllers and the sync API.
- **UUID primary keys** on all business tables, so records created offline on different registers never collide.
- **Money stored as integer cents** to avoid rounding errors and stay compatible with the SQLite database used by NodoPOS Desktop.
- **Dates stored in UTC** and converted to local time only for display (`APP_DISPLAY_TIMEZONE`, default America/Mexico_City).
- **Inventory as movements** instead of a single stock number, so concurrent offline sales merge safely.
- **Per-register receipt numbers** (e.g. `T01-C02-000153`) so registers never repeat a number.
- **Portable schema:** no triggers, stored procedures or MySQL-only features.

## Sync API (overview)

| Endpoint                     | Purpose                                                                                            |
| ---------------------------- | -------------------------------------------------------------------------------------------------- |
| `POST /api/devices/pair`     | Pair a desktop register using a code generated on the Dispositivos screen                          |
| `GET /api/sync/status`       | Device, store, register, schema version and current change number                                  |
| `GET /api/sync/pull?since=N` | Download catalog, prices, users and roles changed after change number `N` (paged, with tombstones) |
| `POST /api/sync/push`        | Upload customers, cash openings and closings, sales and inventory movements from a register        |

Authentication uses Sanctum device tokens, one device per register. Push is idempotent by UUID and validates sales with the same formulas as the web POS; catalog data is owned by the server. Full contract: [docs/sync-api.md](docs/sync-api.md).

## Roadmap

- [x] **Phase 1:** project setup, database schema, models, seeders, roles and permissions
- [x] **Phase 2:** admin panel for categories, products (per-store prices, Excel import/export), customers, suppliers, stores, registers, users and roles
- [x] **Phase 3:** register opening/closing, point of sale (discounts, mixed payments), 80 mm PDF receipts, sales history and cancellation, inventory with adjustments, purchases
- [x] **Phase 4:** reports (sales by day, store and cashier, product, register closings) with Excel/PDF export, dashboard with a 30-day sales chart, About page
- [x] **Phase 5:** sync API for NodoPOS Desktop (pairing, pull, push), devices screen and per-user register PIN
- [x] **Phase 6:** cash in/out during a register session and partial returns with refunds, return slips and report columns (web only)
- [x] **Phase 7:** physical stock counts that adjust stock to the counted quantities
- [x] **Phase 8:** parked sales at the POS
- [x] **Phase 9:** two-step transfers between stores
- [x] **Phase 10:** wholesale price and sale-level discount
- [x] **Phase 11:** customer credit with limits, payments at the register and credit-aware returns
- [x] **Phase 12:** fiscal data for future CFDI 4.0 invoices (SAT codes, IEPS, customer and store tax data)
- [x] **Phase 13:** any number of wholesale price tiers per product
- [x] **Phase 14:** product variants (size, color, flavor) chosen at the POS
- [x] **Phase 15:** kits whose sale takes stock from their components
- [x] **Phase 16:** quicker POS (quantity buttons, quick cash, F2/F4/F8 shortcuts) and lists that fit on phones
- [x] **Phase 17:** bug fixes (cancel only in its session, kit recipe per sale, no stock for kits and parents), cleanup and a shorter menu

## License

NodoPOS Web is free and open source software released under the [BSD 3-Clause License](LICENSE).

You are free to use, modify and distribute it, including for commercial purposes and in closed-source products, as long as you:

1. Keep the copyright notice, the list of conditions and the disclaimer in the source code.
2. Include the same notice in the documentation or other materials of any binary distribution.
3. Do not use the name of the author or contributors to endorse or promote derived products without prior written permission.

## Attribution

NodoPOS is and will remain free. If you use it or build on it, please keep the **"Powered by NodoPOS"** credit in the footer and the About screen, so others know a free alternative exists. It is not required by the license, but it is greatly appreciated.
