<?php

namespace App\Models\Concerns;

use App\Models\ContadorCambio;
use Illuminate\Support\Facades\DB;

trait Sincronizable
{
    public static function bootSincronizable(): void
    {
        // remember_token y updated_at solos no son cambios de negocio (p. ej. login con "recordarme").
        static::saving(function ($modelo) {
            if (! $modelo->exists || collect($modelo->getDirty())->except(['remember_token', 'updated_at'])->isNotEmpty()) {
                $modelo->numero_cambio = ContadorCambio::siguiente();
            }
        });

        // El borrado lógico solo actualiza deleted_at sin disparar "saving"; se asigna el número aquí.
        static::softDeleted(function ($modelo) {
            $modelo->numero_cambio = ContadorCambio::siguiente();
            $modelo->saveQuietly();
        });
    }

    // La transacción mantiene el bloqueo del contador hasta confirmar el modelo: sin huecos en el pull de sincronización.
    public function save(array $options = [])
    {
        return DB::transaction(fn () => parent::save($options));
    }

    /** Fuerza un nuevo numero_cambio (p. ej. cambió una pivote); touch() no sirve porque "saving" ignora updated_at. */
    public function marcarCambio(): void
    {
        DB::transaction(function () {
            $this->numero_cambio = ContadorCambio::siguiente();
            $this->saveQuietly();
        });
    }

    public function delete()
    {
        return DB::transaction(fn () => parent::delete());
    }
}
