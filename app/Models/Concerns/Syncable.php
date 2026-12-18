<?php

namespace App\Models\Concerns;

use App\Models\ChangeCounter;
use Illuminate\Support\Facades\DB;

trait Syncable
{
    public static function bootSyncable(): void
    {
        // remember_token, updated_at and appearance alone are not business changes (login "remember me", a personal look that is never synced).
        static::saving(function ($model) {
            if (! $model->exists || array_diff_key($model->getDirty(), ['remember_token' => true, 'updated_at' => true, 'appearance' => true]) !== []) {
                $model->change_number = ChangeCounter::next();
            }
        });

        // Soft delete only updates deleted_at without firing "saving"; the number is assigned here.
        static::softDeleted(function ($model) {
            $model->change_number = ChangeCounter::next();
            $model->saveQuietly();
        });
    }

    // The transaction keeps the counter lock until the model is committed: no gaps in the sync pull.
    public function save(array $options = [])
    {
        return DB::transaction(fn () => parent::save($options));
    }

    /** Forces a new change_number (e.g. a pivot changed); touch() will not do because "saving" ignores updated_at. */
    public function markChanged(): void
    {
        DB::transaction(function () {
            $this->change_number = ChangeCounter::next();
            $this->saveQuietly();
        });
    }

    public function delete()
    {
        return DB::transaction(fn () => parent::delete());
    }
}
