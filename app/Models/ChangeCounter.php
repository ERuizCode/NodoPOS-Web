<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * @property string $name
 * @property int $value
 */
class ChangeCounter extends Model
{
    protected $primaryKey = 'name';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** Increments the global counter and returns the new value; must be called inside a transaction. */
    public static function next(): int
    {
        DB::table('change_counters')->where('name', 'global')->increment('value');

        return (int) DB::table('change_counters')->where('name', 'global')->value('value');
    }

    /** Current value of the global counter, without incrementing it. */
    public static function current(): int
    {
        return (int) DB::table('change_counters')->where('name', 'global')->value('value');
    }
}
