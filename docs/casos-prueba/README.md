# Casos de prueba de EPOS

Qué hace cada usuario y qué tiene que pasar, un documento por módulo. De acá
salen los tests: si un caso no está en estos documentos, nadie garantiza que
funcione. Lo escribe y lo valida el equipo, porque el resultado esperado es una
regla de negocio; los tests los escribe Claude a partir del documento, con la
skill `casos-prueba`.

| Documento | Código | Módulo |
|---|---|---|
| [ventas.md](ventas.md) | `VEN` `PRE` | Punto de venta, cobros, entregas, cancelación y presupuestos |
| [acceso.md](acceso.md) | `ACC` | Inicio de sesión, registro, permisos y perfil |
| [arca.md](arca.md) | `ARC` | Facturación electrónica y certificados |
| [clientes.md](clientes.md) | `CLI` | Clientes y estado de cuenta |
| [articulos.md](articulos.md) | `ART` | Artículos, categorías, marcas y listas de precios |
| [stock.md](stock.md) | `STK` | Inventario, almacenes y transferencias |
| [compras.md](compras.md) | `COM` | Proveedores, órdenes de compra y asistente de compras |
| [tienda.md](tienda.md) | `TIE` | Tienda, carrito y pago |
| [administracion.md](administracion.md) | `ADM` | Usuarios, empresa, puntos de venta, panel y chat |

Ventas es el modelo. Los demás todavía tienen el formato corto (sin *Pasos* ni
*Prueba*, todos de navegador, con las rutas en cada fila) y se pasan al nuevo
de a uno.

## Cómo saber qué funciona

```bash
make e2e                            # o: bash docker/e2e/correr.sh
bash docker/e2e/correr.sh VEN       # un módulo
bash docker/e2e/correr.sh VEN-1.1   # un caso
bash docker/e2e/correr.sh --lista   # revisa los documentos, sin correr tests
```

Qué instalar, cómo correrlo en Mac, Linux y Windows, y qué hacer si algo no
anda: [como-correr.md](como-correr.md).

Corre en un PostgreSQL descartable todos los tests que llevan código, sean de
navegador, Feature o Unit, y dice qué casos pasan, cuáles fallan y cuáles no
tienen test. Queda también en `.e2e/estado.md`, y las capturas de las fallas en
`tests/Browser/Screenshots/`. El estado no se anota en los documentos: sale
siempre de correr los tests.

## Fallas conocidas

Cuando un test encuentra un error de la app que no se arregla en el mismo
cambio, se marca para que no deje en rojo a todo el equipo:

```php
})->skip('Falla conocida: error 500 al iniciar sesión con artículos en el carrito');
```

El resumen lo muestra en su propio grupo, *Fallas conocidas*. La rama que lo
arregla saca el `skip`, y el test tiene que pasar: esa es la prueba del arreglo.
Un test que falla por un cambio nuevo **no** se marca así: se arregla antes de
subir.

## Cómo se escribe un caso

Cada sección es un grupo de casos con una tabla:

`Código | Prioridad | Quién | Caso | Pasos | Resultado esperado | Prueba`

- **Código:** prefijo del módulo, número de sección y de caso: `VEN-1.1`. No se
  reutiliza. El test empieza igual: `it('VEN-1.1 cobra…')`.
- **Prioridad:** *Crítica* si toca dinero, stock, facturas, permisos o el acceso.
  *Alta* si frena el trabajo diario. *Media* el resto.
- **Pasos:** lo que el usuario hace en la pantalla, en orden. Es lo que repite
  el test.
- **Resultado esperado:** algo que se pueda responder con sí o no, incluido lo
  que **no** debe pasar.
- **Prueba:** dónde va el test.
  - *Navegador*: el recorrido en la pantalla, con Playwright, en `tests/Browser`.
  - *Feature*: lo que el servidor acepta o rechaza, en `tests/Feature`. Es más
    rápido y más preciso para rechazos, cálculos y llamados directos.
  - *Unit*: una regla aislada, en `tests/Unit`.
  - *Manual*: no se puede automatizar hoy. Hay que decir por qué en la sección.

Debajo del título de la sección, `**Rutas:**` nombra las rutas que recorren sus
casos. `quotes.*` abarca todas las de ese grupo. Las invariantes y las
aclaraciones de cada caso van como texto entre las tablas.

## Al sumar una feature

1. Escribí o actualizá sus casos acá, antes de programar.
2. Escribí el test de cada caso crítico o alto, incluidos los rechazos.
3. Corré `make e2e`.

El comando termina con error si falla un test, si un test de navegador no tiene
su caso, si un test está en otra carpeta que la que dice *Prueba* o si hay
**una ruta que ningún caso cubre**: es la señal de que falta escribir uno.

## Rutas sin caso a propósito

- `home`: redirige a la tienda
- `dashboard`: redirige al panel de cada rol
- `design-system`: muestra de componentes para el equipo
- `GET|POST|PUT|PATCH|DELETE|OPTIONS settings`: redirige al perfil
- `POST api/telegram/webhook/admin`: lo llama Telegram, no un usuario
- `POST api/telegram/webhook/vendedor`: lo llama Telegram, no un usuario
