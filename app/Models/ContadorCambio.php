<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * @property string $clave
 * @property int $valor
 */
class ContadorCambio extends Model
{
    protected $table = 'contador_cambios';

    protected $primaryKey = 'clave';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** Incrementa el contador global y devuelve el nuevo valor; debe llamarse dentro de una transacción. */
    public static function siguiente(): int
    {
        DB::table('contador_cambios')->where('clave', 'global')->increment('valor');

        return (int) DB::table('contador_cambios')->where('clave', 'global')->value('valor');
    }
}
