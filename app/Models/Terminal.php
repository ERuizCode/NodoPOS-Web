<?php

namespace App\Models;

use App\Models\Concerns\Sincronizable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $tienda_id
 * @property string $codigo
 * @property string $nombre
 * @property bool $activo
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property int $numero_cambio
 */
#[Table('terminales')]
#[Fillable(['tienda_id', 'codigo', 'nombre', 'activo'])]
class Terminal extends Model
{
    use HasUuids, Sincronizable, SoftDeletes;

    protected function casts(): array
    {
        return ['activo' => 'boolean'];
    }

    public function tienda(): BelongsTo
    {
        return $this->belongsTo(Tienda::class);
    }

    public function dispositivo(): HasOne
    {
        return $this->hasOne(Dispositivo::class);
    }

    public function ventas(): HasMany
    {
        return $this->hasMany(Venta::class);
    }

    public function aperturasCaja(): HasMany
    {
        return $this->hasMany(AperturaCaja::class);
    }
}
