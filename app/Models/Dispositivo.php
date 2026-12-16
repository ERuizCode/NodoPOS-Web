<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\HasApiTokens;

/**
 * @property string $id
 * @property string $terminal_id
 * @property string $nombre
 * @property Carbon|null $ultima_sincronizacion
 * @property Carbon|null $revocado_en
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['terminal_id', 'nombre', 'ultima_sincronizacion', 'revocado_en'])]
class Dispositivo extends Model
{
    use HasApiTokens, HasUuids;

    protected function casts(): array
    {
        return [
            'ultima_sincronizacion' => 'datetime',
            'revocado_en' => 'datetime',
        ];
    }

    public function terminal(): BelongsTo
    {
        return $this->belongsTo(Terminal::class);
    }
}
