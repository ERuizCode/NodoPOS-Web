<?php

namespace App\Services\Sync;

use App\Exceptions\SyncException;
use App\Models\Customer;
use App\Models\Device;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\Register;
use App\Models\RegisterClosing;
use App\Models\RegisterOpening;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalePayment;
use App\Models\User;
use App\Services\SaleService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Applies the records a desktop register produced offline. Each record is its own transaction and gets
 * accepted, duplicate (already stored, safe to retry) or rejected with a sync.push.* key. The device's
 * register and store are always used; the body never chooses them. Sales are stored as received (no repricing).
 */
class SyncPushService
{
    private Register $register;

    /** @var array<string, bool> user id => may act in the device's store */
    private array $users = [];

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function push(Device $device, array $data): array
    {
        $this->register = Register::query()->findOrFail($device->register_id);
        $this->users = [];

        // Order matters: later records reference earlier ones (sales -> opening/customer, movements -> sales).
        $handlers = [
            'customers' => $this->customer(...),
            'register_openings' => $this->opening(...),
            'sales' => $this->sale(...),
            'register_closings' => $this->closing(...),
            'inventory_movements' => $this->movement(...),
        ];

        $results = [];
        $counts = ['accepted' => 0, 'duplicate' => 0, 'rejected' => 0];
        foreach ($handlers as $key => $handler) {
            $results[$key] = [];
            foreach ($data[$key] ?? [] as $record) {
                $result = $this->run($handler, $record);
                $counts[$result['status']]++;
                $results[$key][] = $result;
            }
        }

        $device->update(['last_synced_at' => now()]);

        return ['results' => $results, 'counts' => $counts, 'server_time' => now()->toIso8601ZuluString()];
    }

    /**
     * @param  array<string, mixed>  $record
     * @return array{id: string, status: string, error?: string}
     */
    private function run(callable $handler, array $record): array
    {
        try {
            return ['id' => $record['id'], 'status' => DB::transaction(fn () => $handler($record), 3)];
        } catch (SyncException $e) {
            return ['id' => $record['id'], 'status' => 'rejected', 'error' => $e->key];
        } catch (UniqueConstraintViolationException) {
            // A unique key the checks did not foresee (a child id used by another sale, a concurrent duplicate). Other DB errors bubble: the push is idempotent, so the register retries.
            return ['id' => $record['id'], 'status' => 'rejected', 'error' => 'sync.push.conflict'];
        }
    }

    /** @param  array<string, mixed>  $r */
    private function customer(array $r): string
    {
        // Server wins: an existing customer is never updated from a register.
        if (Customer::query()->withTrashed()->whereKey($r['id'])->exists()) {
            return 'duplicate';
        }

        $this->insert(new Customer, ['id' => $r['id']] + Arr::only($r, ['name', 'tax_id', 'email', 'phone', 'address', 'notes']));

        return 'accepted';
    }

    /** @param  array<string, mixed>  $r */
    private function opening(array $r): string
    {
        $existing = RegisterOpening::query()->whereKey($r['id'])->first();
        if ($existing !== null) {
            return $this->sameRegister($existing->register_id, 'duplicate');
        }

        // No "one open opening per register" rule: one left open on the web before pairing must not block the desktop.
        $this->assertUser($r['user_id']);
        $this->insert(new RegisterOpening, [
            'id' => $r['id'],
            'store_id' => $this->register->store_id,
            'register_id' => $this->register->id,
            'user_id' => $r['user_id'],
            'opening_float_cents' => $r['opening_float_cents'],
            'opened_at' => $this->date($r['opened_at']),
            'status' => 'open',
        ]);

        return 'accepted';
    }

    /** @param  array<string, mixed>  $r */
    private function sale(array $r): string
    {
        $existing = Sale::query()->whereKey($r['id'])->lockForUpdate()->first();

        return $existing === null ? $this->newSale($r) : $this->existingSale($existing, $r);
    }

