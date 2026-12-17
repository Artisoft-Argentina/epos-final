# Calidad y CI

Qué herramientas cuidan el código de EPOS, cómo correrlas en tu máquina, qué corre el CI en cada push y qué
cosas **bloquean** un cambio y cuáles no. Las reglas de código están en [convenciones.md](convenciones.md); el
entorno, en [setup-local.md](setup-local.md).

## Resumen

| Herramienta | Qué revisa | Local | ¿Modifica archivos? | En el CI |
|---|---|---|---|---|
| **Pint** | Estilo PHP | `vendor/bin/pint` | **Sí**, arregla | `lint.yml` |
| **Prettier** | Formato del front (`resources/`) | `npm run format` | **Sí**, arregla | `lint.yml` |
| **ESLint** | Errores del front | `npm run lint` | **Sí**, arregla lo que puede | `lint.yml` |
| **TypeScript** | Tipos del front | `npm run types` | No | **No corre** |
| **Pest** (Unit y Feature) | Reglas de negocio, contra SQLite en memoria | `composer run test` | No | `tests.yml` |
| **Casos de prueba** (navegador, Feature, Unit) | Cada caso de `docs/casos-prueba/`, contra PostgreSQL | `make e2e` | No | `e2e.yml` |
| **SonarQube** | Problemas, cobertura y duplicación del código nuevo | `make sonar` | No | **No corre** |

## Correr cada cosa en tu máquina

### Estilo y errores

```bash
vendor/bin/pint --dirty       # arregla el estilo PHP solo de los archivos que tocaste
vendor/bin/pint --test        # solo chequea, sin modificar
npm run format                # Prettier: reescribe resources/
npm run format:check          # Prettier: solo chequea
npm run lint                  # ESLint con --fix: arregla lo que puede
npx eslint .                  # ESLint solo chequea
npm run types                 # tsc --noEmit
```

Prettier usa `printWidth: 150`, `tabWidth: 4` y `singleQuote: true`; ESLint, `eslint.config.js` (flat config).
Pint usa el preset de Laravel (no hay `pint.json`).

### Tests

```bash
composer run test                          # limpia la config y corre Pest (Unit y Feature)
vendor/bin/pest tests/Feature/X.php        # un archivo
vendor/bin/pest --filter="VEN-2.1"         # un caso (de Feature o Unit) por su nombre
```

Corren contra **SQLite en memoria**: `phpunit.xml` fuerza `DB_CONNECTION=sqlite`, `CACHE_STORE=array`,
`QUEUE_CONNECTION=sync` y `SESSION_DRIVER=array`. `tests/Browser` **no** forma parte de estas suites.

### Casos de prueba (E2E)

```bash
make e2e                 # todos los tests que llevan un código de caso
make e2e f=VEN           # un módulo; f=VEN-1 una sección; f=VEN-1.1 un caso
bash docker/e2e/correr.sh --lista    # revisa los documentos sin correr tests
```

Levanta un **PostgreSQL descartable** en Docker y corre navegador, Feature y Unit. Dice qué casos pasan, cuáles
fallan, cuáles no tienen test y qué rutas nuevas no están en ningún caso. Necesita el front compilado
(`npm run build`). Todo el detalle, en [../casos-prueba/](../casos-prueba/README.md) y
[como-correr.md](../casos-prueba/como-correr.md).

### SonarQube

```bash
make sonar               # o: npm run sonar  /  bash docker/sonar/analizar.sh
make sonar-down          # apaga el SonarQube local
```

Requisitos: Docker, la **app levantada** (`make up`: usa su imagen para correr los tests) y las ramas al día
(`git fetch origin`, porque compara contra `origin/dev`). En Windows, desde Git Bash.

Qué hace: corre los tests con cobertura, analiza el punto del que salió tu rama (el *merge-base* con
`origin/dev`) y después tu rama, y muestra solo lo que **tu rama agrega**. La primera vez descarga alrededor de
1 GB.

El *quality gate* mira solo el **código nuevo**:

| Condición | Límite |
|---|---|
| Problemas nuevos | 0 |
| Cobertura | 80 % o más |
| Código duplicado | 3 % o menos |
| Puntos de seguridad revisados | 100 % |

- La **cobertura** se mide sobre `app/` con las suites Unit y Feature. El front (`resources/js`), `routes`,
  `config` y `database` se analizan pero no cuentan para la cobertura, y los tests de navegador tampoco.
- El detalle está en `http://127.0.0.1:9000`; el usuario y la clave se generan en `~/.artisoft-sonar.env`.
- Los registros quedan en `.sonar/` (fuera de git).
- Si un aviso es incorrecto, no lo silencies en el código: explicalo en el PR.

## Qué corre el CI

Seis workflows en `.github/workflows/`. Los tres de calidad **corren en paralelo y por separado**, en cada push y
pull request a `dev`, `qa` y `main`:

| Workflow | Qué corre |
|---|---|
| `lint.yml` (*linter*) | `vendor/bin/pint`, `npm run format` y `npm run lint`, en ese orden |
| `tests.yml` (*tests*) | `npm ci`, `npm run build`, `composer install` y `./vendor/bin/pest` con `.env.example` |
| `e2e.yml` (*casos-prueba*) | `docker/e2e/correr.sh`. Deja el resumen en la página del job y, si falla, sube las capturas como artefacto. Tiene un límite de 30 minutos |
| `deploy-dev.yml`, `deploy-qa.yml`, `deploy-prod.yml` | Construyen la imagen y despliegan. Ver [../deploy/README.md](../deploy/README.md) |

## Qué bloquea y qué no

Esto es lo que el repo hace hoy, no lo que debería hacer:

- **Los tests (`tests.yml`) y los casos de prueba (`e2e.yml`) fallan si un test falla.**
- **El lint no falla por estilo.** Pint, Prettier y ESLint corren en modo que **arregla** (sin `--test`, con
  `--write` y con `--fix`): el CI reescribe los archivos en su copia, termina en verde y esos cambios se
  descartan porque el paso que los commitearía está comentado. Solo falla si ESLint encuentra un error que no
  puede arreglar solo. **Por eso hay que pasar Pint, Prettier y ESLint antes de subir**: el CI no te lo va a
  exigir. Existe `npm run format:check`, que no se usa en ningún workflow.
- **El chequeo de tipos (`npm run types`) no corre en el CI.**
- **SonarQube no corre en el CI.** Solo se verifica a mano antes de abrir el PR.
- **Los workflows de deploy no dependen de los de calidad.** Cada uno construye y despliega por su cuenta al
  empujar a su rama. Si hay checks obligatorios en la protección de ramas de GitHub, eso se configura allá y no
  se ve desde el repo.

## Antes de abrir un PR

1. `vendor/bin/pint --dirty`, `npm run format` y `npm run lint` (y mirá el diff: arreglan en el lugar).
2. `npm run types`.
3. `composer run test`.
4. `make e2e`, con los casos de lo que cambiaste sumados o actualizados.
5. `make sonar`.
