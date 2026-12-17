<?php

namespace App\Services;

use App\Models\StockTransfer;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockTransferService
{
    /**
     * Sends goods: they leave the origin store now.
     *
     * @param  array<int, array{product_id: string, quantity: int}>  $items  quantities in thousandths
     */
    public function send(User $user, Store $from, Store $to, ?string $notes, array $items): StockTransfer
    {
        return DB::transaction(function () use ($user, $from, $to, $notes, $items) {
            $transfer = StockTransfer::create([
                'from_store_id' => $from->id,
                'to_store_id' => $to->id,
                'user_id' => $user->id,
                'status' => 'sent',
                'notes' => $notes,
                'sent_at' => now(),
            ]);

            foreach ($items as $item) {
                $transfer->items()->create(['product_id' => $item['product_id'], 'quantity_sent' => $item['quantity']]);
                $this->move($transfer, $user, $from->id, $item['product_id'], -$item['quantity']);
            }

            return $transfer;
        });
    }

    /**
     * Receives goods at the destination; a received quantity below the sent one stays recorded as a difference.
     *
     * @param  array<string, int>  $received  item id => received thousandths
     */
    public function receive(User $user, StockTransfer $transfer, array $received): StockTransfer
    {
        return DB::transaction(function () use ($user, $transfer, $received) {
            $transfer = $this->lockSent($transfer);

            foreach ($transfer->items()->get() as $item) {
                $quantity = $received[$item->id] ?? $item->quantity_sent;
                $item->update(['quantity_received' => $quantity]);

                if ($quantity !== 0) {
                    $this->move($transfer, $user, $transfer->to_store_id, $item->product_id, $quantity);
                }
            }

            $transfer->update(['status' => 'received', 'received_by' => $user->id, 'received_at' => now()]);

            return $transfer;
        });
    }

    /** Cancels a transfer still on its way: the goods go back into the origin store. */
    public function cancel(User $user, StockTransfer $transfer): StockTransfer
    {
        return DB::transaction(function () use ($user, $transfer) {
            $transfer = $this->lockSent($transfer);

            foreach ($transfer->items()->get() as $item) {
                $this->move($transfer, $user, $transfer->from_store_id, $item->product_id, $item->quantity_sent);
            }

            $transfer->update(['status' => 'cancelled']);

            return $transfer;
        });
    }

    private function move(StockTransfer $transfer, User $user, string $storeId, string $productId, int $quantity): void
    {
        $transfer->movements()->create([
            'store_id' => $storeId,
            'register_id' => null,
            'product_id' => $productId,
            'user_id' => $user->id,
            'type' => 'transfer',
            'quantity' => $quantity,
            'notes' => $transfer->notes,
            'occurred_at' => now(),
        ]);
    }

    private function lockSent(StockTransfer $transfer): StockTransfer
    {
        $transfer = StockTransfer::query()->whereKey($transfer->id)->lockForUpdate()->firstOrFail();

        if ($transfer->status !== 'sent') {
            throw ValidationException::withMessages(['transfer' => __('transfers.not_sent')]);
        }

        return $transfer;
    }
}
