# Documentación de EPOS

Todo lo que no es el [README](../README.md) principal vive acá.

## Desarrollo

| Documento | Para qué |
|---|---|
| [desarrollo/setup-local.md](desarrollo/setup-local.md) | Levantar el entorno, comandos, tests y gotchas |
| [desarrollo/convenciones.md](desarrollo/convenciones.md) | Reglas de código: backend, frontend, naming, permisos, calidad |
| [desarrollo/design-system/DESIGN.md](desarrollo/design-system/DESIGN.md) | Tokens y implementación del design system |
| [desarrollo/design-system/DESIGN-CONCEPTUAL.md](desarrollo/design-system/DESIGN-CONCEPTUAL.md) | Principios visuales |

## Flujos del sistema

Cómo funciona cada módulo: pantallas, pasos, reglas y efectos sobre stock, pagos y ARCA.

| Documento | Estado |
|---|---|
| [flujos/precios.md](flujos/precios.md) | Vigente (especificación del modelo de precios) |
| [flujos-del-sistema.md](flujos-del-sistema.md) | **En reescritura**: describe la etapa multi-tenant y se va a reemplazar por un documento por módulo |

## Casos de prueba

Qué hace cada usuario y qué tiene que pasar, un documento por módulo. De acá salen los tests de navegador,
Feature y Unit, que se corren con `make e2e`.

| Documento | Para qué |
|---|---|
| [casos-prueba/README.md](casos-prueba/README.md) | Índice por módulo, códigos de caso y cómo saber qué funciona |
| [casos-prueba/como-correr.md](casos-prueba/como-correr.md) | Qué instalar y cómo correr los tests en Mac, Linux y Windows |

## Despliegue

| Documento | Para qué |
|---|---|
| [deploy/README.md](deploy/README.md) | Ambientes, flujo de ramas, modelo GHCR y workflows |
| [deploy/vps-bootstrap.md](deploy/vps-bootstrap.md) | Preparar un VPS nuevo (una sola vez) |
| [deploy/nuevo-tenant.md](deploy/nuevo-tenant.md) | Sumar un tenant a un VPS existente |
| [deploy/prod.md](deploy/prod.md) | Estado real de los tenants y operación del VPS de producción |
