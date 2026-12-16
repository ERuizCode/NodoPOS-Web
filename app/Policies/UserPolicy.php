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
            && (! $target->hasRole('admin') || $actor->hasRole('admin'));
    }

    public function delete(User $actor, User $target): bool
    {
        return $actor->can('manage users')
            && $actor->id !== $target->id
            && (! $target->hasRole('admin') || $actor->hasRole('admin'));
    }
}
