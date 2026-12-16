<?php

namespace App\Models;

use App\Models\Concerns\Sincronizable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $nombre
 * @property string|null $rfc
 * @property string|null $email
 * @property string|null $telefono
 * @property string|null $direccion
 * @property string|null $notas
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property int $numero_cambio
 */
#[Fillable(['nombre', 'rfc', 'email', 'telefono', 'direccion', 'notas'])]
class Cliente extends Model
{
    use HasUuids, Sincronizable, SoftDeletes;

    public function ventas(): HasMany
    {
        return $this->hasMany(Venta::class);
    }
}
