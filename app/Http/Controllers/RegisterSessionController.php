<?php

namespace App\Http\Controllers;

use App\Http\Requests\Register\CloseRegisterRequest;
use App\Http\Requests\Register\OpenRegisterRequest;
use App\Http\Requests\Register\StoreCashMovementRequest;
use App\Models\CashMovement;
use App\Models\Register;
use App\Models\RegisterOpening;
use App\Models\User;
use App\Services\CashMovementService;
use App\Services\RegisterService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class RegisterSessionController extends Controller
{
    public function __construct(private RegisterService $service, private CashMovementService $movements) {}

    public function show(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        $own = RegisterOpening::query()->where('user_id', $user->id)->where('status', 'open')->first();
        $openSessions = $this->closableSessions($user);

        if ($own !== null) {
            abort_unless(Gate::forUser($user)->allows('close', $own), 403);

            return $this->renderClose($user, $own, $openSessions);
        }

        $canOpen = $user->can('open', RegisterOpening::class);

        abort_unless($canOpen || $openSessions->isNotEmpty(), 403);

        $registers = $canOpen
            ? Register::query()
                ->where('active', true)
                ->whereHas('store', fn ($query) => $query
                    ->where('active', true)
                    ->whereIn('id', $user->accessibleStores()->select('stores.id')))
                ->whereDoesntHave('openings', fn ($query) => $query->where('status', 'open'))
                ->whereDoesntHave('device', fn ($query) => $query->whereNull('revoked_at'))
                ->with('store:id,code,name')
                ->get()
                ->sortBy(fn (Register $register) => "{$register->store->code}.{$register->code}")
                ->map(fn (Register $register) => [
                    'id' => $register->id,
                    'label' => "{$register->store->code} · {$register->code} - {$register->name}",
                ])
                ->values()
            : [];

        return Inertia::render('register/Open', [
            'registers' => $registers,
            'openSessions' => $openSessions,
        ]);
    }

    public function open(OpenRegisterRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->service->open($user, $request->register(), $request->floatCents());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('register_sessions.opened')]);

        return to_route('register.show');
    }

    public function closeView(Request $request, RegisterOpening $opening): Response|RedirectResponse
    {
        Gate::authorize('close', $opening);

        if ($opening->status !== 'open') {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('register_sessions.not_open')]);

            return to_route('register.show');
        }

        /** @var User $user */
        $user = $request->user();

        return $this->renderClose($user, $opening, $this->closableSessions($user));
    }

    public function close(CloseRegisterRequest $request, RegisterOpening $opening): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $notes = $request->validated('notes');

        $this->service->close($user, $opening, $request->countedCents(), is_string($notes) && $notes !== '' ? $notes : null);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('register_sessions.closed')]);

        return to_route('register.show');
    }

    public function cashMovement(StoreCashMovementRequest $request, RegisterOpening $opening): RedirectResponse
    {
        $this->movements->record(
            $request->user(),
            $opening,
            (string) $request->validated('type'),
            $request->amountCents(),
            (string) $request->validated('reason'),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => __('cash_movements.recorded')]);

        return back();
    }

    /**
     * Open sessions of accessible stores that the user is allowed to close.
     *
     * @return Collection<int, array{id: string, register: string, user: string, opened_at: string}>
     */
    private function closableSessions(User $user): Collection
    {
        return RegisterOpening::query()
            ->where('status', 'open')
            ->whereIn('store_id', $user->accessibleStores()->select('stores.id'))
            ->with(['register:id,code,name', 'store:id,code,name', 'user:id,name'])
            ->orderBy('opened_at')
            ->get()
            ->filter(fn (RegisterOpening $opening) => Gate::forUser($user)->allows('close', $opening))
            ->map(fn (RegisterOpening $opening) => [
                'id' => $opening->id,
                'register' => "{$opening->store->code} · {$opening->register->code} - {$opening->register->name}",
                'user' => $opening->user->name,
                'opened_at' => $opening->opened_at->toIso8601String(),
            ])
            ->values();
    }

    /**
     * @param  Collection<int, array{id: string, register: string, user: string, opened_at: string}>  $openSessions
     */
    private function renderClose(User $user, RegisterOpening $opening, Collection $openSessions): Response
    {
        $opening->load(['register:id,code,name', 'store:id,code,name', 'user:id,name']);

        return Inertia::render('register/Close', [
            'opening' => [
                'id' => $opening->id,
                'register' => "{$opening->register->code} - {$opening->register->name}",
                'store' => $opening->store->label,
                'user' => $opening->user->name,
                'opened_at' => $opening->opened_at->toIso8601String(),
                'opening_float_cents' => $opening->opening_float_cents,
            ],
            'summary' => $this->service->summary($opening),
            'cashMovements' => $opening->cashMovements()
                ->with('user:id,name')
                ->orderBy('occurred_at')
                ->get()
                ->map(fn (CashMovement $movement) => [
                    'id' => $movement->id,
                    'type' => $movement->type,
                    'amount_cents' => $movement->amount_cents,
                    'reason' => $movement->reason,
                    'user' => $movement->user->name,
                    'occurred_at' => $movement->occurred_at->toIso8601String(),
                ])
                ->all(),
            'canManageCash' => $user->can('manage cash') && $opening->user_id === $user->id,
            'openSessions' => $openSessions->where('id', '!=', $opening->id)->values(),
        ]);
    }
}