    /** @param  array<string, mixed>  $r */
    private function newSale(array $r): string
    {
        $this->assertUser($r['user_id']);

        $cancelled = $r['status'] === 'cancelled';
        if ($cancelled) {
            $this->assertCancellation($r);
        }

        $productIds = array_values(array_unique(array_column($r['items'], 'product_id')));
        if (Product::query()->withTrashed()->whereIn('id', $productIds)->count() !== count($productIds)) {
            throw new SyncException('sync.push.unknown_product');
        }

        // Same formulas as SaleService: prices include tax, line = gross - discount, tax is the part of the line inside it.
        $gross = $discount = $tax = $lines = 0;
        foreach ($r['items'] as $item) {
            $exact = $item['unit_price_cents'] * $item['quantity'] / 1000;
            // Beyond the request caps no line total can match; also keeps the int cast safe.
            if ($exact > 1e12) {
                throw new SyncException('sync.push.inconsistent_totals');
            }
            $itemGross = SaleService::lineGross($item['unit_price_cents'], $item['quantity']);
            $line = $itemGross - $item['discount_cents'];
            if ($item['discount_cents'] > $itemGross || $item['line_total_cents'] !== $line
                || $item['tax_cents'] !== SaleService::lineTax($line, $item['tax_rate'])) {
                throw new SyncException('sync.push.inconsistent_totals');
            }
            $gross += $itemGross;
            $discount += $item['discount_cents'];
            $tax += $item['tax_cents'];
            $lines += $line;
        }
        $total = $r['total_cents'];
        if ($lines !== $total || $gross !== $r['subtotal_cents'] || $discount !== $r['discount_cents'] || $tax !== $r['tax_cents']) {
            throw new SyncException('sync.push.inconsistent_totals');
        }

        if ($r['receipt_number'] !== Sale::receiptNumber($this->register->store, $this->register, $r['sequence'])) {
            throw new SyncException('sync.push.invalid_receipt');
        }

        // Payments carry the amount applied to the sale; cash change is tendered - amount, kept apart.
        $cashPayments = 0;
        foreach ($r['payments'] as $payment) {
            $amount = $payment['amount_cents'];
            $tendered = $payment['tendered_cents'] ?? null;
            if ($payment['method'] === 'cash') {
                $cashPayments++;
                $tendered ??= $amount;
                $valid = $tendered >= $amount && $payment['change_cents'] === $tendered - $amount;
            } else {
                $valid = $tendered === null && $payment['change_cents'] === 0;
            }
            if ($amount < 1 || ! $valid) {
                throw new SyncException('sync.push.invalid_payment');
            }
        }
        if ($cashPayments > 1) {
            throw new SyncException('sync.push.invalid_payment');
        }
        $paid = array_sum(array_column($r['payments'], 'amount_cents'));
        if ($paid < $total) {
            throw new SyncException('sync.push.payments_short');
        }
        if ($paid > $total) {
            throw new SyncException('sync.push.inconsistent_totals');
        }

        if (($r['register_opening_id'] ?? null) !== null
            && ! RegisterOpening::query()->whereKey($r['register_opening_id'])->where('register_id', $this->register->id)->exists()) {
            throw new SyncException('sync.push.unknown_reference');
        }
        if (($r['customer_id'] ?? null) !== null && ! Customer::query()->withTrashed()->whereKey($r['customer_id'])->exists()) {
            throw new SyncException('sync.push.unknown_reference');
        }

        $taken = Sale::query()
            ->where(fn ($q) => $q->where('receipt_number', $r['receipt_number'])
                ->orWhere(fn ($q) => $q->where('register_id', $this->register->id)->where('sequence', $r['sequence'])))
            ->exists();
        if ($taken) {
            throw new SyncException('sync.push.duplicate_receipt');
        }

        $sale = $this->insert(new Sale, [
            'id' => $r['id'],
            'store_id' => $this->register->store_id,
            'register_id' => $this->register->id,
            'user_id' => $r['user_id'],
            'customer_id' => $r['customer_id'] ?? null,
            'register_opening_id' => $r['register_opening_id'] ?? null,
            'receipt_number' => $r['receipt_number'],
            'sequence' => $r['sequence'],
            'sold_at' => $this->date($r['sold_at']),
            'subtotal_cents' => $r['subtotal_cents'],
            'discount_cents' => $r['discount_cents'],
            'tax_cents' => $r['tax_cents'],
            'total_cents' => $total,
            'status' => $r['status'],
            'cancelled_at' => $cancelled ? $this->date($r['cancelled_at']) : null,
            'cancelled_by' => $cancelled ? $r['cancelled_by'] : null,
            'cancellation_reason' => $cancelled ? $r['cancellation_reason'] : null,
        ]);

        foreach ($r['items'] as $item) {
            $this->insert(new SaleItem, ['sale_id' => $sale->id] + Arr::only($item, [
                'id', 'product_id', 'product_name', 'quantity', 'unit_price_cents', 'discount_cents', 'tax_rate', 'tax_cents', 'line_total_cents',
            ]));
        }
        foreach ($r['payments'] as $payment) {
            $this->insert(new SalePayment, ['sale_id' => $sale->id, 'tendered_cents' => $payment['tendered_cents'] ?? null] + Arr::only($payment, [
                'id', 'method', 'amount_cents', 'change_cents', 'reference',
            ]));
        }

        // No inventory movements here on purpose: the desktop pushes its own (sale outflows and cancellation returns).
        return 'accepted';
    }

    /** @param  array<string, mixed>  $r */
    private function existingSale(Sale $sale, array $r): string
    {
        if ($sale->register_id !== $this->register->id) {
            throw new SyncException('sync.push.conflict');
        }

        // A sale is immutable except for its cancellation; any other difference means two different sales share an id.
        if ($sale->receipt_number !== $r['receipt_number'] || $sale->sequence !== $r['sequence']
            || $sale->total_cents !== $r['total_cents'] || $sale->subtotal_cents !== $r['subtotal_cents']) {
            throw new SyncException('sync.push.conflict');
        }

        if ($sale->status === $r['status']) {
            return 'duplicate';
        }

        if ($sale->status !== 'completed' || $r['status'] !== 'cancelled') {
            throw new SyncException('sync.push.invalid_transition');
        }

        if ($sale->returns()->exists()) {
            throw new SyncException('sync.push.has_returns');
        }

        $this->assertCancellation($r);
        $sale->update([
            'status' => 'cancelled',
            'cancelled_at' => $this->date($r['cancelled_at']),
            'cancelled_by' => $r['cancelled_by'],
            'cancellation_reason' => $r['cancellation_reason'],
        ]);

        return 'accepted';
    }

