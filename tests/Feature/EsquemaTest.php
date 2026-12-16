<?php

namespace Tests\Feature;

use App\Models\AperturaCaja;
use App\Models\Categoria;
use App\Models\DetalleVenta;
use App\Models\MovimientoInventario;
use App\Models\PagoVenta;
use App\Models\Producto;
use App\Models\ProductoTienda;
use App\Models\Terminal;
use App\Models\Tienda;
use App\Models\User;
use App\Models\Venta;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EsquemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_flujo_completo_de_venta_con_inventario(): void
    {
        $tienda = Tienda::create(['codigo' => 'T01', 'nombre' => 'Principal']);
        $terminal = Terminal::create(['tienda_id' => $tienda->id, 'codigo' => 'C01', 'nombre' => 'Caja 1']);
        $user = User::factory()->create();
        $categoria = Categoria::create(['nombre' => 'Bebidas']);
        $producto = Producto::create(['categoria_id' => $categoria->id, 'nombre' => 'Refresco', 'precio_centavos' => 1500, 'tasa_iva' => 1600]);
        $otro = Producto::create(['nombre' => 'Queso', 'unidad' => 'kg', 'precio_centavos' => 20000]);
        $precio = ProductoTienda::create(['producto_id' => $producto->id, 'tienda_id' => $tienda->id, 'precio_centavos' => 1400]);
        $apertura = AperturaCaja::create([
            'tienda_id' => $tienda->id, 'terminal_id' => $terminal->id, 'user_id' => $user->id,
            'fondo_inicial_centavos' => 50000, 'abierta_en' => now(), 'estado' => 'abierta',
        ]);
        $venta = Venta::create([
            'tienda_id' => $tienda->id, 'terminal_id' => $terminal->id, 'user_id' => $user->id,
            'apertura_caja_id' => $apertura->id, 'folio' => Venta::folio($tienda, $terminal, 1), 'consecutivo' => 1,
            'vendida_en' => now(), 'subtotal_centavos' => 3000, 'total_centavos' => 3000, 'estado' => 'completada',
        ]);
        foreach ([[$producto, 2000], [$otro, 1000]] as [$p, $cantidad]) {
            DetalleVenta::create([
                'venta_id' => $venta->id, 'producto_id' => $p->id, 'nombre_producto' => $p->nombre,
                'cantidad' => $cantidad, 'precio_unitario_centavos' => 1000, 'importe_centavos' => 1500,
            ]);
            $venta->movimientos()->create([
                'tienda_id' => $tienda->id, 'terminal_id' => $terminal->id, 'producto_id' => $p->id,
                'tipo' => 'venta', 'cantidad' => -$cantidad, 'ocurrido_en' => now(),
            ]);
        }
        PagoVenta::create(['venta_id' => $venta->id, 'metodo' => 'efectivo', 'monto_centavos' => 2000]);
        PagoVenta::create(['venta_id' => $venta->id, 'metodo' => 'tarjeta', 'monto_centavos' => 1000]);
        MovimientoInventario::create([
            'tienda_id' => $tienda->id, 'producto_id' => $producto->id, 'tipo' => 'entrada',
            'cantidad' => 10000, 'ocurrido_en' => now(),
        ]);

        $this->assertSame('T01-C01-000001', $venta->folio);
        $this->assertSame(8000, $producto->stockEn($tienda));
        $this->assertSame(-1000, $otro->stockEn($tienda->id));
        $this->assertTrue($producto->categoria->is($categoria));
        $this->assertTrue($producto->preciosTienda->first()->is($precio));
        $this->assertTrue($tienda->terminales->first()->is($terminal));
        $this->assertTrue($apertura->ventas->first()->is($venta));
        $this->assertCount(2, $venta->detalles);
        $this->assertCount(2, $venta->pagos);
        $this->assertCount(2, $venta->movimientos);
        $this->assertTrue($venta->movimientos->first()->origen->is($venta));

        $venta->delete();

        $this->assertSame(0, DetalleVenta::count());
        $this->assertSame(0, PagoVenta::count());
    }

    public function test_los_catalogos_reciben_numero_cambio_al_crear_y_al_borrar(): void
    {
        $producto = Producto::create(['nombre' => 'Refresco', 'precio_centavos' => 1500]);
        $creado = $producto->numero_cambio;

        $producto->delete();

        $this->assertGreaterThan(0, $creado);
        $this->assertGreaterThan($creado, Producto::withTrashed()->find($producto->id)->numero_cambio);
    }

    public function test_asignar_tiendas_sube_numero_cambio_y_deja_la_pivote(): void
    {
        $user = User::factory()->create();
        $a = Tienda::create(['codigo' => 'T01', 'nombre' => 'A']);
        $b = Tienda::create(['codigo' => 'T02', 'nombre' => 'B']);
        $antes = $user->numero_cambio;

        $user->asignarTiendas([$a->id, $b->id]);
        $tras = $user->fresh()->numero_cambio;
        $user->asignarTiendas([$b->id]);

        $this->assertGreaterThan($antes, $tras);
        $this->assertGreaterThan($tras, $user->fresh()->numero_cambio);
        $this->assertSame([$b->id], $user->tiendas()->pluck('tiendas.id')->all());
    }

    public function test_el_seeder_completo_es_idempotente(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::where('email', 'admin@nodopos.test')->firstOrFail();
        $otra = Tienda::create(['codigo' => 'T02', 'nombre' => 'Sucursal', 'idioma' => 'es']);
        $admin->tiendas()->attach($otra->id);
        $numero = $admin->fresh()->numero_cambio;

        $this->seed(DatabaseSeeder::class);

        $this->assertSame(1, Tienda::where('codigo', 'T01')->count());
        $this->assertSame(1, Terminal::count());
        // Volver a sembrar no quita tiendas asignadas después ni marca un cambio falso.
        $this->assertEqualsCanonicalizing(['T01', 'T02'], $admin->tiendas()->pluck('codigo')->all());
        $this->assertSame($numero, $admin->fresh()->numero_cambio);
    }
}
