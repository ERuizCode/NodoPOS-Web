# NodoPOS Web — Full specification

> Project guide, not a rigid rule. The mandatory rules are summarized in `CLAUDE.md`.
> Decisions taken at kickoff (2026-12-16) at the end of this file.

## Goal

NodoPOS Web is the central server and admin panel of **NodoPOS**, a point of sale for businesses with one or several stores:

- Manages sales, inventory, catalogs, users and multi-store reports from the browser.
- Also sells directly, as one more register.
- Exposes a **sync API** for **NodoPOS Desktop**: a local-first desktop app (Tauri + Vue + SQLite) in ANOTHER repository. It works offline and optionally pairs with this server using host URL + pairing code. The desktop is NOT programmed here; only the API and the compatible schema.

Supports **several stores and several registers per store**; **multilanguage** interface.

## Environment

- Windows + Laragon, PHP 8.5 (latest patch), MySQL 8.4, Composer, Laravel 13 (PHP), Node 20+, Git.
- Do not use PHP 8.6 until Laravel and the packages officially support it.
- The folder is already a Git repo with `README.md` (English) and `LICENSE` (BSD 3-Clause): do not delete them or restart the repo. Laravel is created in a temporary folder and moved, keeping `.git`, `README.md` and `LICENSE` (Laravel's README is discarded).

## Stack

- Laravel 13, MVC. Frontend: Inertia.js + Vue 3 + Tailwind CSS with Vite (official kit `laravel/vue-starter-kit`, TypeScript).
- Auth: Fortify (included in the kit). Roles and permissions: spatie/laravel-permission. API: Sanctum (one token per device).
- Translations: laravel-lang (validation/auth/pagination in es) and laravel-vue-i18n (Vue uses the same files as the backend).
- Packages: barryvdh/laravel-dompdf, maatwebsite/excel, picqer/php-barcode-generator (verify compatibility with Laravel 13 / PHP 8.5 before installing).
- Business logic in **Service** classes (`SaleService`, `InventoryService`, `RegisterService`) used by web and API. Validation with Form Requests. Authorization with permissions and Policies.

## Schema rules (compatible with NodoPOS Desktop's SQLite)

- UUID (v7) as PK in business tables (`$table->uuid('id')->primary()` + `HasUuids`); UUID FKs.
- Money in cents, BIGINT. Never FLOAT/DECIMAL. $15.50 = 1550.
- Dates in UTC; converted to America/Mexico_City only when displayed.
- SoftDeletes on catalogs (products, categories, customers, suppliers, users).
- Inventory as movements: `inventory_movements` (receipt, sale, adjustment, return, transfer) with `store_id`. Computed stock (cacheable).
- Every operational record carries `store_id` and `register_id` (sales, closings, movements).
- Receipt numbers per register: `T01-C02-000153`.
- No triggers, procedures, ENUM or MySQL-only functions. Statuses = text validated in code (fixed keys).
- Sales inside `DB::transaction` (sale + items + payments + movements).
- Sync: incremental change counter on the server (not the PCs' clock) and a schema version table.

## Entities

`stores` (includes `locale` for receipts), `registers`, `users` (includes `locale`), `categories`, `products` (indexed barcode, SKU, name, unit, base price in cents, tax), `product_store` (price and minimum stock per store), `customers`, `suppliers`, `purchases` + `purchase_items`, `sales` + `sale_items` + `sale_payments` (cash, card, transfer; change), `inventory_movements`, `register_openings` / `register_closings`, `devices` (token, assigned register, last sync), `pairing_codes` (single use, expire in 15 min).

Indexes on barcode, product name, sale dates and FKs.

## Roles and permissions (spatie)

### Permissions (fixed, in code, created by seeder; internal keys, displayed translated)

- sales: `sell`, `cancel sales`, `return sales`, `reprint receipts`, `apply discounts`
- register: `open register`, `close register`, `manage cash`
- inventory: `view inventory`, `record stock entries`, `adjust inventory`
- catalog: `manage products`, `edit prices`, `manage customers`, `manage suppliers`
- reports: `view reports`, `export reports`
- users: `manage users`, `manage roles`
- settings: `manage stores`, `manage registers`, `pair devices`, `manage settings`

In code, permissions are always checked (`@can`, `can()`, `permission:` middleware), never the role name.

### Base roles (seeder; names displayed translated)

- **admin**: everything (via `Gate::before`), protected: cannot be deleted and its permissions cannot be edited.
- **cashier**: open/close their register, sell, cash in/out, search products, register customers, reprint receipts. Cannot edit prices, cancel or return sales, or see global reports.
- **warehouse**: products, inventory entries and adjustments, no register.

### Dynamic roles

- The admin creates/edits/deletes roles, assigns permissions with checkboxes grouped by module and assigns roles to users. Requires `manage roles`.
- A role with assigned users cannot be deleted. Roles created by the admin are shown with their name as is.
- Base roles (admin, cashier, warehouse) cannot be renamed. Cashier and warehouse can have their permissions edited and be deleted by anyone with `manage roles`.
- No privilege escalation: a non-admin can only grant permissions they hold, only assign roles within their own permissions, and cannot edit their own role, or roles and users above them. Nobody can change their own roles, deactivate or delete themselves, and the last active admin cannot lose the role.
- Roles and permissions are synced (the server rules).

### Initial seeders

`RolesAndPermissionsSeeder` (permissions and base roles), `StoreSeeder` (one store and one register) and `AdminSeeder` (an admin user; test credentials in `.env.example`).

## Multilanguage (i18n)

- Languages: es (default) and en. Adding one = just adding translation files.
- No interface text written in code: keys in PHP (`__('...')`) and in Vue.
- Files: `lang/es.json`, `lang/en.json` and PHP per module when convenient. laravel-lang for validation/auth/pagination.
- Language choice: 1) `users.locale`, 2) `Accept-Language`, 3) Spanish. `SetLocale` middleware. Selector in the top bar, profile and login (`POST /locale`).
- Receipts and printed documents in the store's language (`stores.locale`).
- Formats: `Intl.NumberFormat`/`Intl.DateTimeFormat` in Vue, `NumberFormatter` in PHP. Money in cents, formatted only when displayed.
- Catalog data is not translated.
- The API returns keys (`status: "cancelled"`, `error.pairing_code_expired`), never translated texts.
- Keys per module (`sales.total`, `inventory.low_stock`, `register.open`); every new screen with translation in all languages.

