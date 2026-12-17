# Documentación de EPOS

Todo lo que no es el [README](../README.md) principal vive acá.

## Flujos del sistema

Cómo funciona cada módulo por dentro: quién puede hacer qué, pantallas y rutas, paso a paso, reglas que deben
cumplirse y huecos conocidos. Cada uno enlaza con sus casos de prueba.

| Módulo | Documento | Casos de prueba |
|---|---|---|
| Acceso y permisos | [flujos/acceso-y-permisos.md](flujos/acceso-y-permisos.md) | [acceso.md](casos-prueba/acceso.md) |
| Clientes y portal | [flujos/clientes.md](flujos/clientes.md) | [clientes.md](casos-prueba/clientes.md) |
| Artículos | [flujos/articulos.md](flujos/articulos.md) | [articulos.md](casos-prueba/articulos.md) |
| Listas de precios | [flujos/precios.md](flujos/precios.md) | [articulos.md](casos-prueba/articulos.md) |
| Inventario y transferencias | [flujos/inventario.md](flujos/inventario.md) | [stock.md](casos-prueba/stock.md) |
| Ventas, cobros, entregas y presupuestos | [flujos/ventas.md](flujos/ventas.md) | [ventas.md](casos-prueba/ventas.md) |
| Facturación electrónica (ARCA) | [flujos/facturacion-arca.md](flujos/facturacion-arca.md) | [arca.md](casos-prueba/arca.md) |
| Compras y proveedores | [flujos/compras.md](flujos/compras.md) | [compras.md](casos-prueba/compras.md) |
| Ecommerce | [flujos/ecommerce.md](flujos/ecommerce.md) | [tienda.md](casos-prueba/tienda.md) |
| IA, chat y Telegram | [flujos/ia-y-telegram.md](flujos/ia-y-telegram.md) | [administracion.md](casos-prueba/administracion.md) |
| Administración | [flujos/administracion.md](flujos/administracion.md) | [administracion.md](casos-prueba/administracion.md) |

## Casos de prueba

Qué hace cada usuario y qué tiene que pasar, un documento por módulo. De acá salen los tests de navegador,
Feature y Unit, que se corren con `make e2e`.

| Documento | Para qué |
|---|---|
| [casos-prueba/README.md](casos-prueba/README.md) | Índice por módulo, códigos de caso y cómo saber qué funciona |
| [casos-prueba/como-correr.md](casos-prueba/como-correr.md) | Qué instalar y cómo correr los tests en Mac, Linux y Windows |

## Desarrollo

| Documento | Para qué |
|---|---|
| [desarrollo/setup-local.md](desarrollo/setup-local.md) | Levantar el entorno, comandos, tests y gotchas |
| [desarrollo/convenciones.md](desarrollo/convenciones.md) | Reglas de código: backend, frontend, naming, permisos, calidad |
| [desarrollo/calidad-y-ci.md](desarrollo/calidad-y-ci.md) | Lint, tests, casos de prueba y SonarQube: cómo correrlos, qué corre el CI y qué bloquea |
| [desarrollo/design-system/DESIGN.md](desarrollo/design-system/DESIGN.md) | Tokens y implementación del design system |
| [desarrollo/design-system/DESIGN-CONCEPTUAL.md](desarrollo/design-system/DESIGN-CONCEPTUAL.md) | Principios visuales |

## Despliegue

| Documento | Para qué |
|---|---|
| [deploy/README.md](deploy/README.md) | Ambientes, flujo de ramas, modelo GHCR y workflows |
| [deploy/vps-bootstrap.md](deploy/vps-bootstrap.md) | Preparar un VPS nuevo (una sola vez) |
| [deploy/nuevo-tenant.md](deploy/nuevo-tenant.md) | Sumar un tenant a un VPS existente |
| [deploy/prod.md](deploy/prod.md) | Estado real de los tenants y operación del VPS de producción |
