<?php

namespace App\Services;

use App\Models\CashMovement;
use App\Models\CustomerCreditEntry;
use App\Models\Device;
use App\Models\Register;
use App\Models\RegisterClosing;
use App\Models\RegisterOpening;
use App\Models\Sale;
use App\Models\SalePayment;
use App\Models\SaleReturn;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RegisterService
{
    public function open(User $user, Register $register, int $floatCents): RegisterOpening
    {
        return DB::transaction(function () use ($user, $register, $floatCents) {
            // Lock user then register, always in this order, so neither can open twice concurrently.
            User::query()->whereKey($user->id)->lockForUpdate()->first();
            Register::query()->whereKey($register->id)->lockForUpdate()->first();

            // A register linked to a desktop device sells there; the web must not open it.
            if (Device::query()->where('register_id', $register->id)->whereNull('revoked_at')->exists()) {
                throw ValidationException::withMessages(['register_id' => __('register_sessions.register_has_device')]);
            }

            if (RegisterOpening::query()->where('register_id', $register->id)->where('status', 'open')->exists()) {
                throw ValidationException::withMessages(['register_id' => __('register_sessions.already_open')]);
            }

            if (RegisterOpening::query()->where('user_id', $user->id)->where('status', 'open')->exists()) {
                throw ValidationException::withMessages(['register_id' => __('register_sessions.user_has_open')]);
            }

            return RegisterOpening::create([
                'store_id' => $register->store_id,
                'register_id' => $register->id,
                'user_id' => $user->id,
                'opening_float_cents' => $floatCents,
                'opened_at' => now(),
                'status' => 'open',
            ]);
        });
    }

    /**
     * @return array{sales_count: int, sales_total_cents: int, cash_total_cents: int, card_total_cents: int, transfer_total_cents: int, credit_total_cents: int, opening_float_cents: int, cash_in_cents: int, cash_out_cents: int, refunds_cents: int, credit_payments_cents: int, expected_cash_cents: int}
     */
    public function summary(RegisterOpening $opening): array
    {
        $completed = Sale::query()
            ->where('register_opening_id', $opening->id)
            ->where('status', 'completed');

        $byMethod = SalePayment::query()
            ->whereIn('sale_id', (clone $completed)->select('id'))
            ->selectRaw('method, SUM(amount_cents) as total')
            ->groupBy('method')
            ->pluck('total', 'method');

        $cash = (int) ($byMethod['cash'] ?? 0);

        $byMovement = CashMovement::query()
            ->where('register_opening_id', $opening->id)
            ->selectRaw('type, SUM(amount_cents) as total')
            ->groupBy('type')
            ->pluck('total', 'type');

        $cashIn = (int) ($byMovement['in'] ?? 0);
        $cashOut = (int) ($byMovement['out'] ?? 0);
        // Refunds to a customer's credit balance never left the drawer.
        $refunds = (int) SaleReturn::query()->where('register_opening_id', $opening->id)->sum(DB::raw('total_cents - credit_cents'));
        $creditPayments = -(int) CustomerCreditEntry::query()->where('register_opening_id', $opening->id)->where('type', 'payment')->sum('amount_cents');

        return [
            'sales_count' => (clone $completed)->count(),
            'sales_total_cents' => (int) (clone $completed)->sum('total_cents'),
            'cash_total_cents' => $cash,
            'card_total_cents' => (int) ($byMethod['card'] ?? 0),
            'transfer_total_cents' => (int) ($byMethod['transfer'] ?? 0),
            'credit_total_cents' => (int) ($byMethod['credit'] ?? 0),
            'opening_float_cents' => $opening->opening_float_cents,
            'cash_in_cents' => $cashIn,
            'cash_out_cents' => $cashOut,
            'refunds_cents' => $refunds,
            'credit_payments_cents' => $creditPayments,
            'expected_cash_cents' => $opening->opening_float_cents + $cash + $cashIn - $cashOut - $refunds + $creditPayments,
        ];
    }

    public function close(User $user, RegisterOpening $opening, int $countedCents, ?string $notes): RegisterClosing
    {
        return DB::transaction(function () use ($user, $opening, $countedCents, $notes) {
            $opening = RegisterOpening::query()->whereKey($opening->id)->lockForUpdate()->firstOrFail();

            if ($opening->status !== 'open') {
                throw ValidationException::withMessages(['counted_cash' => __('register_sessions.not_open')]);
            }

            $summary = $this->summary($opening);

            $closing = RegisterClosing::create([
                'register_opening_id' => $opening->id,
                'store_id' => $opening->store_id,
                'register_id' => $opening->register_id,
                'user_id' => $user->id,
                'expected_cash_cents' => $summary['expected_cash_cents'],
                'counted_cash_cents' => $countedCents,
                'difference_cents' => $countedCents - $summary['expected_cash_cents'],
                'sales_total_cents' => $summary['sales_total_cents'],
                'cash_total_cents' => $summary['cash_total_cents'],
                'card_total_cents' => $summary['card_total_cents'],
                'transfer_total_cents' => $summary['transfer_total_cents'],
                'cash_in_cents' => $summary['cash_in_cents'],
                'cash_out_cents' => $summary['cash_out_cents'],
                'refunds_cents' => $summary['refunds_cents'],
                'credit_payments_cents' => $summary['credit_payments_cents'],
                'closed_at' => now(),
                'notes' => $notes,
            ]);

            $opening->update(['status' => 'closed']);

            return $closing;
        });
    }
}
