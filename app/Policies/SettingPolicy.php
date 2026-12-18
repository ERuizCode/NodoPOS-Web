<?php

namespace App\Policies;

use App\Models\User;

class SettingPolicy
{
    public function update(User $user): bool
    {
        return $user->can('manage settings');
    }
}
