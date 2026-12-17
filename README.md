# EPOS

Sistema de gestión comercial para PyMEs argentinas: punto de venta con facturación electrónica ARCA (ex AFIP),
tienda online con MercadoPago, inventario, compras y asistentes de IA.

**Un deploy = una empresa**: cada una tiene su propia base de datos, dominio y configuración. No hay
multi-tenancy en el código.

## Qué incluye

| Módulo | Qué resuelve |
|---|---|
| **Ventas (POS)** | Facturas y presupuestos, cobros parciales, entregas con trazabilidad, cancelación con reposición de stock |
| **Facturación electrónica** | Autorización de facturas A, B y C ante ARCA (CAE), con asistente para obtener el certificado |
| **Clientes** | Fichas, estado de cuenta con exportación a PDF y Excel, portal para que el cliente vea sus compras |
| **Artículos y precios** | Catálogo con imágenes, códigos de barras y QR, y listas de precios calculadas desde el costo |
| **Inventario** | Stock por almacén, movimientos auditables, conciliación y transferencias entre almacenes |
| **Compras** | Proveedores, órdenes de compra e ingreso al stock |
| **Tienda online** | Catálogo público, carrito y pago con MercadoPago |
| **IA** | Lectura de facturas de proveedores en PDF y bots de Telegram para facturar |
| **Administración** | Usuarios, roles con permisos granulares, puntos de venta, panel de control y registro de actividad |

Roles del sistema: `superadmin`, `admin`, `vendedor` y `cliente`. El detalle de cada módulo, con sus reglas y
huecos conocidos, está en [docs/flujos/](docs/README.md#flujos-del-sistema).

## Stack

| Capa | Tecnología |
|---|---|
| Backend | PHP 8.4, Laravel 12, PostgreSQL 16, Redis 7 |
| Frontend | React 19, Inertia.js 2, TypeScript, Tailwind CSS 4, shadcn/ui, Vite 7 |
| Permisos y auditoría | Spatie Permission, Spatie Activity Log |
| Integraciones | ARCA (WSFE), MercadoPago, Telegram, Groq / Ollama |
| Infraestructura | Docker, Nginx + PHP-FPM, GitHub Actions, GitHub Container Registry |
| Calidad | Pest 4, Pint, ESLint, Prettier, SonarQube |

## Primeros pasos

Hace falta Docker con Compose y Git.

```bash
git clone https://github.com/Artisoft-Argentina/epos-final.git
cd epos-final
cp .env.example .env     # revisá APP_PORT y las claves que vayas a usar
make up                  # levanta los servicios, migra y siembra los usuarios
npm install && npm run build
```

La app queda en `http://epos.lvh.me:8080` (el puerto sale de `APP_PORT`; `*.lvh.me` resuelve a `127.0.0.1`).
Los usuarios de prueba, los comandos del día a día y los gotchas están en
[docs/desarrollo/setup-local.md](docs/desarrollo/setup-local.md).

## Documentación

Todo vive en [docs/](docs/README.md):

| Para… | Ver |
|---|---|
| Entender cómo funciona cada módulo | [docs/flujos/](docs/README.md#flujos-del-sistema) |
| Saber qué se verifica y correr los tests | [docs/casos-prueba/](docs/casos-prueba/README.md) |
| Levantar el entorno y trabajar | [docs/desarrollo/setup-local.md](docs/desarrollo/setup-local.md) |
| Conocer las reglas de código | [docs/desarrollo/convenciones.md](docs/desarrollo/convenciones.md) |
| Correr lint, tests y Sonar, y saber qué hace el CI | [docs/desarrollo/calidad-y-ci.md](docs/desarrollo/calidad-y-ci.md) |
| Desplegar y operar | [docs/deploy/](docs/deploy/README.md) |

## Estructura

```
app/                  Controllers, Models, Services (la lógica de negocio), Exports
resources/js/         Aplicación React: pages/, components/, layouts/
routes/               web.php (cada ruta con su permiso), settings.php, auth.php, api.php
database/             Migraciones y seeders
config/custom/        Mapa de roles y permisos
tests/                Unit, Feature y Browser (Pest)
docs/                 Toda la documentación
deploy/               Configuración de despliegue por ambiente
docker/               Nginx, PHP, supervisor, entrypoints, SonarQube y tests E2E
design_system/        Referencias visuales en HTML
```

## Cómo contribuir

El flujo de ramas es `feature/…` → `dev` → `qa` → `main`, todo por pull request. Antes de abrir uno:

1. Seguí las [convenciones de código](docs/desarrollo/convenciones.md).
2. Sumá o actualizá los [casos de prueba](docs/casos-prueba/README.md) de lo que cambies y corré `make e2e`.
3. Pasá `vendor/bin/pint`, `npm run format` y `npm run lint`.
4. Aprobá el análisis de SonarQube con `make sonar`.
