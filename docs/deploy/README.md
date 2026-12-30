# EPOS — Despliegue (índice)

Documentación de despliegue de EPOS. Los detalles de cada ambiente están en su **runbook**; acá va lo
**común a todos**: flujo de ramas, estrategia GHCR y los workflows.

## Ambientes

Un ambiente es **rama + tag de imagen + workflow** — no implica una infraestructura propia. El tenant (un
deploy = una empresa, con su dominio y su base) es la unidad real de despliegue; ver más abajo dónde vive
cada uno hoy.

| Ambiente | Rama | Tag de imagen | Workflow | Config |
|---|---|---|---|---|
| **dev** | `dev` | `:dev` | `deploy-dev.yml` | `deployment-config.dev.json` |
| **dev2** | `dev2` | `:dev2` | `deploy-dev2.yml` | `deployment-config.dev2.json` |
| **qa** | `qa` | `:qa` | `deploy-qa.yml` | `deployment-config.qa.json` |
| **prod** | `main` | `:prod` (+ `:sha-<commit>`) | `deploy-prod.yml` | `deployment-config.prod.json` |

**Estado real hoy** (verificado, no aspiracional): existe **un solo VPS** (`2.25.88.67`, IP de prod),
que aloja los tenants `demo`, `dev` y `habitat` — todos con Postgres **nativo** en ese host y la app en
Docker. `qa` todavía **no se desplegó** en ningún lado. No existe (ni está planeado) un tenant "central"
en `epos.velto.ar` — `prod` es el nombre del **ambiente** (rama `main`), no un tenant propio.
`punto-compra-venta` está en alta: DB, `.env`, compose, DNS/nginx/SSL y entrada en
`deployment-config.prod.json` ya listos, pendiente el primer push a `main` que lo despliegue. Detalle
completo, con las fechas/commits de cada cambio, en [prod.md](prod.md).

> ⚠️ El tenant `dev` (dominio `dev.velto.ar`, en el VPS de prod) y el **ambiente** CI/CD `dev` de la tabla
> de arriba (rama `dev`, `deploy-dev.yml`, `deployment-config.dev.json` → `path: /var/www/html/dev`) usan
> el mismo nombre pero **no sabemos si son la misma máquina** sin revisar el secret `VPS_HOST` del
> Environment `dev` en GitHub. Ver el aviso en [prod.md](prod.md).

- VPS nuevo desde cero → [vps-bootstrap.md](vps-bootstrap.md)
- Sumar un tenant nuevo a un VPS existente → [nuevo-tenant.md](nuevo-tenant.md)

## Flujo de release

```
feature/xxx ──PR──► dev ──PR──► qa ──PR──► main
```

**Dos ramas de integración.** `dev` despliega solo en el servidor de velto.ar y queda para el equipo que lo usa. El trabajo
de Franco entra por PR a `dev2`, que despliega solo en `dev2.epos.ar`: un merge a `dev2` no toca el servidor de velto.ar
ni al revés. Cuando el equipo quiera el trabajo de `dev2`, se abre un PR `dev2` → `dev`.
- Ramas `dev`, `qa`, `main` **protegidas** (PR obligatorio, sin push directo).
- El push a cada rama **dispara su deploy** automáticamente.
- **prod** además exige **aprobación manual** (GitHub Environment `production` con *required reviewers*;
  quien dispara el deploy **no** puede auto-aprobarlo).

## Modelo de despliegue (GHCR)

- La **imagen se construye una vez en CI** (`Dockerfile.prod`) y se publica en **GitHub Container Registry**.
- El VPS hace `docker pull` — **no compila**.
- Tags: `:dev` / `:qa` / `:prod` (mutables, apuntan al último) + **`:sha-<commit>`** en prod (inmutable, para rollback).
- El **código** va en la imagen; los **datos** (Postgres) y la **config** (`.env`) viven en el VPS y no se
  reconstruyen — por eso los **backups** son imprescindibles (ver [prod.md](prod.md), sección "Backups").

## Workflows (`.github/workflows/`)

| Workflow | Dispara con | Qué hace |
|---|---|---|
| `deploy-dev.yml` | push a `dev` | build+push `:dev` → un job por servidor de `deployment-config.dev.json` |
| `deploy-dev2.yml` | push a `dev2` | build+push `:dev2` → despliega solo en el servidor `dev2` (`dev2.epos.ar`) |
| `deploy-qa.yml` | push a `qa` | ídem con `:qa` y `deployment-config.qa.json` |
| `deploy-prod.yml` | push a `main` | build+push `:prod`+`:sha` → **aprobación** → un job por servidor de `deployment-config.prod.json` |
| `lint.yml`, `tests.yml`, `e2e.yml` | push y PR a `dev`, `qa` y `main` | **Calidad**: estilo, tests y casos de prueba. **No condicionan los deploys de arriba**: cada deploy corre solo al empujar a su rama. Ver [../desarrollo/calidad-y-ci.md](../desarrollo/calidad-y-ci.md) |

En cada servidor: `cd path` → `beforeHooks` → `docker pull` → `compose up --wait` → `afterHooks`.

