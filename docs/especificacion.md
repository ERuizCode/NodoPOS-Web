# NodoPOS Web — Especificación completa

> Guía del proyecto, no regla rígida. Las reglas obligatorias resumidas están en `CLAUDE.md`.
> Decisiones tomadas al arrancar (2026-12-16) al final de este archivo.

## Objetivo
NodoPOS Web es el servidor central y panel de administración de **NodoPOS**, un punto de venta para negocios con una o varias tiendas:
- Gestiona ventas, inventario, catálogos, usuarios y reportes multitienda desde el navegador.
- También vende directamente, como una caja más.
- Expone una **API de sincronización** para **NodoPOS Desktop**: app de escritorio local-first (Tauri + Vue + SQLite) en OTRO repositorio. Funciona offline y se vincula opcionalmente a este servidor con URL del host + código de vinculación. Aquí NO se programa el escritorio; solo la API y el esquema compatible.

Soporta **varias tiendas y varias cajas (terminales) por tienda**; interfaz **multiidioma**.

## Entorno
- Windows + Laragon, PHP 8.5 (último parche), MySQL 8.4, Composer, Laravel 13 (PHP), Node 20+, Git.
- No usar PHP 8.6 hasta que Laravel y los paquetes lo soporten oficialmente.
- La carpeta ya es repo Git con `README.md` (inglés) y `LICENSE` (BSD 3-Clause): no borrarlos ni reiniciar el repo. Laravel se crea en carpeta temporal y se mueve, conservando `.git`, `README.md` y `LICENSE` (el README de Laravel se descarta).

## Stack
- Laravel 13, MVC. Frontend: Inertia.js + Vue 3 + Tailwind CSS con Vite (kit oficial `laravel/vue-starter-kit`, TypeScript).
- Auth: Fortify (incluido en el kit). Roles y permisos: spatie/laravel-permission. API: Sanctum (un token por dispositivo).
- Traducciones: laravel-lang (validación/auth/paginación en es) y laravel-vue-i18n (Vue usa los mismos archivos que el backend).
- Paquetes: barryvdh/laravel-dompdf, maatwebsite/excel, picqer/php-barcode-generator (verificar compatibilidad con Laravel 13 / PHP 8.5 antes de instalar).
- Lógica de negocio en clases **Service** (`VentaService`, `InventarioService`, `CajaService`) usadas por web y API. Validación con Form Requests. Autorización con permisos y Policies.

## Reglas del esquema (compatibles con SQLite de NodoPOS Desktop)
- UUID (v7) como PK en tablas de negocio (`$table->uuid('id')->primary()` + `HasUuids`); FKs UUID.
- Dinero en centavos, BIGINT. Nunca FLOAT/DECIMAL. $15.50 = 1550.
- Fechas en UTC; se convierten a America/Mexico_City solo al mostrar.
- SoftDeletes en catálogos (productos, categorías, clientes, proveedores, usuarios).
- Inventario como movimientos: `movimientos_inventario` (entrada, venta, ajuste, devolucion, traspaso) con `tienda_id`. Stock calculado (cacheable).
- Todo registro operativo lleva `tienda_id` y `terminal_id` (ventas, cortes, movimientos).
- Folios de ticket por caja: `T01-C02-000153`.
- Sin triggers, procedimientos, ENUM ni funciones exclusivas de MySQL. Estados = texto validado en código (claves fijas).
- Ventas dentro de `DB::transaction` (venta + detalle + pagos + movimientos).
- Sincronización: contador incremental de cambios en el servidor (no hora de las PCs) y tabla de versión del esquema.

## Entidades
`tiendas` (incluye `idioma` para tickets), `terminales`, `users` (incluye `idioma`), `categorias`, `productos` (código de barras indexado, SKU, nombre, unidad, precio base en centavos, IVA), `producto_tienda` (precio y stock mínimo por tienda), `clientes`, `proveedores`, `compras` + `detalle_compras`, `ventas` + `detalle_ventas` + `pagos_venta` (efectivo, tarjeta, transferencia; cambio), `movimientos_inventario`, `aperturas_caja` / `cortes_caja`, `dispositivos` (token, terminal asignada, última sincronización), `codigos_vinculacion` (un solo uso, caducan en 15 min).

Índices en código de barras, nombre de producto, fechas de venta y FKs.

## Roles y permisos (spatie)
### Permisos (fijos, en código, creados por seeder; claves internas, se muestran traducidos)
- ventas: `vender`, `cancelar ventas`, `reimprimir tickets`, `aplicar descuentos`
- caja: `abrir caja`, `cerrar caja`
- inventario: `ver inventario`, `registrar entradas`, `ajustar inventario`
- catálogos: `gestionar productos`, `editar precios`, `gestionar clientes`, `gestionar proveedores`
- reportes: `ver reportes`, `exportar reportes`
- usuarios: `gestionar usuarios`, `gestionar roles`
- configuración: `gestionar tiendas`, `gestionar terminales`, `vincular dispositivos`, `configuracion`

En código se revisan siempre permisos (`@can`, `can()`, middleware `permission:`), nunca el nombre del rol.

