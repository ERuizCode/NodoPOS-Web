<?php

namespace Tests\Feature;

use App\Models\CashMovement;
use App\Models\Register;
use App\Models\RegisterOpening;
use App\Models\Store;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CashMovementTest extends TestCase
{
    use RefreshDatabase;

    private Store $store;

    private Register $register;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->store = Store::factory()->create(['code' => 'T01']);
        $this->register = Register::factory()->create(['store_id' => $this->store->id, 'code' => 'C01']);
    }

    /** @param  array<int, string>  $permissions */
    private function user(array $permissions, ?Store $store = null): User
    {
        $user = User::factory()->create();
        $user->givePermissionTo($permissions);
        $user->assignStores([($store ?? $this->store)->id]);

        return $user;
    }

    private function openFor(User $user, string $status = 'open'): RegisterOpening
    {
        return RegisterOpening::create([
            'store_id' => $this->store->id,
            'register_id' => $this->register->id,
            'user_id' => $user->id,
            'opening_float_cents' => 10000,
            'opened_at' => now(),
            'status' => $status,
        ]);
    }

    public function test_records_in_and_out_and_lists_them_on_the_close_view(): void
    {
        $cashier = $this->user(['manage cash', 'close register']);
        $opening = $this->openFor($cashier);

        $this->actingAs($cashier)->post(route('register.cash-movements.store', $opening), [
            'type' => 'in', 'amount' => '150.50', 'reason' => 'Change fund',
        ])->assertRedirect();

        $this->travel(1)->minutes();

        $this->actingAs($cashier)->post(route('register.cash-movements.store', $opening), [
            'type' => 'out', 'amount' => '20', 'reason' => 'Buy ice',
        ])->assertRedirect();

        $this->assertDatabaseHas('cash_movements', [
            'register_opening_id' => $opening->id, 'store_id' => $this->store->id, 'register_id' => $this->register->id,
            'user_id' => $cashier->id, 'type' => 'in', 'amount_cents' => 15050, 'reason' => 'Change fund',
        ]);
        $this->assertDatabaseHas('cash_movements', ['type' => 'out', 'amount_cents' => 2000, 'reason' => 'Buy ice']);
        $this->assertSame(2, CashMovement::count());

        $this->actingAs($cashier)->get(route('register.show'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('register/Close')
                ->where('canManageCash', true)
                ->has('cashMovements', 2)
                ->where('cashMovements.0.type', 'in')
                ->where('cashMovements.0.amount_cents', 15050)
                ->where('cashMovements.0.reason', 'Change fund')
                ->where('cashMovements.0.user', $cashier->name)
                ->where('cashMovements.1.type', 'out')
                ->where('summary.cash_in_cents', 15050)
                ->where('summary.cash_out_cents', 2000)
                ->where('summary.expected_cash_cents', 10000 + 15050 - 2000));
    }

    public function test_another_users_opening_is_forbidden(): void
    {
        $owner = $this->user(['manage cash']);
        $other = $this->user(['manage cash']);
        $opening = $this->openFor($owner);

        $this->actingAs($other)->post(route('register.cash-movements.store', $opening), [
            'type' => 'in', 'amount' => '10', 'reason' => 'test',
        ])->assertForbidden();
        $this->assertSame(0, CashMovement::count());
        $this->actingAs($owner)->get(route('register.close.form', $opening))->assertForbidden();
    }

    public function test_closed_opening_and_invalid_input_are_rejected(): void
    {
        $cashier = $this->user(['manage cash']);
        $closed = $this->openFor($cashier, 'closed');

        $this->actingAs($cashier)->post(route('register.cash-movements.store', $closed), [
            'type' => 'in', 'amount' => '10', 'reason' => 'test',
        ])->assertSessionHasErrors(['amount' => __('cash_movements.not_open')]);
        $this->assertSame(0, CashMovement::count());

        $open = $this->openFor($cashier);
        $this->actingAs($cashier)->post(route('register.cash-movements.store', $open), [
            'type' => 'sideways', 'amount' => '0', 'reason' => 'ab',
        ])->assertSessionHasErrors(['type', 'amount', 'reason']);

        // A sub-cent amount would round to a 0-cent movement.
        $this->actingAs($cashier)->post(route('register.cash-movements.store', $open), [
            'type' => 'in', 'amount' => '0.001', 'reason' => 'test',
        ])->assertSessionHasErrors(['amount']);
        $this->actingAs($cashier)->post(route('register.cash-movements.store', $open), [
            'type' => 'in', 'amount' => '10.005', 'reason' => 'test',
        ])->assertSessionHasErrors(['amount']);
        $this->assertSame(0, CashMovement::count());
    }

    public function test_requires_the_permission_and_store_access(): void
    {
        $seller = $this->user(['sell']);
        $own = $this->openFor($seller);

        $this->actingAs($seller)->post(route('register.cash-movements.store', $own), [
            'type' => 'in', 'amount' => '10', 'reason' => 'test',
        ])->assertForbidden();

        $cashier = $this->user(['manage cash']);
        $opening = $this->openFor($cashier);
        $cashier->assignStores([]);

        $this->actingAs($cashier)->post(route('register.cash-movements.store', $opening), [
            'type' => 'in', 'amount' => '10', 'reason' => 'test',
        ])->assertForbidden();
        $this->assertSame(0, CashMovement::count());
    }
}
