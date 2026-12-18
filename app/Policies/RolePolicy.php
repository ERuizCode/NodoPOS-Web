<?php

namespace App\Policies;

use App\Models\Role;
use App\Models\User;

class RolePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('manage roles');
    }

    public function create(User $user): bool
    {
        return $user->can('manage roles');
    }

    public function update(User $user, Role $role): bool
    {
        return $user->can('manage roles') && $role->name !== User::ADMIN_ROLE && ! $this->isAboveOrOwn($user, $role);
    }

    public function delete(User $user, Role $role): bool
    {
        return $user->can('manage roles') && $role->name !== User::ADMIN_ROLE && ! $role->isBase() && ! $this->isAboveOrOwn($user, $role);
    }

    /**
     * Non-admins cannot touch a role they hold or one that has permissions they lack.
     */
    private function isAboveOrOwn(User $user, Role $role): bool
    {
        if ($user->hasRole(User::ADMIN_ROLE)) {
            return false;
        }

        return $user->hasRole($role->name)
            || $role->permissions->pluck('name')->diff($user->getAllPermissions()->pluck('name'))->isNotEmpty();
    }
}
