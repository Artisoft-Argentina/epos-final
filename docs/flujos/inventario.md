# Inventario

Stock por almacén, ajustes, conciliación, historial de movimientos y transferencias entre almacenes. Cómo
baja el stock al vender está en [ventas.md](ventas.md); cómo sube al comprar, en [compras.md](compras.md).

> **Qué se verifica y cómo:** los casos están en [../casos-prueba/stock.md](../casos-prueba/stock.md)
> (`STK-*`). Las reglas de stock de las ventas, en `VEN-2.*`.

## Quién puede hacer qué

`admin` y `superadmin` administran inventarios, almacenes y transferencias. El **vendedor** puede consultar el
stock (`inventarios.index` y `.show`), ver el stock por almacén desde el POS y **crear transferencias**
(quedan en borrador); no tiene permisos de ajuste, conciliación ni de almacenes. Despachar, recibir y
cancelar una transferencia exige además ser administrador (`isAdmin()`); si no, responde 403.

## Cómo está modelado el stock

- **`stocks`**: una fila por **artículo y almacén** (única). Tiene la cantidad **materializada** (`quantity`).
- **`stock_movements`**: cada cambio de la cantidad es un movimiento con tipo, cantidad, usuario, fecha, motivo
  y el documento que lo originó (venta, entrega, orden de compra, transferencia).
- **Regla de oro: la cantidad solo cambia a través de un movimiento** (`MovimientoService::registrar`). Un
  movimiento de **ingreso** suma y uno de **egreso** resta; antes de restar relee la cantidad con bloqueo y
  **rechaza cualquier salida que dejaría el stock negativo** (`VEN-2.7`).

| Tipo | Ingresa o egresa | Quién lo genera |
|---|---|---|
| `purchase_entry` | Ingreso | Convertir una orden de compra ([compras.md](compras.md)) |
| `assistant_entry` | Ingreso | Asistente de compras con IA |
| `adjustment_entry` | Ingreso | Stock inicial, ajuste manual positivo |
| `return` | Ingreso | Reversión de una entrega, cancelación de una transferencia en tránsito |
| `transfer_in` | Ingreso | Recepción de una transferencia |
| `reconciliation_entry` | Ingreso | Conciliación |
| `delivery_exit` | Egreso | Entrega de una venta ([ventas.md](ventas.md)) |
| `adjustment_exit` | Egreso | Ajuste manual negativo |
| `transfer_out` | Egreso | Despacho de una transferencia |
| `reconciliation_exit` | Egreso | Conciliación |
| `pos_sale_exit` | Egreso | **No se genera hoy**: toda venta descuenta por entrega |

## Pantallas y rutas

| Pantalla | Ruta |
|---|---|
| Stock por artículo y almacén (filtra por almacén) | `GET /inventarios` |
| Alta, edición, baja de un registro | `/inventarios/create`, `/inventarios/{inventario}/edit`, `DELETE` |
| Ajustar | `POST /inventarios/{inventario}/adjust` |
| Conciliar uno o todos | `POST /inventarios/{inventario}/reconcile`, `POST /inventarios/reconcile-all` |
| Movimientos de un artículo | `GET /products/{product}/movements` |
| Almacenes | `/almacenes` |
| Transferencias | `/transferencias`, `…/{transferencia}`, `POST …/dispatch`, `…/receive`, `…/cancel` |

## Flujo 1: Cargar stock

`POST /inventarios` (`STK-06`): artículo, cantidad y almacén (el predeterminado si falta). Crea o reutiliza la
fila de stock de ese par y, si la cantidad es mayor a 0, registra un `adjustment_entry` con el motivo "Stock
inicial al crear inventario".

**Editar** una fila (`PUT /inventarios/{inventario}`): la cantidad **no se pisa**; se calcula la diferencia con
la actual y se registra un ajuste de ingreso o de egreso por esa diferencia, con el motivo "Ajuste manual de
inventario". El artículo de una fila no se cambia. **Eliminar** una fila solo se puede con stock en cero.

## Flujo 2: Ajustar a mano

`POST /inventarios/{inventario}/adjust` (`STK-01`): una cantidad distinta de cero (positiva suma, negativa
resta) y **un motivo obligatorio** (hasta 255 caracteres). Un ajuste negativo mayor al stock se rechaza con el
mensaje "Stock insuficiente". Queda el movimiento con quién, cuándo y por qué.

## Flujo 3: Historial y conciliación

