# EPOS — Agregar un tenant nuevo a un VPS existente

> 1 deploy = 1 empresa = 1 dominio = 1 tenant. Esta guía es **repetible**: seguila cada vez que sumás un
> tenant a un VPS ya bootstrapeado (hoy: el VPS de prod, que aloja `demo` y `dev` — ver
> [prod/README.md](prod/README.md)). Si el VPS todavía no existe, primero
> [vps-bootstrap.md](vps-bootstrap.md).

---

## ⚠️ Antes de copiar el `.env` / compose de otro tenant

Un tenant nuevo casi siempre nace copiando el `.env` o el `docker-compose.yml` de uno existente. Estos
valores **tienen que ser únicos por tenant** — copiarlos tal cual rompe el tenant nuevo (o pisa al viejo):

| Variable / archivo | Por qué | Valor correcto |
|---|---|---|
| `SESSION_DOMAIN` | Si queda con el dominio de OTRO tenant, el navegador **rechaza la cookie de sesión** → login en loop infinito de **419** (nos pasó con `demo`: quedó en `dev.velto.ar` copiado de otro `.env`) | siempre `null` |
| `APP_URL` | URLs de assets y de rutas firmadas | `https://<dominio-del-tenant>` |
| `APP_PORT` (compose) | Puerto único en `127.0.0.1:<PORT>` — reusar uno choca con el tenant que ya lo tiene | ver tabla de tenants en [prod/README.md](prod/README.md) |
| `CONTAINER_NAME` (compose) | Nombre único de contenedor | `<tenant>-epos-app` |
| `DB_DATABASE` | Base propia — nunca apuntar a la de otro tenant | `epos_<tenant>` |
| `SUPERADMIN_EMAIL/PASSWORD/NAME` | A menos que sea intencional, cada tenant tiene su propio superadmin | credenciales propias |
| nginx `server_name` + certificado | Dominio propio del tenant | `<dominio-del-tenant>` |
| `deploy/deployment-config.prod.json` | Si el tenant va a actualizarse solo con el push a `main`, necesita su propia entrada (`name` + `path`) | ver §5 |

---

## 1. Elegir los valores del tenant

Completá esto antes de arrancar, y después sumalo a la tabla de tenants de [prod/README.md](prod/README.md):

| | Valor |
|---|---|
| Nombre del tenant | |
| Dominio | |
| `APP_PORT` (el próximo libre) | |
| `CONTAINER_NAME` | `<tenant>-epos-app` |
| Tipo (interno/demo o real) | ver §2 — decide el rol de BD |
| `DB_DATABASE` | `epos_<tenant>` |
| `DB_USERNAME` | `epos_user` (interno/demo) o `epos_<tenant>_user` (real) — ver §2 |
| Directorio en el VPS | `/var/www/html/<tenant>` |

---

## 2. Base de datos

Con el Postgres nativo ya bootstrapeado (bootstrap §2), falta la base del tenant nuevo, en el mismo
cluster que usan los demás. **El rol depende de qué tipo de tenant es** — por default, cualquier rol con
login puede conectarse a cualquier base del cluster (Postgres otorga `CONNECT` a `PUBLIC` en toda base
nueva), así que compartir rol entre tenants reales filtraría el acceso de uno al dato de otro si se filtra
un `.env`.

### Tenant interno / demo (uso propio — hoy `demo` y `dev`, sin dato de un cliente real)

Reusa el rol compartido `epos_user` (ya creado en bootstrap §2 — es también el que usamos para
administrar el cluster desde DBeaver). Más simple; aceptable porque el riesgo de un `.env` filtrado es
nuestro, no de un cliente:
```bash
sudo -u postgres psql -c "CREATE DATABASE epos_<tenant> OWNER epos_user;"
```

### Tenant real (cliente)

