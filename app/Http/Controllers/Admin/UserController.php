<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\FiltersQueries;
use App\Http\Controllers\Controller;
use App\Http\Middleware\SetLocale;
use App\Http\Requests\Admin\UserRequest;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use App\Services\UserService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    use FiltersQueries;

    private const BASE_ROLES = [User::ADMIN_ROLE, 'cashier', 'warehouse'];

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', User::class);

        $search = trim((string) $request->query('search'));
        $actor = $request->user();

        $users = User::query()
            ->select(['id', 'name', 'email', 'active'])
            ->with(['roles:id,name', 'stores:id,code'])
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query
                ->whereRaw("name like ? escape '!'", [$this->like($search)])
                ->orWhereRaw("email like ? escape '!'", [$this->like($search)])))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'active' => $user->active,
                'roles' => $user->roles->pluck('name')->map(fn (string $name) => $this->roleLabel($name))->all(),
                'stores' => $user->stores->pluck('code')->all(),
                'can_edit' => $actor->can('update', $user),
                'can_delete' => $actor->can('delete', $user) && $actor->id !== $user->id,
            ]);

        return Inertia::render('admin/users/Index', [
            'users' => $users,
            'filters' => ['search' => $search],
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', User::class);

        return Inertia::render('admin/users/Form', $this->formProps($request, null));
    }

    public function store(UserRequest $request, UserService $users): RedirectResponse
    {
        $data = $request->validated();

        $users->save(new User, $data, $data['stores'] ?? [], $request->roleNames());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('users.created')]);

        return to_route('admin.users.index');
    }

    public function edit(Request $request, User $user): Response
    {
        Gate::authorize('update', $user);

        return Inertia::render('admin/users/Form', $this->formProps($request, $user));
    }

    public function update(UserRequest $request, User $user, UserService $users): RedirectResponse
    {
        $data = $request->validated();

        $users->save($user, $data, $data['stores'] ?? [], $request->roleNames());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('users.updated')]);

        return to_route('admin.users.index');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        Gate::authorize('delete', $user);

        // Gate::before lets admins bypass policies, so self-deletion needs its own guard.
        if ($user->is($request->user())) {
            abort(403);
        }

        if ($user->hasRole(User::ADMIN_ROLE) && $user->active && ! User::role(User::ADMIN_ROLE)
            ->where('active', true)
            ->whereKeyNot($user->id)
            ->exists()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('users.last_admin')]);

            return back();
        }

        if ($opening = $user->openRegisterSession()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('users.has_open_register', ['register' => $opening->register->name])]);

            return back();
        }

        $user->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('users.deleted')]);

        return to_route('admin.users.index');
    }

    /**
     * @return array<string, mixed>
     */
    private function formProps(Request $request, ?User $user): array
    {
        $actor = $request->user();

        if ($user !== null) {
            $user->load(['roles', 'stores']);
        }

        $opening = $user?->openRegisterSession();

        return [
            'user' => $user ? [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'locale' => $user->locale,
                'active' => $user->active,
                'has_pin' => $user->pin_hash !== null,
                'roles' => $user->getRoleNames()->all(),
                'stores' => $user->stores->pluck('id')->all(),
            ] : null,
            'roles' => $this->roleOptions(),
            'stores' => Store::query()->orderBy('code')->get(['id', 'code', 'name']),
            'locales' => SetLocale::locales(),
            'openRegister' => $opening ? [
                'id' => $opening->id,
                'name' => $opening->register->name,
                'can_close' => $actor->can('close', $opening),
            ] : null,
            'isSelf' => $user !== null && $user->is($actor),
            'actorIsAdmin' => $actor->hasRole(User::ADMIN_ROLE),
        ];
    }

    /**
     * @return array<int, array{name: string, label: string}>
     */
    private function roleOptions(): array
    {
        return Role::query()
            ->orderBy('name')
            ->pluck('name')
            ->sortBy(fn (string $name) => in_array($name, self::BASE_ROLES, true)
                ? array_search($name, self::BASE_ROLES, true)
                : count(self::BASE_ROLES))
            ->map(fn (string $name) => [
                'name' => $name,
                'label' => $this->roleLabel($name),
            ])
            ->values()
            ->all();
    }

    private function roleLabel(string $name): string
    {
        return in_array($name, self::BASE_ROLES, true) ? __('roles.'.$name) : $name;
    }
}