> El `beforeHooks` está **vacío hoy en los tres JSON** (`dev`, `qa`, `prod`) — no hay `git pull` ni
> `COMPOSE_FILE` automático. Hubo una versión anterior de `deployment-config.dev.json` con
> `beforeHooks: "git config --global --add safe.directory /var/www/html/dev && git pull origin dev &&
> export COMPOSE_FILE=docker-compose.prod.yml"`, pensada para un `docker-compose.prod.yml` (app + Postgres
> + Redis en Docker) que existió en la raíz del repo — se vació el `beforeHooks` y se borró ese compose en
> el commit `ec6dbbd` (2026-10-30). El modelo vigente para **los tres ambientes** es Postgres nativo + un
> `docker-compose.yml` app-only escrito a mano en cada directorio del VPS (igual que `deploy/prod/docker-compose.yml`) — **no** se sincroniza con `git pull`, se edita directamente en el servidor.

### Matriz de servidores (`deploy/deployment-config.<env>.json`)

Un archivo por ambiente (`dev`, `qa`, `prod`), cada uno una lista de servidores (un tenant = una entrada).
La imagen se construye **una vez** y se despliega en paralelo a todos (`fail-fast: false`: si uno falla, los
demás siguen). Hoy: `dev.json` y `qa.json` tienen 1 entrada cada uno (`dev` → `/var/www/html/dev`, `qa` →
`/var/www/html/qa`); `prod.json` tiene `demo`, `habitat` y `punto-compra-venta` (ni `dev` ni `artisoft`
están ahí — ver [prod.md](prod.md) para el historial completo).

```json
[
  {
    "name": "demo",
    "ip": "",
    "username": "",
    "port": "22",
    "beforeHooks": "",
    "afterHooks": "",
    "path": "/var/www/html/demo"
  },
  {
    "name": "habitat",
    "ip": "",
    "username": "",
    "port": "22",
    "beforeHooks": "",
    "afterHooks": "",
    "path": "/var/www/html/habitat"
  },
  {
    "name": "punto-compra-venta",
    "ip": "",
    "username": "",
    "port": "22",
    "beforeHooks": "",
    "afterHooks": "",
    "path": "/var/www/html/punto-compra-venta"
  }
]
```
- `name`: nombre del job en Actions.
- `ip` / `username`: vacíos → usan los secrets `VPS_HOST` / `VPS_USER` del Environment de GitHub que lleva
  el nombre del ambiente (`dev`, `qa`, `production`).
- `path`: directorio del tenant en el VPS (con su `docker-compose.yml` y `.env`, preparado según
  [nuevo-tenant.md](nuevo-tenant.md)).
- `beforeHooks` / `afterHooks`: comandos shell antes del `docker pull` / después del `compose up`. Corren en
  el mismo shell, así que un `export` en `beforeHooks` afecta al compose. Hoy están vacíos en los tres
  archivos (ver aviso arriba).
- `environment`: Environment de GitHub del que salen los secretos de ese servidor. Vacío → el del ambiente (`dev`).
  Lo leen `deploy-dev.yml` y `deploy-dev2.yml`; `dev2` usa `new-dev`.
- `keySecret`: nombre del secreto del Environment con la clave privada de ese servidor. Vacío → `VPS_SSH_KEY`.
  Lo leen `deploy-dev.yml` y `deploy-dev2.yml`. El servidor `dev2` (`189.73.133.206`, servidor de pruebas extra) usa `VPS2_SSH_KEY`;
  su clave pública está instalada para el usuario `deploy` de ese VPS.
- Sin `keySecret`, la clave es `VPS_SSH_KEY` del ambiente → su pública tiene que estar en ese VPS.

## Migraciones

Todos los deploys corren migraciones **incrementales** (nunca `migrate:fresh` en un ambiente con datos):
las corre el entrypoint (`RUN_MIGRATIONS=true`). Un deploy = una empresa = una base.

Regla de equipo: migraciones **forward-only**; nunca renombrar/reestructurar una migración ya corrida en un
ambiente con datos; probar en qa antes de prod.

## Mantenimiento: retención de imágenes GHCR (pendiente)

Cada deploy deja una imagen en GHCR; las viejas se acumulan y (al ser privado) consumen cuota. Cuando el
registry crezca, agregar un workflow de limpieza que conserve las últimas N versiones:

```yaml
# .github/workflows/cleanup-ghcr.yml
name: Cleanup GHCR images
on:
  schedule: [{ cron: '0 3 * * 0' }]   # domingos 03:00 UTC
  workflow_dispatch: {}
jobs:
  cleanup:
    runs-on: ubuntu-latest
    permissions: { packages: write }
    steps:
      - uses: dataaxiom/ghcr-cleanup-action@v1
        with:
          keep-n-tagged: 10                 # conserva las 10 imágenes con tag más recientes (sha-xxx)
          exclude-tags: prod,qa,dev,latest  # nunca borra las etiquetas vivas
          delete-untagged: true
          delete-partial-images: true
          # dry-run: true                   # descomentar para probar sin borrar
```
