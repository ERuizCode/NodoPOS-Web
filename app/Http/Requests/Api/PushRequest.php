<?php

namespace App\Http\Requests\Api;

use App\Exceptions\SyncException;
use App\Models\InventoryMovement;
use App\Models\Sale;
use App\Models\SalePayment;

/** Structure only; business checks live in SyncPushService. store_id/register_id are never read from the body. */
class PushRequest extends ApiRequest
{
    public const MAX_RECORDS = 500;

    private const MAX_CENTS = 1000000000000;

    private const MAX_QUANTITY = 1000000000;

    /** Strict ISO 8601 with offset or Z, like the register sends. */
    private const ISO_8601 = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d+)?(Z|[+-]\d{2}:\d{2})$/';

    private const KEYS = ['customers', 'register_openings', 'register_closings', 'sales', 'inventory_movements'];

    protected function prepareForValidation(): void
    {
        $total = 0;
        foreach (self::KEYS as $key) {
            $value = $this->input($key);
            $total += is_array($value) ? count($value) : 0;
        }

        if ($total > self::MAX_RECORDS) {
            throw new SyncException('sync.too_many_records');
        }
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $int = ['required', 'integer', 'min:-'.self::MAX_CENTS, 'max:'.self::MAX_CENTS];
        $cents = ['required', 'integer', 'min:0', 'max:'.self::MAX_CENTS];
        $date = ['required', 'string', 'regex:'.self::ISO_8601, 'date', 'after:2000-01-01', 'before:+1 day'];
        $optionalText = ['nullable', 'string', 'max:255'];

        return [
            'customers' => ['sometimes', 'array'],
            'customers.*.id' => ['required', 'uuid'],
            'customers.*.name' => ['required', 'string', 'max:255'],
            'customers.*.tax_id' => ['nullable', 'string', 'max:20'],
            'customers.*.email' => $optionalText,
            'customers.*.phone' => ['nullable', 'string', 'max:30'],
            'customers.*.address' => $optionalText,
            'customers.*.notes' => ['nullable', 'string'],

            'register_openings' => ['sometimes', 'array'],
            'register_openings.*.id' => ['required', 'uuid'],
            'register_openings.*.user_id' => ['required', 'uuid'],
            'register_openings.*.opening_float_cents' => $cents,
            'register_openings.*.opened_at' => $date,

            'register_closings' => ['sometimes', 'array'],
            'register_closings.*.id' => ['required', 'uuid'],
            'register_closings.*.register_opening_id' => ['required', 'uuid'],
            'register_closings.*.user_id' => ['required', 'uuid'],
            'register_closings.*.expected_cash_cents' => $int,
            'register_closings.*.counted_cash_cents' => $int,
            'register_closings.*.difference_cents' => $int,
            'register_closings.*.sales_total_cents' => $cents,
            'register_closings.*.cash_total_cents' => $cents,
            'register_closings.*.card_total_cents' => $cents,
            'register_closings.*.transfer_total_cents' => $cents,
            'register_closings.*.closed_at' => $date,
            'register_closings.*.notes' => ['nullable', 'string'],

            'sales' => ['sometimes', 'array'],
            'sales.*.id' => ['required', 'uuid'],
            'sales.*.user_id' => ['required', 'uuid'],
            'sales.*.customer_id' => ['nullable', 'uuid'],
            'sales.*.register_opening_id' => ['nullable', 'uuid'],
            'sales.*.receipt_number' => ['required', 'string', 'max:30'],
            'sales.*.sequence' => ['required', 'integer', 'min:1', 'max:999999'],
            'sales.*.sold_at' => $date,
            'sales.*.subtotal_cents' => $cents,
            'sales.*.discount_cents' => $cents,
            'sales.*.tax_cents' => $cents,
            'sales.*.total_cents' => $cents,
            'sales.*.status' => ['required', 'in:'.implode(',', Sale::STATUSES)],
            'sales.*.cancelled_at' => ['nullable', 'string', 'regex:'.self::ISO_8601, 'date', 'after:2000-01-01', 'before:+1 day'],
            'sales.*.cancelled_by' => ['nullable', 'uuid'],
            'sales.*.cancellation_reason' => ['nullable', 'string'],
            'sales.*.items' => ['required', 'array', 'min:1', 'max:100'],
            'sales.*.items.*.id' => ['required', 'uuid', 'distinct'],
            'sales.*.items.*.product_id' => ['required', 'uuid'],
            'sales.*.items.*.product_name' => ['required', 'string', 'max:255'],
            'sales.*.items.*.quantity' => ['required', 'integer', 'min:1', 'max:'.self::MAX_QUANTITY],
            'sales.*.items.*.unit_price_cents' => $cents,
            'sales.*.items.*.discount_cents' => $cents,
            'sales.*.items.*.tax_rate' => ['required', 'integer', 'min:0', 'max:10000'],
            'sales.*.items.*.tax_cents' => $cents,
            'sales.*.items.*.line_total_cents' => $cents,
            'sales.*.payments' => ['required', 'array', 'min:1', 'max:100'],
            'sales.*.payments.*.id' => ['required', 'uuid', 'distinct'],
            // Credit needs the customer ledger, which only the web keeps for now.
            'sales.*.payments.*.method' => ['required', 'in:'.implode(',', array_diff(SalePayment::METHODS, ['credit']))],
            'sales.*.payments.*.amount_cents' => $cents,
            'sales.*.payments.*.tendered_cents' => ['nullable', 'integer', 'min:0', 'max:'.self::MAX_CENTS],
            'sales.*.payments.*.change_cents' => $cents,
            'sales.*.payments.*.reference' => $optionalText,

            'inventory_movements' => ['sometimes', 'array'],
            'inventory_movements.*.id' => ['required', 'uuid'],
            'inventory_movements.*.product_id' => ['required', 'uuid'],
            'inventory_movements.*.user_id' => ['nullable', 'uuid'],
            'inventory_movements.*.type' => ['required', 'in:'.implode(',', InventoryMovement::TYPES)],
            'inventory_movements.*.quantity' => ['required', 'integer', 'not_in:0', 'min:-'.self::MAX_QUANTITY, 'max:'.self::MAX_QUANTITY],
            'inventory_movements.*.source_type' => ['nullable', 'in:sale', 'required_with:inventory_movements.*.source_id'],
            'inventory_movements.*.source_id' => ['nullable', 'uuid', 'required_with:inventory_movements.*.source_type'],
            'inventory_movements.*.notes' => ['nullable', 'string'],
            'inventory_movements.*.occurred_at' => $date,
        ];
    }
}
