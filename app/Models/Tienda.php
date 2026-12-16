<?php

namespace App\Models;

use App\Models\Concerns\Sincronizable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $codigo
 * @property string $nombre
 * @property string|null $direccion
 * @property string|null $telefono
 * @property string|null $rfc
 * @property string $idioma
 * @property bool $activo
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property int $numero_cambio
 */
#[Fillable(['codigo', 'nombre', 'direccion', 'telefono', 'rfc', 'idioma', 'activo'])]
class Tienda extends Model
{
    use HasUuids, Sincronizable, SoftDeletes;

    protected function casts(): array
    {
        return ['activo' => 'boolean'];
    }

    public function terminales(): HasMany
    {
        return $this->hasMany(Terminal::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withTimestamps();
    }

    public function preciosProducto(): HasMany
    {
        return $this->hasMany(ProductoTienda::class);
    }

    public function ventas(): HasMany
    {
        return $this->hasMany(Venta::class);
    }
}