Rol **propio**, dueño únicamente de su base, con `CONNECT` público revocado — un `.env` filtrado de este
tenant no sirve para entrar a la base de ningún otro. Después le damos a `epos_user` acceso de **solo
lectura** (para poder seguir administrando/revisando desde DBeaver sin usar la credencial del tenant):
```bash
openssl rand -hex 24                        # password propia de este tenant — distinta de epos_user
sudo -u postgres psql <<SQL
CREATE ROLE epos_<tenant>_user WITH LOGIN PASSWORD 'PEGAR_HEX_ACA';
CREATE DATABASE epos_<tenant> OWNER epos_<tenant>_user;
REVOKE CONNECT ON DATABASE epos_<tenant> FROM PUBLIC;
GRANT CONNECT ON DATABASE epos_<tenant> TO epos_user;
SQL
```
> ⚠️ Ese `GRANT CONNECT` solo habilita **abrir la sesión** — todavía no da acceso a ninguna tabla de
> adentro (eso es un privilegio aparte, por base, no por cluster). Sin este segundo paso, `epos_user` ve
> la base en DBeaver pero al abrirla le tira `permission denied for schema public`:
```bash
sudo -u postgres psql -d epos_<tenant> <<SQL
GRANT USAGE ON SCHEMA public TO epos_user;
GRANT SELECT ON ALL TABLES IN SCHEMA public TO epos_user;
ALTER DEFAULT PRIVILEGES FOR ROLE epos_<tenant>_user IN SCHEMA public GRANT SELECT ON TABLES TO epos_user;
SQL
```
La `ALTER DEFAULT PRIVILEGES` es la que importa a futuro: la base todavía no tiene tablas (las crean las
migrations de Laravel en el primer deploy, como dueño `epos_<tenant>_user`) — sin esa línea, `epos_user`
se queda sin `SELECT` en cada tabla nueva que las migrations vayan creando.

Con esto, `epos_user` queda en **solo lectura** sobre este tenant (`CONNECT` + `SELECT`, nada de
`INSERT`/`UPDATE`/`DELETE`/DDL). Si en algún momento necesitás escribir o hacer algo que la lectura no
alcance, usá las credenciales dedicadas del tenant (`epos_<tenant>_user`, dueño de la base → acceso total)
en una conexión de DBeaver aparte.

En el `.env` de este tenant (§3): `DB_USERNAME=epos_<tenant>_user` + esa password — **no** `epos_user`.

---

## 3. Directorio + compose + `.env`

```bash
sudo mkdir -p /var/www/html/<tenant>/storage
sudo chown -R deploy:deploy /var/www/html/<tenant>
cd /var/www/html/<tenant>
```
> `storage/` solo necesita quedar en `deploy:deploy` para poder gestionarla a mano **antes** del primer
> arranque. Adentro del contenedor, `entrypoint.prod.sh` corre como root y en cada boot hace
> `chown -R www-data:www-data storage bootstrap/cache` + `chmod -R 775` — se auto-corrige solo, no depende
> de lo que haya quedado seteado acá.

### `docker-compose.yml` (app-only — igual para todos los tenants; Postgres nativo, nunca en Docker)

> ⚠️ **`DB_HOST` va en `environment`** (no solo en el `.env`): el `entrypoint.prod.sh` espera la BD con
> `pg_isready -h $DB_HOST` leyendo el **shell**, no el `.env`. Sin esto, en prod caería a `postgres` (que no
> existe) y el arranque colgaría.

