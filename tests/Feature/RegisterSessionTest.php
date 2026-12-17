<?php

namespace Tests\Feature;

use App\Models\CashMovement;
use App\Models\Register;
use App\Models\RegisterOpening;
use App\Models\Sale;
use App\Models\SalePayment;
use App\Models\SaleReturn;
use App\Models\Store;
use App\Models\User;
use App\Services\RegisterService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RegisterSessionTest extends TestCase
{
    use RefreshDatabase;

    private int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function cashier(?Store $store = null): User
    {
        $user = User::factory()->create()->assignRole('cashier');

        if ($store !== null) {
            $user->assignStores([$store->id]);
        }

        return $user;
    }

    private function openFor(User $user, Register $register, int $floatCents = 10000): RegisterOpening
    {
        return RegisterOpening::create([
            'store_id' => $register->store_id,
            'register_id' => $register->id,
            'user_id' => $user->id,
            'opening_float_cents' => $floatCents,
            'opened_at' => now(),
            'status' => 'open',
        ]);
    }

    /**
     * @param  array<string, int>  $payments  method => cents
     */
    private function sale(RegisterOpening $opening, int $total, array $payments, string $status = 'completed'): Sale
    {
        $this->sequence++;

        $sale = Sale::create([
            'store_id' => $opening->store_id,
            'register_id' => $opening->register_id,
            'user_id' => $opening->user_id,
            'register_opening_id' => $opening->id,
            'receipt_number' => 'R-'.$this->sequence,
            'sequence' => $this->sequence,
            'sold_at' => now(),
            'subtotal_cents' => $total,
            'total_cents' => $total,
            'status' => $status,
        ]);

        foreach ($payments as $method => $amount) {
            SalePayment::create(['sale_id' => $sale->id, 'method' => $method, 'amount_cents' => $amount]);
        }

        return $sale;
    }

    public function test_store_access_helpers(): void
    {
        $mine = Store::factory()->create();
        $other = Store::factory()->create();

        $cashier = $this->cashier($mine);
        $this->assertFalse($cashier->canAccessAllStores());
        $this->assertTrue($cashier->canAccessStore($mine));
        $this->assertTrue($cashier->canAccessStore($mine->id));
        $this->assertFalse($cashier->canAccessStore($other));
        $this->assertSame([$mine->id], $cashier->accessibleStores()->pluck('id')->all());

        $admin = User::factory()->create()->assignRole('admin');
        $this->assertTrue($admin->canAccessAllStores());
        $this->assertTrue($admin->canAccessStore($other));
        $this->assertCount(2, $admin->accessibleStores()->get());
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get(route('register.show'))->assertRedirect(route('login'));
    }

    public function test_user_without_permissions_gets_forbidden(): void
    {
        $user = User::factory()->create();
        $register = Register::factory()->create();

        $this->actingAs($user)->get(route('register.show'))->assertForbidden();
        $this->actingAs($user)->post(route('register.open'), [
            'register_id' => $register->id,
            'opening_float' => '100',
        ])->assertForbidden();
    }

    public function test_cashier_only_sees_free_registers_of_assigned_stores(): void
    {
        $store = Store::factory()->create();
        $other = Store::factory()->create();
        $free = Register::factory()->for($store)->create();
        $busy = Register::factory()->for($store)->create();
        Register::factory()->for($store)->create(['active' => false]);
        Register::factory()->for($other)->create();
        $this->openFor($this->cashier($store), $busy);

        $this->actingAs($this->cashier($store))->get(route('register.show'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('register/Open')
                ->has('registers', 1)
                ->where('registers.0.id', $free->id)
                ->missing('registers.1'));
    }

    public function test_cashier_cannot_open_register_of_unassigned_store(): void
    {
        $cashier = $this->cashier(Store::factory()->create());
        $register = Register::factory()->create();

        $this->actingAs($cashier)->post(route('register.open'), [
            'register_id' => $register->id,
            'opening_float' => '100',
        ])->assertSessionHasErrors('register_id');

        $this->assertDatabaseCount('register_openings', 0);
    }

    public function test_cashier_can_open_a_register(): void
    {
        $store = Store::factory()->create();
        $register = Register::factory()->for($store)->create();
        $cashier = $this->cashier($store);

        $this->actingAs($cashier)->post(route('register.open'), [
            'register_id' => $register->id,
            'opening_float' => '150.50',
        ])->assertRedirect(route('register.show'));

        $this->assertDatabaseHas('register_openings', [
            'store_id' => $store->id,
            'register_id' => $register->id,
            'user_id' => $cashier->id,
            'opening_float_cents' => 15050,
            'status' => 'open',
        ]);

        $this->actingAs($cashier)->get(route('register.show'))
            ->assertInertia(fn (Assert $page) => $page->component('register/Close'));
    }

    public function test_cannot_open_an_already_open_register(): void
    {
        $store = Store::factory()->create();
        $register = Register::factory()->for($store)->create();
        $this->openFor($this->cashier($store), $register);

        $this->actingAs($this->cashier($store))->post(route('register.open'), [
            'register_id' => $register->id,
            'opening_float' => '100',
        ])->assertSessionHasErrors('register_id');

        $this->assertDatabaseCount('register_openings', 1);
    }

    public function test_user_cannot_have_two_open_sessions(): void
    {
        $store = Store::factory()->create();
        $cashier = $this->cashier($store);
        $this->openFor($cashier, Register::factory()->for($store)->create());
        $second = Register::factory()->for($store)->create();

        $this->actingAs($cashier)->post(route('register.open'), [
            'register_id' => $second->id,
            'opening_float' => '100',
        ])->assertSessionHasErrors('register_id');

        $this->assertDatabaseCount('register_openings', 1);
    }

    public function test_close_computes_totals_and_difference(): void
    {
        $store = Store::factory()->create();
        $cashier = $this->cashier($store);
        $opening = $this->openFor($cashier, Register::factory()->for($store)->create(), 10000);

        $this->sale($opening, 5000, ['cash' => 5000]);
        $this->sale($opening, 3000, ['card' => 1000, 'transfer' => 2000]);
        $this->sale($opening, 9999, ['cash' => 9999], 'cancelled');

        $this->actingAs($cashier)->post(route('register.close', $opening), [
            'counted_cash' => '149.00',
            'notes' => 'Short by one peso',
        ])->assertRedirect(route('register.show'));

        $this->assertDatabaseHas('register_closings', [
            'register_opening_id' => $opening->id,
            'user_id' => $cashier->id,
            'expected_cash_cents' => 15000,
            'counted_cash_cents' => 14900,
            'difference_cents' => -100,
            'sales_total_cents' => 8000,
            'cash_total_cents' => 5000,
            'card_total_cents' => 1000,
            'transfer_total_cents' => 2000,
            'notes' => 'Short by one peso',
        ]);
        $this->assertSame('closed', $opening->fresh()->status);
    }

    public function test_surplus_gives_positive_difference(): void
    {
        $store = Store::factory()->create();
        $cashier = $this->cashier($store);
        $opening = $this->openFor($cashier, Register::factory()->for($store)->create(), 10000);

        $this->actingAs($cashier)->post(route('register.close', $opening), ['counted_cash' => '105'])
            ->assertRedirect(route('register.show'));

        $this->assertDatabaseHas('register_closings', ['register_opening_id' => $opening->id, 'difference_cents' => 500]);
    }

    public function test_closing_twice_fails(): void
    {
        $store = Store::factory()->create();
        $cashier = $this->cashier($store);
        $opening = $this->openFor($cashier, Register::factory()->for($store)->create());

        $this->actingAs($cashier)->post(route('register.close', $opening), ['counted_cash' => '100']);
        $this->actingAs($cashier)->post(route('register.close', $opening), ['counted_cash' => '100'])
            ->assertSessionHasErrors('counted_cash');

        $this->assertDatabaseCount('register_closings', 1);
    }

    public function test_admin_closing_twice_fails_too(): void
    {
        $store = Store::factory()->create();
        $opening = $this->openFor($this->cashier($store), Register::factory()->for($store)->create());
        $admin = User::factory()->create()->assignRole('admin');

        $this->actingAs($admin)->post(route('register.close', $opening), ['counted_cash' => '100']);
        $this->actingAs($admin)->post(route('register.close', $opening), ['counted_cash' => '100'])
            ->assertSessionHasErrors('counted_cash');

        $this->assertDatabaseCount('register_closings', 1);
        $this->actingAs($admin)->get(route('register.close.form', $opening))->assertRedirect(route('register.show'));
    }

    public function test_another_cashier_cannot_close_someone_elses_session(): void
    {
        $store = Store::factory()->create();
        $opening = $this->openFor($this->cashier($store), Register::factory()->for($store)->create());
        $other = $this->cashier($store);

        $this->actingAs($other)->get(route('register.close.form', $opening))->assertForbidden();
        $this->actingAs($other)->post(route('register.close', $opening), ['counted_cash' => '100'])->assertForbidden();

        $this->assertSame('open', $opening->fresh()->status);
    }

    public function test_admin_can_close_someone_elses_session(): void
    {
        $store = Store::factory()->create();
        $opening = $this->openFor($this->cashier($store), Register::factory()->for($store)->create());
        $admin = User::factory()->create()->assignRole('admin');

        $this->actingAs($admin)->get(route('register.show'))
            ->assertInertia(fn (Assert $page) => $page->component('register/Open')->has('openSessions', 1));
        $this->actingAs($admin)->get(route('register.close.form', $opening))
            ->assertInertia(fn (Assert $page) => $page->component('register/Close'));
        $this->actingAs($admin)->post(route('register.close', $opening), ['counted_cash' => '100'])
            ->assertRedirect(route('register.show'));

        $this->assertDatabaseHas('register_closings', ['register_opening_id' => $opening->id, 'user_id' => $admin->id]);
        $this->assertSame('closed', $opening->fresh()->status);
    }

    public function test_user_without_close_permission_cannot_close(): void
    {
        $store = Store::factory()->create();
        $user = User::factory()->create()->givePermissionTo('open register');
        $user->assignStores([$store->id]);
        $opening = $this->openFor($user, Register::factory()->for($store)->create());

        $this->actingAs($user)->post(route('register.close', $opening), ['counted_cash' => '100'])->assertForbidden();
        $this->assertSame('open', $opening->fresh()->status);
    }

    /**
     * @return array<string, array{0: callable(Store, Register): void}>
     */
    public static function unavailableRegisters(): array
    {
        return [
            'inactive register' => [fn (Store $store, Register $register) => $register->update(['active' => false])],
            'deleted register' => [fn (Store $store, Register $register) => $register->delete()],
            'inactive store' => [fn (Store $store, Register $register) => $store->update(['active' => false])],
            'deleted store' => [fn (Store $store, Register $register) => $store->delete()],
        ];
    }

    /**
     * @param  callable(Store, Register): void  $break
     */
    #[DataProvider('unavailableRegisters')]
    public function test_cannot_open_unavailable_register(callable $break): void
    {
        $store = Store::factory()->create();
        $register = Register::factory()->for($store)->create();
        $cashier = $this->cashier($store);
        $break($store, $register);

        $this->actingAs($cashier)->post(route('register.open'), [
            'register_id' => $register->id,
            'opening_float' => '100',
        ])->assertSessionHasErrors('register_id');

        $this->assertDatabaseCount('register_openings', 0);
    }

    public function test_admin_can_open_register_of_unassigned_store(): void
    {
        $register = Register::factory()->create();
        $admin = User::factory()->create()->assignRole('admin');

        $this->actingAs($admin)->post(route('register.open'), [
            'register_id' => $register->id,
            'opening_float' => '100',
        ])->assertRedirect(route('register.show'));

        $this->assertDatabaseHas('register_openings', ['register_id' => $register->id, 'user_id' => $admin->id]);
    }

    public function test_cashier_unassigned_from_store_cannot_use_own_session(): void
    {
        $store = Store::factory()->create();
        $cashier = $this->cashier($store);
        $opening = $this->openFor($cashier, Register::factory()->for($store)->create());
        $cashier->assignStores([]);

        $this->actingAs($cashier)->get(route('register.show'))->assertForbidden();
        $this->actingAs($cashier)->post(route('register.close', $opening), ['counted_cash' => '100'])->assertForbidden();
        $this->assertSame('open', $opening->fresh()->status);
    }

    public function test_close_form_requires_close_permission(): void
    {
        $store = Store::factory()->create();
        $user = User::factory()->create()->givePermissionTo('open register');
        $user->assignStores([$store->id]);
        $opening = $this->openFor($user, Register::factory()->for($store)->create());

        $this->actingAs($user)->get(route('register.close.form', $opening))->assertForbidden();
    }

    public function test_summary_ignores_other_sessions_and_cancelled_payments(): void
    {
        $store = Store::factory()->create();
        $cashier = $this->cashier($store);
        $opening = $this->openFor($cashier, Register::factory()->for($store)->create(), 1000);
        $other = $this->openFor($this->cashier($store), Register::factory()->for($store)->create(), 0);

        $this->sale($opening, 2000, ['cash' => 2000]);
        $this->sale($opening, 4000, ['card' => 4000], 'cancelled');
        $this->sale($other, 7000, ['cash' => 7000]);

        $this->assertSame([
            'sales_count' => 1,
            'sales_total_cents' => 2000,
            'cash_total_cents' => 2000,
            'card_total_cents' => 0,
            'transfer_total_cents' => 0,
            'credit_total_cents' => 0,
            'opening_float_cents' => 1000,
            'cash_in_cents' => 0,
            'cash_out_cents' => 0,
            'refunds_cents' => 0,
            'credit_payments_cents' => 0,
            'expected_cash_cents' => 3000,
        ], app(RegisterService::class)->summary($opening));
    }

    public function test_close_saves_cash_movements_and_refunds_in_the_expected_cash(): void
    {
        $store = Store::factory()->create();
        $cashier = $this->cashier($store);
        $opening = $this->openFor($cashier, Register::factory()->for($store)->create(), 10000);
        $sale = $this->sale($opening, 5000, ['cash' => 5000]);

        foreach ([['in', 2000], ['out', 500]] as [$type, $amount]) {
            CashMovement::create([
                'store_id' => $store->id, 'register_id' => $opening->register_id, 'register_opening_id' => $opening->id,
                'user_id' => $cashier->id, 'type' => $type, 'amount_cents' => $amount, 'reason' => 'test', 'occurred_at' => now(),
            ]);
        }
        SaleReturn::create([
            'sale_id' => $sale->id, 'store_id' => $store->id, 'register_id' => $opening->register_id,
            'register_opening_id' => $opening->id, 'user_id' => $cashier->id, 'returned_at' => now(),
            'reason' => 'test', 'total_cents' => 1500, 'tax_cents' => 0,
        ]);

        $this->actingAs($cashier)->post(route('register.close', $opening), ['counted_cash' => '150.00'])
            ->assertRedirect(route('register.show'));

        // 100.00 float + 50.00 cash sale + 20.00 in - 5.00 out - 15.00 refunds.
        $this->assertDatabaseHas('register_closings', [
            'register_opening_id' => $opening->id,
            'cash_in_cents' => 2000,
            'cash_out_cents' => 500,
            'refunds_cents' => 1500,
            'expected_cash_cents' => 15000,
            'difference_cents' => 0,
        ]);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function invalidAmounts(): array
    {
        return [
            'negative' => ['-1'],
            'three decimals' => ['10.123'],
            'non numeric' => ['abc'],
        ];
    }

    #[DataProvider('invalidAmounts')]
    public function test_invalid_amounts_are_rejected(string $amount): void
    {
        $store = Store::factory()->create();
        $register = Register::factory()->for($store)->create();
        $cashier = $this->cashier($store);

        $this->actingAs($cashier)->post(route('register.open'), [
            'register_id' => $register->id,
            'opening_float' => $amount,
        ])->assertSessionHasErrors('opening_float');

        $opening = $this->openFor($cashier, $register);

        $this->actingAs($cashier)->post(route('register.close', $opening), ['counted_cash' => $amount])
            ->assertSessionHasErrors('counted_cash');
        $this->assertSame('open', $opening->fresh()->status);
    }

    public function test_user_with_only_close_permission_and_nothing_to_close_is_forbidden(): void
    {
        $user = User::factory()->create()->givePermissionTo('close register');

        $this->actingAs($user)->get(route('register.show'))->assertForbidden();
    }
}
