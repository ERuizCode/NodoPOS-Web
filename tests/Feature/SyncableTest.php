<?php

namespace Tests\Feature;

use App\Models\ChangeCounter;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SyncableTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_change_increases_the_change_number(): void
    {
        $user = User::factory()->create();
        $created = $user->change_number;

        $user->update(['name' => 'Another name']);
        $updated = $user->change_number;

        $user->delete();
        $deleted = User::withTrashed()->find($user->id)->change_number;

        $user->restore();
        $restored = User::find($user->id)->change_number;

        $this->assertGreaterThan(0, $created);
        $this->assertGreaterThan($created, $updated);
        $this->assertGreaterThan($updated, $deleted);
        $this->assertGreaterThan($deleted, $restored);
        $this->assertSame($restored, ChangeCounter::findOrFail('global')->value);
    }

    public function test_saving_without_changes_does_not_increase_the_counter(): void
    {
        $user = User::factory()->create();
        $before = ChangeCounter::findOrFail('global')->value;

        $user->save();
        $user->update(['remember_token' => 'another-token']);

        $this->assertSame($before, ChangeCounter::findOrFail('global')->value);
    }
}
