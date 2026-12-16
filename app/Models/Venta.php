<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $tienda_id
 * @property string $terminal_id
 * @property string $user_id
 * @property string|null $cliente_id
 * @property string|null $apertura_caja_id
 * @property string $folio
 * @property int $consecutivo
 * @property Carbon $vendida_en
 * @property int $subtotal_centavos
 * @property int $descuento_centavos
 * @property int $iva_centavos
 * @property int $total_centavos
 * @property string $estado
 * @property Carbon|null $cancelada_en
 * @property string|null $cancelada_por
 * @property string|null $motivo_cancelacion
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'tienda_id', 'terminal_id', 'user_id', 'cliente_id', 'apertura_caja_id', 'folio', 'consecutivo', 'vendida_en',
    'subtotal_centavos', 'descuento_centavos', 'iva_centavos', 'total_centavos',
    'estado', 'cancelada_en', 'cancelada_por', 'motivo_cancelacion',
])]
class Venta extends Model
{
    use HasUuids;

    public const ESTADOS = ['completada', 'cancelada'];

    protected function casts(): array
    {
        return [
            'consecutivo' => 'integer',
            'vendida_en' => 'datetime',
            'subtotal_centavos' => 'integer',
            'descuento_centavos' => 'integer',
            'iva_centavos' => 'integer',
            'total_centavos' => 'integer',
            'cancelada_en' => 'datetime',
        ];
    }

    /** Folio por caja, p. ej. T01-C02-000153. */
    public static function folio(Tienda $tienda, Terminal $terminal, int $consecutivo): string
    {
        return sprintf('%s-%s-%06d', $tienda->codigo, $terminal->codigo, $consecutivo);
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

    public function canceladaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelada_por');
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    public function aperturaCaja(): BelongsTo
    {
        return $this->belongsTo(AperturaCaja::class);
    }

    public function detalles(): HasMany
    {
        return $this->hasMany(DetalleVenta::class);
    }

    public function pagos(): HasMany
    {
        return $this->hasMany(PagoVenta::class);
    }

    public function movimientos(): MorphMany
    {
        return $this->morphMany(MovimientoInventario::class, 'origen');
    }
}
