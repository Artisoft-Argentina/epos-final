# EPOS — Bootstrap de un VPS nuevo (una sola vez)

> Para el flujo de ramas y el modelo CI/CD general, ver [../README.md](../README.md).
> Esta guía es de **una sola vez por VPS**. Para levantar el primer tenant (o cualquier tenant adicional)
> una vez bootstrapeado, seguí [nuevo-tenant.md](nuevo-tenant.md).

Modelo único (dev, qa y prod lo comparten): Postgres **nativo** en el host + la app en Docker, un
contenedor por tenant. Ver [prod/README.md](prod/README.md) para el estado real del VPS que existe hoy
(aloja los tenants `demo` y `dev`; `qa` todavía no se desplegó en ningún VPS).

---

## 0. Prerrequisitos

- VPS Ubuntu 24.04 LTS **recién creado** (Docker y nginx se instalan en el paso 1).
- Dominio con DNS en **Cloudflare** (plan Free), en modo **"DNS only" / nube gris** — el tráfico llega
  directo al VPS, que es lo que necesita el SSL vía HTTP-01 (ver [nuevo-tenant.md](nuevo-tenant.md) §4).
- Un **Personal Access Token (classic)** de GitHub con scope `read:packages` (para bajar la imagen privada).

---

## 1. Preparación del VPS (desde cero)

### 1.1 Acceso inicial y actualización

```bash
ssh root@IP_DEL_VPS
sudo apt update && sudo apt upgrade -y
sudo apt install -y ca-certificates curl gnupg
```

### 1.2 Instalar Docker (Engine + Compose)

```bash
curl -fsSL https://get.docker.com | sudo sh
docker --version && docker compose version
```

### 1.3 Instalar nginx

```bash
sudo apt install -y nginx
sudo systemctl enable --now nginx
nginx -v
curl -I http://localhost                       # debe responder la página default de nginx
```

### 1.4 Usuario de deploy + firewall

```bash
# Usuario de servicio para los deploys (sin password, entra por clave SSH)
sudo adduser --disabled-password --gecos "" deploy
sudo usermod -aG docker deploy        # correr docker sin sudo (el grupo existe tras instalar Docker)

# Firewall: solo SSH + HTTP + HTTPS. Postgres NUNCA se expone a internet.
sudo apt install -y ufw
sudo ufw allow OpenSSH        # ⚠️ SSH PRIMERO, antes de enable, o te quedás afuera
sudo ufw allow 80/tcp
sudo ufw allow 443/tcp
sudo ufw --force enable
sudo ufw status verbose
```

---

## 2. PostgreSQL 16 nativo

> ⚠️ **Clave (lo aprendimos en el camino)**: el contenedor llega a Postgres vía `host.docker.internal`, que
> resuelve al **gateway de `docker0`**. En este VPS `docker0` es **`172.16.0.1`** (verificalo con
> `ip -4 addr show docker0`). Postgres tiene que **escuchar ahí** y **aceptar la red docker** (`172.16.0.0/12`).
> **Si en tu VPS `docker0` tiene otra IP** (ej. `172.17.0.1`), reemplazá ese valor en el `listen_addresses` de
> abajo. El `pg_hba` y UFW usan el rango amplio `172.16.0.0/12`, que cubre cualquier subred docker.

