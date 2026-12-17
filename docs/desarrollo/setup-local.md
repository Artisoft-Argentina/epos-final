# Setup local

Cómo levantar EPOS en desarrollo, correr los tests y no tropezar con los gotchas del entorno. Las reglas de
código están en [convenciones.md](convenciones.md); el despliegue, en [../deploy/](../deploy/README.md).

## Requisitos

Docker con Compose y Git. PHP, PostgreSQL y Node corren dentro de los contenedores; Node solo hace falta en
el host si querés buildear los assets afuera.

## Primer arranque

```bash
git clone https://github.com/Artisoft-Argentina/epos-final.git
cd epos-final
cp .env.example .env     # revisar APP_ENV, APP_PORT y las claves de IA, ARCA y MercadoPago que vayas a usar
make up                  # docker compose up -d; migra y siembra al arrancar (RUN_MIGRATIONS/RUN_SEEDERS=true)
make demo-seed           # opcional: datos demo (marcas, productos, stock, clientes)
npm install && npm run build
```

- App: `http://epos.lvh.me:8080` (el puerto sale de `APP_PORT`). `*.lvh.me` resuelve a `127.0.0.1`, no hace
  falta tocar `/etc/hosts`.
- Si la imagen quedó vieja: `make rebuild`.

**Usuarios locales (seeders):**

| Usuario | Contraseña |
|---|---|
| `SUPERADMIN_EMAIL` del `.env` (default dev `principal@mail.com`) | `SUPERADMIN_PASSWORD` (default dev `superadmin123`) |
| `superadmin@mail.com`, `admin@mail.com`, `vendedor@mail.com` (solo demo, no prod) | `asdf1234` |

## Día a día

```bash
make up / make down      # levantar / bajar
make logs                # logs del contenedor app
make shell               # sh dentro del contenedor app
make migrate             # php artisan migrate
make fresh               # reset total + seeders (pide confirmación)
make tinker              # Laravel Tinker
make artisan cmd="..."   # cualquier comando artisan
make queue-work          # worker de colas
make rebuild             # reconstruir la imagen
```

Frontend (host o contenedor):

```bash
npm run dev              # Vite con HMR en :5173
npm run build            # build de producción
npm run types            # tsc --noEmit
```

## Calidad y tests

```bash
vendor/bin/pint                       # estilo PHP
npm run format                        # Prettier, solo resources/
npm run lint                          # ESLint (--fix)
composer run test                     # limpia config y corre php artisan test (Pest)
vendor/bin/pest tests/Feature/X.php   # un archivo puntual
make e2e                              # casos de prueba por módulo (ver convenciones.md §5)
make sonar                            # análisis SonarQube (ver convenciones.md §6)
```

- **Tests:** Pest 4, suites `tests/Unit` y `tests/Feature`. Corren contra SQLite en memoria: `phpunit.xml`
  fuerza `DB_CONNECTION=sqlite`, `CACHE_STORE=array`, `QUEUE_CONNECTION=sync` y `SESSION_DRIVER=array`.
- **Lint:** el CI corre Pint → Prettier → ESLint. Prettier usa `printWidth: 150`, `tabWidth: 4` y
  `singleQuote: true`.

## CI/CD

Workflows en `.github/workflows/`: `tests.yml` (Pest), `lint.yml`, y `deploy-{dev,qa,prod}.yml` (deploy por
rama, con los servidores de `deploy/deployment-config.<env>.json`). Detalle en
[../deploy/README.md](../deploy/README.md).

## Gotchas

- **Assets Vite:** el repo está montado completo en el contenedor, así que un `npm run build` en el host
  alcanza; no hace falta `docker cp`. Si existe `public/hot`, la app carga los assets desde `:5173` en lugar
  de los compilados.
- **OPcache:** tras cambiar PHP dentro del contenedor en ejecución, reiniciarlo (`docker restart
  <APP_ENV>-epos-app`) o mandar `USR2` a php-fpm. El contenedor se llama `${APP_ENV}-epos-app`.
- **Listas de precios:** `price_lists.default_pos = true` es la que usa el POS; `default_ecommerce = true`,
  la tienda online.
- **Certificados ARCA:** `storage/app/private/afip/` (`cert.pem` + `key.pem`, una empresa por deploy). En
  `AFIP_ENVIRONMENT=homologacion` no hace falta un certificado real.
- **Sin axios:** usar `fetch` con `X-CSRF-TOKEN`.
