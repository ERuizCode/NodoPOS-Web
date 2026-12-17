<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Register;
use App\Models\Store;
use App\Models\Supplier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FactoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_factory_creates_a_valid_row(): void
    {
        foreach ([Category::class, Product::class, Customer::class, Supplier::class, Store::class, Register::class] as $model) {
            $this->assertNotNull($model::factory()->create()->id, $model);
        }
    }
}
