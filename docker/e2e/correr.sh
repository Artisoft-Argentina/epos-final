#!/usr/bin/env bash
# Corre los tests de los casos de docs/casos-prueba (navegador, Feature y Unit)
# y dice cuáles pasan, cuáles fallan y cuáles no tienen test.
# Uso: make e2e                           (todos)
#      bash docker/e2e/correr.sh VEN-1.1  (un caso; VEN-1 una sección, VEN un módulo)
#      bash docker/e2e/correr.sh --lista  (solo los documentos, sin correr nada)
set -euo pipefail

# Corre igual en Mac, Linux y Windows (desde Git Bash).
export MSYS_NO_PATHCONV=1
cd "$(git rev-parse --show-toplevel)"

# En Windows, Docker necesita la ruta de Windows. En Mac y Linux, lo que el
# contenedor escribe como root se devuelve a tu usuario al terminar.
OWNER=""
case "$(uname -s)" in
    MINGW* | MSYS* | CYGWIN*) ROOT="$(pwd -W)" ;;
    *) ROOT="$(pwd)"; OWNER="$(id -u):$(id -g)" ;;
esac

fail() { echo "✗ $*" >&2; exit 1; }

# La base es un PostgreSQL descartable, como en producción: nace y muere con cada
# corrida y nunca es la de desarrollo.
DB="epos-e2e-db-$$"
cleanup() {
    docker rm -f "$DB" >/dev/null 2>&1 || true
    if [ -n "$OWNER" ]; then
        docker run --rm -v "$ROOT:/var/www/html" epos-e2e \
            chown -R "$OWNER" .e2e tests/Browser/Screenshots >/dev/null 2>&1 || true
    fi
}
start_db() {
    trap cleanup EXIT
    docker run -d --name "$DB" --tmpfs /var/lib/postgresql/data \
        -e POSTGRES_DB=epos_e2e -e POSTGRES_USER=epos_e2e -e POSTGRES_PASSWORD=epos_e2e \
        postgres:16-alpine -c fsync=off >/dev/null || fail "No se pudo levantar la base de prueba."
    for _ in $(seq 1 30); do
        docker exec "$DB" pg_isready -q -h 127.0.0.1 -U epos_e2e </dev/null && return
        sleep 1
    done
    fail "La base de prueba no arrancó."
}

# node_modules queda en un volumen propio: el del repo no trae Playwright.
# Las claves van vacías para que ningún test use un servicio real.
run() {
    docker run --rm --init --ipc=host --network "container:$DB" \
        -v "$ROOT:/var/www/html" -v /var/www/html/node_modules \
        -e DB_CONNECTION=pgsql -e DB_URL= -e DB_HOST=127.0.0.1 -e DB_PORT=5432 \
        -e DB_DATABASE=epos_e2e -e DB_USERNAME=epos_e2e -e DB_PASSWORD=epos_e2e \
        -e VIEW_COMPILED_PATH=/tmp -e LOG_CHANNEL=null \
        -e GROQ_API_KEY= -e MERCADOPAGO_ACCESS_TOKEN= \
        -e TELEGRAM_BOT_ADMIN_TOKEN= -e TELEGRAM_BOT_VENDEDOR_TOKEN= \
        epos-e2e "$@" </dev/null
}

[ -f vendor/autoload.php ] || fail "Faltan las dependencias. Corré: docker compose exec app composer install"
[ -d vendor/pestphp/pest-plugin-browser ] || fail "Falta el plugin de navegador. Corré: docker compose exec app composer install"

docker build -q -t epos-e2e docker/e2e >/dev/null || fail "No se pudo armar la imagen."
mkdir -p .e2e node_modules
rm -f .e2e/junit.xml
start_db

if [ "${1:-}" = "--lista" ]; then
    run php docker/e2e/resumen.php
    exit
fi

[ -f public/build/manifest.json ] || fail "Falta compilar el front. Corré: npm run build"

# Pest filtra por el nombre del test, que empieza con el código del caso. Sin
# filtro corre solo los tests con código: el resto de Feature y Unit es la suite
# de siempre.
case "${1:-}" in
    "") filter='[A-Z]{3}-[0-9]' ;;
    *.*) filter="$(printf '%s' "$1" | sed 's/\./\\./g')(?![0-9a-z.])" ;;
    *-*) filter="$1\\." ;;
    *) filter="$1-" ;;
esac

result=0
run php -d memory_limit=2G vendor/bin/pest tests/Browser tests/Feature tests/Unit \
    --do-not-cache-result --log-junit .e2e/junit.xml --filter="$filter" || result=$?
[ -f .e2e/junit.xml ] || fail "Los tests no llegaron a correr."

run php docker/e2e/resumen.php "${1:-}" || result=1
exit "$result"
