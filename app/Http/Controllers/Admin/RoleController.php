<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\FiltersQueries;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RoleRequest;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\PermissionRegistrar;

class RoleController extends Controller
{
    use FiltersQueries;

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Role::class);

        $search = trim((string) $request->query('search'));
        $actor = $request->user();
        $allPermissions = Permission::query()->count();

        $roles = Role::query()
            ->select(['id', 'name'])
            ->with('permissions:id,name')
            ->withCount(['users', 'permissions'])
            ->when($search !== '', fn ($query) => $query->whereRaw("name like ? escape '!'", [$this->like($search)]))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Role $role) => [
                'id' => $role->id,
                'name' => $role->name,
                'label' => $this->label($role->name),
                'is_base' => $role->isBase(),
                'users_count' => $role->users_count,
                'permissions_count' => $role->name === User::ADMIN_ROLE ? $allPermissions : $role->permissions_count,
                'can_edit' => $role->name !== User::ADMIN_ROLE && $actor->can('update', $role),
                'can_delete' => $role->name !== User::ADMIN_ROLE && ! $role->isBase() && $actor->can('delete', $role),
            ]);

        return Inertia::render('admin/roles/Index', [
            'roles' => $roles,
            'filters' => ['search' => $search],
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', Role::class);

        return Inertia::render('admin/roles/Form', $this->formProps(null));
    }

    public function store(RoleRequest $request): RedirectResponse
    {
        $data = $request->validated();

        DB::transaction(function () use ($data) {
            Role::create(['name' => $data['name'], 'guard_name' => 'web'])
                ->syncPermissions($data['permissions'] ?? []);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('roles.created')]);

        return to_route('admin.roles.index');
    }

    public function edit(Role $role): Response
    {
        // Gate::before lets admins bypass the policy, so the admin role is blocked explicitly.
        abort_if($role->name === User::ADMIN_ROLE, 403);
        Gate::authorize('update', $role);

        return Inertia::render('admin/roles/Form', $this->formProps($role));
    }

    public function update(RoleRequest $request, Role $role): RedirectResponse
    {
        $data = $request->validated();

        DB::transaction(function () use ($data, $role) {
            if (! $role->isBase()) {
                $role->update(['name' => $data['name']]);
            }

            $role->syncPermissions($data['permissions'] ?? []);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('roles.updated')]);

        return to_route('admin.roles.index');
    }

    public function destroy(Role $role): RedirectResponse
    {
        // Gate::before lets admins bypass the policy, so base roles are blocked explicitly.
        abort_if($role->isBase(), 403);
        Gate::authorize('delete', $role);

        if ($role->users()->exists()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('roles.has_users')]);

            return back();
        }

        $role->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('roles.deleted')]);

        return to_route('admin.roles.index');
    }

    /**
     * @return array<string, mixed>
     */
    private function formProps(?Role $role): array
    {
        return [
            'role' => $role ? [
                'id' => $role->id,
                'name' => $role->name,
                'label' => $this->label($role->name),
                'is_base' => $role->isBase(),
                'permissions' => $role->permissions()->pluck('name')->all(),
            ] : null,
            'modules' => collect(RolesAndPermissionsSeeder::MODULES)
                ->map(fn (array $permissions, string $key) => [
                    'key' => $key,
                    'label' => __('permissions.modules.'.$key),
                    'permissions' => array_map(fn (string $name) => [
                        'name' => $name,
                        'label' => __('permissions.'.str_replace(' ', '_', $name)),
                    ], $permissions),
                ])
                ->values()
                ->all(),
        ];
    }

    private function isBase(string $name): bool
    {
        return array_key_exists($name, RolesAndPermissionsSeeder::ROLES);
    }

    private function label(string $name): string
    {
        return $this->isBase($name) ? __('roles.'.$name) : $name;
    }
}