- **Movimientos** (`STK-04`): la pantalla del artículo lista sus movimientos (20 por página, más nuevos
  primero) con usuario y documento de origen, juntando **todos los almacenes** del artículo, y muestra el **stock calculado** al lado del stock actual.
- **Stock calculado** = Σ ingresos de negocio − Σ egresos de negocio (compras, asistente, ajustes, devoluciones,
  transferencias y entregas; **no cuenta las conciliaciones**, para no entrar en bucle).
- **Conciliar** (`STK-05`): si la cantidad materializada difiere del stock calculado, registra un movimiento de
  conciliación por la diferencia y las iguala, con la fila bloqueada. Si ya coinciden, avisa y no hace nada. Si
  los movimientos suman menos que cero (la corrección dejaría stock negativo), no la toca y lo avisa. "Conciliar
  todo" lo hace con cada fila que lo necesite, dice cuántas arregló y cuántas no pudo.

## Flujo 4: Almacenes

Alta, edición y baja con código único (`STK-07`). No se puede eliminar el almacén **predeterminado** ni uno
**con stock asociado**. El predeterminado tampoco se puede desmarcar ni desactivar: hay que marcar otro antes (al marcar uno, el anterior deja de serlo). Un almacén se marca como predeterminado y como activo; solo los activos se ofrecen en
ventas, entregas y transferencias.

## Flujo 5: Transferencias entre almacenes

Mueve mercadería de un almacén a otro en tres pasos, con estados (`STK-02`, `STK-03`):

```mermaid
stateDiagram-v2
    [*] --> draft: crear
    draft --> in_transit: despachar (egreso del origen)
    in_transit --> received: recibir (ingreso al destino)
    draft --> cancelled: cancelar
    in_transit --> cancelled: cancelar (devuelve el stock al origen)
    received --> [*]
    cancelled --> [*]
```

1. **Crear** (`POST /transferencias`): origen, destino (**distinto del origen**), notas y artículos con cantidad
   ≥ 1. Queda en `draft` con número correlativo (`transfer_number`). No toca stock.
2. **Despachar:** para cada artículo toma el stock del origen con bloqueo; si falta, aborta **toda** la
   transferencia. Registra un `transfer_out` y pasa a `in_transit`.
3. **Recibir:** por cada artículo suma al destino un `transfer_in`. Se puede informar la **cantidad realmente
   recibida** por ítem (por defecto, la despachada) y queda guardada en `received_quantity`. Pasa a `received`.
   Si se recibe menos, el aviso dice cuántas unidades faltan, el movimiento queda anotado "recibió X de Y" y el
   detalle marca "Faltan N" (`STK-11`).
   El faltante **no vuelve solo al origen**: queda como pérdida en tránsito, y si la mercadería reaparece se
   repone con un ajuste.
4. **Cancelar:** en `draft` solo cambia el estado; en `in_transit` registra un `return` por cada artículo y el
   stock **vuelve al origen**.
5. **Eliminar** (`STK-10`): solo una transferencia en `draft` o `cancelled`, que no movió stock. Una despachada
   o recibida se rechaza.

Cada paso revisa el **estado con la transferencia bloqueada**, así que enviar el mismo paso dos veces mueve el
stock una sola vez. Un paso que no corresponde al estado, o un despacho sin stock en el origen, se **rechaza con un
aviso** y no cambia nada (`STK-08`). Al recibir no se puede informar **más de lo despachado**: una transferencia
no crea stock (`STK-09`).

## Reglas

1. La cantidad de un stock solo cambia por un movimiento, y todo movimiento tiene tipo, usuario y fecha.
2. Ninguna salida deja el stock negativo.
3. Cada artículo está una sola vez por almacén.
4. Una transferencia nunca crea ni destruye stock: lo que sale del origen es lo que entra al destino (salvo
   la diferencia que se informe al recibir).

## Gaps conocidos

| Qué | Detalle |
|---|---|
| **El faltante de una recepción es una pérdida en tránsito** | Lo despachado y no recibido no vuelve al origen ni genera un movimiento de merma: queda visible (aviso, nota del movimiento y detalle) pero hay que ajustarlo a mano si la mercadería reaparece |
| **Cambiar de almacén solo en entregas pendientes** | Para sacar stock de otro almacén después de entregar, hay que revertir la entrega |
| **Nombres en español** | `InventarioController`, `MovimientoController`, `WarehouseController` (`almacenes`) y `StockTransferController` (`transferencias`) todavía no se migraron a inglés |
