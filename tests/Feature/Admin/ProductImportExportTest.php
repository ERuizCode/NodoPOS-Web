<?php

namespace Tests\Feature\Admin;

use App\Exports\ProductsExport;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class ProductImportExportTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(string $role): User
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        return User::factory()->create()->assignRole($role);
    }

    private function csv(string $body, string $header = 'barcode,sku,name,category,unit,price,tax_rate,active'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('products.csv', $header."\n".$body);
    }

    private function import(UploadedFile $file): TestResponse
    {
        return $this->actingAs($this->userWithRole('admin'))
            ->post(route('admin.products.import'), ['file' => $file]);
    }

    public function test_cashier_cannot_export_or_import(): void
    {
        $cashier = $this->userWithRole('cashier');

        $this->actingAs($cashier)->get(route('admin.products.export'))->assertForbidden();
        $this->actingAs($cashier)->post(route('admin.products.import'))->assertForbidden();
        $this->assertSame(0, Product::count());
    }

    public function test_warehouse_can_export_products(): void
    {
        Excel::fake();
        $warehouse = $this->userWithRole('warehouse');
        $category = Category::factory()->create(['name' => 'Drinks']);
        Product::factory()->create([
            'name' => 'Coffee', 'barcode' => '123', 'sku' => 'S1', 'category_id' => $category->id,
            'unit' => 'piece', 'price_cents' => 1999, 'tax_rate' => 1600, 'active' => true,
        ]);
        Product::factory()->create(['name' => 'Deleted'])->delete();

        $this->actingAs($warehouse)->get(route('admin.products.export'))->assertOk();

        Excel::assertDownloaded('products-'.now()->toDateString().'.xlsx', function (ProductsExport $export) {
            return $export->headings() === ['barcode', 'sku', 'name', 'category', 'unit', 'price', 'tax_rate', 'active']
                && $export->array() === [['123', 'S1', 'Coffee', 'Drinks', 'piece', '19.99', 16, 1]];
        });
    }

    public function test_import_creates_and_updates_products(): void
    {
        $byBarcode = Product::factory()->create(['barcode' => 'B1', 'sku' => null, 'name' => 'Old A']);
        $bySku = Product::factory()->create(['barcode' => null, 'sku' => 'S2', 'name' => 'Old B']);
        Category::factory()->create(['name' => 'Snacks']);

        $this->import($this->csv(
            "B1,,New A,snacks,kg,10.50,8,yes\n"
            .",S2,New B,,piece,5,0,0\n"
            ."B3,S3,Brand new,Fresh,box,19.99,16,\n"
        ))->assertRedirect(route('admin.products.index'))->assertSessionHasNoErrors();

        $byBarcode->refresh();
        $this->assertSame('New A', $byBarcode->name);
        $this->assertSame(1050, $byBarcode->price_cents);
        $this->assertSame(800, $byBarcode->tax_rate);
        $this->assertSame(Category::where('name', 'Snacks')->value('id'), $byBarcode->category_id);

        $bySku->refresh();
        $this->assertSame('New B', $bySku->name);
        $this->assertFalse($bySku->active);

        $new = Product::where('barcode', 'B3')->firstOrFail();
        $this->assertSame(1999, $new->price_cents);
        $this->assertSame(1600, $new->tax_rate);
        $this->assertTrue($new->active);
        $this->assertSame('Fresh', $new->category->name);
        $this->assertSame(3, Product::count());
        $this->assertSame(1, Category::whereIn('name', ['Snacks', 'snacks'])->count());
    }

    public function test_invalid_row_imports_nothing(): void
    {
        $this->import($this->csv("B1,,Good,,piece,1,0,1\nB2,,Bad,,pallet,1,0,1\n"))
            ->assertSessionHasErrors(['file.0' => __('products.import_row_error', ['row' => 3, 'message' => __('validation.in', ['attribute' => 'unit'])])]);

        $this->assertSame(0, Product::count());
    }

    public function test_duplicate_barcode_in_file_is_an_error(): void
    {
        $this->import($this->csv("B1,,One,,piece,1,0,1\nB1,,Two,,piece,1,0,1\n"))
            ->assertSessionHasErrors(['file.0']);

        $this->assertSame(0, Product::count());
        $this->assertStringContainsString('3', session('errors')->first('file.0'));
    }

    public function test_missing_column_is_an_error(): void
    {
        $this->import($this->csv("One,piece,1\n", 'name,unit,price'))->assertSessionHasErrors(['file.0']);

        $this->assertSame(0, Product::count());
    }

    public function test_wrong_file_type_is_rejected(): void
    {
        $this->import(UploadedFile::fake()->create('products.pdf', 10, 'application/pdf'))
            ->assertSessionHasErrors('file');
    }

    public function test_exported_text_is_never_a_formula(): void
    {
        $warehouse = $this->userWithRole('warehouse');
        Product::factory()->create(['name' => '=1+1']);

        $response = $this->actingAs($warehouse)->get(route('admin.products.export'))->assertOk();

        $cell = IOFactory::load($response->baseResponse->getFile()->getPathname())
            ->getActiveSheet()->getCell('C2');
        $this->assertSame('s', $cell->getDataType());
        $this->assertSame('=1+1', $cell->getValue());
    }

    public function test_duplicate_barcode_in_file_ignores_case(): void
    {
        $this->import($this->csv("abc,,One,,piece,1,0,1\nABC,,Two,,piece,1,0,1\n"))
            ->assertSessionHasErrors(['file.0']);

        $this->assertSame(0, Product::count());
    }

    public function test_two_rows_cannot_update_the_same_product(): void
    {
        Product::factory()->create(['barcode' => 'B1', 'sku' => 'S1', 'name' => 'Old']);

        $this->import($this->csv("B1,,First,,piece,1,0,1\n,S1,Second,,piece,1,0,1\n"))
            ->assertSessionHasErrors(['file.0']);

        $this->assertSame('Old', Product::first()->name);
    }
}
