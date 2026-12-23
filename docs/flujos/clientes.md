# Clientes

Alta y edición de clientes, estado de cuenta (con exportación a PDF y Excel) y el portal con el que el cliente
ve sus compras. Las ventas que se les hacen están en [ventas.md](ventas.md).

> **Qué se verifica y cómo:** los casos están en [../casos-prueba/clientes.md](../casos-prueba/clientes.md)
> (`CLI-*`) y, para saldos y consistencia entre pantallas, en `VEN-4.*`.

## Quién puede hacer qué

| Rol | Qué puede hacer |
|---|---|
| `admin`, `superadmin`, `vendedor` | Alta, edición, activar/desactivar, estado de cuenta y exportaciones (`customers.*`) |
| `admin`, `superadmin` | Además, vincular o desvincular el usuario de la tienda y unir clientes duplicados (`customers.link-user`, `customers.merge`) |
| `cliente` | Su propio portal: sus compras y su perfil (`client.dashboard`, `client.profile`, `user.purchases`) |

El vendedor ve a **todos** los clientes; solo en las ventas se limita a las suyas.

## Pantallas y rutas

| Pantalla | Ruta |
|---|---|
| Lista (búsqueda y filtros) | `GET /customers` |
| Alta / edición | `GET/POST /customers`, `GET/PUT /customers/{customer}/edit` |
| Detalle con estado de cuenta | `GET /customers/{customer}` |
| Activar o desactivar | `PATCH /customers/{customer}/toggle-active` |
| Exportar | `GET /customers/{customer}/export-pdf`, `…/export-excel` |
| Portal del cliente | `GET /client/dashboard`, `GET/PUT /client/profile`, `GET /my-purchases` |

No hay baja: un cliente se **desactiva**, nunca se elimina.

## Datos de un cliente

| Campo | Regla |
|---|---|
| `business_name` | Obligatorio (razón social o nombre) |
| `person_type` | Obligatorio: `fisica` o `juridica` |
| `tax_id` (CUIT) | **Obligatorio si es persona jurídica**; hasta 13 caracteres; no puede repetirse entre clientes |
| `dni` | **Obligatorio si es persona física**; hasta 8 caracteres; no puede repetirse entre clientes (los eliminados no cuentan; `CLI-09`) |
| `tax_status` | Obligatorio y validado: Responsable Inscripto, Monotributo, Exento o Consumidor Final (se aceptan también los códigos cortos RI/MO/EX/CF ya guardados). Define la letra de la factura |
| `fantasy_name`, `phone`, `cellphone`, `email`, `address`, `zip_code`, `state_id`, `city_id`, `notes` | Opcionales |
| `credit` | Crédito a favor. **No se edita en el formulario**: lo suma el sistema al cancelar una venta con pagos |
| `active` | Por defecto activo |

## Flujo 1: Alta y edición

`POST /customers` y `PUT /customers/{customer}` (`CLI-01`, `CLI-03`, `CLI-04`): validan las reglas de arriba; si
falta algo, vuelve al formulario marcando los campos y no guarda. Las ventas siguientes usan los datos nuevos;
las anteriores conservan los suyos (la venta guarda el CUIT o DNI en `tax_id`). Solo se guardan los campos validados: el crédito no se puede fijar desde el formulario.

Un cliente inactivo (`CLI-05`) no aparece en el POS y no se le puede vender ni hacer un presupuesto: la venta se rechaza con el error en el cliente.

En el alta, **Buscar en ARCA** completa los datos fiscales a partir del CUIT o DNI ([facturacion-arca.md](facturacion-arca.md), `ARC-08`).

La lista busca por razón social, nombre de fantasía, CUIT, DNI, email y teléfono (sin distinguir mayúsculas), y
filtra por activo y por condición IVA. Muestra tres indicadores: total, activos y nuevos del mes.

## Flujo 2: Estado de cuenta

`GET /customers/{customer}` (`CLI-02`). Es el mismo cálculo para la pantalla, el PDF y el Excel (`CLI-06`, `VEN-4.*`):

| Indicador | Cálculo |
|---|---|
| Total de ventas | Σ total de las ventas **no canceladas** |
| Total cobrado | Σ pagos de esas mismas ventas |
| **Saldo** | Total de ventas − total cobrado |
| Crédito | `credit` del cliente |

