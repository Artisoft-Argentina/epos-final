# Ventas

Punto de venta (POS), cobros, entregas, cancelación y presupuestos. La facturación electrónica tiene su propio
documento: [facturacion-arca.md](facturacion-arca.md). La tienda online crea sus ventas con el mismo servicio:
[ecommerce.md](ecommerce.md).

> **Qué se verifica y cómo:** los casos de prueba de este módulo están en
> [../casos-prueba/ventas.md](../casos-prueba/ventas.md) (`VEN-*` y `PRE-*`). Este documento explica cómo
> funciona por dentro; cada sección indica los casos que la cubren.

## Quién puede hacer qué

| Rol | Ventas, presupuestos, pagos, entregas, PDF | Autorizar en ARCA |
|---|---|---|
| `superadmin`, `admin` | Todo, sobre todas las ventas | Sí |
| `vendedor` | Todo, pero **solo sobre sus ventas, de su punto de venta**, y sobre sus presupuestos: los ajenos no aparecen y responden 403 (`VEN-8.1`, `VEN-8.2`, `PRE-1.4`, `PRE-1.5`) | Sí |
| `cliente` | Nada de este módulo (ve sus compras en su portal) | No |

Cada ruta lleva su permiso `can:` (`ventas.*`, `presupuestos.*`, `pagos.*`, `entregas.*`, `facturas.pdf`,
`afip.authorize`). Cancelar una venta usa el permiso `ventas.destroy`. El mapa está en
`config/custom/permissions.php`.

## Pantallas y rutas

| Pantalla | Ruta | Controller |
|---|---|---|
| Lista de ventas | `GET /sales` | `SaleController@index` |
| Nueva venta (POS) | `GET /sales/create`, `POST /sales` | `SaleController@create/store` |
| Detalle | `GET /sales/{sale}` | `SaleController@show` |
| Editar recargo/descuento | `GET/PUT /sales/{sale}/edit` | `SaleController@edit/update` |
| Cancelar | `PATCH /sales/{sale}/cancel` | `SaleController@cancel` |
| Registrar / eliminar pago | `GET/POST /sales/{sale}/payments`, `DELETE /payments/{payment}` | `PaymentController` |
| Entregas | `GET /deliveries`, `GET/POST /sales/{sale}/deliveries`, `POST /deliveries/{delivery}/mark-delivered`, `…/cancel`, `PATCH …/warehouse`, `DELETE` | `DeliveryController` |
| PDF de la factura | `GET /sales/{sale}/pdf` | `SalePdfController@generate` |
| Recibo de la venta | `GET /sales/{sale}/receipt` | `SalePdfController@receipt` |
| Presupuestos | `/quotes`, `POST /quotes/{quote}/convert-to-sale` | `QuoteController` |

## Conceptos

**Estado de pago** (`PaymentStatus`, se recalcula solo; nunca se edita a mano):

```mermaid
stateDiagram-v2
    [*] --> Pending: venta sin pago
    [*] --> Partial: pago menor al total
    [*] --> Paid: pago igual al total
    Pending --> Partial: pago parcial
    Partial --> Partial: otro pago que no salda
    Partial --> Paid: pago que salda
    Pending --> Paid: pago por el total
    Paid --> Partial: se elimina un pago
    Partial --> Pending: se elimina el único pago
    Pending --> Cancelled: cancelar
    Partial --> Cancelled: cancelar
    Paid --> Cancelled: cancelar
    Cancelled --> [*]
```

`Pending` = pagado 0 · `Partial` = 0 < pagado < total · `Paid` = pagado ≥ total · `Cancelled` es **terminal**:
`recalcPaymentStatus()` no la toca.

**Condición de venta** (`SaleCondition`): `cash` si el pago inicial cubre el total, `credit` (cuenta
corriente) si queda saldo. Se fija al crear y no cambia.

**Tipo de venta** (`SaleType`): `pos` o `ecommerce`. Ramifica las entregas (ver abajo).