### Roles base (seeder; nombres mostrados traducidos)
- **admin**: todo (vía `Gate::before`), protegido: no se borra ni se editan sus permisos.
- **vendedor**: abrir/cerrar su caja, vender, buscar productos, registrar clientes, reimprimir tickets. NO edita precios, no cancela ventas ni ve reportes globales.
- **almacen**: productos, entradas y ajustes de inventario, sin caja.

### Roles dinámicos
- El admin crea/edita/elimina roles, asigna permisos con casillas agrupadas por módulo y asigna roles a usuarios. Requiere `gestionar roles`.
- No se elimina un rol con usuarios asignados. Roles creados por el admin se muestran con su nombre tal cual.
- Roles y permisos se sincronizan (el servidor manda).

### Seeder inicial
Permisos, roles base, una tienda, una terminal y un usuario admin (credenciales de prueba en `.env.example`).

## Multiidioma (i18n)
- Idiomas: es (por defecto) y en. Agregar uno = solo añadir archivos de traducción.
- Ningún texto de interfaz escrito en código: claves en PHP (`__('...')`) y en Vue.
- Archivos: `lang/es.json`, `lang/en.json` y PHP por módulo cuando convenga. laravel-lang para validación/auth/paginación.
- Elección de idioma: 1) `users.idioma`, 2) `Accept-Language`, 3) español. Middleware `SetLocale`. Selector en la barra superior, perfil y login.
- Tickets y documentos impresos en el idioma de la tienda (`tiendas.idioma`).
- Formatos: `Intl.NumberFormat`/`Intl.DateTimeFormat` en Vue, `NumberFormatter` en PHP. Dinero en centavos, formateado solo al mostrar.
- Datos del catálogo no se traducen.
- La API devuelve claves (`estado: "cancelada"`, `error.codigo_vinculacion_expirado`), nunca textos traducidos.
- Claves por módulo (`ventas.total`, `inventario.stock_bajo`, `caja.abrir`); toda pantalla nueva con traducción en todos los idiomas.

## Funciones
- Pantalla de venta: código de barras (input con foco para lector USB), búsqueda por nombre con debounce, carrito, cantidades, descuentos, IVA 16%, varios pagos, cambio, ticket PDF/térmico en el idioma de la tienda.
- Apertura y corte de caja. Inventario por tienda con alerta de stock bajo.
- Reportes por día, tienda, cajero y producto; exportar a Excel y PDF (idioma del usuario).
- Panel admin: todas las tiendas o filtrar por una; tiendas, terminales, dispositivos (generar códigos, revocar tokens, última sincronización), usuarios y roles.
- Crédito: "Powered by NodoPOS" en el pie y página "Acerca de" (proyecto, autor ERuizCode, repo https://github.com/ERuizCode/NodoPOS-Web, licencia BSD 3-Clause).

## API de sincronización
- `POST /api/dispositivos/vincular`: código de vinculación → token Sanctum de larga duración + tienda y terminal asignadas.
- `POST /api/sync/push`: ventas, cortes y movimientos. Idempotente por UUID.
- `GET /api/sync/pull?desde=N`: catálogo, precios, usuarios, roles y borrados lógicos con número de cambio > N.
- Conflictos: ventas y movimientos siempre se aceptan; catálogo, precios, usuarios y roles los define el servidor.
- Tokens con ability `sync`, revocables desde el panel, con `last_used_at`.
- Respuestas y errores con claves, no textos traducidos.

## Seguridad
- PHP, Laravel y dependencias en último parche. `composer audit` y `npm audit` al instalar; avisar vulnerabilidades.
- Nunca subir `.env`; variables documentadas en `.env.example`.
- CSRF en web, rate limiting en login y API, hash de contraseñas por defecto.

## Rendimiento
Eager loading, paginación, índices, caché de datos casi fijos (incluidas traducciones), `npm run build` + `php artisan optimize` en producción.

## Fases
1. Entorno, proyecto Laravel 13 conservando repo/README/LICENSE, kit Inertia + Vue, MySQL `nodopos`, paquetes, multiidioma (SetLocale, es/en, selector), migraciones, modelos, seeders, roles y permisos.
2. CRUDs de catálogos (empezar por categorías), tiendas, terminales, usuarios y roles dinámicos.
3. Pantalla de venta, tickets, apertura y corte de caja, inventario.
4. Reportes, panel admin multitienda, "Acerca de" y crédito en el pie.
5. API de sincronización con Sanctum y gestión de dispositivos vinculados.

## Decisiones tomadas (2026-12-16)
- Entorno verificado: PHP 8.5.13, Composer 2.10.3, MySQL 8.4.3, Node 26, Git 2.52; extensiones necesarias presentes. Todos los paquetes del stack tienen versión para Laravel 13 / PHP 8.5.
- Kit oficial `laravel/vue-starter-kit` (rama main: Laravel ^13.17, TypeScript, Inertia 3, Fortify, Wayfinder, shadcn-vue). Breeze ya no aplica. Sus textos fijos en inglés se pasan a claves de traducción.
- Se trabaja en `C:\laragon\www\NodoPOS-Web`, rama `develop`.
- Roles y permisos de spatie también con UUID (se sincronizan).
- Contador de sincronización: columna `numero_cambio` (BIGINT indexado) en cada tabla sincronizable, tomada de una tabla contador al guardar. Sin triggers.
- Tokens Sanctum pertenecen al modelo `Dispositivo`, no al usuario.