**Libro de movimientos:** cada venta es un **débito** (`Factura B 0001-00000001`), cada pago un **crédito**
(`Pago — Efectivo`), y la **anulación** de una venta cancelada compensa lo que quedaba pendiente (el total
menos lo cobrado, porque lo cobrado pasó a crédito). Se ordenan por fecha y llevan saldo acumulado; **el saldo
de la última fila siempre es igual al de la tarjeta**.

Los archivos se bajan como `estado-cuenta-<nombre-del-cliente>.pdf` o `.xlsx`, con el nombre en minúsculas y sin
símbolos (una barra en el nombre ya no rompe la descarga).

```mermaid
flowchart LR
    V[Venta: débito por el total] --> S((Saldo acumulado))
    P[Pago: crédito] --> S
    A[Venta cancelada:<br/>anulación por el total menos lo cobrado] --> S
    S --> E[Última fila = saldo de la tarjeta]
```

## Flujo 3: Portal del cliente

El **cliente se vincula con su usuario por una clave explícita** (`customers.user_id`, única): cambiar el email de
uno u otro no rompe el vínculo (`CLI-10`). Cómo se crea:

- **Se registra en la tienda:** si no hay un cliente del local con su email, se crea uno vinculado. Si ya hay uno,
  **se vincula recién cuando el usuario verifica el email** (`CLI-11`); mientras tanto no ve nada. Si hay dos clientes
  del local con ese email no se vincula ninguno y se crea uno nuevo.
- **Se carga o edita un cliente en el local** con el email de un usuario que ya verificó el suyo y todavía no tiene
  cliente: se vinculan en ese momento (`CLI-13`).
- **A mano:** el administrador, desde la ficha del cliente ("Usuario de la tienda"), vincula por el email del usuario o
  desvincula (`CLI-14`). Sirve para clientes sin email o con duplicados. Se rechaza si el usuario o el cliente ya
  están vinculados.
- **Datos existentes:** la migración vinculó los que ya coincidían por email sin ambigüedad (`CLI-12`).

Nunca se le saca a un usuario el cliente que ya tiene. Un usuario con rol `cliente` ve:

- **Inicio** (`client.dashboard`, `CLI-07`): sus compras con productos, pagos y entregas, de la más nueva a la
  más vieja, 10 por página, con el estado real (una cancelada figura como Cancelada).
- **Mis compras** (`/my-purchases`): la misma información en una lista completa.
- **Perfil** (`client.profile`, `CLI-08`): cambia nombre, teléfono y dirección. El nombre se actualiza en el
  usuario y en el cliente; solo toca al cliente vinculado a su usuario.

Si el usuario no tiene un cliente vinculado, las pantallas aparecen vacías. Los clientes de la
tienda online se crean solos al comprar ([ecommerce.md](ecommerce.md)).

## Flujo 4: Unir clientes duplicados

Desde la ficha del cliente que se quiere **conservar**, el administrador busca al duplicado ("Unir con otro cliente") y confirma (`CLI-19`, `CLI-22`). En una sola transacción, con los dos clientes bloqueados:

- Las **ventas y presupuestos** del duplicado pasan al que se conserva, y su **crédito** se suma.
- Los datos que le faltaban al que se conserva (documento, teléfono, email, domicilio…) se completan con los del duplicado; los que ya tenía no se pisan.
- Si solo el duplicado tenía **usuario de la tienda**, lo hereda el que se conserva. Si los dos tienen usuario no se puede unir: hay que desvincular uno antes (`CLI-20`).
- El duplicado queda desactivado y fuera de los listados (no se borra: sus datos quedan en la base). Las ventas ya facturadas conservan el documento y el nombre con que se emitieron.

No se puede unir un cliente consigo mismo. La búsqueda del duplicado (`customers.search-duplicates`) tiene el mismo permiso que la unión (`customers.merge`): solo el administrador.

## Reglas

1. El saldo es el mismo en todas las pantallas.
2. Una venta cancelada no suma a ningún total ni deja saldo.
3. El crédito de un cliente solo lo suma el sistema, al cancelar una venta con pagos.
4. Un cliente se desactiva, no se borra. Unir dos clientes los deja como uno solo, con el historial de ambos.

## Gaps conocidos

| Qué | Detalle |
|---|---|
| **El crédito es informativo** y **el cliente no ve su saldo** | Ver [ventas.md](ventas.md#gaps-conocidos) |
| **Doble clic en el alta** | Reportado en SCRUM-30 |
