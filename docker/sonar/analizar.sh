#!/usr/bin/env bash
# Analiza la rama con SonarQube y la compara con dev. Termina con error si no aprueba.
# Uso: make sonar   (o: bash docker/sonar/analizar.sh [rama-base])
set -euo pipefail

BASE="${1:-origin/dev}"
SONAR=http://127.0.0.1:9000
PROJECT=epos-final
CREDENTIALS="$HOME/.artisoft-sonar.env"

# Git Bash en Windows: rutas de Windows para Docker y sin conversión automática.
export MSYS_NO_PATHCONV=1
cd "$(git rev-parse --show-toplevel)"
ROOT="$(pwd -W 2>/dev/null || pwd)"

fail() { echo "✗ $*" >&2; exit 1; }
api() { curl -sS -u "$SONAR_USER:$SONAR_PASSWORD" "$@"; }
is_up() { [[ "$(curl -s -m 5 "$SONAR/api/system/status" || true)" == *'"UP"'* ]]; }

scan() { # carpeta, versión, opciones extra
    local dir="$1" version="$2"
    shift 2
    docker run --rm --network container:artisoft-sonar \
        -e SONAR_HOST_URL="$SONAR" -e SONAR_TOKEN="$TOKEN" \
        -v "$dir:/usr/src" -v artisoft_sonar_cache:/opt/sonar-scanner/.sonar/cache \
        sonarsource/sonar-scanner-cli \
        -Dsonar.projectVersion="$version" -Dsonar.working.directory=/tmp/scanner \
        -Dsonar.scm.disabled=true "$@" </dev/null >"$ROOT/.sonar/$version.log" 2>&1
}

# Sin el historial de git, Sonar detecta el código nuevo comparando con el análisis de dev.
git rev-parse --verify --quiet "$BASE" >/dev/null || fail "No existe $BASE. Corré: git fetch origin"
APP_ENV="$(sed -n 's/^APP_ENV=//p' .env 2>/dev/null | tr -d '\r' || true)"
APP_IMAGE="$(docker inspect -f '{{.Config.Image}}' "${APP_ENV:-local}-epos-app" 2>/dev/null)" \
    || fail "Falta el contenedor de la app. Corré: docker compose up -d"

rm -rf .sonar
mkdir -p .sonar/base
chmod 777 .sonar

echo "==> Tests con cobertura"
docker build -q -t epos-sonar-tests --build-arg APP_IMAGE="$APP_IMAGE" docker/sonar >/dev/null
docker run --rm --entrypoint php -u www-data -v "$ROOT:/var/www/html" -w /var/www/html epos-sonar-tests \
    -d pcov.directory=/var/www/html/app -d memory_limit=2G \
    vendor/bin/pest --coverage-clover .sonar/clover.xml </dev/null >.sonar/tests.log 2>&1 \
    || { grep -E '⨯|FAILED|Tests:' .sonar/tests.log | head -30; fail "Los tests no pasan. Detalle: .sonar/tests.log"; }
grep 'Tests:' .sonar/tests.log
sed 's#/var/www/html/#/usr/src/#g' .sonar/clover.xml >.sonar/coverage.xml

echo "==> SonarQube"
docker compose -f docker/sonar/docker-compose.yml up -d </dev/null >/dev/null 2>&1 || fail "No se pudo levantar SonarQube."
for _ in $(seq 1 90); do
    is_up && break
    sleep 4
done
is_up || fail "SonarQube no arrancó. Mirá: docker logs artisoft-sonar"

if [ ! -f "$CREDENTIALS" ]; then
    password="Aa1!$(od -An -N12 -tx1 /dev/urandom | tr -d ' \n')"
    curl -sSf -u admin:admin -X POST "$SONAR/api/users/change_password" \
        --data-urlencode login=admin --data-urlencode previousPassword=admin --data-urlencode "password=$password" \
        || fail "SonarQube ya tiene otra clave y falta $CREDENTIALS."
    (umask 077; printf 'SONAR_USER=admin\nSONAR_PASSWORD=%s\n' "$password" >"$CREDENTIALS")
fi
# shellcheck disable=SC1090
. "$CREDENTIALS"

TOKEN_NAME="analisis-$$-$(date +%s)"
TOKEN="$(api -X POST "$SONAR/api/user_tokens/generate" -d "name=$TOKEN_NAME" -d type=GLOBAL_ANALYSIS_TOKEN | sed -n 's/.*"token":"\([^"]*\)".*/\1/p')"
[ -n "$TOKEN" ] || fail "La clave de $CREDENTIALS no es válida."
trap 'api -X POST "$SONAR/api/user_tokens/revoke" -d "name=$TOKEN_NAME" >/dev/null' EXIT

# Se parte de cero en cada corrida para comparar siempre contra el dev actual.
api -X POST "$SONAR/api/projects/delete" -d "project=$PROJECT" >/dev/null
api -f -X POST "$SONAR/api/projects/create" -d "project=$PROJECT" -d name=EPOS -d newCodeDefinitionType=PREVIOUS_VERSION >/dev/null

echo "==> Analizando $BASE"
# Se compara con el punto del que salió la rama, para no atribuirle cambios ajenos.
git archive "$(git merge-base "$BASE" HEAD)" | tar -x -C .sonar/base
cp sonar-project.properties .sonar/base/
scan "$ROOT/.sonar/base" base -Dsonar.qualitygate.wait=true || fail "Falló el análisis. Detalle: .sonar/base.log"

echo "==> Analizando la rama"
result=0
scan "$ROOT" rama -Dsonar.qualitygate.wait=true || result=$?
grep -q 'QUALITY GATE STATUS' .sonar/rama.log || fail "Falló el análisis. Detalle: .sonar/rama.log"

api "$SONAR/api/qualitygates/project_status?projectKey=$PROJECT" >.sonar/gate.json
api "$SONAR/api/issues/search?components=$PROJECT&inNewCodePeriod=true&resolved=false&ps=100" >.sonar/issues.json
docker run --rm --entrypoint php -v "$ROOT:/var/www/html" -w /var/www/html epos-sonar-tests docker/sonar/resumen.php </dev/null
echo "Detalle: $SONAR/dashboard?id=$PROJECT (usuario y clave en $CREDENTIALS)"

rm -rf .sonar/base
[ "$result" -eq 0 ] || fail "La rama no aprueba Sonar."
echo "✓ La rama aprueba Sonar."
