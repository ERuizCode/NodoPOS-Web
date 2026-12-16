# NodoPOS Web

Servidor central y panel multitienda de NodoPOS (Laravel 13 + Inertia + Vue 3 TS + Tailwind). Expone API de sincronización para NodoPOS Desktop (otro repo, SQLite).
Especificación completa, fases y decisiones: `docs/especificacion.md` (léela antes de planear una fase o pantalla nueva).

## Entorno
- Carpeta `C:\laragon\www\NodoPOS-Web`, rama de trabajo `develop`. Repo: https://github.com/ERuizCode/NodoPOS-Web (autor ERuizCode, BSD 3-Clause).
- PHP y MySQL no están en el PATH de Claude: usar `C:\laragon\bin\php\php-8.5.13-Win32-vs17-x64\php.exe`, `C:\laragon\bin\composer\composer.phar`, `C:\laragon\bin\mysql\mysql-8.4.3-winx64\bin\mysql.exe`.
- Base de datos MySQL `nodopos`.

## Reglas obligatorias
- Esquema compatible con SQLite: UUID v7 como PK y FK (`HasUuids`); dinero en centavos BIGINT; fechas en UTC (mostrar en America/Mexico_City); sin triggers, procedimientos, ENUM ni funciones exclusivas de MySQL; estados como claves de texto validadas en código.
- SoftDeletes en catálogos. Inventario como movimientos (`movimientos_inventario`), nunca stock fijo.
- Registros operativos con `tienda_id` y `terminal_id`. Folios por caja `T01-C02-000153`. Ventas en `DB::transaction`.
- Tablas sincronizables con `numero_cambio` del contador del servidor.
- Lógica de negocio en Services (web y API). Form Requests. Autorización por permisos (spatie) y Policies; nunca por nombre de rol. Admin con `Gate::before`.
- i18n: ningún texto visible fijo en código; claves por módulo en `lang/es.json` y `lang/en.json` (y PHP por módulo); siempre todos los idiomas. Tickets en idioma de la tienda. La API devuelve claves, no textos.
- Datos del catálogo no se traducen.
- Nunca subir `.env`; documentar en `.env.example`. `composer audit` / `npm audit` al instalar paquetes.

## Forma de trabajar
- Paso a paso, explicando brevemente (el usuario sabe PHP, MVC, SQL y Java; Vue y TS son nuevos).
- Preguntar antes de decisiones grandes de diseño.
- Commits en inglés al terminar cada paso; nunca push sin preguntar.
- Dominio en español (tablas, modelos, variables). Actualizar README si cambia lo que describe.
- Usar codebase-memory-mcp (indexar la carpeta) y la metodología Ponytail de las preferencias globales.
