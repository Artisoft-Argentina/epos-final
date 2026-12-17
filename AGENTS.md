# EPOS — Guía para agentes

Resumen mínimo para asistentes de IA. El detalle vive en [docs/](docs/README.md).

## Qué es

Sistema de gestión comercial para PyMEs argentinas (POS con facturación electrónica ARCA, ecommerce con
MercadoPago, inventario, compras, IA). **Single-tenant**: un deploy = una empresa, con su propia base y dominio.

**Stack:** Laravel 12 · PHP 8.4 · PostgreSQL 16 · Redis 7 · React 19 · Inertia 2 · TypeScript · Tailwind 4 · Vite 7 · Pest 4.

## Dónde mirar

| Para… | Ver |
|---|---|
| Reglas de código (backend, frontend, naming, permisos) | [docs/desarrollo/convenciones.md](docs/desarrollo/convenciones.md) |
| Levantar el entorno, comandos, tests, gotchas | [docs/desarrollo/setup-local.md](docs/desarrollo/setup-local.md) |
| Lint, tests, Sonar y qué corre el CI | [docs/desarrollo/calidad-y-ci.md](docs/desarrollo/calidad-y-ci.md) |
| Cómo funciona cada módulo | [docs/flujos/](docs/flujos/) |
| Design system | [docs/desarrollo/design-system/](docs/desarrollo/design-system/DESIGN.md) |
| Despliegue y operación | [docs/deploy/](docs/deploy/README.md) |

## Reglas que no se negocian

- Código en **inglés**; textos visibles al usuario en **español**.
- Controllers delgados; la lógica va en `app/Services/`.
- Los permisos (`can:`) se nombran **en español**, aunque la ruta esté en inglés.
- Sin axios: `fetch` nativo con `X-CSRF-TOKEN`.
- Antes de un PR: Pint → Prettier → ESLint, `make e2e` (casos de prueba) y `make sonar`.
