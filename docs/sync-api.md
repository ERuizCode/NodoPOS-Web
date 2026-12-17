# NodoPOS Sync API

Reference for **NodoPOS Desktop**. The desktop works local-first: it pairs once with the server, then loops `pull` (catalog, users, roles) and `push` (what the register produced offline).

Base path: `/api`. All bodies are JSON (`Accept: application/json`).

## Conventions

| Item       | Rule                                                                                               |
| ---------- | -------------------------------------------------------------------------------------------------- |
| Money      | Integer cents (`price_cents`, `total_cents`, ...).                                                 |
| Quantities | Integer thousandths: `1500` = 1.5 units.                                                           |
| Tax rate   | Integer basis points: `1600` = 16%.                                                                |
| Prices     | Include tax.                                                                                       |
| Ids        | UUID v7, generated on the device for everything it creates.                                        |
| Dates      | ISO 8601 UTC in responses (`2026-12-16T18:30:00Z`). Pushed dates need `Z` or an offset (see push). |
| Texts      | The API returns keys (`sync.*`), never translated messages.                                        |

## Authentication

1. An admin generates a **pairing code** on the Dispositivos screen: 8 characters (`A-Z` without `I`/`O`, digits `2-9`), valid 15 minutes, single use. A new code for a register replaces its unused ones.
2. The device calls `POST /api/devices/pair` with the code and gets a **Bearer token** (Sanctum, ability `sync`, no expiry).
3. Every other call sends `Authorization: Bearer <token>`.

A register has **one device**: pairing again replaces the previous device and invalidates its token. A device revoked from the panel, a deleted or unknown token, or a token replaced by re-pairing get `401`; the desktop must ask for a new code. The linked register and its store must be active, otherwise `403 sync.register_unavailable`.

## Rate limits

| Scope                                   | Limit                             |
| --------------------------------------- | --------------------------------- |
| `POST /api/devices/pair`                | 5 per minute, 10 per hour, per IP |
| All authenticated endpoints, per IP     | 120 per minute                    |
| All authenticated endpoints, per device | 60 per minute                     |

Exceeding a limit returns `429 {"error": "sync.too_many_requests"}` with the `Retry-After` header.

## Errors

- Business and auth errors: `{"error": "<key>"}`.
- Validation errors (422): `{"errors": {"<field>": ["sync.validation.<rule>"]}}`, one key per failed rule (`required`, `uuid`, `integer`, `size`, `in`, `min`, `max`, `regex`, `date`, `after`, `before`, ...). Fields use dot notation (`sales.0.items.1.quantity`).
- Push validation is all-or-nothing for structure: one malformed record rejects the whole request with 422. Business rejections are reported per record (see push).

| Key                         | HTTP      | Meaning                                                                      |
| --------------------------- | --------- | ---------------------------------------------------------------------------- |
| `sync.unauthenticated`      | 401       | Missing, invalid or replaced token.                                          |
| `sync.device_revoked`       | 401       | The device was revoked from the panel.                                       |
| `sync.forbidden`            | 403       | Token without the `sync` ability.                                            |
| `sync.register_unavailable` | 403 / 422 | Register or store deleted or inactive (403 on sync calls, 422 when pairing). |
| `sync.invalid_code`         | 422       | Pairing code does not exist.                                                 |
| `sync.code_used`            | 422       | Pairing code already used.                                                   |
| `sync.code_expired`         | 422       | Pairing code older than 15 minutes.                                          |
| `sync.too_many_records`     | 422       | More than 500 records in one push (all arrays together).                     |
| `sync.validation.<rule>`    | 422       | Structure or format error, under `errors`.                                   |
| `sync.too_many_requests`    | 429       | Rate limit.                                                                  |
| `sync.not_found`            | 404       | Unknown route or resource.                                                   |
| `sync.method_not_allowed`   | 405       | Wrong HTTP method.                                                           |
| `sync.http_error`           | varies    | Any other HTTP error.                                                        |
| `sync.server_error`         | 500       | Unexpected failure. Safe to retry (see push).                                |

Per-record push rejections (inside `results`, not HTTP errors):

