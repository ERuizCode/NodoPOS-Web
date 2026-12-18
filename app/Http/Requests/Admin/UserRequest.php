<?php

namespace App\Http\Requests\Admin;

use App\Concerns\PasswordValidationRules;
use App\Http\Middleware\SetLocale;
use App\Models\Role;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UserRequest extends FormRequest
{
    use PasswordValidationRules;

    /**
     * Authorize before validating so an unauthorized user never sees validation errors.
     */
    public function authorize(): bool
    {
        $user = $this->route('user');

        return $user instanceof User
            ? $this->user()->can('update', $user)
            : $this->user()->can('create', User::class);
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => Str::lower($this->input('email'))]);
        }

        // An empty selection posts the key as an empty string so it still clears roles/stores.
        foreach (['roles', 'stores'] as $key) {
            if (array_key_exists($key, $this->all()) && $this->input($key) === null) {
                $this->merge([$key => []]);
            }
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $passwordRules = $this->passwordRules();

        if ($this->route('user') instanceof User) {
            $passwordRules[0] = 'nullable';
        }

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                // The database unique index includes soft-deleted users, so no withoutTrashed() here.
                Rule::unique('users', 'email')->ignore($this->route('user')),
            ],
            'password' => $passwordRules,
            'pin' => ['nullable', 'string', 'regex:/^\d{4,6}\z/'],
            'clear_pin' => ['sometimes', 'boolean'],
            'locale' => ['nullable', Rule::in(SetLocale::locales())],
            'active' => ['required', 'boolean'],
            'stores' => ['sometimes', 'array'],
            'stores.*' => ['uuid', Rule::exists('stores', 'id')->withoutTrashed()],
            'roles' => ['sometimes', 'array'],
            'roles.*' => [Rule::exists('roles', 'name')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['pin' => __('pin.pin')];
    }

    /**
     * Requested roles as stored in the database: MySQL matches names case-insensitively, so
     * checks and assignment must both use these canonical names (e.g. 'ADMIN' is 'admin').
     *
     * @return array<int, string>
     */
    public function roleNames(): array
    {
        $roles = $this->input('roles', []);
        $names = is_array($roles) ? array_values(array_filter($roles, 'is_string')) : [];

        return $names === [] ? [] : Role::whereIn('name', $names)->pluck('name')->all();
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                $target = $this->route('user');
                $actor = $this->user();
                $requestedRoles = $this->roleNames();
                $newActive = $this->boolean('active');

                // Non-admins can only assign roles whose permissions are all within their own.
                if (! $actor->hasRole(User::ADMIN_ROLE) && $requestedRoles !== []) {
                    $own = $actor->getAllPermissions()->pluck('name');
                    $higher = Role::with('permissions')->whereIn('name', $requestedRoles)->get()
                        ->contains(fn (Role $role) => $role->permissions->pluck('name')->diff($own)->isNotEmpty());

                    if ($higher) {
                        $validator->errors()->add('roles', __('users.cannot_assign_higher_role'));
                    }
                }

                if (! $target instanceof User) {
                    if (in_array(User::ADMIN_ROLE, $requestedRoles, true) && ! $actor->hasRole(User::ADMIN_ROLE)) {
                        $validator->errors()->add('roles', __('users.only_admin_grants_admin'));
                    }

                    return;
                }

                $currentRoles = $target->getRoleNames()->all();
                $sort = function (array $names): array {
                    sort($names);

                    return $names;
                };

                if ($target->is($actor)) {
                    if (! $newActive) {
                        $validator->errors()->add('active', __('users.cannot_deactivate_self'));
                    }

                    if ($sort($currentRoles) !== $sort($requestedRoles)) {
                        $validator->errors()->add('roles', __('users.cannot_change_own_roles'));
                    }
                }

                if ($target->active && ! $newActive && ($opening = $target->openRegisterSession())) {
                    $validator->errors()->add('active', __('users.has_open_register', ['register' => $opening->register->name]));
                }

                $wasAdmin = in_array(User::ADMIN_ROLE, $currentRoles, true);
                $isAdmin = in_array(User::ADMIN_ROLE, $requestedRoles, true);

                if ($wasAdmin !== $isAdmin && ! $actor->hasRole(User::ADMIN_ROLE)) {
                    $validator->errors()->add('roles', __('users.only_admin_grants_admin'));
                }

                if ($wasAdmin && $target->active && (! $isAdmin || ! $newActive)) {
                    $anotherActiveAdmin = User::role(User::ADMIN_ROLE)
                        ->where('active', true)
                        ->whereKeyNot($target->id)
                        ->exists();

                    if (! $anotherActiveAdmin) {
                        if (! $isAdmin) {
                            $validator->errors()->add('roles', __('users.last_admin'));
                        }

                        if (! $newActive) {
                            $validator->errors()->add('active', __('users.last_admin'));
                        }
                    }
                }
            },
        ];
    }
}
