<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class UserService
{
    /**
     * @param  array<string, mixed>  $attributes
     * @param  array<int, string>  $storeIds
     * @param  array<int, string>  $roleNames
     */
    public function save(User $user, array $attributes, array $storeIds, array $roleNames): User
    {
        return DB::transaction(function () use ($user, $attributes, $storeIds, $roleNames) {
            $user->fill(Arr::only($attributes, ['name', 'email', 'locale', 'active']));

            if (! empty($attributes['password'])) {
                $user->password = $attributes['password'];
            }

            $user->save();

            $user->assignStores($storeIds);
            $user->syncRoles($roleNames);
            $user->markChanged();

            if (! $user->active) {
                DB::table('sessions')->where('user_id', $user->id)->delete();
            }

            return $user;
        });
    }
}