```bash
sudo tee /var/www/html/<tenant>/docker-compose.yml > /dev/null <<'EOF'
services:
  app:
    image: ${APP_IMAGE:-ghcr.io/artisoft-argentina/epos-final:prod}
    container_name: ${CONTAINER_NAME:-<tenant>-epos-app}
    restart: unless-stopped
    ports:
      - '127.0.0.1:${APP_PORT:-<APP_PORT>}:80'   # solo lo alcanza el nginx del host
    environment:
      - RUN_MIGRATIONS=true          # migra la base en cada arranque (incremental)
      - RUN_SEEDERS=false            # true SOLO en el primer boot (ver §6)
      - DB_HOST=${DB_HOST:-host.docker.internal}
      - DB_PORT=${DB_PORT:-5432}
      - DB_USERNAME=${DB_USERNAME:-epos_user}
    extra_hosts:
      - "host.docker.internal:host-gateway"
    volumes:
      - ./storage:/var/www/html/storage       # certs, uploads, PDFs → PERSISTE
      - ./.env:/var/www/html/.env
    networks:
      - epos-network

networks:
  epos-network:
    driver: bridge                   # subred asignada por Docker: una fija chocaría entre tenants
EOF

# "sudo tee" lo deja root:root — corregir para que el resto de la carpeta del tenant quede parejo bajo
# deploy (no hace falta para que el deploy automático funcione, que solo lo lee, pero sí para poder
# editarlo a mano como deploy sin sudo)
sudo chown deploy:deploy /var/www/html/<tenant>/docker-compose.yml
```

### `.env`

```bash
sudo tee /var/www/html/<tenant>/.env > /dev/null <<'EOF'
APP_NAME=EPOS
APP_ENV=production
APP_KEY=
APP_DEBUG=false
APP_URL=https://<dominio-del-tenant>
APP_LOCALE=es
APP_FALLBACK_LOCALE=es

LOG_CHANNEL=stack
LOG_LEVEL=warning
BCRYPT_ROUNDS=12

DB_CONNECTION=pgsql
DB_HOST=host.docker.internal
DB_PORT=5432
DB_DATABASE=epos_<tenant>
DB_USERNAME=REEMPLAZAR          # epos_user (interno/demo) o epos_<tenant>_user (real) — ver §2
DB_PASSWORD=REEMPLAZAR_HEX

SESSION_DRIVER=database
SESSION_LIFETIME=120
SESSION_DOMAIN=null
SESSION_SECURE_COOKIE=true
QUEUE_CONNECTION=database
CACHE_STORE=database

SUPERADMIN_EMAIL=REEMPLAZAR
SUPERADMIN_PASSWORD=REEMPLAZAR
SUPERADMIN_NAME=REEMPLAZAR

MAIL_MAILER=log
AFIP_ENVIRONMENT=homologacion
AI_PROVIDER=groq
GROQ_API_KEY=
EOF

sudo chown deploy:deploy /var/www/html/<tenant>/.env
sudo chmod 600 /var/www/html/<tenant>/.env

# Completar placeholders (DB_PASSWORD, SUPERADMIN_*, APP_URL, DB_DATABASE). APP_KEY se deja vacío: el
# entrypoint lo genera en el primer boot y lo persiste en este .env.
sudo nano /var/www/html/<tenant>/.env
```

> **Reglas de `.env`**: valores con espacios → comillas dobles; passwords con símbolos (`#`, `$`, etc.) →
> comillas simples. La `DB_PASSWORD` hex no necesita comillas.

---

## 4. DNS + nginx + SSL

### 4.1 DNS en Cloudflare (modo "DNS only" / nube gris)

Hoy existe un registro **wildcard** `*.velto.ar → 2.25.88.67` ("DNS only") — cualquier subdominio nuevo de
`velto.ar` ya resuelve al VPS **sin crear un registro nuevo**. Verificalo antes de asumirlo (puede no estar
si el tenant usa un dominio propio, no un subdominio de `velto.ar`):
```bash
dig +short <dominio-del-tenant>   # → tiene que devolver la IP del VPS
```
Si no resuelve (dominio propio del tenant, o sin wildcard en esa zona), agregar el registro A a mano:

| Tipo | Nombre | Valor |
|------|--------|-------|
| A | `<subdominio>` | IP del VPS |

> **Nube gris** (no proxy de Cloudflare): el tráfico llega directo al VPS — necesario para el SSL vía
> HTTP-01 del paso 4.3 (si estuviera en nube naranja, el challenge de certbot no llegaría al VPS).

