<?php

namespace App\Models;

use App\Models\Concerns\Sincronizable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $nombre
 * @property string|null $rfc
 * @property string|null $contacto
 * @property string|null $email
 * @property string|null $telefono
 * @property string|null $direccion
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property int $numero_cambio
 */
#[Table('proveedores')]
#[Fillable(['nombre', 'rfc', 'contacto', 'email', 'telefono', 'direccion'])]
class Proveedor extends Model
{
    use HasUuids, Sincronizable, SoftDeletes;

    public function compras(): HasMany
    {
        return $this->hasMany(Compra::class);
    }
}