**Estado de una entrega**: `pending` → `delivered`, o `cancelled`. Solo `delivered` mueve stock.

**Medios de pago** (`SalePayment::METHODS`): efectivo, tarjeta de débito, tarjeta de crédito, transferencia,
MercadoPago, cheque.

**Letra del comprobante** (`Sale::resolveVoucherLetter`): si la **empresa** es monotributista o exenta, siempre
`C`. Si no, según la condición IVA del **cliente**: Responsable Inscripto o Monotributo → `A`; Consumidor
Final, Exento, sin dato u otro → `B`. Casos: `VEN-5.2` a `VEN-5.4`.

**Saldo** = total − suma de pagos (`pending_balance`). Una venta cancelada no factura, no adeuda y no vendió:
toda consulta de totales la excluye con `scopeNotCancelled`.

## Flujo 1: Crear una venta (POS)

`POST /sales` → `StoreSaleRequest` → `SaleService::create()`, **todo en una sola transacción**: si cualquier
paso falla (por ejemplo, falta stock en una entrega inmediata), no queda ni la venta, ni las entregas, ni los
movimientos (`VEN-2.6`).

```mermaid
flowchart TD
    A[Vendedor arma la venta<br/>cliente, lista de precios, artículos] --> B[POST /sales]
    B --> C{Validación del request}
    C -->|falla| X[Vuelve al formulario con errores]
    C --> D[Resuelve punto de venta y almacén]
    D --> E[Calcula la letra A/B/C]
    E --> F[Toma el siguiente número del punto de venta<br/>con lock]
    F --> G[Crea la venta con total 0]
    G --> H[Por cada artículo: valida precio,<br/>guarda la línea y crea la entrega]
    H --> I{auto_delivery?}
    I -->|sí| J[Entrega Delivered:<br/>descuenta stock y registra movimiento]
    I -->|no| K[Entrega Pending: stock sin cambios]
    J --> L[Calcula subtotal y total,<br/>fija la condición]
    K --> L
    L --> M{Pago inicial > 0?}
    M -->|sí| N[Crea el SalePayment]
    M --> O[Recalcula el estado de pago]
    N --> O
```

**Validaciones del request:** cliente existente; al menos un artículo con cantidad ≥ 1 y precio > 0; **lista de
precios obligatoria** (y no dada de baja); medio de pago válido; pago ≥ 0; recargo y descuento ≥ 0; **el pago
no puede superar el total** (`VEN-1.9`).

**Punto de venta** (`resolvePointOfSale`), en este orden:
1. Vendedor: **siempre el suyo**; si no tiene uno asignado, la venta se rechaza (y `GET /sales/create` lo
   redirige al dashboard).
2. El `point_of_sale_id` del request.
3. El punto de venta activo en la sesión (`puntos-venta.set-active`).
4. El predeterminado.

**Almacén de la venta:** el del request; si no, el del punto de venta; si no, el almacén predeterminado. Cada
línea puede traer su propio almacén y pisa al de la venta.

**Número de comprobante:** `InvoiceNumberService::next()` toma el contador `next_invoice_number_{a|b|c}` del
punto de venta con `lockForUpdate` y lo incrementa. Es correlativo por punto de venta y letra (`VEN-5.1`,
`VEN-5.7`). Si el contador no está inicializado, la venta falla con un mensaje claro. **Este número es interno:
cuando ARCA autoriza la factura, el número oficial lo reemplaza** (ver [facturacion-arca.md](facturacion-arca.md)).

**Piso de precio por línea:** el precio nunca puede ser ≤ 0 ni menor al costo del artículo. Si el precio queda
por debajo del de la lista elegida, la diferencia se guarda como descuento de línea (`discount`).