### 4.2 nginx (HTTP, antes del certificado — todavía no existe)

> ⚠️ **Buffers grandes** (`proxy_buffer_size 128k`, etc.): sin esto, al **recargar (F5)** una página,
> nginx corta con *"upstream sent too big header"* → **502**. Los headers de Laravel/Inertia superan
> el buffer default (4–8k).

```bash
sudo tee /etc/nginx/sites-available/<tenant> > /dev/null <<EOF
server {
    listen 80;
    server_name <dominio-del-tenant>;

    add_header X-Frame-Options "SAMEORIGIN";
    add_header X-Content-Type-Options "nosniff";
    add_header Referrer-Policy no-referrer-when-downgrade;

    charset utf-8;

    client_max_body_size 100M;
    proxy_connect_timeout 10s;
    proxy_send_timeout 120s;
    proxy_read_timeout 120s;

    location = /favicon.ico { access_log off; log_not_found off; }
    location = /robots.txt  { access_log off; log_not_found off; }

    location ~ /\.(?!well-known).* {
        deny all;
    }

    location / {
        proxy_pass http://127.0.0.1:<APP_PORT>;
        proxy_http_version 1.1;
        proxy_set_header Host              \$host;
        proxy_set_header X-Real-IP         \$remote_addr;
        proxy_set_header X-Forwarded-For   \$proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto \$scheme;

        # Buffers grandes para headers de Laravel/Inertia (evita 502 al recargar)
        proxy_buffer_size       128k;
        proxy_buffers           4 256k;
        proxy_busy_buffers_size 256k;
    }
}
EOF

sudo ln -s /etc/nginx/sites-available/<tenant> /etc/nginx/sites-enabled/
sudo nginx -t && sudo systemctl reload nginx
```
- `location ~ /\.(?!well-known).* { deny all; }`: bloquea cualquier ruta que empiece con `.` (`.env`,
  `.git`, etc.) **excepto** `/.well-known/` — esa excepción es la que certbot necesita en el paso 4.3 para
  el challenge HTTP-01 (`/.well-known/acme-challenge/...`).
- `location = /favicon.ico` / `= /robots.txt`: no cambian el comportamiento, solo evitan ensuciar el
  access log con 404s de navegadores/bots pidiéndolos solos.
- No hay `Strict-Transport-Security` (HSTS): no se activó en ningún tenant. Si en algún momento se quiere
  sumar, va en el `add_header` de este bloque — pero es decisión aparte, no algo que ya esté funcionando.

### 4.3 Certificado (Let's Encrypt vía plugin de nginx, HTTP-01)

```bash
sudo certbot --nginx -d <dominio-del-tenant>
```
Certbot detecta el `server_name` del archivo de 4.2, pide el cert por HTTP-01 (necesita la nube gris de
4.1) y reescribe el archivo en **dos bloques**:
1. Al bloque que ya existía (con el `location /` y los buffers intactos) le agrega al final
   `listen 443 ssl;` + las rutas del cert + dos `include`/`ssl_dhparam` de certbot — pasa a ser el bloque
   HTTPS. Le saca el `listen 80;` original (bajalo del medio, lo mueve al bloque nuevo).
2. Agrega un bloque **nuevo**, solo para el puerto 80, dedicado a redirigir:
   ```nginx
   server {
       if ($host = <dominio-del-tenant>) {
           return 301 https://$host$request_uri;
       } # managed by Certbot

       server_name <dominio-del-tenant>;
       listen 80;
       return 404; # managed by Certbot
   }
   ```
   (el `return 404` final es el *fallback* de certbot por si el `Host` no matchea — no debería dispararse
   en uso normal.)

No hace falta tocar el archivo a mano — pero conviene revisarlo después (`sudo nginx -t` + mirar el
archivo) para confirmar que el `location /` con los `proxy_buffer_*` siguió intacto en el bloque 443.

