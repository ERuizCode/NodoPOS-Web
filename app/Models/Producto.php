<?php

namespace App\Models;

use App\Models\Concerns\Sincronizable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string|null $categoria_id
 * @property string|null $codigo_barras
 * @property string|null $sku
 * @property string $nombre
 * @property string|null $descripcion
 * @property string $unidad
 * @property int $precio_centavos
 * @property int $tasa_iva Puntos base (1600 = 16 %).
 * @property bool $activo
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property int $numero_cambio
 */
#[Fillable(['categoria_id', 'codigo_barras', 'sku', 'nombre', 'descripcion', 'unidad', 'precio_centavos', 'tasa_iva', 'activo'])]
class Producto extends Model
{
    use HasUuids, Sincronizable, SoftDeletes;

    public const UNIDADES = ['pieza', 'kg', 'g', 'litro', 'metro', 'caja'];

    protected function casts(): array
    {
        return [
            'precio_centavos' => 'integer',
            'tasa_iva' => 'integer',
            'activo' => 'boolean',
        ];
    }

    public function categoria(): BelongsTo
    {
        return $this->belongsTo(Categoria::class);
    }

    public function preciosTienda(): HasMany
    {
        return $this->hasMany(ProductoTienda::class);
    }

    public function movimientos(): HasMany
    {
        return $this->hasMany(MovimientoInventario::class);
    }

    /** Existencia en milésimas: suma de los movimientos de la tienda. */
    public function stockEn(Tienda|string $tienda): int
    {
        // shortcut: suma en cada llamada, cachear cuando haya muchos movimientos
        return (int) $this->movimientos()
            ->where('tienda_id', $tienda instanceof Tienda ? $tienda->id : $tienda)
            ->sum('cantidad');
    }
}
