# EPOS — Operación del VPS de prod

> Para bootstrapear un VPS nuevo desde cero, ver [../vps-bootstrap.md](../vps-bootstrap.md).
> Para agregar un tenant nuevo a este VPS (o a cualquier otro del mismo modelo), ver
> [../nuevo-tenant.md](../nuevo-tenant.md).
>
> Esta página es el **estado real de este VPS puntual** + su operación (backups, rollback,
> troubleshooting).

> **Modelo**: la **app corre en Docker** (imagen de GHCR, un contenedor por tenant); **PostgreSQL es
> nativo** en el host (fuera de Docker, un solo cluster compartido por todos los tenants, cada uno con su
> base propia); **nginx del host** hace de reverse proxy + SSL por dominio.

```
Internet ──HTTPS──► nginx (host, 1 cert por dominio) ──► app (Docker, imagen GHCR) :127.0.0.1:<APP_PORT>
                                                                    │
                                                                    └──► PostgreSQL 16 nativo (una base por tenant, mismo cluster)
```

---

## Tenants en este VPS

| Tenant | Dominio | `APP_PORT` | Directorio | Base | Estado |
|---|---|---|---|---|---|
| demo | `demo.velto.ar` | `8081` (verificado) | `/var/www/html/demo` | `epos_demo` | ✅ activo |
| dev ⚠️ *(ver nota abajo)* | `dev.velto.ar` | `8080` (verificado) | `/var/www/html/dev` | `epos_dev` | ✅ activo |
| habitat | `habitat.velto.ar` | `8082` (verificado) | `/var/www/html/habitat` | `epos_habitat` (rol propio `epos_habitat_user`) | ✅ activo |
| punto-compra-venta | `puntocompraventa.velto.ar` | `8083` | `/var/www/html/punto-compra-venta` | `epos_punto_compra_venta` (rol propio `epos_punto_compra_venta_user`) | ⏳ pendiente de primer deploy (DB/DNS/nginx/SSL listos, falta el push a `main`) |

> No existe (ni está planeado) un tenant "central"/`prod` propio en `epos.velto.ar` — `prod` es el nombre
> del **ambiente** CI/CD (rama `main`), no un tenant. Los tenants reales son `demo`, `dev`, `habitat` y
> `punto-compra-venta`.

> IP del VPS: `2.25.88.67` (`srv1847046`), Ubuntu 24.04 LTS. **Actualizá esta tabla** cuando cambie el
> estado de un tenant (es la fuente de verdad de qué corre acá). Para sumar uno nuevo, seguí
> [../nuevo-tenant.md](../nuevo-tenant.md).
>
> `artisoft` **no** es un tenant vigente: se agregó a `deploy/deployment-config.prod.json` el 2026-10-30
> (commit `ec6dbbd`) y se quitó el 2026-11-05 (commit `1306e85`, el mismo día que se armó `demo`). No tiene
> base ni directorio en este VPS. Si se retoma, hay que darlo de alta de cero siguiendo
> [../nuevo-tenant.md](../nuevo-tenant.md).

> ⚠️ **El tenant `dev` (dominio `dev.velto.ar`) vive en este mismo VPS de prod** — no confundirlo con el
> ambiente CI/CD **dev** (rama `dev`, `deploy-dev.yml`, `deploy/deployment-config.dev.json` →
> `path: /var/www/html/dev`, que apunta a los secrets `VPS_HOST`/`VPS_USER` del Environment `dev` de
> GitHub). **No está confirmado si ambos son la misma máquina** — eso depende de si ese secret apunta a
> `2.25.88.67`. Si no lo son, hoy hay dos cosas distintas llamadas "dev" en paralelo: revisalo en GitHub →
> Settings → Environments → `dev` → `VPS_HOST` antes de asumir cualquiera de las dos cosas.

---

## CI/CD: qué se actualiza solo

`deploy/deployment-config.prod.json` controla qué tenants reciben `docker pull` + `docker compose up`
automático en cada push a `main` (vía `deploy-prod.yml`, job `deploy`, con aprobación manual del
Environment `production`). **Hoy tiene `demo`, `habitat` y `punto-compra-venta`** — `dev` no tiene
entrada ahí, así que se actualiza **a mano** (ver abajo) hasta que alguien la agregue (§5 de
[../nuevo-tenant.md](../nuevo-tenant.md)).

