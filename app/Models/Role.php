<?php

namespace App\Models;

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Spatie\Permission\Models\Role as SpatieRole;

class Role extends SpatieRole
{
    use HasUuids;

    /** Seeded roles the app depends on: their name and existence are fixed. */
    public function isBase(): bool
    {
        return array_key_exists($this->name, RolesAndPermissionsSeeder::ROLES);
    }
}
