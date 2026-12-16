<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $tienda_id
 * @property string $terminal_id
 * @property string $user_id
 * @property int $fondo_inicial_centavos
 * @property Carbon $abierta_en
 * @property string $estado
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Table('aperturas_caja')]
#[Fillable(['tienda_id', 'terminal_id', 'user_id', 'fondo_inicial_centavos', 'abierta_en', 'estado'])]
class AperturaCaja extends Model
{
    use HasUuids;

    public const ESTADOS = ['abierta', 'cerrada'];

    protected function casts(): array
    {
        return [
            'fondo_inicial_centavos' => 'integer',
            'abierta_en' => 'datetime',
        ];
    }

    public function tienda(): BelongsTo
    {
        return $this->belongsTo(Tienda::class);
    }

    public function terminal(): BelongsTo
    {
        return $this->belongsTo(Terminal::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function corte(): HasOne
    {
        return $this->hasOne(CorteCaja::class);
    }

    public function ventas(): HasMany
    {
        return $this->hasMany(Venta::class);
    }
}
