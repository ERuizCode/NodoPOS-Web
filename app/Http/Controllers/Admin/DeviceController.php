<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PairingCodeRequest;
use App\Models\Device;
use App\Models\PairingCode;
use App\Models\Register;
use App\Models\Store;
use App\Models\User;
use App\Services\DeviceService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class DeviceController extends Controller
{
    public function __construct(private DeviceService $service) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Device::class);

        /** @var User $user */
        $user = $request->user();

        $storeIds = $user->accessibleStores()->select('stores.id');

        $storeId = (string) $request->query('store_id');
        $status = (string) $request->query('status');
        // Ignore a store filter outside the user's scope.
        $storeId = $storeId !== '' && $user->canAccessStore($storeId) ? $storeId : '';

        $registerIds = Register::withTrashed()
            ->select('id')
            ->when($storeId !== '', fn ($query) => $query->where('store_id', $storeId),
                fn ($query) => $query->whereIn('store_id', $storeIds));

        $devices = Device::query()
            ->whereIn('register_id', $registerIds)
            ->when($status === 'active', fn ($query) => $query->whereNull('revoked_at'))
            ->when($status === 'revoked', fn ($query) => $query->whereNotNull('revoked_at'))
            ->with(['register' => fn ($query) => $query->withTrashed()->with(['store' => fn ($query) => $query->withTrashed()])])
            ->latest()
            ->paginate(20)
            ->withQueryString();

        // One aggregate query for the last token use of the page's devices.
        $lastUsed = DB::table('personal_access_tokens')
            ->where('tokenable_type', (new Device)->getMorphClass())
            ->whereIn('tokenable_id', $devices->getCollection()->pluck('id'))
            ->groupBy('tokenable_id')
            ->selectRaw('tokenable_id, MAX(last_used_at) as last_used_at')
            ->pluck('last_used_at', 'tokenable_id');

        $devices->through(fn (Device $device) => [
            'id' => $device->id,
            'name' => $device->name,
            'store' => "{$device->register->store->code} - {$device->register->store->name}",
            'register' => "{$device->register->code} - {$device->register->name}",
            'paired_at' => $device->created_at?->toIso8601String(),
            'last_synced_at' => $device->last_synced_at?->toIso8601String(),
            'last_used_at' => isset($lastUsed[$device->id]) ? Carbon::parse($lastUsed[$device->id], 'UTC')->toIso8601String() : null,
            'revoked' => $device->revoked_at !== null,
        ]);

        $pending = PairingCode::query()
            ->whereNull('used_at')
            ->where('expires_at', '>', now())
            ->whereIn('register_id', Register::withTrashed()->select('id')->whereIn('store_id', $storeIds))
            ->with([
                'register' => fn ($query) => $query->withTrashed()->with(['store' => fn ($query) => $query->withTrashed()]),
                'user:id,name',
            ])
            ->orderBy('expires_at')
            ->get()
            ->map(fn (PairingCode $code) => [
                'id' => $code->id,
                'store' => "{$code->register->store->code} - {$code->register->store->name}",
                'register' => "{$code->register->code} - {$code->register->name}",
                'expires_at' => $code->expires_at->toIso8601String(),
                'created_by' => $code->user->name,
            ]);

        $registers = Register::query()
            ->where('active', true)
            ->whereHas('store', fn ($query) => $query->where('active', true)->whereIn('id', $storeIds))
            ->withExists(['device as has_active_device' => fn ($query) => $query->whereNull('revoked_at')])
            ->with('store:id,code,name')
            ->get()
            ->sortBy(fn (Register $register) => "{$register->store->code}.{$register->code}")
            ->map(fn (Register $register) => [
                'id' => $register->id,
                'label' => "{$register->store->code} · {$register->code} - {$register->name}",
                'has_active_device' => (bool) $register->getAttribute('has_active_device'),
            ])
            ->values();

        return Inertia::render('admin/devices/Index', [
            'devices' => $devices,
            'pending' => $pending,
            'registers' => $registers,
            'stores' => $user->accessibleStores()->orderBy('code')->get(['id', 'code', 'name'])
                ->map(fn (Store $store) => ['id' => $store->id, 'label' => "{$store->code} - {$store->name}"]),
            'filters' => ['store_id' => $storeId, 'status' => in_array($status, ['active', 'revoked'], true) ? $status : ''],
        ]);
    }

    public function storeCode(PairingCodeRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $register = Register::query()->with('store')->findOrFail((string) $request->validated('register_id'));

        $code = $this->service->generateCode($user, $register);

        Inertia::flash('pairing_code', [
            'code' => $code,
            'register' => "{$register->store->code} · {$register->code} - {$register->name}",
            'expires_at' => now()->addMinutes(DeviceService::CODE_TTL_MINUTES)->toIso8601String(),
        ]);

        return back();
    }

    public function revoke(Request $request, Device $device): RedirectResponse
    {
        Gate::authorize('revoke', $device);

        /** @var User $user */
        $user = $request->user();

        $this->service->revoke($user, $device);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('devices.revoked_toast')]);

        return back();
    }
}
