# Diseño del esquema (Fase 1e): propuesta pendiente de aprobación

> Estado: borrador para que lo revise el usuario. Todavía no hay migraciones escritas.
> Las preguntas abiertas están al final, en "Decisiones a confirmar".

## Convenciones comunes
- `id` es UUID v7 (`HasUuids`; Laravel 13 ya genera v7). Las FKs usan `foreignUuid(...)->constrained()`.
- `created_at` y `updated_at` en UTC (la app ya corre en UTC).
- Dinero en columnas `*_centavos` BIGINT. Nunca DECIMAL ni FLOAT.
- **Cantidades** en BIGINT, en milésimas (`1.5 kg = 1500`, `3 piezas = 3000`). Así los productos a granel son exactos sin DECIMAL. *(a confirmar)*
- **IVA** como entero en puntos base (`1600 = 16 %`, `0 = exento`).
- Estados y tipos: `string` corto con claves fijas validadas en código (constantes en el modelo), sin ENUM.
- `numero_cambio` (BIGINT indexado) en las tablas que el escritorio **descarga** (pull):
  - Lo asigna el trait `Sincronizable` en el evento `saving` del modelo.
  - También se asigna al borrar y al restaurar, porque SoftDeletes no dispara `saving`.
- SoftDeletes (`deleted_at`) en catálogos. El borrado lógico viaja en el pull.

## Tablas de sistema
| Tabla | Columnas |
|---|---|
| `contador_cambios` | `clave` string PK (`'global'`) y `valor` BIGINT. Se incrementa con `lockForUpdate` dentro de una transacción. |
| `version_esquema` | `version` INT PK y `aplicada_en` timestamp. La vinculación y el pull informan la versión al escritorio. |

## Catálogos (el servidor manda; pull con `numero_cambio`; SoftDeletes)
| Tabla | Columnas principales |
|---|---|
| `tiendas` | `codigo` (`T01`, único), `nombre`, `direccion`?, `telefono`?, `rfc`?, `idioma` (`es`), `activo` |
| `terminales` | `tienda_id`, `codigo` (`C02`, único por tienda), `nombre`, `activo`. Folio = `tienda.codigo-terminal.codigo-consecutivo` |
| `users` | Las del kit (`name`, `email`, `password`…) más `idioma`?, `tienda_id`? (tienda por defecto; null = todas) y `activo` |
| `categorias` | `nombre`, `descripcion`? |
| `productos` | `categoria_id`?, `codigo_barras`? (índice), `sku`? (índice), `nombre` (índice), `descripcion`?, `unidad` (`pieza`, `kg`, `g`, `litro`, `metro`, `caja`), `precio_centavos`, `tasa_iva` (puntos base), `activo` |
| `producto_tienda` | `producto_id` y `tienda_id` (únicos juntos), `precio_centavos`? (null = precio base), `stock_minimo` (milésimas) |
| `clientes` | `nombre`, `rfc`?, `email`?, `telefono`?, `direccion`?, `notas`? (son de todas las tiendas) |
| `proveedores` | `nombre`, `rfc`?, `contacto`?, `email`?, `telefono`?, `direccion`? |

Roles y permisos (spatie, ya con UUID) se mandan **completos** en cada pull, porque son pocos. No llevan `numero_cambio`.

## Operación (las cajas las suben con push; idempotente por UUID; llevan `tienda_id` y `terminal_id`)
| Tabla | Columnas principales |
|---|---|
| `aperturas_caja` | `tienda_id`, `terminal_id`, `user_id`, `fondo_inicial_centavos`, `abierta_en`, `estado` (`abierta`, `cerrada`) |
| `cortes_caja` | `apertura_caja_id` (único), `tienda_id`, `terminal_id`, `user_id`, `efectivo_esperado_centavos`, `efectivo_contado_centavos`, `diferencia_centavos`, `total_ventas_centavos`, `total_efectivo_centavos`, `total_tarjeta_centavos`, `total_transferencia_centavos`, `cerrado_en`, `notas`? |
| `ventas` | `tienda_id`, `terminal_id`, `user_id`, `cliente_id`?, `apertura_caja_id`?, `folio` (único, `T01-C02-000153`), `consecutivo` (único junto con `terminal_id`), `vendida_en` (índice), `subtotal_centavos`, `descuento_centavos`, `iva_centavos`, `total_centavos`, `estado` (`completada`, `cancelada`), `cancelada_en`?, `cancelada_por`?, `motivo_cancelacion`? |
| `detalle_ventas` | `venta_id`, `producto_id`, `nombre_producto` (copia al vender), `cantidad` (milésimas), `precio_unitario_centavos`, `descuento_centavos`, `tasa_iva`, `iva_centavos`, `importe_centavos` |
| `pagos_venta` | `venta_id`, `metodo` (`efectivo`, `tarjeta`, `transferencia`), `monto_centavos`, `recibido_centavos`?, `cambio_centavos`, `referencia`? |
| `movimientos_inventario` | `tienda_id`, `terminal_id`?, `producto_id`, `user_id`?, `tipo` (`entrada`, `venta`, `ajuste`, `devolucion`, `traspaso`), `cantidad` (milésimas, con signo), `origen_type` y `origen_id`? (morph UUID a venta, compra o traspaso), `notas`?, `ocurrido_en`. Índice (`producto_id`, `tienda_id`). Stock = SUM(cantidad). |

## Solo servidor
| Tabla | Columnas principales |
|---|---|
| `compras` | `tienda_id`, `terminal_id`?, `proveedor_id`?, `user_id`, `folio_proveedor`?, `comprada_en`, `subtotal_centavos`, `iva_centavos`, `total_centavos`, `estado` (`registrada`, `cancelada`), `notas`? |
| `detalle_compras` | `compra_id`, `producto_id`, `cantidad` (milésimas), `costo_unitario_centavos`, `importe_centavos` |
| `dispositivos` | `terminal_id` (único), `nombre`, `ultima_sincronizacion`?, `revocado_en`?. Es el dueño de los tokens Sanctum (`HasApiTokens`). |
| `codigos_vinculacion` | `terminal_id`, `codigo_hash` (se guarda el hash, no el código), `expira_en` (+15 min), `usado_en`?, `user_id` (quién lo generó), `dispositivo_id`? |

`?` = nullable.

## Decisiones a confirmar
1. **Cantidades en milésimas (BIGINT)** en lugar de DECIMAL, para que el granel sea exacto y compatible con SQLite. ¿Va?
2. **Precio con IVA incluido** (precio al público, como en las tiendas de México); el IVA se desglosa al vender. ¿O prefieres guardar el precio sin IVA?
3. **Usuarios y tiendas.** Dos opciones:
   - `users.tienda_id` nullable: una tienda por usuario; null = todas.
   - Tabla pivote `tienda_user`: varias tiendas por usuario.

   Propuesta: la columna simple por ahora.
4. **`users.name`** se queda en inglés porque lo usan todo el kit y Fortify. El resto del dominio va en español. ¿Va?
5. **`terminal_id` nullable** en compras y en movimientos hechos desde el panel, porque los ajustes de almacén no salen de una caja. La venta web sí usa una terminal "web" de la tienda.
6. **Roles y permisos completos en cada pull**, sin `numero_cambio`.
7. **Las ventas no bajan al escritorio**, solo suben. Si una venta se cancela en el panel, ¿la caja necesita enterarse? Propuesta: no en la Fase 1.
8. **Eliminar cuenta** (página de perfil del kit): en un POS el usuario no debería poder borrarse a sí mismo. Propuesta: quitarla en la Fase 2, al hacer la gestión de usuarios.
