<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $apertura_caja_id
 * @property string $tienda_id
 * @property string $terminal_id
 * @property string $user_id
 * @property int $efectivo_esperado_centavos
 * @property int $efectivo_contado_centavos
 * @property int $diferencia_centavos
 * @property int $total_ventas_centavos
 * @property int $total_efectivo_centavos
 * @property int $total_tarjeta_centavos
 * @property int $total_transferencia_centavos
 * @property Carbon $cerrado_en
 * @property string|null $notas
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Table('cortes_caja')]
#[Fillable([
    'apertura_caja_id', 'tienda_id', 'terminal_id', 'user_id',
    'efectivo_esperado_centavos', 'efectivo_contado_centavos', 'diferencia_centavos',
    'total_ventas_centavos', 'total_efectivo_centavos', 'total_tarjeta_centavos', 'total_transferencia_centavos',
    'cerrado_en', 'notas',
])]
class CorteCaja extends Model
{
    use HasUuids;

    protected function casts(): array
    {
        return [
            'efectivo_esperado_centavos' => 'integer',
            'efectivo_contado_centavos' => 'integer',
            'diferencia_centavos' => 'integer',
            'total_ventas_centavos' => 'integer',
            'total_efectivo_centavos' => 'integer',
            'total_tarjeta_centavos' => 'integer',
            'total_transferencia_centavos' => 'integer',
            'cerrado_en' => 'datetime',
        ];
    }

    public function aperturaCaja(): BelongsTo
    {
        return $this->belongsTo(AperturaCaja::class);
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
}