    /** @param  array<string, mixed>  $r */
    private function closing(array $r): string
    {
        $existing = RegisterClosing::query()->whereKey($r['id'])->first();
        if ($existing !== null) {
            return $this->sameRegister($existing->register_id, 'duplicate');
        }

        $opening = RegisterOpening::query()->whereKey($r['register_opening_id'])->lockForUpdate()->first();
        if ($opening === null || $opening->register_id !== $this->register->id) {
            throw new SyncException('sync.push.unknown_reference');
        }
        if ($opening->status === 'closed' || $opening->closing()->exists()) {
            throw new SyncException('sync.push.conflict');
        }

        $this->assertUser($r['user_id']);
        $this->insert(new RegisterClosing, [
            'store_id' => $this->register->store_id,
            'register_id' => $this->register->id,
            'closed_at' => $this->date($r['closed_at']),
        ] + Arr::only($r, [
            'id', 'register_opening_id', 'user_id', 'expected_cash_cents', 'counted_cash_cents', 'difference_cents',
            'sales_total_cents', 'cash_total_cents', 'card_total_cents', 'transfer_total_cents', 'notes',
        ]));
        $opening->update(['status' => 'closed']);

        return 'accepted';
    }

    /** @param  array<string, mixed>  $r */
    private function movement(array $r): string
    {
        $existing = InventoryMovement::query()->whereKey($r['id'])->first();
        if ($existing !== null) {
            return $this->sameRegister($existing->register_id, 'duplicate');
        }

        // Purchases (receipt) and transfers are web-only operations.
        if (! in_array($r['type'], ['sale', 'return', 'adjustment'], true)) {
            throw new SyncException('sync.push.type_not_allowed');
        }
        // Same signs as SaleService: sales take stock out, cancellation returns put it back.
        if (($r['type'] === 'sale' && $r['quantity'] > 0) || ($r['type'] === 'return' && $r['quantity'] < 0)) {
            throw new SyncException('sync.push.invalid_quantity');
        }
        if (! Product::query()->withTrashed()->whereKey($r['product_id'])->exists()) {
            throw new SyncException('sync.push.unknown_product');
        }
        if (($r['user_id'] ?? null) !== null) {
            $this->assertUser($r['user_id']);
        }
        if (($r['source_type'] ?? null) === 'sale'
            && ! Sale::query()->whereKey($r['source_id'])->where('register_id', $this->register->id)->exists()) {
            throw new SyncException('sync.push.unknown_reference');
        }

        $this->insert(new InventoryMovement, [
            'store_id' => $this->register->store_id,
            'register_id' => $this->register->id,
            'occurred_at' => $this->date($r['occurred_at']),
        ] + Arr::only($r, ['id', 'product_id', 'user_id', 'type', 'quantity', 'source_type', 'source_id', 'notes']));

        return 'accepted';
    }

    private function sameRegister(?string $registerId, string $status): string
    {
        return $registerId === $this->register->id ? $status : throw new SyncException('sync.push.conflict');
    }

    /** @param  array<string, mixed>  $r */
    private function assertCancellation(array $r): void
    {
        if (($r['cancelled_at'] ?? null) === null || ($r['cancelled_by'] ?? null) === null || ($r['cancellation_reason'] ?? null) === null) {
            throw new SyncException('sync.push.cancellation_incomplete');
        }

        $this->assertUser($r['cancelled_by']);
    }

    /** Same scope as the pull: users assigned to the device's store, plus admins. Deleted users still count (old sales). */
    private function assertUser(string $userId): void
    {
        $this->users[$userId] ??= User::query()->withTrashed()->whereKey($userId)
            ->where(fn ($q) => $q->whereHas('stores', fn ($s) => $s->whereKey($this->register->store_id))
                ->orWhereHas('roles', fn ($roles) => $roles->where('name', User::ADMIN_ROLE)))
            ->exists();

        if (! $this->users[$userId]) {
            throw new SyncException('sync.push.user_not_in_store');
        }
    }

    /** Stores dates in UTC whatever offset the register sent. */
    private function date(string $value): Carbon
    {
        try {
            return Carbon::parse($value)->utc();
        } catch (\Throwable) {
            throw new SyncException('sync.push.invalid_date');
        }
    }

    /**
     * @template TModel of Model
     *
     * @param  TModel  $model
     * @param  array<string, mixed>  $attributes
     * @return TModel
     */
    private function insert(Model $model, array $attributes): Model
    {
        // forceFill: ids come from the register and are not mass-assignable.
        $model->forceFill($attributes)->save();

        return $model;
    }
}
