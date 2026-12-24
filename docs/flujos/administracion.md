# Administración

Usuarios, roles, datos de la empresa, puntos de venta, panel de control y registro de actividad. Cómo se entra
y qué permisos hay en [acceso-y-permisos.md](acceso-y-permisos.md).

> **Qué se verifica y cómo:** los casos están en [../casos-prueba/administracion.md](../casos-prueba/administracion.md)
> (`ADM-*`). Los certificados y MercadoPago, en [facturacion-arca.md](facturacion-arca.md) y
> [ecommerce.md](ecommerce.md).

## Quién puede hacer qué

| Función | Roles |
|---|---|
| Usuarios, roles, datos de la empresa y registro de actividad | `admin`, `superadmin` (así viene en `config/custom/permissions.php`) |
| Puntos de venta, almacenes, panel (dashboard) y su exportación, ARCA y MercadoPago | `admin`, `superadmin` |
| Pantalla de inicio del vendedor | `vendedor` |

## Pantallas y rutas

| Pantalla | Ruta |
|---|---|
| Usuarios | `/users` (lista, alta, detalle, edición, baja) |
| Roles y permisos | `/roles` (lista, alta, detalle, edición, baja) |
| Datos de la empresa | `GET/POST /empresa` |
| Puntos de venta | `/puntos-venta` y `POST /puntos-venta/set-active` |
| Panel de control | `GET /admin/dashboard`, `GET /dashboard/export` |
| Inicio del vendedor | `GET /user/dashboard` |
| Registro de actividad | `GET /activity-log` |

## Flujo 1: Usuarios

`POST /users` (`ADM-01`): nombre, email único, contraseña de 8 o más caracteres, rol y, **si es vendedor, el
punto de venta**.

- Un **vendedor sin punto de venta se rechaza** (422). Para los demás roles el punto de venta se descarta.
- El usuario nace con el email **verificado**: lo cargó un administrador.
- **Editar** (`ADM-03`): cambia nombre, email, rol y punto de venta; el rol nuevo **reemplaza** al anterior y
  el usuario pierde el acceso que tenía.
- **Cambiar la contraseña de otro usuario** (`ADM-17`, `ADM-19`): el formulario de edición tiene "Contraseña nueva" y su repetición. Vacía, no se toca; con 8 o más caracteres y repetida igual, reemplaza a la anterior. Invalida la sesión recordada del usuario (`remember_token`). **No se cambia la propia desde acá** (para eso está "Contraseña" en Configuración, que pide la actual) y un administrador no puede cambiar la de un superadministrador (`ADM-18`).
- **Eliminar:** borrado **definitivo** (el modelo no usa borrado lógico). Sus ventas se conservan, pero quedan sin vendedor asignado (`user_id` pasa a nulo) y dejan de contar en el ranking por vendedor.

Para que nadie se dé más poder del que tiene ni se quede sin acceso:

- **El rol `superadmin` solo lo maneja un superadministrador** (`ADM-12`): un administrador no puede crear ni
  editar un usuario con ese rol, ni editar o eliminar a un superadministrador (403).
- **Nadie se elimina a sí mismo** (`ADM-14`) **ni se cambia el propio rol** (`ADM-15`). Se rechaza con un aviso y no
  se cambia nada. Como solo un superadministrador opera a otro, el sistema nunca se queda sin superadministrador.

## Flujo 2: Roles y permisos

`/roles` (`ADM-04`): se crea o edita un rol con su nombre y la lista de permisos que tiene (casillas). Guardar
**sincroniza** los permisos: el cambio se aplica a todos los que tienen ese rol. Cada pantalla de la lista muestra
cuántos permisos tiene el rol.

- **Solo se dan los permisos que uno tiene** (`ADM-13`): un administrador no puede crear un rol ni editar uno
  (tampoco el suyo) con permisos que él no tiene (403). El superadministrador puede dar todos.
- **Los roles de fábrica no se renombran ni se eliminan** (`ADM-16`): `superadmin`, `admin`, `vendedor` y
  `cliente` dependen de su nombre. Tampoco se elimina un rol que tenga usuarios. El rol `superadmin` no se edita:
  tiene acceso a todo por `Gate::before`.

Los permisos de fábrica de `superadmin`, `admin`, `vendedor` y `cliente` están en
`config/custom/permissions.php` ([acceso-y-permisos.md](acceso-y-permisos.md)).

## Flujo 3: Datos de la empresa

`POST /empresa` (`ADM-05`) guarda el **único** registro de configuración (`settings`), creándolo la primera vez.
Los datos aparecen en las facturas (PDF).

| Grupo | Campos |
|---|---|
| Identidad | Razón social, nombre comercial, lema, logo (imagen de hasta 2 MB) |
| Fiscales | CUIT (`tax_id`), condición IVA (`tax_status`), ingresos brutos, inicio de actividades, domicilio, provincia y localidad, teléfono, email |
| ARCA | Ambiente (`homologacion` o `production`) y punto de venta |
| Tienda | Almacén y punto de venta de las ventas online, colores de la tienda (principal y de acento) y si la compra online se factura sola ([ecommerce.md](ecommerce.md)) |

**Solo se guardan los campos de la tabla** (`ADM-05`): el formulario no puede cambiar las claves de MercadoPago ni otros
campos de la configuración que no muestra.

La condición IVA de la empresa decide si factura `C` (monotributo o exento) o `A/B` ([ventas.md](ventas.md)).

## Flujo 4: Puntos de venta

`/puntos-venta` (`ADM-06`). Un punto de venta es una **caja con su numeración y su almacén**.