## Features

- Sales screen: barcode (focused input for USB reader), search by name with debounce, cart, quantities, discounts, 16% tax, multiple payments, change, PDF/thermal receipt in the store's language.
- Register opening and closing. Inventory per store with low stock alert.
- Reports by day, store, cashier and product; export to Excel and PDF (user's language).
- Admin panel: all stores or filter by one; stores, registers, devices (generate codes, revoke tokens, last sync), users and roles.
- Credit: "Powered by NodoPOS" in the footer and "About" page (project, author ERuizCode, repo https://github.com/ERuizCode/NodoPOS-Web, BSD 3-Clause license).

## Sync API

Full contract in `docs/sync-api.md`.

- `POST /api/devices/pair`: pairing code → long-lived Sanctum token + assigned store and register.
- `GET /api/sync/status`: device, store, register, schema version and change number.
- `GET /api/sync/pull?since=N&limit=M`: catalog, prices, users, roles and soft deletes with change number > N, paged by `upto` / `has_more`.
- `POST /api/sync/push`: customers, register openings and closings, sales and inventory movements. Idempotent by UUID.
- Conflicts: sales and movements are validated and kept as received (rejected per record with a key); customers, catalog, prices, users and roles are defined by the server.
- Tokens with `sync` ability, revocable from the panel.
- Responses and errors with keys, not translated texts.

## Security

- PHP, Laravel and dependencies on the latest patch. `composer audit` and `npm audit` when installing; report vulnerabilities.
- Never commit `.env`; variables documented in `.env.example`.
- CSRF on web, rate limiting on login and API, password hashing by default.

## Performance

Eager loading, pagination, indexes, cache for almost-fixed data (including translations), `npm run build` + `php artisan optimize` in production.

## Phases

1. Environment, Laravel 13 project keeping repo/README/LICENSE, Inertia + Vue kit, MySQL `nodopos`, packages, multilanguage (SetLocale, es/en, selector), migrations, models, seeders, roles and permissions.
2. Catalog CRUDs (start with categories), stores, registers, users and dynamic roles.
3. Sales screen, receipts, register opening and closing, inventory.
4. Reports, multi-store admin panel, "About" and footer credit.
5. Sync API with Sanctum and paired device management. **Done.**
6. Cash movements and partial returns (web only). **Done.**
7. Physical stock counts. **Done.**
8. Parked sales at the POS. **Done.**
9. Transfers between stores (two steps). **Done.**
10. Wholesale price and sale-level discount. **Done.**
11. Customer credit (store account). **Done.**
12. Fiscal data for CFDI 4.0 (no stamping yet). **Done.**
13. Wholesale price tiers. **Done.**
14. Product variants. **Done.**
15. Kits. **Done.**
16. Usability pass (PC with scanner, phones and tablets). **Done.**
17. Fixes and cleanup. **Done.**
18. POS speed and control: scan multiplier, price check, shortcuts and out-of-stock rule (part 1); supervisor PIN for discounts (part 2). **Done.**

## Decisions taken (2026-12-16)

- Environment verified: PHP 8.5.13, Composer 2.10.3, MySQL 8.4.3, Node 26, Git 2.52; required extensions present. All stack packages have a version for Laravel 13 / PHP 8.5.
- Official kit `laravel/vue-starter-kit` (main branch: Laravel ^13.17, TypeScript, Inertia 3, Fortify, Wayfinder, shadcn-vue). Breeze no longer applies. Its fixed English texts become translation keys.
- Work happens in `C:\laragon\www\NodoPOS-Web`, branch `develop`.
- Spatie roles and permissions also with UUID (they are synced).
- Sync counter: `change_number` column (indexed BIGINT) on each syncable table, taken from a counter table on save. No triggers.
- Sanctum tokens belong to the `Device` model, not to the user.

## Phase 2 decisions

- Stores and registers are part of phase 2. Store codes and register codes (per store) are upper-cased and unique including soft-deleted rows, matching the database indexes.
- Product barcode and SKU are unique among non-deleted products (validated in code). Prices are typed in pesos and stored in cents; tax rate typed in percent and stored in basis points.
- The product's base price needs `manage products`; per-store prices and minimum stock also need `edit prices`.
- Excel import/export only for products, with fixed English column keys (barcode, sku, name, category, unit, price, tax_rate, active) so an exported file can be edited and imported back. Import is all-or-nothing, matches by barcode then SKU and creates missing categories.
- Users cannot delete their own account (removed from the profile). Inactive users cannot log in and are logged out when deactivated.
- Role names are always compared as stored in the database, because MySQL compares them case-insensitively.

## Phase 3 decisions

- A user works only in their assigned stores (`User::canAccessStore()`); users with `manage stores` (and admin) work in all. Every policy and service checks it.
- Register sessions: one open session per register and per user. Selling needs an open session, which fixes the store and register. Closing computes expected cash (float + cash payments of completed sales), the difference against the counted cash and totals per method.
- All amounts are computed on the server; the client only sends products, quantities, discounts and payments (the client preview uses the same formulas). Prices and costs include tax: per line `tax = round(line_total × rate / (10000 + rate))`.
- Discounts per line, as a percentage or a fixed amount, need `apply discounts`. Mixed payments must add up to the total; only cash gives change.
- Selling without stock is allowed: stock goes negative and the screen warns.
- Receipt: 80 mm PDF (dompdf) in the store's language with a Code128 barcode of the receipt number. The seller prints their own sale while their session is open; later prints need `reprint receipts`.
- Sales history shows only the user's own sales unless they have `cancel sales` or `reprint receipts`. Cancelling needs a reason and creates one positive `return` movement per line; cancelled sales do not count in the closing.
- Inventory is the sum of movements per store; low stock means `min_stock > 0` and stock below it. Adjustments are signed, need a reason and `adjust inventory`.
- Stock entries are purchases (`record stock entries`): optional supplier, invoice, date, lines with quantity and unit cost; each line creates a positive `receipt` movement. Cancelling reverses them with `adjustment` movements linked to the purchase; who/when/why is read back from those movements (no extra columns).
- Dates are stored in UTC and shown in `APP_DISPLAY_TIMEZONE` (default America/Mexico_City); day filters are days in that timezone.
- Out of scope for now: transfers between stores (done in phase 9), sale-level discounts (done in phase 10), sync API and devices (phase 5).

## Phase 4 decisions

- Reports need `view reports`; exporting also needs `export reports`. Four reports: sales by day, by store and cashier (amount per payment method), by product, and register closings. They cover only the user's stores; a foreign `store_id` is ignored.
- Only completed sales count in totals; cancelled sales are shown apart. Days are days in `APP_DISPLAY_TIMEZONE`, bucketed in PHP so the queries stay portable to SQLite; the range defaults to the current month and is capped at 366 days. The daily report page and exports list only days with activity.
- Excel exports have numeric money and quantity cells and a totals row; every text cell is written as a string so names never become formulas. PDFs are letter size in the user's language.
- The dashboard shows numbers only to users with `view reports`; each alert also needs its own permission (low stock `view inventory`, transfers `transfer stock`, customer credit `manage credit`; closing a register follows its policy). Others get shortcuts to the screens they can open. Estimated profit uses the last purchase cost of each product; products never purchased are left out and counted. The charts are plain CSS, with no chart library.
- About page (version in `config('app.version')`) and a "Powered by NodoPOS" credit in the sidebar and on the login screen replace the starter kit's links.
- Linked devices move to phase 5 together with the sync API.

## Phase 5 decisions

- Each user may have a register PIN (4 to 6 digits, bcrypt hash) set from the user form or the profile; it is synced so the desktop can log in offline.
- Dispositivos screen (`pair devices`): generate pairing codes (8 characters, 15 minutes, single use, only the hash is stored), see last sync and revoke. One device per register; pairing again replaces it.
- A register linked to a device cannot be opened from the web.
- Pull is paged per table with a change-number cursor (`since`, `upto`, `has_more`); users outside the store arrive as removal markers; roles are a full snapshot.
- Push applies each record in its own transaction and validation mirrors the web POS formulas (sales are not repriced). The device sends its own inventory movements; the server creates none for pushed sales.
- Customers are pushed too, with server-wins: an existing id is never updated.
- Rate limits: pairing 5/min and 10/h per IP; sync 120/min per IP and 60/min per device.
- Version 0.5.0.

## Phase 6 decisions (2026-12-17)

- Cash movements (`manage cash`): `in` or `out` with a required reason, only in the user's own open session. Expected cash = float + cash sales + cash in − cash out − refunds; the closing stores `cash_in_cents`, `cash_out_cents` and `refunds_cents` (default 0 for closings pushed by Desktop).
- Partial returns (`return sales` + store access): only completed sales; the refund is paid in cash from the returning user's open session in the sale's store and is booked in that session. Per line, quantity up to sold minus already returned; refund = `round(line_total × qty / sold_qty)`, and returning the rest refunds the exact remaining total and tax. Each line creates a positive `return` movement whose source is the return. An 80 mm return slip prints in the store's language; its author may print it while their session is open, later prints need `reprint receipts`.
- A sale with returns cannot be cancelled (`sales.has_returns`); a pushed cancellation of one is rejected with `sync.push.has_returns`. Returns and cash movements are web only for now; push support comes when Desktop implements them.
- Users with `return sales` see all sales of their stores. Reports subtract returns by return date: sales by day adds returns and net, by product nets returned quantity and amount (a product only returned in the range shows negative values), by store and cashier adds the refunds of whoever returned, closings show cash in/out and refunds.
- The two permissions are added by a migration (cashier gets `manage cash`), so existing databases never re-run the seeder, which would reset edited roles.
- Version 0.6.0.

## Phase 7 decisions (2026-12-17)

- Physical counts (`adjust inventory` + store access; `view inventory` can list and view them): one open count per store, for all active products or one category, with optional notes. Counted quantities are saved as progress (an empty value removes the line) and only counted products are touched.
- Applying uses the stock at that moment: each counted product gets one `adjustment` movement for counted − stock (none when equal), whose source is the count; expected stock and difference are stored per line. Applied and cancelled counts are read-only. The movement note is the count's notes, or the fixed text "Physical count" (stored data is not translated).
- Web only for now: Desktop neither pulls nor pushes counts. Version 0.7.0.

## Phase 8 decisions (2026-12-17)

- Parked sales are kept in the browser (localStorage, per user), not on the server: no tables, no sync. They hold the cart and the customer as they were when parked; the server recalculates prices when the sale is charged.
- Resuming a parked sale while another is in progress parks the current one first, so nothing is lost. Discarding asks for confirmation.
- Limit: they do not follow the cashier to another device or browser. Version 0.8.0.

## Phase 9 decisions (2026-12-17)

- Transfers (`stock_transfers` + `stock_transfer_items`, statuses `sent`, `received`, `cancelled`) move goods in two steps. Sending creates negative `transfer` movements at the origin at once; the destination then confirms the received quantity per line (default: what was sent, never more), which creates positive `transfer` movements there. A shortfall is not moved anywhere: it stays recorded as sent − received.
- New permission `transfer stock` (warehouse role; added by migration, not by re-running the seeder). Sending needs access to the origin (any active store can be the destination); receiving needs access to the destination; cancelling a transfer still in transit needs access to the origin and puts the goods back there. Both ends see the transfer.
- Sending more than the origin's stock is allowed (a warning only), like sales; stock may go negative until it is corrected.
- Inventory movements link to their count or transfer. Web only for now: Desktop neither pulls nor pushes transfers. Version 0.9.0.

## Phase 10 decisions (2026-12-17)

- Wholesale: `products.wholesale_price_cents` and `products.wholesale_min_quantity` (thousandths), both set or both empty. A sale line whose quantity reaches the minimum is charged the wholesale price instead of the store or base price (`Product::unitPriceFor`). Set in the product form; the Excel import leaves them as they are.
- Sale-level discount (percent or amount, needs `apply discounts`): applied after line discounts and spread over the lines in proportion to their totals with cumulative rounding (`SaleService::spreadDiscount`, mirrored in `resources/js/lib/sale.ts`), so the shares add up exactly and each line keeps its own tax. It is stored in each line's `discount_cents` and the sale's `discount_cents`; no new sale columns, and returns refund the discounted line totals.
- Web only for now: the sync pull does not send the wholesale fields and Desktop does not apply wholesale prices or sale-level discounts yet. Version 0.10.0.

## Phase 11 decisions (2026-12-17)

- Credit is a payment method (credit) on a sale with a customer whose `customers.credit_limit_cents` is above 0. The balance is the sum of `customer_credit_entries` (`sale` +, `payment`, `return` and `cancellation` −); no stored balance. A sale cannot take the balance over the limit (`CustomerCreditService::assertAvailable` locks the customer row).
- Only users with the new permission `manage credit` (granted to no base role; added by migration) can change a limit. Payments ("abonos") are collected from the customers list by users with `manage customers` and `sell`, in cash at their open register session: they add to the expected cash and are stored in `register_closings.credit_payments_cents`. A payment cannot exceed the balance.
- A return of a credit sale goes to the customer's balance first (up to the credit not yet returned, `sale_returns.credit_cents`) and only the rest is refunded from the drawer. Cancelling a sale reverses its credit.
- Reports add credit sales per cashier and customer payments per closing (screen, Excel and PDF). Web only: the sync push rejects the `credit` method. Version 0.11.0.

## Phase 12 decisions (2026-12-17)

- Only the data needed to issue CFDI 4.0 invoices later; no PAC and no stamping yet (that needs choosing a provider and a sandbox account).
- Products: `sat_product_code` (8 digits), `sat_unit_code` (2–3 characters, e.g. H87, KGM) and `ieps_rate` (basis points, 0–300 %). Prices keep including every tax: the stored VAT (`tax_cents`, `total × rate / (1 + rate)`) stays correct because VAT is charged on the price plus IEPS, and the IEPS of a line can be derived later as `(total − VAT) × ieps / (1 + ieps)`. Sale lines snapshot `ieps_rate` so past sales can be invoiced; no IEPS amount is stored or printed yet.
- Customers: `legal_name`, `tax_regime` (3 digits), `tax_postal_code` (5 digits) and `cfdi_use` (e.g. G03) next to the existing `tax_id`. Stores: `legal_name`, `tax_regime` and `postal_code` (place of issue). Free text validated by format; the SAT catalogs come with the stamping phase.
- Web only: the Excel product import/export and the sync pull do not carry these fields yet. Version 0.12.0.

## Phase 13 decisions (2026-12-17)

- Wholesale becomes any number of tiers per product (`product_price_tiers`: `min_quantity` in thousandths, `price_cents`; unique per product and quantity, up to 20). A line is charged the price of the highest tier its quantity reaches, else the store or base price (`Product::unitPriceFor`, mirrored in `resources/js/lib/sale.ts`). The phase 10 columns `wholesale_price_cents` and `wholesale_min_quantity` were moved into the first tier and dropped.
- The product form sends `price_tiers_sent` so that removing every tier clears them; requests without it (the Excel import) leave the tiers as they are. Web only: the sync pull does not send tiers yet. Version 0.13.0.

## Phase 14 decisions (2026-12-17)

- A variant is a regular product (own barcode, price, tiers, stock, purchases, counts) with `products.parent_id` pointing to the product that groups it. One level only: a parent cannot be a variant, a product with variants cannot become one, and a product with variants cannot be deleted.
- The product with variants is not sold itself (`pos.choose_variant`). The POS grid lists top-level products with their variants nested and opens a chooser; a search also returns variants directly, so scanning a variant's barcode adds it at once. "Add variant" on the parent opens the form with its category, unit, price and tax.
- Known limits: purchases, counts and transfers still list the parent product; the sync pull does not send `parent_id`, so Desktop shows parents as sellable products. Version 0.14.0.

## Phase 15 decisions (2026-12-17)

- A kit is a product with components (`product_kit_items`: `kit_id`, `component_id`, `quantity` in thousandths per kit). It has its own price and no stock: selling, returning or cancelling it moves each component's stock (`Product::stockLines`). The POS shows as stock the number of kits the scarcest component allows.
- One level only: components cannot be kits or products with variants, a product cannot contain itself, and a product that is a component (or has variants) cannot become a kit. The form sends `kit_items_sent` like the tiers, so removing every component turns the kit back into a regular product.
- Known limits: returns and cancellations use the kit's current components (no snapshot on the sale); inventory, purchases, counts and transfers still list kits with their own (unused) stock; the sync pull does not send components and Desktop pushes its own movements. Version 0.15.0.

## Phase 16 decisions (2026-12-17)

- Usability pass, frontend only (no schema, API or server changes). Target devices: a PC with a barcode scanner and phones/tablets, equally.
- POS: cart lines get − / + buttons (step 1 for whole units, 0.1 for bulk; the field still takes any amount), the line discount folds behind a link until used, the zero sale discount row is hidden, and on phones the product grid loses its inner scroll, adding shows a short top toast, and the bottom bar shows the item count and scrolls to the cart.
- Payment: focus starts on "Received", quick-cash buttons (Exact plus the next bills of 20/50/100/200/500 above the amount), large change, and Enter confirms once the payments add up. Shortcuts: F2 search, F4 charge, F8 park.
- Lists: below `md` secondary table columns are hidden (`max-md:hidden`) and action buttons stack; filters of sales, purchases, inventory and reports fold behind a "Filters" button below `sm` (`MobileFilters`, which uses `display: contents` so wider screens keep the same grid). Version 0.16.0.

## Phase 17 decisions (2026-12-18)

- Fixes and cleanup, web only (sync and API unchanged).
- A sale is cancelled only while its register session is open (`sales.session_closed`); after closing, a return books the refund in an open session, so the closed count stays right.
- Each kit sale line stores its recipe (`sale_items.kit_components`, JSON of component id → thousandths per kit); returns and cancels use it, so a later recipe change no longer alters old sales. Lines sold before this phase fall back to the current recipe.
- Kits and products with variants hold no stock: they are left out of inventory, counts, purchases, transfers and the low-stock count, and rejected there (`products.not_stockable`). This replaces the phase 15 known limit.
- A customer with a credit balance cannot be deleted; receiving a transfer needs every line; returns of pieces and boxes are whole; cash movements take at most 2 decimals; store prices only list and accept the user's stores.
- POS: customer search waits 300 ms, quantity ≤ 0 or a discount above the line blocks charging, F2 is ignored while a dialog is open.
- Counts keep typed quantities across searches and pages until saved. A new transfer cannot be sent over the available stock.
- The sidebar low-stock badge is cached 60 s per user.
- Menu: Registers and Devices are tabs of Stores (one sidebar entry, each tab keeps its permission; without `manage stores` the entry opens the first allowed tab), Settings (opened from the gear in the sidebar footer) has Profile, Security, Appearance, Accessibility, Language and Business tabs (Business at `/settings/business`), and the Repository link is gone (it stays in About). Version 0.17.0.
- Appearance is per user with a business default: effective look = hard defaults, then the business default (`settings.appearance`, JSON), then the user's own values (`users.appearance`, JSON, never synced and it does not bump `change_number`). Appearance keys: `theme` (light/dark/system), `accent` and `tabs_accent` (8 presets or a `#rrggbb`), `radius`, `density`, `sidebar`. Accessibility keys (same storage, own tab): `text_size`, `font` (normal, legible = Atkinson Hyperlegible Next, dyslexic = OpenDyslexic; served from `@fontsource`, downloaded only when used), `spacing` (WCAG 1.4.12), `contrast` (high), `motion` (system/reduce), `focus` (strong outline), `targets` (44 px). Each click saves at once (saves are queued so quick clicks are not lost); each tab's "Reset to factory settings" stores the factory values of its own keys only (`AppearanceService::SECTIONS`) (an admin can then save it as the default for everyone); users with `manage settings` also get "Apply to all users" on both tabs, which copies their effective look and accessibility into the business default. The look is applied through data attributes on `<html>` (rendered by the server on first load, kept up to date by `lib/appearance.ts`). Business settings also hold the logo (`logo_type` nodopos/initials/icon/image, `logo_path` under `branding/`); the sidebar logo and the tab icon (`GET /brand-icon`) follow it and the business name.
- Accessibility base (WCAG 2.2 AA, checked with axe-core plus manual tests): focus ring and input borders at 3:1, text at 4.5:1 in light and dark, one `h1` per page (the default `Heading`; section and card titles are `h2`), the sidebar is a labelled navigation landmark, a "Skip to content" link is the first Tab stop, selects grow instead of clipping, and with the dyslexia font or wide spacing truncated texts wrap instead of showing an ellipsis.
- A user with an open register session cannot be deactivated or deleted: the user form shows the open register and, to whoever may close it (its owner or an admin), a "Close register" button to the normal close form, so the cash is really counted first.
- POS after phase 17: a "Best sellers" tab after "All" (top 20 units sold in the store over 30 days, variants counted for their parent, returns not subtracted); smaller product cards with − / + and a badge showing the quantity in the cart. Card taps and every − / + button step by 1, bulk units too; decimals are typed in the cart. Parked sales are chips beside the title, each with a fixed number (kept when resumed and parked again, restarting at 1 once none are parked) and a summary (customer, or first product and how many more, plus the total); the sale in the cart keeps its chip in the row, highlighted, and the cart shows which one it is; it can be discarded from its chip too. The menu button sits beside the logo in the sidebar, and on phones in a thin top strip (language lives in Settings). Deletions and discards ask with a SweetAlert2 dialog (`lib/confirm.ts`) that follows the light/dark mode.

## Phase 18 decisions (2026-12-18)

- Part 1, web only (no schema or sync change):
- Scan multiplier: `6*` before a code or name adds 6 at once (up to 3 decimals for bulk units; pieces and boxes stay whole). A variant chosen afterwards keeps the quantity.
- Price check (F6): a dialog looks products up by code or name (`priceCheck`, an optional Inertia prop, at most 5, exact code first, variants listed instead of their parent) and shows price, stock and unit without touching the cart.
- Shortcuts: F6 price check, F9 opens the last sale's receipt while it is shown, Delete removes the last cart line and + / − step its quantity. Cart keys only act outside fields (or with the search box empty) and no key acts while a dialog is open.
- Out of stock: a business setting `out_of_stock` (`warn` default, or `block`) in Settings › Business. Warn shows a toast with "Add anyway"; block refuses to add it and a cart line over its product's stock stops the charge (a kit mixed with loose units of its components is caught only by the server), and the sale service rejects a sale whose lines (kits counted by their components, summed over the cart) exceed the store's stock.
- Part 2, supervisor PIN for discounts: a cashier without `apply discounts` asks for authorization; a supervisor (active, with a PIN, the permission and access to the store, never the cashier) picks their name and types their PIN. The authorization lives in the cashier's session, tied to the cashier and the store, lasts 10 minutes and covers the next sale only. Wrong PINs are limited to 5 per cashier per minute; an unknown supervisor and a wrong PIN give the same message.
- The sale stores who allowed it in `sales.discount_authorized_by` (nullable, only when the sale has a discount), shown in the sale detail. Sales pushed by NodoPOS Desktop leave it empty. Version 0.18.0.
- After charging, a "Sale completed" dialog replaces the success toast: the change in large type, the total, Print (P) and New sale (Enter, focused). A business setting `receipt_print` (`ask` default, `always`, `never`) decides whether the dialog offers Print, prints on its own, or offers nothing (reprint from Sales or F9).
- Printing loads the receipt PDF in a hidden frame and calls the browser's print, so no tab opens; touch devices (which download a PDF in a frame) open it in a tab. The browser still shows its print dialog: silent printing needs Chrome's kiosk printing or NodoPOS Desktop.
- Forms mark required fields: the `Label` component takes `required` (a red asterisk, hidden from screen readers, plus a hidden "(required)" text) and `RequiredNote` explains the asterisk at the top of each form. Only fields that can be left empty are marked (not switches, radios or preselected selects), following each Form Request; the single "(optional)" label is gone.
