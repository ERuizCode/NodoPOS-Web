<?php

namespace App\Http\Requests\Admin;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class RoleRequest extends FormRequest
{
    /**
     * Authorize before validating so an unauthorized user never sees validation errors.
     */
    public function authorize(): bool
    {
        $role = $this->route('role');

        // Gate::before lets admins bypass the policy, so the admin role is blocked here too.
        return $role instanceof Role
            ? $role->name !== User::ADMIN_ROLE && $this->user()->can('update', $role)
            : $this->user()->can('create', Role::class);
    }

    protected function prepareForValidation(): void
    {
        // An empty selection posts the key as an empty string so it still clears permissions.
        if (array_key_exists('permissions', $this->all()) && $this->input('permissions') === null) {
            $this->merge(['permissions' => []]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:125',
                Rule::unique('roles', 'name')
                    ->where('guard_name', 'web')
                    ->ignore($this->route('role')),
            ],
            'permissions' => ['sometimes', 'array'],
            'permissions.*' => ['string', Rule::in(Arr::flatten(RolesAndPermissionsSeeder::MODULES))],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                $actor = $this->user();
                $requested = array_filter((array) $this->input('permissions', []), 'is_string');

                // Non-admins cannot grant permissions they do not have themselves.
                if (! $actor->hasRole(User::ADMIN_ROLE) && array_diff($requested, $actor->getAllPermissions()->pluck('name')->all()) !== []) {
                    $validator->errors()->add('permissions', __('roles.cannot_grant_permission'));
                }

                $role = $this->route('role');
                $name = $this->input('name');

                // MySQL compares names case-insensitively; SQLite does not, so check explicitly.
                if (is_string($name) && Role::whereRaw('lower(name) = ?', [Str::lower($name)])
                    ->when($role instanceof Role ? $role->getKey() : null, fn ($query, $key) => $query->whereKeyNot($key))
                    ->exists()) {
                    $validator->errors()->add('name', __('validation.unique', ['attribute' => 'name']));
                }

                if ($role instanceof Role
                    && array_key_exists($role->name, RolesAndPermissionsSeeder::ROLES)
                    && $this->input('name') !== $role->name) {
                    $validator->errors()->add('name', __('roles.base_name_locked'));
                }
            },
        ];
    }
}