```bash
# 1. Instalar Postgres 16 (repo oficial PGDG)
sudo apt install -y postgresql-common
sudo /usr/share/postgresql-common/pgdg/apt.postgresql.org.sh -y
sudo apt install -y postgresql-16

# 2. Verificar el gateway de docker0 (debería ser 172.16.0.1)
ip -4 addr show docker0 | grep inet

# 3. Generar una password segura SIN caracteres especiales (hex → sin líos de escape en SQL/.env/URIs)
openssl rand -hex 24          # copiala, va en el CREATE ROLE y en DB_PASSWORD

# 4. Crear usuario compartido — SOLO para tenants internos/demo (no clientes reales, ver nuevo-tenant.md §2)
sudo -u postgres psql -c "CREATE ROLE epos_user WITH LOGIN PASSWORD 'PEGAR_HEX_ACA';"

# 5. Red: escuchar en localhost + gateway docker, y aceptar la red docker
#    "all" (no solo epos_user): los tenants reales usan cada uno su propio rol (ver nuevo-tenant.md §2),
#    así que la regla tiene que valer para cualquier rol que se cree más adelante, no solo para epos_user.
PGCONF=/etc/postgresql/16/main
sudo sed -i "s/^#*listen_addresses.*/listen_addresses = 'localhost,172.16.0.1'/" $PGCONF/postgresql.conf
echo "host  all  all  172.16.0.0/12  scram-sha-256" | sudo tee -a $PGCONF/pg_hba.conf
sudo systemctl restart postgresql

# 6. Firewall: permitir SOLO a la red docker llegar al 5432 (nunca al público)
sudo ufw allow from 172.16.0.0/12 to any port 5432 proto tcp
```

### Pre-flight test (imprescindible — valida docker → Postgres nativo antes de desplegar)

```bash
docker run --rm --add-host host.docker.internal:host-gateway postgres:16-alpine \
  psql "postgresql://epos_user:PEGAR_HEX_ACA@host.docker.internal:5432/postgres" -c "SELECT 1;"
```
Debe devolver una tabla con `1`. Si falla, revisá `listen_addresses`, `pg_hba` y la regla de UFW.

---

## 3. Login a GHCR (como usuario `deploy`)

El login tiene que ser del usuario `deploy` (es quien corre los deploys de Actions y lee su
`~/.docker/config.json`).

```bash
su - deploy
docker login ghcr.io -u TU_USUARIO_GITHUB     # password: el PAT con read:packages
exit
```
Debe responder **`Login Succeeded`**. (La imagen `:prod`/`:dev`/`:qa` todavía puede no existir en este punto —
se construye en el primer deploy — así que `Login Succeeded` es la confirmación acá; el primer `docker pull`
es el test de acceso end-to-end.)

---

## 4. Conectar este VPS a GitHub Actions

### 4.1 Clave SSH dedicada para el deploy

```bash
# LOCAL (tu máquina):
ssh-keygen -t ed25519 -C "gh-actions-epos-<ambiente>" -f $HOME/.ssh/epos_<ambiente>_deploy   # Enter x2 (sin passphrase)
cat $HOME/.ssh/epos_<ambiente>_deploy.pub                                                     # copiar la pública
```
```bash
# VPS (como root): instalar la pública para el usuario deploy
sudo mkdir -p /home/deploy/.ssh
echo "PEGAR_LA_CLAVE_PUBLICA" | sudo tee -a /home/deploy/.ssh/authorized_keys
sudo chown -R deploy:deploy /home/deploy/.ssh
sudo chmod 700 /home/deploy/.ssh && sudo chmod 600 /home/deploy/.ssh/authorized_keys
```
Probar desde LOCAL: `ssh -i $HOME/.ssh/epos_<ambiente>_deploy deploy@IP_DEL_VPS` (debe entrar sin password).

### 4.2 Environment de GitHub

GitHub → repo → **Settings → Environments → New environment → `<production|dev|qa>`**:
- **Environment secrets**:
  - `VPS_HOST` = IP del VPS
  - `VPS_USER` = `deploy`
  - `VPS_SSH_KEY` = contenido **completo** de la clave **privada** generada en 4.1
  - (`SLACK_WEBHOOK_URL` se hereda del nivel repo — no re-agregar.)
- **Solo para `production`**:
  - **Required reviewers**: agregar a un revisor (el que dispara el deploy **no** puede auto-aprobar).
  - **Deployment branches**: restringir a `main`.

---

## Siguiente paso

Con el VPS bootstrapeado, seguí [nuevo-tenant.md](nuevo-tenant.md) para levantar el primer tenant (o
cualquier tenant adicional que sume más adelante).
