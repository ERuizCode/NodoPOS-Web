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
 * @property string $compra_id
 * @property string $producto_id
 * @property int $cantidad Milésimas.
 * @property int $costo_unitario_centavos
 * @property int $importe_centavos
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Table('detalle_compras')]
#[Fillable(['compra_id', 'producto_id', 'cantidad', 'costo_unitario_centavos', 'importe_centavos'])]
class DetalleCompra extends Model
{
    use HasUuids;

    protected function casts(): array
    {
        return [
            'cantidad' => 'integer',
            'costo_unitario_centavos' => 'integer',
            'importe_centavos' => 'integer',
        ];
    }

    public function compra(): BelongsTo
    {
        return $this->belongsTo(Compra::class);
    }

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class);
    }
}