> Antes de asumir que un tenant se actualiza solo con el deploy a prod, revisá ese JSON — históricamente
> cambió más de una vez (ver el aviso de `artisoft` arriba).

## Deploy manual (tenants sin entrada en el JSON)

```bash
cd /var/www/html/<tenant>      # hoy: dev (demo ya tiene entrada en el JSON, se actualiza solo)
docker pull ghcr.io/artisoft-argentina/epos-final:prod
APP_IMAGE=ghcr.io/artisoft-argentina/epos-final:prod docker compose up -d --force-recreate --wait
docker logs <tenant>-epos-app --tail 30
```

---

## Operación

### Rollback

Cada build deja un tag inmutable `:sha-xxxxxxx`:
```bash
cd /var/www/html/<tenant>
IMG=ghcr.io/artisoft-argentina/epos-final:sha-XXXXXXX
docker pull $IMG
APP_IMAGE=$IMG docker compose up -d --force-recreate --wait
```

### Backups (imprescindible antes de datos reales)

**Qué se respalda y por qué**: la imagen de Docker es solo el **código** (se reconstruye desde GHCR/git).
Los **datos NO están en la imagen** y son **irrecuperables** si se pierden:
- **Base de datos** de cada tenant → usuarios, productos, clientes, ventas, stock. **Lo más crítico.** Vive
  en el Postgres nativo del host (un solo cluster, una base por tenant).
- **`storage/`** de cada tenant → archivos subidos (imágenes de productos, PDFs, certificados).
- **`.env`** de cada tenant → tiene el `APP_KEY` y los secretos (necesario para recuperar).

Script (base + storage + .env de un tenant), por cron diario — repetir por cada tenant o parametrizar:
```bash
# /var/www/html/<tenant>/backup.sh
#!/bin/bash
DATE=$(date +%Y%m%d_%H%M%S)
DEST=/var/www/html/<tenant>/backups
mkdir -p $DEST
sudo -u postgres pg_dump epos_<tenant> | gzip > $DEST/epos_$DATE.sql.gz
tar czf $DEST/storage_$DATE.tar.gz -C /var/www/html/<tenant> storage
cp /var/www/html/<tenant>/.env $DEST/env_$DATE.bak
find $DEST -mtime +14 -delete
```
```bash
chmod +x /var/www/html/<tenant>/backup.sh
(crontab -l 2>/dev/null; echo "0 3 * * * /var/www/html/<tenant>/backup.sh") | crontab -
```

**Dónde guardarlos**: el script los deja **en el VPS** — protege contra un borrado accidental, pero **NO**
contra la pérdida del VPS. Hay que copiarlos **fuera del VPS** (offsite). Recomendado: **Cloudflare R2**
(ya usás Cloudflare, S3-compatible, tier gratis). Ejemplo con `rclone` (tras configurar un remote):
```bash
# agregar al final de backup.sh:
rclone copy $DEST r2:epos-backups --max-age 25h
```
Alternativas: AWS S3, Backblaze B2, o descargar los dumps a otra máquina.

### Conexión a la BD con DBeaver (túnel SSH)

Postgres está cerrado a internet → se accede por túnel SSH:
- **Main**: Host `localhost`, Port `5432`, DB `epos_<tenant>`, User = `DB_USERNAME` del `.env` del tenant
  (`epos_user` para los internos/demo `demo`/`dev`; `epos_<tenant>_user` para un tenant real — ver
  [../nuevo-tenant.md](../nuevo-tenant.md) §2), Password = `DB_PASSWORD` del mismo `.env`.
- La conexión que etiquetamos "`epos_central PROD`" en DBeaver (ese nombre es solo la **etiqueta de la
  conexión**, no el rol — verificado con `SELECT current_user;`, devuelve `epos_user`) **no es
  superusuario** (`SHOW is_superuser;` da `off`). Para un tenant real solo tiene lo que `nuevo-tenant.md`
  §2 le otorga explícitamente: `CONNECT` + `SELECT` de **solo lectura** (nada de
  `INSERT`/`UPDATE`/`DELETE`/DDL). Para escribir o hacer algo que esa lectura no alcance, conectate con las
  credenciales dedicadas de ese tenant (`epos_<tenant>_user`, dueño de su base → acceso total) en una
  conexión aparte.
- `postgres` (el superusuario real del cluster) sí bypassea cualquier `REVOKE`/`GRANT` — da acceso total a
  todas las bases sin excepción. No lo usamos para la operatoria diaria; reservarlo para tareas
  administrativas puntuales.
