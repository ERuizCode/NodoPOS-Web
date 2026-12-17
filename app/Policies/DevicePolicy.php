<?php

namespace App\Policies;

use App\Models\Device;
use App\Models\User;

class DevicePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('pair devices');
    }

    public function create(User $user): bool
    {
        return $user->can('pair devices');
    }

    // Admin bypasses this through Gate::before, so DeviceService::revoke checks the store too.
    public function revoke(User $user, Device $device): bool
    {
        return $user->can('pair devices')
            && $user->canAccessStore((string) $device->register()->withTrashed()->value('store_id'));
    }
}
