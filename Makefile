# ============================================================
# EPOS — Makefile de comandos de conveniencia
# ============================================================
# Uso: make <comando>
#
# LOCAL:
#   make up           Levantar entorno local
#   make down         Bajar entorno local
#   make build        Reconstruir imagen Docker
#   make logs         Ver logs del contenedor app
#   make shell        Abrir shell en el contenedor app
#   make migrate      Ejecutar migraciones
#   make fresh        Borrar todo y empezar desde cero (¡CUIDADO!)
#   make sonar        Analizar la rama con SonarQube
#   make e2e          Probar los casos de prueba (f=VEN-1.1 para uno solo)
#
# PRODUCCIÓN (ejecutar en el VPS):
#   make prod-up      Levantar entorno de producción
#   make prod-down    Bajar entorno de producción
#   make prod-deploy  Pull + build + restart (deploy completo)
#   make migrate-prod Ejecutar migraciones en producción
#   make backup       Hacer backup de PostgreSQL
# ============================================================

dev-up:
	$(COMPOSE) up -d
	@echo ""
	@echo "✓ EPOS dev corriendo en http://epos.lvh.me:$(APP_PORT)"
	@echo "  Vite dev server:         http://epos.lvh.me:5173"
	@echo "  PostgreSQL disponible en: localhost:$(DB_EXTERNAL_PORT)"
	@echo "  Redis disponible en:      localhost:$(REDIS_EXTERNAL_PORT)"

dev-down:
	$(COMPOSE) down

dev-logs:
	$(COMPOSE) logs -f app

dev-shell:
	$(COMPOSE) exec app sh

dev-rebuild: dev-down build-fresh dev-up

.PHONY: up down build build-fresh logs shell migrate seed demo-seed fresh \
        rebuild rebuild-fresh prod-up prod-down prod-deploy migrate-prod backup \
        sonar sonar-down e2e artisan tinker queue-work dev-up dev-down dev-logs dev-shell dev-rebuild postgres-shell

-include .env
export

COMPOSE      = docker compose
COMPOSE_PROD = docker compose -f docker-compose.prod.yml
APP          = $(APP_ENV)-epos-app

# ─── LOCAL ────────────────────────────────────────────────

up:
	$(COMPOSE) up -d
	@echo ""
	@echo "✓ EPOS corriendo en http://epos.lvh.me:$(APP_PORT)"
	@echo "  PostgreSQL disponible en: localhost:$(DB_EXTERNAL_PORT)"
	@echo "  Redis disponible en:      localhost:$(REDIS_EXTERNAL_PORT)"

down:
	$(COMPOSE) down

build:
	$(COMPOSE) build

build-fresh:
	$(COMPOSE) build --no-cache

rebuild: down build up

rebuild-fresh: down build-fresh up

logs:
	$(COMPOSE) logs -f app

shell:
	$(COMPOSE) exec app sh

postgres-shell:
	$(COMPOSE) exec postgres psql -U epos_user -d epos_central

migrate:
	$(COMPOSE) exec app php artisan migrate --force

seed:
	$(COMPOSE) exec app php artisan db:seed --force

# Siembra datos demo (marcas, categorías, productos, stock, clientes).
demo-seed:
	$(COMPOSE) exec app php artisan epos:seed-demo

fresh:
	@echo "⚠️  Esto borrará TODOS los datos. Escribe 'si' para confirmar:"
	@read CONFIRM; [ "$$CONFIRM" = "si" ] || (echo "Cancelado." && exit 1)
	$(COMPOSE) down -v
	$(COMPOSE) up -d
	@echo "Esperando que PostgreSQL esté listo..."
	@sleep 5
	$(COMPOSE) exec app composer install --no-interaction
	$(COMPOSE) exec app php artisan migrate:fresh --force
	$(COMPOSE) exec app php artisan db:seed --force

fresh-ci:
	$(COMPOSE_PROD) exec -T app php artisan migrate:fresh --seed --force
	@echo "✓ BD recreada y seedeada (CI/CD dev)"

prod-fresh:
	@echo "⚠️  Esto borrará TODOS los datos. Escribe 'si' para confirmar:"
	@read CONFIRM; [ "$$CONFIRM" = "si" ] || (echo "Cancelado." && exit 1)
	$(COMPOSE_PROD) down -v
	$(COMPOSE_PROD) up -d --force-recreate
	$(COMPOSE_PROD) exec app php artisan migrate:fresh --seed --force

sonar:
	bash docker/sonar/analizar.sh

e2e:
	bash docker/e2e/correr.sh $(f)

hercules:
	docker compose -f docker/hercules/docker-compose.yml --env-file .env up -d
	@echo "Hercules en http://127.0.0.1:7373 (enlace de ingreso: docker logs epos-hercules). Corré un caso con: make hercules-run f=vendedor-inicia-sesion.feature"

hercules-run:
	docker exec epos-hercules hercules run --project /work --env epos-local /work/cases/$(f)

hercules-down:
	docker compose -f docker/hercules/docker-compose.yml down

sonar-down:
	docker compose -f docker/sonar/docker-compose.yml down

artisan:
	$(COMPOSE) exec app php artisan $(cmd)

tinker:
	$(COMPOSE) exec app php artisan tinker

queue-work:
	$(COMPOSE) exec app php artisan queue:work --tries=3

# ─── PRODUCCIÓN ───────────────────────────────────────────

prod-build:
	$(COMPOSE_PROD) build --no-cache

prod-up:
	$(COMPOSE_PROD) up -d --force-recreate

prod-down:
	$(COMPOSE_PROD) down

prod-logs:
	$(COMPOSE_PROD) logs -f app

prod-shell:
	$(COMPOSE_PROD) exec app sh

prod-deploy:
	@echo "==> Actualizando código..."
	git pull origin main
	@echo "==> Reconstruyendo imagen..."
	$(COMPOSE_PROD) build --no-cache
	@echo "==> Reiniciando servicios..."
	$(COMPOSE_PROD) up -d --force-recreate
	@echo "==> Optimizando..."
	$(COMPOSE_PROD) exec app php artisan config:cache
	$(COMPOSE_PROD) exec app php artisan route:cache
	$(COMPOSE_PROD) exec app php artisan view:cache
	@echo "✓ Deploy completado."

migrate-prod:
	$(COMPOSE_PROD) exec app php artisan migrate --force
	@echo "✓ Migraciones ejecutadas."

backup:
	@DATE=$$(date +%Y%m%d_%H%M%S); \
	mkdir -p ./backups; \
	$(COMPOSE_PROD) exec postgres pg_dump -U epos_user epos_central > ./backups/backup_$$DATE.sql; \
	echo "✓ Backup guardado en ./backups/backup_$$DATE.sql"
