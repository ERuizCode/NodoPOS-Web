<?php

namespace Database\Seeders;

use App\Models\Register;
use App\Models\Store;
use Illuminate\Database\Seeder;

class StoreSeeder extends Seeder
{
    public function run(): void
    {
        $store = Store::withTrashed()->firstOrCreate(['code' => 'T01'], ['name' => 'Tienda principal', 'locale' => 'es']);
        $register = Register::withTrashed()->firstOrCreate(['store_id' => $store->id, 'code' => 'C01'], ['name' => 'Caja 1']);

        foreach ([$store, $register] as $model) {
            if ($model->trashed()) {
                $model->restore();
            }
        }
    }
}