**En la pantalla del POS:** un artículo que no tiene precio en la lista elegida muestra «Sin precio en esta lista»
y no se puede agregar (`VEN-7.3`). Si el vendedor cambia de lista con artículos ya cargados y alguno no tiene
precio en la nueva, ese renglón avisa lo mismo y la venta no avanza hasta quitarlo o volver a cambiar de lista
(`VEN-7.4`). Si el servidor rechaza la venta, el diálogo de confirmación se cierra para que el error se vea en el
comprobante (`VEN-7.5`).

**Totales:** `subtotal` = Σ cantidad × precio; `total` = subtotal + recargo − descuento adicional
(`VEN-1.12`). El pago inicial se recorta al total por seguridad.

**Entregas al crear:**

| Tipo de venta | Entrega | Stock |
|---|---|---|
| `pos` con entrega automática marcada | `delivered` | Descuenta del almacén de la línea y registra un movimiento de salida (`VEN-2.1`) |
| `pos` sin entrega automática | `pending` | No cambia (`VEN-2.2`) |
| `ecommerce` | `pending`, fecha estimada a 3 días | No cambia |

## Flujo 2: Registrar un pago

`POST /sales/{sale}/payments` → `PaymentController@store`.

1. Si la venta está cancelada, se rechaza (`VEN-3.6`).
2. Dentro de una transacción, **bloquea la venta** (`lockForUpdate`) y **relee el saldo después del bloqueo**:
   así un doble envío o dos pagos simultáneos no pueden sobrepasar el saldo (`VEN-6.1`, `VEN-6.2`).
3. Si el monto supera el saldo, error en el campo *monto* y no se crea nada (`VEN-1.8`).
4. Crea el `SalePayment` y recalcula el estado: `Partial` o `Paid` (`VEN-1.4`, `VEN-1.5`).

**Eliminar un pago** (`DELETE /payments/{payment}`): no se permite en una venta cancelada (`VEN-3.9`). Si no,
se borra (soft delete) y se recalcula el estado: vuelve a `Partial` o `Pending` (`VEN-1.6`, `VEN-1.7`). Los
pagos son independientes del CAE: se pueden registrar y quitar aunque la factura esté autorizada.

## Flujo 3: Editar una venta

Solo se puede cambiar el **recargo** y el **descuento adicional**; los artículos no se editan. Se bloquea si la
venta está cancelada, si ya tiene CAE, o si se envió a ARCA y falta confirmar el resultado. Con la venta
bloqueada se recalcula el total, y **el total nunca puede quedar por debajo de lo ya cobrado**: habría un saldo
negativo que ninguna pantalla sabe mostrar (`VEN-1.13`, `VEN-1.14`).

## Flujo 4: Entregas y stock

**El stock solo se mueve por entregas.** Toda salida tiene su `StockMovement` y el servicio rechaza cualquier
salida que dejaría el stock negativo (`VEN-2.7`).

| Acción | Quién la hace | Qué pasa |
|---|---|---|
| **Registrar entrega** (`deliveries.store`) | Sobre una venta con entrega diferida | Por producto y almacén. Nunca más que lo vendido y todavía no entregado (`VEN-2.5`, `VEN-2.8`). Crea la entrega ya `delivered`, descuenta y baja la `pending` a lo que falta; si no falta nada, la saca |
| **Marcar entregada** (`mark-delivered`) | Desde la lista de entregas pendientes | Toma lock de la venta y de la entrega, exige `pending` y rechaza la que supera lo que falta entregar (`VEN-2.10`) o la que cambió de cantidad desde que se abrió (`VEN-2.12`). Fija el almacén, descuenta y registra quién entregó. Si ya estaba entregada, no hace nada: no descuenta dos veces (`VEN-2.3`, `VEN-2.4`) |
| **Cancelar** (`cancel`) | Sobre una `pending` | Pasa a `cancelled`, sin tocar stock. Una `delivered` no se cancela: se revierte desde la venta |
| **Cambiar almacén** (`update-warehouse`) | Sobre una `pending` | Solo cambia el almacén; stock sin cambios |
| **Eliminar** (`destroy`) | Cualquiera | Si estaba `delivered`, primero **repone el stock** (movimiento de devolución), luego borra y deja pendiente lo que vuelve a faltar (`VEN-2.11`) |

