<?php

namespace Database\Seeders;

use App\Models\Terminal;
use App\Models\Tienda;
use Illuminate\Database\Seeder;

class TiendaSeeder extends Seeder
{
    public function run(): void
    {
        $tienda = Tienda::withTrashed()->firstOrCreate(['codigo' => 'T01'], ['nombre' => 'Tienda principal', 'idioma' => 'es']);
        $terminal = Terminal::withTrashed()->firstOrCreate(['tienda_id' => $tienda->id, 'codigo' => 'C01'], ['nombre' => 'Caja 1']);

        foreach ([$tienda, $terminal] as $modelo) {
            if ($modelo->trashed()) {
                $modelo->restore();
            }
        }
    }
}