- **SSH**: Host = IP del VPS, Port `22`, User `deploy`, Auth **Public Key**, Private Key del VPS (ver
  [../vps-bootstrap.md](../vps-bootstrap.md) §4.1).
- Si da `invalid value for parameter "TimeZone": "America/Buenos_Aires"`: editar `dbeaver.ini` (como
  admin) y agregar bajo `-vmargs`: `-Duser.timezone=America/Argentina/Buenos_Aires`.

### Renovación SSL

Automática (timer de certbot, uno por dominio). Verificar: `sudo certbot renew --dry-run`.

### Reboot del VPS

Todo levanta solo (Postgres/systemd, contenedores `unless-stopped`, nginx). Hacerlo en horario tranquilo.

---

## Gotchas / troubleshooting (lo que nos pasó)

| Síntoma | Causa | Fix |
|---|---|---|
| **Login tira 419 en loop**, no hay ninguna cookie en DevTools → Application → Cookies | `SESSION_DOMAIN` del `.env` quedó con el dominio de **otro** tenant (copy-paste) → el navegador rechaza la cookie por mismatch de dominio | `SESSION_DOMAIN=null` en el `.env` del tenant + `docker compose up -d --force-recreate --wait` |
| **502 al recargar (F5)** una página | Headers de Inertia > buffer default de nginx | `proxy_buffer_size 128k` + `proxy_buffers 4 256k` (ver [../nuevo-tenant.md](../nuevo-tenant.md) §4.2) |
| El arranque del contenedor **cuelga** esperando la BD | El entrypoint lee `DB_HOST` del shell, no del `.env` | `DB_HOST=host.docker.internal` en `environment` del compose |
| **Deploy de un tenant nuevo falla en `migrate`** con `no pg_hba.conf entry for host "...", user "epos_<tenant>_user"` (y el contenedor queda `unhealthy`) | Este VPS se bootstrapeó antes de que `vps-bootstrap.md` §2 tuviera la regla `all` — su `pg_hba.conf` real solo tenía una línea para `epos_user`, así que el primer rol dedicado de un tenant real (`habitat`) no matcheaba ninguna línea. Ya se corrigió en este VPS (ver fix) — no debería repetirse, salvo en un VPS nuevo bootstrapeado con una versión vieja del doc | `echo "host  all  all  172.16.0.0/12  scram-sha-256" \| sudo tee -a /etc/postgresql/16/main/pg_hba.conf && sudo systemctl reload postgresql` (no hace falta restart, alcanza con reload) |
| `permission denied` al abrir `/var/www/html/<tenant>/.env` en el deploy automático | El `.env` quedó `root:root` (se armó con `sudo nano`/`sudo tee` sin el `chown` posterior) — el usuario `deploy` del CI/CD no puede leerlo | `sudo chown deploy:deploy /var/www/html/<tenant>/.env && sudo chmod 600 ...` (ver §3 de [../nuevo-tenant.md](../nuevo-tenant.md)) |
| El job de un tenant tira `dial tcp ***:22: i/o timeout` en el step de SSH, mientras otro tenant en la misma corrida conecta bien | Blip puntual de red/conexión (dos SSH simultáneos al mismo VPS) — no es config rota | Reintentar el job fallido ("Re-run failed jobs" en Actions), sin necesidad de un commit nuevo |
| `docker pull` da `denied` | El package GHCR no da acceso al repo, o falta login | Package settings → Manage Actions access → repo con **Write**; y `docker login` como `deploy` |
| Build de prod: `invalid reference format` en el tag | Comentario inline dentro del bloque `tags: \|` de YAML | Sacar el `#` del block scalar (poner el comentario arriba de `tags:`) |
| `CREATE ROLE ... syntax error at "L"` | Password sin comillas en el SQL / con símbolos | Password **hex** entre comillas simples en el SQL |
| No puedo agregarme como reviewer del deploy | El que dispara no puede auto-aprobar | Aprueba otro; o desactivar "Prevent self-review" (equipo chico) |
| En DBeaver aparecen bases con nombre UUID (`epos_0b9b792b-...`, etc.) en este cluster | Restos del viejo `stancl/tenancy` (una DB por tenant con nombre UUID), que ya no se usa — ver SCRUM-66 ("Resolver tablas y migraciones huérfanas del sistema original") | No tocar sin confirmar antes que están vacías/sin uso; limpieza pendiente, no hecha todavía |