El vendedor ve y opera solo las entregas de sus ventas, de su punto de venta (`Sale::visibleTo`); las demás
responden 403 (`VEN-2.13`, `VEN-2.14`). Las de la tienda online no tienen vendedor: las entrega un administrador.

La lista de entregas (`GET /deliveries`) muestra por defecto las `pending`, ordenadas por fecha; filtra por
estado, almacén o venta. Casos: `VEN-2.9`.

## Flujo 5: Cancelar una venta

`PATCH /sales/{sale}/cancel` → `SaleService::cancel()`. **No borra el registro**: la venta queda como
`Cancelled` en la lista (`VEN-3.11`).

```mermaid
flowchart TD
    A[Cancelar venta] --> B{¿Ya cancelada o con CAE<br/>o con ARCA sin confirmar?}
    B -->|sí| X[Se rechaza]
    B -->|no| C[Bloquea la venta]
    C --> D[Entregas delivered:<br/>devuelve el stock]
    D --> E[Entregas pending:<br/>pasan a cancelled]
    E --> F[Suma lo pagado al crédito del cliente]
    F --> G[payment_status = cancelled]
```

- **El stock vuelve** con un movimiento de devolución por cada entrega hecha (`VEN-3.1`); las pendientes solo se
  cancelan (`VEN-3.2`).
- **Crédito del cliente:** se suma exactamente lo cobrado en esa venta (`VEN-3.3`, `VEN-3.4`). Los pagos quedan
  como histórico. Cancelar dos veces se rechaza para no acreditar dos veces (`VEN-3.5`).