| Key                                 | Meaning                                                                                             |
| ----------------------------------- | --------------------------------------------------------------------------------------------------- |
| `sync.push.unknown_product`         | A product id does not exist.                                                                        |
| `sync.push.unknown_reference`       | Opening, customer, sale or closing target not found (or from another register).                     |
| `sync.push.inconsistent_totals`     | Line, sale or payment amounts do not match the formulas.                                            |
| `sync.push.invalid_receipt`         | `receipt_number` is not the expected one for this register and `sequence`.                          |
| `sync.push.duplicate_receipt`       | Another sale already uses that receipt number or sequence.                                          |
| `sync.push.invalid_payment`         | Payment amount, change, tendered or cash count is wrong.                                            |
| `sync.push.payments_short`          | Payments add up to less than the total.                                                             |
| `sync.push.conflict`                | The id exists with different data or belongs to another register; or the opening is already closed. |
| `sync.push.invalid_transition`      | Only `completed` to `cancelled` may change on an existing sale.                                     |
| `sync.push.has_returns`             | A sale with returns cannot be cancelled.                                                            |
| `sync.push.cancellation_incomplete` | Cancelled sale without `cancelled_at`, `cancelled_by` or `cancellation_reason`.                     |
| `sync.push.type_not_allowed`        | Movement type other than `sale`, `return`, `adjustment`.                                            |
| `sync.push.invalid_quantity`        | `sale` movement with positive quantity, or `return` with negative.                                  |
| `sync.push.user_not_in_store`       | The user is not assigned to the device's store (and is not an admin).                               |
| `sync.push.invalid_date`            | Unparseable date.                                                                                   |

## POST /api/devices/pair

No token. Throttled per IP.

| Field         | Type   | Rules                                               |
| ------------- | ------ | --------------------------------------------------- |
| `code`        | string | Required, 8 characters (trimmed, case-insensitive). |
| `device_name` | string | Required, max 100.                                  |

```json
{
    "token": "1|k3y...",
    "device": { "id": "019...", "name": "Front desk PC" },
    "store": {
        "id": "019...",
        "code": "T01",
        "name": "Main store",
        "locale": "es",
        "address": "Calle 1",
        "phone": "5555555555",
        "tax_id": "XAXX010101000"
    },
    "register": { "id": "019...", "code": "C01", "name": "Register 1" },
    "schema_version": 1,
    "server_time": "2026-12-16T18:30:00Z"
}
```

The token is shown only here. `store.locale` is the language for receipts.

## GET /api/sync/status

Same body as pairing without `token`, plus the server counter:

```json
{
    "device": { "id": "019...", "name": "Front desk PC" },
    "store": { "...": "..." },
    "register": { "id": "019...", "code": "C01", "name": "Register 1" },
    "schema_version": 1,
    "server_time": "2026-12-16T18:35:00Z",
    "change_number": 1280
}
```

Use it to check the token and to compare `schema_version` with the one the desktop supports.

## GET /api/sync/pull

| Query   | Type    | Default | Rules     |
| ------- | ------- | ------- | --------- |
| `since` | integer | 0       | min 0     |
| `limit` | integer | 500     | 1 to 1000 |

`limit` is applied per table.

```json
{
    "since": 0,
    "upto": 1280,
    "has_more": false,
    "schema_version": 1,
    "server_time": "2026-12-16T18:40:00Z",
    "changes": {
        "categories": [
            {
                "id": "019...",
                "name": "Drinks",
                "description": null,
                "created_at": "2026-12-01T10:00:00Z",
                "updated_at": "2026-12-01T10:00:00Z",
                "deleted_at": null,
                "change_number": 12
            }
        ],
        "products": [],
        "product_store": [],
        "customers": [],
        "suppliers": [],
        "stores": [],
        "registers": [],
        "users": [
            {
                "id": "019...",
                "name": "Ana",
                "email": "ana@example.com",
                "locale": "es",
                "active": true,
                "pin_hash": "$2y$12$...",
                "roles": ["cashier"],
                "store_ids": ["019..."],
                "created_at": "...",
                "updated_at": "...",
                "deleted_at": null,
                "change_number": 40
            },
            { "id": "019...", "change_number": 41, "removed": true }
        ]
    },
    "roles": {
        "admin": ["view reports", "..."],
        "cashier": ["sell", "..."]
    }
}
```

