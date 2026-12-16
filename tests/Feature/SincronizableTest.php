<?php

namespace Tests\Feature;

use App\Models\ContadorCambio;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SincronizableTest extends TestCase
{
    use RefreshDatabase;

    public function test_cada_cambio_aumenta_el_numero_de_cambio(): void
    {
        $user = User::factory()->create();
        $creado = $user->numero_cambio;

        $user->update(['name' => 'Otro nombre']);
        $actualizado = $user->numero_cambio;

        $user->delete();
        $borrado = User::withTrashed()->find($user->id)->numero_cambio;

        $user->restore();
        $restaurado = User::find($user->id)->numero_cambio;

        $this->assertGreaterThan(0, $creado);
        $this->assertGreaterThan($creado, $actualizado);
        $this->assertGreaterThan($actualizado, $borrado);
        $this->assertGreaterThan($borrado, $restaurado);
        $this->assertSame($restaurado, ContadorCambio::findOrFail('global')->valor);
    }

    public function test_guardar_sin_cambios_no_aumenta_el_contador(): void
    {
        $user = User::factory()->create();
        $antes = ContadorCambio::findOrFail('global')->valor;

        $user->save();
        $user->update(['remember_token' => 'otro-token']);

        $this->assertSame($antes, ContadorCambio::findOrFail('global')->valor);
    }
}
