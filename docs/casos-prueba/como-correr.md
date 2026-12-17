# Cómo correr las pruebas

Las pruebas corren dentro de Docker, así que funcionan igual en Mac, Linux y
Windows. El comando es el mismo en los tres: lo que cambia es la terminal desde
donde se lanza.

## Qué se necesita

| | Mac | Linux | Windows |
|---|---|---|---|
| Docker | Docker Desktop | Docker Engine, con tu usuario en el grupo `docker` | Docker Desktop, con WSL 2 |
| Terminal | Terminal o iTerm | La de siempre | **Git Bash**, que viene con Git for Windows. En PowerShell o CMD, `bash` abre el de WSL y falla. |
| Node 22 y npm | Para compilar el front | Igual | Igual |
| `make` | Viene con las herramientas de Xcode | Casi siempre está | No suele estar: usá `bash docker/e2e/correr.sh` |

En Windows, Git Bash está en `C:\Program Files\Git\bin\bash.exe`. Si no
aparece en la terminal de VS Code, se puede usar desde PowerShell, en la carpeta
del repo:

```powershell
& "C:\Program Files\Git\bin\bash.exe" docker/e2e/correr.sh VEN-1.1
```

Si trabajás en Windows con el repo **dentro de una distribución de WSL** (por
ejemplo Ubuntu), seguí las instrucciones de Linux desde esa terminal.

## La primera vez

Con el proyecto clonado, en la raíz del repo:

```bash
docker compose up -d --build app            # la imagen de la app trae la extensión sockets
docker compose exec app composer install    # instala Pest y el plugin del navegador
npm ci                                      # dependencias del front
npm run build                               # compila el front que va a usar el navegador
```

La primera corrida tarda unos minutos más, porque arma la imagen de pruebas y
descarga Chromium. Las siguientes la reutilizan.

## Correr

Mac y Linux:

```bash
make e2e                    # todo
make e2e f=VEN              # un módulo
make e2e f=VEN-1            # una sección
make e2e f=VEN-1.1          # un caso
```

Windows (Git Bash), y también Mac o Linux sin `make`:

```bash
bash docker/e2e/correr.sh             # todo
bash docker/e2e/correr.sh VEN         # un módulo
bash docker/e2e/correr.sh VEN-1.1     # un caso
bash docker/e2e/correr.sh --lista     # solo revisa los documentos, sin correr tests
```

Un caso tarda menos de un minuto; todos, unos 6. No hace falta tener la app
levantada: cada corrida crea su propio PostgreSQL, lo borra al terminar y nunca
toca tu base de desarrollo. Tampoco usa servicios reales: ARCA, MercadoPago, la
IA y Telegram se simulan.

**Si cambiaste algo del front** (`.tsx`, `.ts`, `.css`), volvé a correr
`npm run build` antes de probar: el navegador usa lo compilado.

## Qué muestra

Primero, cada test con su resultado:

```
  ✓ it VEN-1.1 cobra una venta de contado                    18.82s
  ⨯ it VEN-2.8 entrega una parte y deja pendiente el resto    2.34s
```

Si uno falla, muestra la línea del test y qué esperaba contra qué encontró.

Al final, el estado de cada caso del documento:

```
## ✗ Fallan (1)
- VEN-2.8 [Alta, Feature] Entregar una parte de la venta

## ✓ Pasan (1)
- VEN-1.1 [Crítica, Navegador] Venta con pago total
```

Los grupos son: *Fallan*, *Fallas conocidas* (errores de la app ya detectados,
con su test marcado hasta que se arreglen; ver el [README](README.md#fallas-conocidas)),
*Pasan*, *Sin test* (casos que todavía no tienen el suyo) y *Manuales*. Si algo del documento está mal (un código repetido, una ruta
sin caso, un test sin caso) aparece al final en *Para corregir en los casos*.

Termina con código 0 si todo pasó y 1 si algo falló. El control de GitHub usa el
mismo comando, así que lo que ves en tu máquina es lo que va a ver el PR.

## Dónde quedan los resultados

| Qué | Dónde |
|---|---|
| El resumen de la última corrida | `.e2e/estado.md` |
| La captura de la pantalla de cada test de navegador que falló | `tests/Browser/Screenshots/` |

Las dos carpetas están fuera de git. Las capturas se borran al empezar cada
corrida: si querés guardar una, copiala antes de volver a correr.

Ante una falla de navegador, **mirá la captura primero**. Muchas veces explica
sola qué pasó: un botón que no apareció, un error en pantalla, un `$NaN`.

## La suite de siempre

Los tests que no llevan código de caso son la suite normal, que corre en el
contenedor de la app sobre SQLite:

```bash
docker compose exec -T -u www-data app php artisan test
```

Los tests Feature y Unit con código corren en los dos lugares, así que tienen
que pasar en los dos.

## Si algo no anda

| Mensaje | Qué hacer |
|---|---|
| `Cannot connect to the Docker daemon` | Abrí Docker Desktop, o en Linux iniciá Docker (`sudo systemctl start docker`). |
| `permission denied ... docker.sock` (Linux) | Sumá tu usuario al grupo: `sudo usermod -aG docker $USER`, y volvé a iniciar sesión. |
| `Faltan las dependencias` o `Falta el plugin de navegador` | `docker compose exec app composer install` |
| `Falta compilar el front` | `npm run build` |
| La suite normal falla entera con `socket_create_listen()` | Tu imagen de la app es anterior a las pruebas de navegador: `docker compose up -d --build app`. La base no se pierde. |
| En Windows: `WSL ... execvpe(/bin/bash) failed: No such file or directory` | Escribiste `bash` en PowerShell y Windows abrió el de WSL, que no tiene Linux instalado. Usá Git Bash, o en PowerShell `& "C:\Program Files\Git\bin\bash.exe" docker/e2e/correr.sh`. |
| En Windows: `bash` no se reconoce, o las rutas salen raras | Estás en PowerShell o CMD. Usá Git Bash, como en la fila anterior. |
| `make: command not found` | Usá `bash docker/e2e/correr.sh` con los mismos argumentos. |
| Un test de navegador falla y la captura muestra la pantalla vieja | El front no está compilado con tus cambios: `npm run build`. |
