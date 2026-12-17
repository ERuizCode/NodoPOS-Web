<?php

namespace App\Services\Sync;

use App\Models\ChangeCounter;
use App\Models\Device;
use App\Models\Register;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class SyncPullService
{
    private const DATES = ['created_at', 'updated_at', 'deleted_at'];

    /** Column => cast for each synced table (explicit lists: nothing else ever reaches the device). */
    private const TABLES = [
        'categories' => ['id' => 's', 'name' => 's', 'description' => 's'],
        'products' => ['id' => 's', 'category_id' => 's', 'barcode' => 's', 'sku' => 's', 'name' => 's', 'description' => 's', 'image_path' => 's', 'unit' => 's', 'price_cents' => 'i', 'tax_rate' => 'i', 'active' => 'b'],
        'product_store' => ['id' => 's', 'product_id' => 's', 'store_id' => 's', 'price_cents' => 'i', 'min_stock' => 'i'],
        'customers' => ['id' => 's', 'name' => 's', 'tax_id' => 's', 'email' => 's', 'phone' => 's', 'address' => 's', 'notes' => 's'],
        'suppliers' => ['id' => 's', 'name' => 's', 'tax_id' => 's', 'contact_name' => 's', 'email' => 's', 'phone' => 's', 'address' => 's'],
        'stores' => ['id' => 's', 'code' => 's', 'name' => 's', 'address' => 's', 'phone' => 's', 'tax_id' => 's', 'locale' => 's', 'active' => 'b'],
        'registers' => ['id' => 's', 'store_id' => 's', 'code' => 's', 'name' => 's', 'active' => 'b'],
        'users' => ['id' => 's', 'name' => 's', 'email' => 's', 'locale' => 's', 'active' => 'b', 'pin_hash' => 's'],
    ];

    /**
     * Changes of every synced table in the window (since, upto], scoped to the device's store.
     *
     * Consistency: ChangeCounter::next() increments a single row inside the writer's transaction, so writers
     * serialize until commit and every row with change_number <= upto is already committed when upto is read.
     *
     * @return array<string, mixed>
     */
    public function pull(Device $device, int $since, int $limit): array
    {
        $register = Register::query()->findOrFail($device->register_id);
        $storeId = $register->store_id;
        // Never move the cursor back (e.g. a server restored from an older backup).
        $initialUpto = max($since, ChangeCounter::current());
        $upto = $initialUpto;

        $rows = $this->fetch($storeId, $since, $upto, $limit + 1);

        // Cut at the smallest safe change_number of the truncated tables; ties at the cut would be lost, so cut before them.
        $cuts = [];
        foreach ($rows as $list) {
            if (count($list) > $limit) {
                $last = $list[$limit - 1]->change_number;
                $cuts[] = $list[$limit]->change_number === $last ? $last - 1 : $last;
            }
        }
        if ($cuts !== []) {
            $upto = min($cuts);
            if ($upto <= $since) {
                // A single change_number holds more than $limit rows: send all of it (exceeds the limit) to keep advancing.
                $upto = $since + 1;
                $rows = $this->fetch($storeId, $since, $upto, null);
            } else {
                $rows = array_map(fn ($list) => array_values(array_filter($list, fn ($row) => $row->change_number <= $upto)), $rows);
            }
        }

        return [
            'since' => $since,
            'upto' => $upto,
            'has_more' => $upto < $initialUpto,
            'schema_version' => (int) DB::table('schema_versions')->max('version'),
            'server_time' => now()->toIso8601ZuluString(),
            'changes' => $this->format($rows, $storeId),
            // shortcut: full roles snapshot each pull, fine while roles stay few; add a change_number to roles when that grows.
            'roles' => $this->roles(),
        ];
    }

    /**
     * Raw rows per table ordered by change_number then id; soft-deleted rows are included as tombstones.
     *
     * @return array<string, array<int, \stdClass>>
     */
    private function fetch(string $storeId, int $since, int $upto, ?int $take): array
    {
        $rows = [];
        foreach (self::TABLES as $table => $columns) {
            $query = DB::table($table)
                ->select([...array_keys($columns), ...self::DATES, 'change_number'])
                ->where('change_number', '>', $since)
                ->where('change_number', '<=', $upto)
                ->orderBy('change_number')
                ->orderBy('id');

            match ($table) {
                'product_store' => $query->where('store_id', $storeId),
                'stores' => $query->where('id', $storeId),
                'registers' => $query->where('store_id', $storeId),
                default => null,
            };

            if ($take !== null) {
                $query->limit($take);
            }
            $rows[$table] = $query->get()->all();
        }

        return $rows;
    }

    /**
     * @param  array<string, array<int, \stdClass>>  $rows
     * @return array<string, array<int, array<string, mixed>>>
     */
    private function format(array $rows, string $storeId): array
    {
        $changes = [];
        foreach ($rows as $table => $list) {
            if ($table === 'users') {
                continue;
            }
            $changes[$table] = array_map(fn ($row) => $this->row($row, self::TABLES[$table]), $list);
        }
        $changes['users'] = $this->users($rows['users'], $storeId);

        return $changes;
    }

    /**
     * @param  array<string, string>  $columns
     * @return array<string, mixed>
     */
    private function row(\stdClass $row, array $columns): array
    {
        $out = [];
        foreach ($columns as $column => $cast) {
            $value = $row->{$column};
            $out[$column] = $value === null ? null : match ($cast) {
                'i' => (int) $value,
                'b' => (bool) $value,
                default => $value,
            };
        }
        foreach (self::DATES as $column) {
            $out[$column] = $row->{$column} === null ? null : Carbon::parse($row->{$column}, 'UTC')->toIso8601ZuluString();
        }
        $out['change_number'] = (int) $row->change_number;

        return $out;
    }

    /**
     * Users of the store plus admins; any other changed user travels as a removal marker with no personal data.
     *
     * @param  array<int, \stdClass>  $users
     * @return array<int, array<string, mixed>>
     */
    private function users(array $users, string $storeId): array
    {
        if ($users === []) {
            return [];
        }

        $ids = array_map(fn ($user) => $user->id, $users);
        $assigned = DB::table('store_user')->where('store_id', $storeId)->whereIn('user_id', $ids)->pluck('user_id')->all();

        $roleNames = [];
        $roles = DB::table(config('permission.table_names.model_has_roles').' as mhr')
            ->join(config('permission.table_names.roles').' as r', 'r.id', '=', 'mhr.role_id')
            ->where('mhr.model_type', (new User)->getMorphClass())
            ->whereIn('mhr.model_id', $ids)
            ->orderBy('r.name')
            ->get(['mhr.model_id', 'r.name']);
        foreach ($roles as $role) {
            $roleNames[$role->model_id][] = $role->name;
        }

        return array_map(function ($user) use ($assigned, $roleNames, $storeId) {
            $names = $roleNames[$user->id] ?? [];
            $isAssigned = in_array($user->id, $assigned, true);
            // Deleted or out-of-scope users only travel as a removal marker, so the register drops their PIN hash.
            if ($user->deleted_at !== null || (! $isAssigned && ! in_array(User::ADMIN_ROLE, $names, true))) {
                return ['id' => $user->id, 'change_number' => (int) $user->change_number, 'removed' => true];
            }

            return $this->row($user, self::TABLES['users']) + ['roles' => $names, 'store_ids' => $isAssigned ? [$storeId] : []];
        }, $users);
    }

    /** @return array<string, array<int, string>> */
    private function roles(): array
    {
        $roles = [];
        $rows = DB::table(config('permission.table_names.roles').' as r')
            ->leftJoin(config('permission.table_names.role_has_permissions').' as rp', 'rp.role_id', '=', 'r.id')
            ->leftJoin(config('permission.table_names.permissions').' as p', 'p.id', '=', 'rp.permission_id')
            ->orderBy('r.name')->orderBy('p.name')
            ->get(['r.name as role', 'p.name as permission']);
        foreach ($rows as $row) {
            $roles[$row->role] ??= [];
            if ($row->permission !== null) {
                $roles[$row->role][] = $row->permission;
            }
        }

        return $roles;
    }
}
