<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $tienda_id
 * @property string|null $terminal_id
 * @property string $producto_id
 * @property string|null $user_id
 * @property string $tipo
 * @property int $cantidad Milésimas, con signo.
 * @property string|null $origen_type
 * @property string|null $origen_id
 * @property string|null $notas
 * @property Carbon $ocurrido_en
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Table('movimientos_inventario')]
#[Fillable(['tienda_id', 'terminal_id', 'producto_id', 'user_id', 'tipo', 'cantidad', 'origen_type', 'origen_id', 'notas', 'ocurrido_en'])]
class MovimientoInventario extends Model
{
    use HasUuids;

    public const TIPOS = ['entrada', 'venta', 'ajuste', 'devolucion', 'traspaso'];

    protected function casts(): array
    {
        return [
            'cantidad' => 'integer',
            'ocurrido_en' => 'datetime',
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

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function origen(): MorphTo
    {
        return $this->morphTo();
    }
}
