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
 * @property string $venta_id
 * @property string $producto_id
 * @property string $nombre_producto
 * @property int $cantidad Milésimas.
 * @property int $precio_unitario_centavos
 * @property int $descuento_centavos
 * @property int $tasa_iva
 * @property int $iva_centavos
 * @property int $importe_centavos
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Table('detalle_ventas')]
#[Fillable([
    'venta_id', 'producto_id', 'nombre_producto', 'cantidad', 'precio_unitario_centavos',
    'descuento_centavos', 'tasa_iva', 'iva_centavos', 'importe_centavos',
])]
class DetalleVenta extends Model
{
    use HasUuids;

    protected function casts(): array
    {
        return [
            'cantidad' => 'integer',
            'precio_unitario_centavos' => 'integer',
            'descuento_centavos' => 'integer',
            'tasa_iva' => 'integer',
            'iva_centavos' => 'integer',
            'importe_centavos' => 'integer',
        ];
    }

    public function venta(): BelongsTo
    {
        return $this->belongsTo(Venta::class);
    }

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class);
    }
}
