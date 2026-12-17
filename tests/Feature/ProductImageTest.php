<?php

namespace Tests\Feature;

use App\Models\Device;
use App\Models\Product;
use App\Models\Register;
use App\Models\User;
use App\Services\ProductImageService;
use App\Services\ProductService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProductImageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    private function userWithRole(string $role): User
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        return User::factory()->create()->assignRole($role);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Coffee',
            'barcode' => '1234567890123',
            'sku' => 'SKU-1',
            'category_id' => null,
            'description' => null,
            'unit' => 'piece',
            'price' => '19.99',
            'tax_rate' => '16',
            'active' => true,
        ], $overrides);
    }

    private function transparentPng(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    private function jpegWithOrientation(int $width, int $height, int $orientation): string
    {
        $image = imagecreatetruecolor($width, $height);
        ob_start();
        imagejpeg($image);
        $jpeg = (string) ob_get_clean();

        // Minimal little-endian Exif APP1 (one IFD0 Orientation tag) right after SOI.
        $tiff = 'II'."*\0".pack('V', 8).pack('v', 1)
            .pack('vvV', 0x0112, 3, 1).pack('vv', $orientation, 0).pack('V', 0);
        $app1 = "Exif\0\0".$tiff;

        return substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($app1) + 2).$app1.substr($jpeg, 2);
    }

    public function test_uploaded_jpg_is_scaled_and_saved_as_webp(): void
    {
        $warehouse = $this->userWithRole('warehouse');

        $this->actingAs($warehouse)
            ->post(route('admin.products.store'), $this->payload([
                'image' => UploadedFile::fake()->image('photo.jpg', 2000, 1500),
            ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.products.index'));

        $product = Product::firstOrFail();
        $this->assertMatchesRegularExpression('#^products/[0-9a-f-]{36}\.webp$#', (string) $product->image_path);
        Storage::disk('public')->assertExists($product->image_path);

        $bytes = Storage::disk('public')->get($product->image_path);
        $this->assertSame('RIFF', substr($bytes, 0, 4));
        $this->assertSame('WEBP', substr($bytes, 8, 4));

        $image = imagecreatefromstring($bytes);
        $this->assertNotFalse($image);
        $this->assertSame(800, imagesx($image));
        $this->assertSame(600, imagesy($image));

        $this->actingAs($warehouse)
            ->get(route('admin.products.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('products.data.0.image_url', Storage::disk('public')->url($product->image_path))
            );
    }

    public function test_transparent_png_keeps_alpha(): void
    {
        $warehouse = $this->userWithRole('warehouse');
        $file = UploadedFile::fake()
            ->createWithContent('transparent.png', $this->transparentPng(600, 400))
            ->mimeType('image/png');

        $this->actingAs($warehouse)
            ->post(route('admin.products.store'), $this->payload(['image' => $file]))
            ->assertSessionHasNoErrors();

        $product = Product::firstOrFail();
        $image = imagecreatefromstring(Storage::disk('public')->get($product->image_path));
        $this->assertNotFalse($image);
        $this->assertSame(600, imagesx($image));
        $this->assertSame(400, imagesy($image));
        $this->assertSame(127, (imagecolorat($image, 10, 10) >> 24) & 0x7F);
    }

    public function test_exif_orientation_is_applied_before_scaling(): void
    {
        if (! function_exists('exif_read_data')) {
            $this->markTestSkipped('ext-exif is not installed.');
        }

        $warehouse = $this->userWithRole('warehouse');

        $this->actingAs($warehouse)
            ->post(route('admin.products.store'), $this->payload([
                'image' => UploadedFile::fake()->createWithContent('rotated.jpg', $this->jpegWithOrientation(400, 200, 6)),
            ]))
            ->assertSessionHasNoErrors();

        $product = Product::firstOrFail();
        $image = imagecreatefromstring(Storage::disk('public')->get($product->image_path));
        $this->assertNotFalse($image);
        $this->assertSame(200, imagesx($image));
        $this->assertSame(400, imagesy($image));
    }

    public function test_scaled_transparent_png_keeps_alpha(): void
    {
        $warehouse = $this->userWithRole('warehouse');
        $file = UploadedFile::fake()
            ->createWithContent('big-transparent.png', $this->transparentPng(1600, 1200))
            ->mimeType('image/png');

        $this->actingAs($warehouse)
            ->post(route('admin.products.store'), $this->payload(['image' => $file]))
            ->assertSessionHasNoErrors();

        $product = Product::firstOrFail();
        $image = imagecreatefromstring(Storage::disk('public')->get($product->image_path));
        $this->assertNotFalse($image);
        $this->assertSame(800, imagesx($image));
        $this->assertSame(600, imagesy($image));
        // Lossy WebP rounds the alpha channel, so only require it to stay transparent.
        $this->assertGreaterThan(120, (imagecolorat($image, 10, 10) >> 24) & 0x7F);
    }

    public function test_small_image_is_not_upscaled(): void
    {
        $warehouse = $this->userWithRole('warehouse');

        $this->actingAs($warehouse)
            ->post(route('admin.products.store'), $this->payload([
                'image' => UploadedFile::fake()->image('small.webp', 320, 200),
            ]))
            ->assertSessionHasNoErrors();

        $product = Product::firstOrFail();
        $image = imagecreatefromstring(Storage::disk('public')->get($product->image_path));
        $this->assertNotFalse($image);
        $this->assertSame(320, imagesx($image));
        $this->assertSame(200, imagesy($image));
    }

    public function test_replacing_photo_deletes_the_old_file(): void
    {
        $warehouse = $this->userWithRole('warehouse');

        $this->actingAs($warehouse)
            ->post(route('admin.products.store'), $this->payload([
                'image' => UploadedFile::fake()->image('first.jpg', 200, 200),
            ]))
            ->assertSessionHasNoErrors();

        $product = Product::firstOrFail();
        $oldPath = $product->image_path;

        $this->actingAs($warehouse)
            ->put(route('admin.products.update', $product), $this->payload([
                'image' => UploadedFile::fake()->image('second.png', 100, 100),
            ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.products.index'));

        $product->refresh();
        $this->assertNotNull($product->image_path);
        $this->assertNotSame($oldPath, $product->image_path);
        Storage::disk('public')->assertMissing($oldPath);
        Storage::disk('public')->assertExists($product->image_path);
    }

    public function test_update_form_post_with_method_spoofing_accepts_a_photo(): void
    {
        $warehouse = $this->userWithRole('warehouse');
        $product = Product::factory()->create();

        $this->actingAs($warehouse)
            ->post(route('admin.products.update', $product).'?_method=PUT', $this->payload([
                'image' => UploadedFile::fake()->image('photo.jpg', 100, 100),
            ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.products.index'));

        $this->assertNotNull($product->refresh()->image_path);
        Storage::disk('public')->assertExists($product->image_path);
    }

    public function test_removing_photo_deletes_the_file_and_clears_the_column(): void
    {
        $warehouse = $this->userWithRole('warehouse');

        $this->actingAs($warehouse)
            ->post(route('admin.products.store'), $this->payload([
                'image' => UploadedFile::fake()->image('photo.jpg', 100, 100),
            ]))
            ->assertSessionHasNoErrors();

        $product = Product::firstOrFail();
        $path = $product->image_path;

        $this->actingAs($warehouse)
            ->put(route('admin.products.update', $product), $this->payload(['remove_image' => '1']))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.products.index'));

        $this->assertNull($product->refresh()->image_path);
        Storage::disk('public')->assertMissing($path);
    }

    public function test_non_image_file_is_rejected(): void
    {
        $warehouse = $this->userWithRole('warehouse');

        $this->actingAs($warehouse)
            ->post(route('admin.products.store'), $this->payload([
                'image' => UploadedFile::fake()->createWithContent('fake.jpg', 'not an image'),
            ]))
            ->assertSessionHasErrors(['image' => __('products.image_invalid')]);

        $this->assertSame(0, Product::count());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_gd_failure_is_a_validation_error(): void
    {
        $warehouse = $this->userWithRole('warehouse');

        $this->actingAs($warehouse)
            ->post(route('admin.products.store'), $this->payload([
                'image' => UploadedFile::fake()->create('broken.jpg', 10, 'image/jpeg'),
            ]))
            ->assertSessionHasErrors(['image' => __('products.image_invalid')]);

        $this->assertSame(0, Product::count());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_image_over_the_pixel_cap_is_rejected(): void
    {
        $warehouse = $this->userWithRole('warehouse');
        // Only the PNG signature and IHDR: enough for getimagesize without allocating pixels.
        $ihdr = "\x89PNG\r\n\x1a\n".pack('N', 13).'IHDR'.pack('NNCCCCC', 6000, 5000, 8, 6, 0, 0, 0).pack('N', 0);

        $this->actingAs($warehouse)
            ->post(route('admin.products.store'), $this->payload([
                'image' => UploadedFile::fake()->createWithContent('huge.png', $ihdr),
            ]))
            ->assertSessionHasErrors(['image' => __('products.image_too_large')]);

        $this->assertSame(0, Product::count());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_oversized_image_is_rejected(): void
    {
        $warehouse = $this->userWithRole('warehouse');

        $this->actingAs($warehouse)
            ->post(route('admin.products.store'), $this->payload([
                'image' => UploadedFile::fake()->image('big.jpg', 100, 100)->size(5121),
            ]))
            ->assertSessionHasErrors('image');

        $this->assertSame(0, Product::count());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_user_without_manage_products_cannot_upload(): void
    {
        $cashier = $this->userWithRole('cashier');

        $this->actingAs($cashier)
            ->post(route('admin.products.store'), $this->payload([
                'image' => UploadedFile::fake()->image('photo.jpg', 100, 100),
            ]))
            ->assertForbidden();

        $this->assertSame(0, Product::count());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_user_without_manage_products_cannot_update_or_remove_the_photo(): void
    {
        $cashier = $this->userWithRole('cashier');
        $product = Product::factory()->create(['image_path' => 'products/existing.webp']);
        Storage::disk('public')->put('products/existing.webp', 'bytes');

        $this->actingAs($cashier)
            ->put(route('admin.products.update', $product), $this->payload([
                'image' => UploadedFile::fake()->image('photo.jpg', 100, 100),
            ]))
            ->assertForbidden();

        $this->actingAs($cashier)
            ->put(route('admin.products.update', $product), $this->payload(['remove_image' => '1']))
            ->assertForbidden();

        $this->assertSame('products/existing.webp', $product->refresh()->image_path);
        $this->assertSame(['products/existing.webp'], Storage::disk('public')->allFiles());
    }

    public function test_deleting_a_product_keeps_its_photo(): void
    {
        $warehouse = $this->userWithRole('warehouse');
        $product = Product::factory()->create(['image_path' => 'products/keep.webp']);
        Storage::disk('public')->put('products/keep.webp', 'bytes');

        $this->actingAs($warehouse)
            ->delete(route('admin.products.destroy', $product))
            ->assertRedirect(route('admin.products.index'));

        $this->assertSoftDeleted($product);
        Storage::disk('public')->assertExists('products/keep.webp');
    }

    public function test_failed_save_deletes_the_new_file_and_keeps_the_current_one(): void
    {
        $service = app(ProductService::class);

        try {
            $service->save(
                new Product,
                ['name' => null, 'unit' => 'piece', 'price_cents' => 100, 'tax_rate' => 0, 'active' => true],
                null,
                UploadedFile::fake()->image('new.jpg', 100, 100),
            );
            $this->fail('Expected the save to fail.');
        } catch (QueryException) {
            $this->assertSame([], Storage::disk('public')->allFiles());
        }

        $warehouse = $this->userWithRole('warehouse');
        $this->actingAs($warehouse)
            ->post(route('admin.products.store'), $this->payload([
                'image' => UploadedFile::fake()->image('current.jpg', 100, 100),
            ]))
            ->assertSessionHasNoErrors();
        $product = Product::firstOrFail();
        $current = $product->image_path;

        try {
            $service->save(
                $product,
                ['name' => null, 'unit' => 'piece', 'price_cents' => 100, 'tax_rate' => 0, 'active' => true],
                null,
                UploadedFile::fake()->image('replacement.jpg', 100, 100),
            );
            $this->fail('Expected the update to fail.');
        } catch (QueryException) {
            Storage::disk('public')->assertExists($current);
            $this->assertSame([$current], Storage::disk('public')->allFiles());
            $this->assertSame($current, $product->refresh()->image_path);
        }
    }

    public function test_invalid_image_exception_is_reported_on_the_image_field(): void
    {
        $service = app(ProductImageService::class);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage(__('products.image_invalid'));

        $service->store(UploadedFile::fake()->createWithContent('fake.png', 'not an image'));
    }

    public function test_pull_includes_image_path(): void
    {
        $register = Register::factory()->create();
        $device = Device::create(['register_id' => $register->id, 'name' => 'PC']);
        $token = $device->createToken('sync', ['sync'])->plainTextToken;
        Product::factory()->create(['image_path' => 'products/019.webp']);

        $this->withToken($token)
            ->getJson('/api/sync/pull?since=0')
            ->assertOk()
            ->assertJsonPath('changes.products.0.image_path', 'products/019.webp');
    }
}
