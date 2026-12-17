<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('manage users');
    }

    public function create(User $actor): bool
    {
        return $actor->can('manage users');
    }

    public function update(User $actor, User $target): bool
    {
        return $actor->can('manage users')
            && (! $target->hasRole(User::ADMIN_ROLE) || $actor->hasRole(User::ADMIN_ROLE))
            && ! $this->isAbove($actor, $target);
    }

    public function delete(User $actor, User $target): bool
    {
        return $actor->can('manage users')
            && $actor->id !== $target->id
            && (! $target->hasRole(User::ADMIN_ROLE) || $actor->hasRole(User::ADMIN_ROLE))
            && ! $this->isAbove($actor, $target);
    }

    /**
     * A non-admin cannot manage a user who has permissions the actor lacks.
     */
    private function isAbove(User $actor, User $target): bool
    {
        return ! $actor->hasRole(User::ADMIN_ROLE)
            && $target->getAllPermissions()->pluck('name')->diff($actor->getAllPermissions()->pluck('name'))->isNotEmpty();
    }
}