| Campo | Regla |
|---|---|
| `pos_number` | Entero de 1 a 99999, **único**: es el número que registra ARCA |
| `warehouse_id` | Obligatorio: el almacén del que descuenta por defecto |
| `next_invoice_number_a/b/c` | Siguiente número de cada letra. Si se omite, empieza en 1 |
| `is_default` | **Uno solo**: marcar uno desmarca al anterior |
| `active` | Solo los activos se ofrecen en ventas y en los formularios |

El punto de venta **no guarda una letra por defecto**: la letra de cada comprobante sale de la condición IVA de la empresa y del cliente ([ventas.md](ventas.md)). Si el formulario la manda, se ignora (`ADM-06`).

- **Punto de venta activo** (`POST /puntos-venta/set-active`): el administrador elige con cuál vende; se guarda
  en su sesión. Si no elige, se usa el predeterminado. **El vendedor siempre usa el suyo**, el de su usuario.
- **El predeterminado no se desmarca ni se desactiva** (`ADM-06`): para cambiarlo se marca otro. Siempre hay uno.
- **Solo se elige como activo uno activo.**
- **Eliminar** se rechaza si es el predeterminado, si tiene ventas o vendedores asignados, o si es el de la tienda online.

## Flujo 5: Panel de control

`GET /admin/dashboard` (`ADM-07`), para un rango de fechas (por defecto, el mes actual):

| Indicador | Cálculo |
|---|---|
| Total de ventas | Σ total de ventas **no canceladas** del período |
| Clientes nuevos | Clientes creados en el período |
| Saldo de impagas | Total − cobrado de las ventas `Pending` y `Partial` del período |
| Productos más vendidos | Top 5 por cantidad (sin canceladas) |
| Ventas por día y por vendedor | Σ total (sin canceladas) |

`GET /dashboard/export` baja el mismo reporte en **Excel** con una hoja por sección.

## Flujo 6: Inicio del vendedor

`GET /user/dashboard` (`ADM-27`, `ADM-28`, `ADM-29`) arranca con **lo que vendió el usuario**, siempre solo de sus ventas (las de su punto de venta o sin uno, como en el resto del módulo):

| Indicador | Cálculo |
|---|---|
| Vendido este mes | Σ total de sus ventas **no canceladas** del mes actual, y cuántas son |
| Por cobrar | Total − cobrado de sus ventas `Pending` y `Partial` (todas las fechas) |
| Entregas pendientes | Entregas `pending` de sus ventas no canceladas |
| Últimas ventas | Sus 5 últimas, con cliente, total y estado; la cancelada figura como tal |

Debajo, **solo si el usuario tiene un cliente vinculado** (`VEN-4.6b`, un vendedor que también compra), el resumen de sus compras como cliente (compras, pagado, saldo, crédito, entregas y facturas). Sin cliente vinculado ese bloque no aparece y no hay aviso.

## Flujo 7: Registro de actividad

`GET /activity-log` (`ADM-09`, `ADM-25`): las últimas acciones (20 por página, primero la más reciente) con **quién**, **qué hizo**, **sobre qué** y **qué cambió** (campo, valor anterior y nuevo), de `spatie/laravel-activitylog`. Se filtra por módulo y por usuario.

**Qué se registra** (`ADM-20` a `ADM-24` y `ADM-30` a `ADM-34`), siempre solo los campos que cambiaron y sin dejar registro si no cambió nada:

| Módulo | Qué | Detalle |
|---|---|---|
| Ventas | Las ventas | Como antes |
| Clientes | Alta, edición, baja y unión de duplicados | Incluye el crédito y el usuario de la tienda vinculado |
| Artículos | Artículos, y su costo | Los precios de venta tienen además su historial en `price_histories` |
| Proveedores, almacenes, puntos de venta, listas de precios | Alta, edición y baja | |
| Usuarios | Alta, edición, baja, cambio de rol y de contraseña | **Nunca** se guarda la contraseña ni el token de sesión: del cambio de contraseña solo queda que ocurrió |
| Roles | Alta, renombre, baja y permisos agregados o quitados | |
| Empresa | Datos de la empresa | De las claves de MercadoPago solo queda que se cambiaron, nunca su valor |
| Empresa | Certificado de ARCA: pedido generado e instalado (con el asistente o a mano) | Solo quién, cuándo, ambiente, alias y vencimiento; **nunca** el certificado, la clave ni el pedido. Un certificado rechazado no deja registro |
| Compras | Órdenes de compra: alta, edición, baja y recepción en el inventario | Quién, cuándo y el número de orden (`pos-número`); no se guardan los renglones |
| Transferencias | Alta, despacho, recepción, cancelación y baja | Número de transferencia y, al recibir con diferencias, las unidades faltantes |
| Entregas | Entregas de una venta: alta, entrega completada, cancelación y baja | Número de la venta y cantidad de renglones; una acción rechazada no deja registro |

El stock ya tiene su propio libro (`stock_movements`) y no se duplica acá. Una acción sin usuario (tarea programada, aviso de MercadoPago) figura como "Sistema".

## Reglas

1. Un vendedor siempre tiene un punto de venta asignado.
2. Solo hay un punto de venta predeterminado y un punto de venta tiene un número único.
3. Los totales del panel nunca incluyen ventas canceladas.

## Gaps conocidos

| Qué | Detalle |
|---|---|
| **El panel duplica el cálculo** | `DashboardController::index` y `exportExcel` repiten las mismas consultas |
| **Cada panel tiene su estilo** | Revisión de UI pendiente. Ver SCRUM-59 |
