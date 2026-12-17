# NodoPOS Web

Central server and multi-store panel for NodoPOS (Laravel 13 + Inertia + Vue 3 TS + Tailwind). Exposes a sync API for NodoPOS Desktop (another repo, SQLite).
Full specification, phases and decisions: `docs/specification.md` (read it before planning a new phase or screen).

## Environment

- Folder `C:\laragon\www\NodoPOS-Web`, working branch `develop`. Repo: https://github.com/ERuizCode/NodoPOS-Web (author ERuizCode, BSD 3-Clause).
- PHP and MySQL are not in Claude's PATH: use `C:\laragon\bin\php\php-8.5.13-Win32-vs17-x64\php.exe`, `C:\laragon\bin\composer\composer.phar`, `C:\laragon\bin\mysql\mysql-8.4.3-winx64\bin\mysql.exe`.
- MySQL database `nodopos`.

## Mandatory rules

- SQLite-compatible schema: UUID v7 as PK and FK (`HasUuids`); money in cents BIGINT; dates in UTC (display in America/Mexico_City); no triggers, procedures, ENUM or MySQL-only functions; statuses as text keys validated in code.
- SoftDeletes on catalogs. Inventory as movements (`inventory_movements`), never a fixed stock.
- Operational records carry `store_id` and `register_id`. Receipt numbers per register `T01-C02-000153`. Sales in `DB::transaction`.
- Syncable tables carry `change_number` from the server counter.
- Business logic in Services (web and API). Form Requests. Authorization by permissions (spatie) and Policies; never by role name. Admin with `Gate::before`.
- i18n: no fixed visible text in code; keys per module in `lang/es.json` and `lang/en.json` (and PHP per module); always all languages. Receipts in the store's language. The API returns keys, not texts.
- Catalog data is not translated.
- Never commit `.env`; document it in `.env.example`. `composer audit` / `npm audit` when installing packages.

## Way of working

- Step by step, briefly explaining (the user knows PHP, MVC, SQL and Java; Vue and TS are new).
- Ask before big design decisions.
- Commits in English at the end of each step; never push without asking.
- Domain and internals in English; UI translated es/en. Update README if what it describes changes.
- Use codebase-memory-mcp (index the folder) and the Ponytail methodology from the global preferences.
