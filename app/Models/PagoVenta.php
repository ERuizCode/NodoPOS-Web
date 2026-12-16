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
 * @property string $metodo
 * @property int $monto_centavos
 * @property int|null $recibido_centavos
 * @property int $cambio_centavos
 * @property string|null $referencia
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Table('pagos_venta')]
#[Fillable(['venta_id', 'metodo', 'monto_centavos', 'recibido_centavos', 'cambio_centavos', 'referencia'])]
class PagoVenta extends Model
{
    use HasUuids;

    public const METODOS = ['efectivo', 'tarjeta', 'transferencia'];

    protected function casts(): array
    {
        return [
            'monto_centavos' => 'integer',
            'recibido_centavos' => 'integer',
            'cambio_centavos' => 'integer',
        ];
    }

    public function venta(): BelongsTo
    {
        return $this->belongsTo(Venta::class);
    }
}
