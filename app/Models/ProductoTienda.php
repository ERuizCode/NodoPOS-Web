<?php

namespace App\Models;

use App\Models\Concerns\Sincronizable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $producto_id
 * @property string $tienda_id
 * @property int|null $precio_centavos Null = precio base del producto.
 * @property int $stock_minimo Milésimas.
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property int $numero_cambio
 */
#[Table('producto_tienda')]
#[Fillable(['producto_id', 'tienda_id', 'precio_centavos', 'stock_minimo'])]
class ProductoTienda extends Model
{
    use HasUuids, Sincronizable, SoftDeletes;

    protected function casts(): array
    {
        return [
            'precio_centavos' => 'integer',
            'stock_minimo' => 'integer',
        ];
    }

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class);
    }

    public function tienda(): BelongsTo
    {
        return $this->belongsTo(Tienda::class);
    }
}