### Cursor algorithm

1. Start with `since = 0` (or the last stored cursor).
2. Call pull, apply every change, store `upto` as the new cursor.
3. If `has_more` is true, call again with `since = upto`. Repeat until `has_more` is false.

The server never moves the cursor back: `upto >= since`. Apply changes by `id`, so re-applying a window is harmless. If more rows than `limit` share one `change_number`, that whole number is sent (the page may exceed `limit`).

### Contents

- Every row carries `created_at`, `updated_at`, `deleted_at` and `change_number`. A non-null `deleted_at` is a **tombstone**: soft-delete the row locally.
- Tables, with scope:
    - Global: `categories`, `products`, `customers`, `suppliers`.
    - Store-scoped: `product_store` (the device's store only), `stores` (only its own store), `registers` (registers of its store).
    - `users`: users assigned to the device's store plus admins, with `roles` (names) and `store_ids` (the device's store id, or empty for admins not assigned to it).
- A user that was deleted, or changed and is out of scope (not in the store and not admin), arrives as `{"id", "change_number", "removed": true}` with no personal data: delete the user and their PIN hash locally.
- `roles`: full snapshot on every pull, role name to permission names. Roles are not paged.
- Booleans are `true`/`false`, money and quantities integers.
- Product photos: `products.image_path` is the relative path on the server's public disk (`products/<uuid>.webp`), or `null` when the product has no photo. The desktop downloads each photo once from `{server}/storage/{image_path}` (where `{server}` is the API origin) and caches it locally; a replaced or removed photo arrives as a new `image_path` (or `null`) on the product's row with its `change_number`.
- Only the columns shown are sent. Never sent: passwords, 2FA data, tokens, sales, purchases, inventory movements, pairing codes or other stores' data.

## POST /api/sync/push

Body: any of these arrays, at most **500 records in total**. Omitted arrays are fine.

`store_id` and `register_id` are never read from the body: every record lands in the device's own store and register.

### Fields

Dates (`opened_at`, `closed_at`, `sold_at`, `occurred_at`, `cancelled_at`): ISO 8601 with `Z` or an offset (`2026-12-16T12:30:00-06:00`), after 2000-01-01, not later than tomorrow. Stored in UTC.

`customers[]`: `id` uuid, `name` (max 255), optional `tax_id` (max 20), `email` (255), `phone` (30), `address` (255), `notes`.

`register_openings[]`: `id`, `user_id`, `opening_float_cents` (>= 0), `opened_at`.

`sales[]`:

| Field                                                          | Rules                                                                                                                                                                                  |
| -------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `id`, `user_id`                                                | uuid                                                                                                                                                                                   |
| `customer_id`, `register_opening_id`                           | optional uuid                                                                                                                                                                          |
| `receipt_number`                                               | string, max 30                                                                                                                                                                         |
| `sequence`                                                     | integer 1 to 999999                                                                                                                                                                    |
| `sold_at`                                                      | date                                                                                                                                                                                   |
| `subtotal_cents`, `discount_cents`, `tax_cents`, `total_cents` | integer >= 0                                                                                                                                                                           |
| `status`                                                       | `completed` or `cancelled`                                                                                                                                                             |
| `cancelled_at`, `cancelled_by`, `cancellation_reason`          | required when `status` is `cancelled`                                                                                                                                                  |
| `items[]`                                                      | 1 to 100: `id`, `product_id`, `product_name` (max 255), `quantity` (thousandths, >= 1), `unit_price_cents`, `discount_cents`, `tax_rate` (0 to 10000), `tax_cents`, `line_total_cents` |
| `payments[]`                                                   | 1 to 100: `id`, `method` (`cash`, `card`, `transfer`), `amount_cents`, optional `tendered_cents`, `change_cents`, optional `reference` (max 255)                                       |

`register_closings[]`: `id`, `register_opening_id`, `user_id`, `expected_cash_cents`, `counted_cash_cents`, `difference_cents` (these three may be negative), `sales_total_cents`, `cash_total_cents`, `card_total_cents`, `transfer_total_cents` (>= 0), `closed_at`, optional `notes`.

