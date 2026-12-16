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
 * @property string|null $terminal_id
 * @property string|null $proveedor_id
 * @property string $user_id
 * @property string|null $folio_proveedor
 * @property Carbon $comprada_en
 * @property int $subtotal_centavos
 * @property int $iva_centavos
 * @property int $total_centavos
 * @property string $estado
 * @property string|null $notas
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'tienda_id', 'terminal_id', 'proveedor_id', 'user_id', 'folio_proveedor', 'comprada_en',
    'subtotal_centavos', 'iva_centavos', 'total_centavos', 'estado', 'notas',
])]
class Compra extends Model
{
    use HasUuids;

    public const ESTADOS = ['registrada', 'cancelada'];

    protected function casts(): array
    {
        return [
            'comprada_en' => 'datetime',
            'subtotal_centavos' => 'integer',
            'iva_centavos' => 'integer',
            'total_centavos' => 'integer',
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

    public function proveedor(): BelongsTo
    {
        return $this->belongsTo(Proveedor::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function detalles(): HasMany
    {
        return $this->hasMany(DetalleCompra::class);
    }

    public function movimientos(): MorphMany
    {
        return $this->morphMany(MovimientoInventario::class, 'origen');
    }
}