- **Una venta autorizada en ARCA no se cancela** (`VEN-3.10`): se anula con una nota de crédito total, que
  repone el stock y acredita lo pagado ([facturacion-arca.md](facturacion-arca.md#flujo-4-nota-de-crédito)).
- Después de cancelar, la venta no acepta pagos (`VEN-3.6`), edición (`VEN-3.7`) ni entregas (`VEN-3.8`).

El diálogo de cancelación nombra comprobante, cliente e importe y avisa que no se puede deshacer (`VEN-5.6`).

## Flujo 6: Presupuestos

Un presupuesto es una cotización: **no toca stock, pagos ni entregas** (`PRE-1.1`).

- **Crear** (`POST /quotes`): cliente y artículos con cantidad y precio. Letra fija `P`, número correlativo
  (`quote_number`) que no se repite ni reutiliza el de uno eliminado, y el punto de venta del vendedor (`PRE-1.9`);
  subtotal = total.
- **Editar** (`GET /quotes/{quote}/edit`, `PUT /quotes/{quote}`): cambia cliente y líneas con las mismas reglas que el alta y
  conserva el número, la letra y el punto de venta (`PRE-1.10`, `PRE-1.11`). **Un presupuesto ya convertido en venta no
  se edita** (403): lo acordado vive en la venta. El vendedor solo edita los suyos. Si se convierte mientras se edita,
  el guardado se rechaza con un aviso.
- **Ver** y **eliminar** (soft delete) desde la lista.
- **Convertir en venta** (`POST /quotes/{quote}/convert-to-sale`): crea una venta `pos`, `Pending`, a crédito,
  con los mismos artículos e importes, y la letra según el cliente (`PRE-1.2`). Pasa por el mismo `SaleService`
  que una venta común: numera con el contador del punto de venta y la letra (`InvoiceNumberService`), lleva
  punto de venta y almacén, deja **una entrega pendiente por artículo** y aplica el piso de precio, así que un
  precio menor al costo se rechaza (`PRE-1.7`, `PRE-1.8`). Redirige al detalle de la venta. Después el vendedor
  registra el pago y las entregas por separado.
- **Un presupuesto se convierte una sola vez** (`PRE-1.6`): al convertirlo se guarda la venta en `quotes.sale_id`,
  con el presupuesto bloqueado, así que un doble clic no crea dos ventas. Un presupuesto convertido no ofrece
  el botón y un segundo intento se rechaza con un aviso.

## Flujo 7: PDF de la factura

`GET /sales/{sale}/pdf` genera el PDF con DomPDF (datos de la empresa y del cliente, artículos, totales, CAE).
**Solo existe si la venta tiene CAE**; si no, vuelve con un error.

## Flujo 8: Recibo de la venta

`GET /sales/{sale}/receipt` (permiso `ventas.recibo`, admin y vendedor) genera con DomPDF un comprobante **no
fiscal** en A4: lo que se llevó el cliente. Es independiente de la factura de ARCA y no la reemplaza
(`VEN-9.*`).

- **Se puede pedir siempre, con o sin CAE**, salvo en una venta cancelada, que vuelve con un error
  (`VEN-9.10`). El vendedor solo pide los de sus ventas (`VEN-8.2`); el cliente no tiene acceso (`VEN-9.11`).
- **Contenido:** datos de la empresa de `Setting` (nombre de fantasía o razón social, CUIT, condición IVA,
  domicilio, teléfono, email) y su logo si lo cargó; número vigente de la venta (`letra-PV-número`), fecha y
  vendedor; cliente; artículos con cantidad, precio, descuento y subtotal; subtotal, recargo, descuento y total.
- **Pagos:** lista los pagos vigentes (fecha, medio, importe) y muestra *Pagado* y *Saldo* con `total_paid` y
  `pending_balance`, los mismos que el detalle (`VEN-9.4`). Una venta saldada lleva el sello PAGADA y una sin
  pagos omite la sección (`VEN-9.5`).
- **Pie:** "Documento no válido como factura" y la fecha y hora de emisión. Si la venta tiene CAE, cita
  "Factura electrónica N° … · CAE …" (`VEN-9.8`, `VEN-9.9`). El recibo no tiene numeración propia.
- **Se genera al pedirlo:** muestra los pagos de ese momento; un PDF ya descargado no se actualiza.
- El papel es parámetro del controlador (hoy A4 vertical), para sumar media hoja sin otra plantilla.

## Reglas que deben cumplirse siempre

1. **El saldo es el mismo en todas las pantallas**: detalle, estado de cuenta, PDF, Excel, portal del cliente
   y dashboard.
2. **Una venta cancelada no factura, no adeuda y no vendió.**
3. **El crédito acreditado es exactamente lo cobrado en esa venta.**
4. **El stock solo se mueve por entregas**, y toda salida tiene su movimiento.

Los casos que las verifican son la sección 4 de [../casos-prueba/ventas.md](../casos-prueba/ventas.md).

## Decisiones tomadas

| Qué | Decisión |
|---|---|
| **Notas de crédito solo totales** | Se emiten por el total de la factura. Por ahora no hay notas parciales ni de débito, y solo las emite el administrador. Se reevalúa si el negocio lo pide |

## Gaps conocidos

| Qué | Detalle |
|---|---|
| **Presupuestos: numeración compartida** | El número sale de `max() + 1` entre todos los presupuestos (con los eliminados), con el punto de venta principal bloqueado |
| **`delivery_mode` por línea se ignora** | `StoreSaleRequest` acepta `items.*.delivery_mode`, pero `SaleService` solo mira el `auto_delivery` de toda la venta |
| **El crédito a favor es informativo** | Queda en el cliente y se ve en el estado de cuenta, pero no se descuenta solo en una venta futura |
| **El cliente no ve su saldo** | El portal lista sus compras y estados, sin saldo ni crédito |
| **Carreras simultáneas sin verificación automática** | `VEN-6.*` prueban que repetir una operación se rechaza con el estado ya guardado. Que dos pedidos al mismo instante no se pisen depende de `lockForUpdate` y no se puede simular en un test de un solo proceso |