> No usamos el plugin `--dns-cloudflare` (DNS-01): pedía un API token de Cloudflare que hoy no se usa en
> ningún VPS. Si en algún momento se quiere UN solo certificado wildcard (`*.velto.ar`) para no pedir uno
> por tenant, ahí sí hace falta DNS-01 — Let's Encrypt no emite wildcards por HTTP-01. No es el caso hoy.

Verificar el cert:
```bash
echo | openssl s_client -connect <dominio-del-tenant>:443 -servername <dominio-del-tenant> 2>/dev/null \
  | openssl x509 -noout -ext subjectAltName
# → DNS:<dominio-del-tenant>
```
Antes del primer deploy, `curl -sI https://<dominio-del-tenant>` da **502** (nginx OK, app aún no
desplegada) — es lo esperado.

---

## 5. (Opcional) Wiring a CI/CD automático

> Estado real hoy: `deploy/deployment-config.prod.json` tiene `demo` y `habitat`. El tenant `dev` no
> tiene entrada — se actualiza a mano. Confirmalo antes de asumir que un tenant se actualiza solo.

Si querés que el push a `main` haga `docker pull` + `compose up` solo en este tenant, agregalo a
`deploy/deployment-config.prod.json`:
```json
{
  "name": "<tenant>",
  "ip": "",
  "username": "",
  "port": "22",
  "beforeHooks": "",
  "afterHooks": "",
  "path": "/var/www/html/<tenant>"
}
```
`ip`/`username` vacíos → usa los secrets `VPS_HOST`/`VPS_USER` del Environment `production` de GitHub.

Sin esta entrada, el tenant se actualiza **a mano** (ver "Deploy manual" en
[prod/README.md](prod/README.md)).

---

## 6. Primer deploy (crea el superadmin)

```bash
# VPS: activar seeders SOLO para el primer boot
cd /var/www/html/<tenant>
sudo sed -i 's/RUN_SEEDERS=false/RUN_SEEDERS=true/' docker-compose.yml
```

Si el tenant tiene entrada en `deployment-config.prod.json`: promové a `main` (vía PR, flujo
`dev → qa → main`). El push dispara `deploy-prod.yml`, que construye `:prod` + `:sha-xxx`, espera
aprobación, y al aprobar hace `docker pull` + `docker compose up --wait` (el entrypoint genera `APP_KEY`,
migra la base y **crea el superadmin** desde `SUPERADMIN_*`).

Si el tenant **no** tiene entrada en el JSON (deploy manual — hoy, el caso de `dev`):
```bash
docker pull ghcr.io/artisoft-argentina/epos-final:prod
APP_IMAGE=ghcr.io/artisoft-argentina/epos-final:prod docker compose up -d --force-recreate --wait
docker logs <tenant>-epos-app --tail 50     # confirmar la línea "Superadmin: tu-email@..."
```

Después del primer boot, **volver a apagar los seeders** (son idempotentes vía `firstOrCreate`, pero no
hace falta correrlos de nuevo en cada arranque):
```bash
sudo sed -i 's/RUN_SEEDERS=true/RUN_SEEDERS=false/' /var/www/html/<tenant>/docker-compose.yml
docker compose up -d --force-recreate --wait
```

---

## 7. Verificación

```bash
docker ps --format 'table {{.Names}}\t{{.Status}}'   # <tenant>-epos-app → healthy
docker logs <tenant>-epos-app --tail 30               # sin errores
```
- `https://<dominio-del-tenant>` → candado válido, login con el superadmin, sistema **limpio** (sin datos demo).
- Abrí DevTools → Application → Cookies → el dominio del tenant: tiene que aparecer la cookie de sesión y
  `XSRF-TOKEN` después del login. Si no aparece ninguna, revisá `SESSION_DOMAIN` (ver el ⚠️ de arriba).
- Probar producto, cliente, lista de precios, inventario y una venta.

Por último, sumá el tenant a la tabla de [prod/README.md](prod/README.md) con su estado real.