`inventory_movements[]`: `id`, `product_id`, optional `user_id`, `type` (`sale`, `return`, `adjustment` are accepted; `receipt` and `transfer` pass validation but are rejected), `quantity` (signed thousandths, not 0), optional `source_type` (`sale`) with `source_id` (both or none), optional `notes`, `occurred_at`.

### Processing

Order: `customers`, `register_openings`, `sales`, `register_closings`, `inventory_movements` (later records may reference earlier ones). Each record is its own transaction, so one rejection does not affect the others.

Each result has `status`:

- `accepted`: stored now.
- `duplicate`: already stored with the same data; nothing changed. Treat as success.
- `rejected`: not stored; `error` holds a `sync.push.*` key. Do not retry unchanged.

```json
{
    "results": {
        "customers": [{ "id": "019...", "status": "accepted" }],
        "register_openings": [],
        "sales": [
            { "id": "019...", "status": "duplicate" },
            {
                "id": "019...",
                "status": "rejected",
                "error": "sync.push.inconsistent_totals"
            }
        ],
        "register_closings": [],
        "inventory_movements": []
    },
    "counts": { "accepted": 1, "duplicate": 1, "rejected": 1 },
    "server_time": "2026-12-16T18:45:00Z"
}
```

### Idempotency and updates

Pushing the same record again returns `duplicate`. If an id exists but belongs to another register, or its immutable data differs, the result is `rejected` with `sync.push.conflict`. The only allowed update is a sale going from `completed` to `cancelled` (send the full sale with status `cancelled` and the cancellation fields); the id, receipt number, sequence, subtotal and total must match the stored sale. Any other status change is `sync.push.invalid_transition`. A sale that already has returns on the server cannot be cancelled: it is rejected with `sync.push.has_returns`.

A closing marks its opening as closed. Several openings may be open for one register; the server does not enforce "one open per register".

### Consistency rules

Sales are stored as received (no repricing); the server only checks that the numbers agree, with the same formulas as the web POS:

- `gross = round(unit_price_cents * quantity / 1000)`
- `line_total_cents = gross - discount_cents` (and `discount_cents <= gross`)
- `tax_cents = round(line_total_cents * tax_rate / (10000 + tax_rate))`
- `subtotal_cents` = sum of gross, `discount_cents` = sum of line discounts, `tax_cents` = sum of line taxes, `total_cents` = sum of line totals.
- Receipt number: `{store.code}-{register.code}-{sequence padded to 6 digits}`, for example `T01-C01-000153`. It must be unique, and so must `sequence` within the register.
- Payments: each `amount_cents >= 1`; the amounts add up exactly to `total_cents` (less is `sync.push.payments_short`, more is `sync.push.inconsistent_totals`). At most one `cash` payment: `tendered_cents` defaults to the amount, must be >= the amount, and `change_cents = tendered_cents - amount_cents`. `card` and `transfer`: no `tendered_cents` and `change_cents` 0.
- A referenced `register_opening_id` must belong to this register; `customer_id` must exist; users must be assigned to the device's store or be admins (deleted users still count, for old sales).

### Other records

- **Customers**: server wins. An existing customer id returns `duplicate` and is never updated from a register.
- **Inventory movements**: the device sends all of them, including the outflows of its sales and the returns of cancellations. The server does **not** create movements when it stores a sale. Signs: `sale` negative, `return` positive, `adjustment` either. A movement with `source_type: sale` needs a sale of this register.

### Retry guidance

Network errors, 429 and any 5xx without a key from this list (including `sync.server_error`): retry the **whole batch** later. It is safe because every record is idempotent. 429: wait for `Retry-After`. On 401, stop and re-pair. On 422 fix the request; do not resend it unchanged.

## Offline login

Pull sends each user's `pin_hash` (bcrypt, `$2y$`). The PIN is 4 to 6 digits, set per user in the web panel. Verify locally with a bcrypt library (`$2y$` hashes verify as `$2b$`). When a user arrives as `removed`, or `active` is false, block that user.
