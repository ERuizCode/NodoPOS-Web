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
 * @property string $terminal_id
 * @property string $codigo_hash Hash del código; nunca el código.
 * @property Carbon $expira_en
 * @property Carbon|null $usado_en
 * @property string $user_id
 * @property string|null $dispositivo_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Table('codigos_vinculacion')]
#[Fillable(['terminal_id', 'codigo_hash', 'expira_en', 'usado_en', 'user_id', 'dispositivo_id'])]
class CodigoVinculacion extends Model
{
    use HasUuids;

    protected function casts(): array
    {
        return [
            'expira_en' => 'datetime',
            'usado_en' => 'datetime',
        ];
    }

    public function terminal(): BelongsTo
    {
        return $this->belongsTo(Terminal::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function dispositivo(): BelongsTo
    {
        return $this->belongsTo(Dispositivo::class);
    }
}
