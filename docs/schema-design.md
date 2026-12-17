# Schema design (Phase 1e): approved 2026-12-16

> Status: approved by the user on 2026-12-16. Decisions are at the end.

## Common conventions

- `id` is UUID v7 (`HasUuids`; Laravel 13 already generates v7). FKs use `foreignUuid(...)->constrained()`.
- `created_at` and `updated_at` in UTC (the app already runs in UTC).
- Money in `*_cents` BIGINT columns. Never DECIMAL or FLOAT.
- **Quantities** in BIGINT, in thousandths (`1.5 kg = 1500`, `3 pieces = 3000`). This way bulk products are exact without DECIMAL.
- **Tax** as an integer in basis points (`1600 = 16 %`, `0 = exempt`).
- Statuses and types: short `string` with fixed keys validated in code (constants in the model), no ENUM.
- `change_number` (indexed BIGINT) on the tables the desktop **downloads** (pull):
    - Assigned by the `Syncable` trait on the model's `saving` event.
    - Also assigned on delete and restore, because SoftDeletes does not fire `saving`.
- SoftDeletes (`deleted_at`) on catalogs. The soft delete travels in the pull.

## System tables

| Table             | Columns                                                                                                  |
| ----------------- | -------------------------------------------------------------------------------------------------------- |
| `change_counters` | `name` string PK (`'global'`) and `value` BIGINT. Incremented with `lockForUpdate` inside a transaction. |
| `schema_versions` | `version` INT PK and `applied_at` timestamp. Pairing and pull report the version to the desktop.         |

## Catalogs (the server rules; pull with `change_number`; SoftDeletes)

| Table           | Main columns                                                                                                                                                                                 |
| --------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `stores`        | `code` (`T01`, unique), `name`, `address`?, `phone`?, `tax_id`?, `locale` (`es`), `active`                                                                                                   |
| `registers`     | `store_id`, `code` (`C02`, unique per store), `name`, `active`. Receipt number = `store.code-register.code-sequence`                                                                         |
| `users`         | The kit's (`name`, `email`, `password`…) plus `locale`? and `active`. Assigned stores in the `store_user` pivot                                                                              |
| `store_user`    | `store_id`, `user_id` (composite PK). A user can work in several stores; when changing it, the user is saved so its `change_number` goes up.                                                 |
| `categories`    | `name`, `description`?                                                                                                                                                                       |
| `products`      | `category_id`?, `barcode`? (index), `sku`? (index), `name` (index), `description`?, `unit` (`piece`, `kg`, `g`, `liter`, `meter`, `box`), `price_cents`, `tax_rate` (basis points), `active` |
| `product_store` | `product_id` and `store_id` (unique together), `price_cents`? (null = base price), `min_stock` (thousandths)                                                                                 |
| `customers`     | `name`, `tax_id`?, `email`?, `phone`?, `address`?, `notes`? (shared by all stores)                                                                                                           |
| `suppliers`     | `name`, `tax_id`?, `contact_name`?, `email`?, `phone`?, `address`?                                                                                                                           |

Roles and permissions (spatie, already with UUID) are sent **in full** on each pull, because there are few. They carry no `change_number`.

## Operation (registers upload them with push; idempotent by UUID; carry `store_id` and `register_id`)

| Table                 | Main columns                                                                                                                                                                                                                                                                                                                                                 |
| --------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `register_openings`   | `store_id`, `register_id`, `user_id`, `opening_float_cents`, `opened_at`, `status` (`open`, `closed`)                                                                                                                                                                                                                                                        |
| `register_closings`   | `register_opening_id` (unique), `store_id`, `register_id`, `user_id`, `expected_cash_cents`, `counted_cash_cents`, `difference_cents`, `sales_total_cents`, `cash_total_cents`, `card_total_cents`, `transfer_total_cents`, `closed_at`, `notes`?                                                                                                            |
| `sales`               | `store_id`, `register_id`, `user_id`, `customer_id`?, `register_opening_id`?, `receipt_number` (unique, `T01-C02-000153`), `sequence` (unique together with `register_id`), `sold_at` (index), `subtotal_cents`, `discount_cents`, `tax_cents`, `total_cents`, `status` (`completed`, `cancelled`), `cancelled_at`?, `cancelled_by`?, `cancellation_reason`? |
| `sale_items`          | `sale_id`, `product_id`, `product_name` (copy at sale time), `quantity` (thousandths), `unit_price_cents`, `discount_cents`, `tax_rate`, `tax_cents`, `line_total_cents`                                                                                                                                                                                     |
| `sale_payments`       | `sale_id`, `method` (`cash`, `card`, `transfer`), `amount_cents`, `tendered_cents`?, `change_cents`, `reference`?                                                                                                                                                                                                                                            |
| `inventory_movements` | `store_id`, `register_id`?, `product_id`, `user_id`?, `type` (`receipt`, `sale`, `adjustment`, `return`, `transfer`), `quantity` (thousandths, signed), `source_type` and `source_id`? (UUID morph to sale, purchase or transfer), `notes`?, `occurred_at`. Index (`product_id`, `store_id`). Stock = SUM(quantity).                                         |

## Server only

| Table            | Main columns                                                                                                                                                                           |
| ---------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `purchases`      | `store_id`, `register_id`?, `supplier_id`?, `user_id`, `supplier_invoice`?, `purchased_at`, `subtotal_cents`, `tax_cents`, `total_cents`, `status` (`recorded`, `cancelled`), `notes`? |
| `purchase_items` | `purchase_id`, `product_id`, `quantity` (thousandths), `unit_cost_cents`, `line_total_cents`                                                                                           |
| `devices`        | `register_id` (unique), `name`, `last_synced_at`?, `revoked_at`?. Owner of the Sanctum tokens (`HasApiTokens`).                                                                        |
| `pairing_codes`  | `register_id`, `code_hash` (the hash is stored, not the code), `expires_at` (+15 min), `used_at`?, `user_id` (who generated it), `device_id`?                                          |

`?` = nullable.

## Decisions (approved 2026-12-16)

1. Quantities in thousandths (BIGINT), no DECIMAL.
2. Price includes tax; tax is itemized at sale time.
3. Users and stores with a `store_user` pivot table (several stores per user).
4. Everything in English (`users.name` is shared with the kit and Fortify); only the UI is translated es/en.
5. `register_id` nullable on purchases and movements made from the panel (they do not come from a register). Sales always carry a register.
6. Roles and permissions in full on each pull, no `change_number`.
7. Pending (Phase 5): whether cancellations made in the panel should go down to the registers.
8. Pending (Phase 2): remove "Delete account" from the profile (the email stays locked by the soft delete).
