# Ecommerce

La tienda online vive en el mismo dominio que el sistema: catálogo público, carrito, checkout con
MercadoPago y el portal "Mis compras". Cada compra crea una venta del mismo tipo que las del POS
(`sale_type = ecommerce`), así que después sigue el circuito de [ventas.md](ventas.md).

> **Qué se verifica y cómo:** los casos están en [../casos-prueba/tienda.md](../casos-prueba/tienda.md)
> (`TIE-*`). El formulario de tarjeta es de MercadoPago y no se abre en los tests; los resultados del pago
> se prueban en `tests/Feature/CheckoutTest.php`.

## Quién puede hacer qué

| Rol | Qué puede hacer |
|---|---|
| Visitante (sin sesión) | Ver el catálogo y las fichas, armar el carrito |
| `cliente` | Lo anterior, más pagar, ver "Mis compras" y su portal (`client.dashboard`, `client.profile`) |
| `admin`, `superadmin` | Configurar MercadoPago, el almacén y el punto de venta de la tienda, y la lista de precios online |

El checkout exige sesión, el email verificado (`CLI-15`) y el permiso `checkout.*`. El catálogo y el carrito no llevan permiso: son públicos.

## Pantallas y rutas

| Pantalla | Ruta | Controller |
|---|---|---|
| Catálogo (12 por página) | `GET /shop` | `EcommerceController@index` |
| Ficha del producto (con 4 relacionados) | `GET /shop/{articulo}` | `EcommerceController@show` |
| Agregar al carrito | `POST /cart/{articulo}` | `addToCart` |
| Carrito | `GET /cart` | `cart` |
| Cambiar cantidad / quitar / vaciar | `PATCH /cart/{cartItem}`, `DELETE /cart/{cartItem}`, `DELETE /cart` | `updateCartItem`, `removeCartItem`, `clearCart` |
| Checkout | `GET /checkout` | `CheckoutController@index` |
| Pagar | `POST /checkout/payment` | `createPayment` |
| Resultado | `GET /checkout/success`, `/failure`, `/pending` | `success`, `failure`, `pending` |
| Estado de un pago | `GET /payment/{paymentId}/status` | `getPaymentStatus` |
| Mis compras | `GET /my-purchases` | `UserPurchaseController@index` |
| Configuración de MercadoPago | `GET/POST /settings/mercadopago` | `Settings\MercadoPagoController` |

## Precios

El precio que ve el visitante es el de la lista de precios marcada como **`default_ecommerce`**. Si no hay
ninguna, cae a la del POS (`default_pos`) y, si tampoco, a la primera lista del producto; si el producto no
está en ninguna lista, el precio es `0`. El catálogo, la ficha, el carrito y el checkout resuelven ese precio en
el servidor (`Product::exposeEcommercePrice`) y **no envían al navegador las demás listas** (por ejemplo, la mayorista;
`TIE-05`).
Ver [precios.md](precios.md).

Solo se muestran los artículos **publicados** (`published`) y **activos**: la ficha de uno sin publicar o dado de baja, o agregarlo al carrito,
da 404 (`TIE-02`, `TIE-10`). Si un artículo se despublica o se da de baja con el carrito ya armado, el checkout lo rechaza antes de cobrar y pide quitarlo del carrito (`TIE-10`).

## Flujo 1: Carrito

- **Visitante:** el carrito se guarda en la tabla `carts` asociado a la **sesión** (`session_id`).
- **Con sesión iniciada:** se asocia al **usuario** (`user_id`), así persiste entre sesiones y dispositivos.
- Agregar un producto que ya está en el carrito **suma la cantidad**. Cambiar la cantidad exige un entero ≥ 1.
- Un artículo ajeno no se puede tocar: modificar o quitar un ítem que no es del usuario o de la sesión da 403.
- Los productos dados de baja desaparecen del carrito y del conteo (`whereHas('product')`).
- Si un artículo del carrito se desactiva o se despublica, la pantalla del carrito lo marca como "ya no está a la venta" y no deja pasar al pago hasta quitarlo (`TIE-11`); el checkout lo rechaza igual por si se llega por otro camino (`TIE-10`).

Casos: `TIE-01`, `TIE-06`.

## Flujo 2: Iniciar sesión con el carrito lleno

Al iniciar sesión, el carrito de la sesión se fusiona con el del usuario: los productos repetidos suman
cantidad y los demás pasan al usuario (`TIE-04`). Lo hace `Cart::mergeSessionIntoUser`.

## Flujo 3: Pagar

El pago con tarjeta lo tokeniza el SDK de MercadoPago **en el navegador**: los datos de la tarjeta nunca pasan
por el servidor. El frontend se inicializa con la `public_key` de la empresa.

```mermaid
sequenceDiagram
    actor Cliente
    participant Checkout as EPOS (checkout)
    participant Ventas as SaleService
    participant MP as MercadoPago

    Cliente->>Checkout: Revisa el pedido (GET /checkout)
    Cliente->>MP: Datos de la tarjeta (en el navegador)
    MP-->>Cliente: token del pago
    Cliente->>Checkout: POST /checkout/payment (token, medio, cuotas)
    Checkout->>Checkout: Busca o crea el Customer por email
    Checkout->>Ventas: Crea la venta ecommerce (Pending, entregas pending)
    Checkout->>MP: Crea el pago (external_reference = id de la venta)
    alt aprobado
        Checkout->>Checkout: Registra el pago, deja la venta Paid y vacía el carrito
        Checkout-->>Cliente: /checkout/success
    else rechazado o cancelado
        Checkout->>Ventas: Cancela la venta
        Checkout-->>Cliente: /checkout/failure (conserva el carrito)
    else en proceso o con error de conexión
        Checkout->>Checkout: Vacía el carrito, la venta queda Pending
        Checkout-->>Cliente: /checkout/pending
    end
```

Pasos en detalle (`CheckoutController@createPayment`), casos `TIE-03`, `TIE-07`, `TIE-08`, `TIE-09`:

1. **Requisitos:** sesión iniciada y carrito no vacío. Si no, vuelve al login o al carrito.
2. **Stock** (`TIE-09`): antes de crear la venta ni cobrar, se verifica que el almacén de la tienda tenga lo que
   pide cada línea del carrito. Si alguna no alcanza, vuelve al carrito con un aviso que nombra el artículo, sin
   crear la venta ni cobrar.
   Lo que cuenta es lo que hay menos lo que ya reservan las entregas pendientes (de la tienda o del mostrador): dos
   compras seguidas del último artículo no pueden quedar las dos esperando entrega (`TIE-12`). Se libera si esa
   compra se anula o se entrega.
   La verificación y la reserva ocurren **en la misma transacción** que crea la venta y sus entregas, con las filas
   de stock del carrito bloqueadas: dos pagos que llegan en el mismo instante esperan su turno y el segundo ve lo que
   el primero ya reservó (`TIE-23`).
3. **Cliente:** el que el usuario tiene vinculado (`customers.user_id`). Si no tiene, se vincula el del local con
   su email o se crea uno con el nombre del usuario y condición "Consumidor Final" (`CLI-11`). "Mis compras" y
   el portal buscan al cliente por ese vínculo, no por el email.
4. **Venta:** `SaleService::create()` con `sale_type = ecommerce`, el punto de venta y el almacén
   configurados para la tienda (`default_ecommerce_point_of_sale_id`, `default_ecommerce_warehouse_id`) y el
   precio online de cada artículo. Nace `Pending`, con una entrega `pending` por artículo con fecha estimada
   a 3 días, que completa un administrador; **no toca el stock**. Se aplica el mismo piso de precio que en el POS.
5. **Pago:** crea el pago en MercadoPago con el access token de la empresa y `external_reference` = id de la
   venta.
6. **Resultado:**

| MercadoPago responde | Qué hace EPOS |
|---|---|
| `approved` | En una transacción: crea el `SalePayment` (medio `mercadopago`, nota con el ID del pago), pasa la venta a contado y `Paid`, y **vacía el carrito**. Redirige a `success` |
| `rejected` o `cancelled` | **Cancela la venta** (sus entregas pendientes pasan a canceladas) y redirige a `failure`; el carrito queda para reintentar |
| Cualquier otro estado (`in_process`, `pending`) | Vacía el carrito para que no pague dos veces; la venta queda `Pending` y redirige a `pending` |
| Error de la API con código 4xx | Se trata como rechazo |
| Cualquier otra falla (red, 5xx) | Se trata como "no sé si se cobró": igual que `pending` |

7. **Después:** la pantalla `pending` puede consultar `GET /payment/{id}/status`, que trae el estado actual
   desde MercadoPago. Si el pago cambia de estado más tarde, MercadoPago avisa por el webhook (Flujo 3b).

Si falla la creación de la venta (por ejemplo, un precio por debajo del costo), no se llega a cobrar y va a
`failure` con el mensaje.

## Flujo 3b: Aviso de MercadoPago (webhook)

MercadoPago avisa los cambios de un pago a `POST /api/mercadopago/webhook` (`mercadopago.webhook`, sin sesión). La dirección completa
y la **clave secreta** se cargan en `settings/mercadopago` y en el panel de MercadoPago (Webhooks → tema "Pagos") (`TIE-16`).

1. **Firma** (`TIE-15`): se valida el encabezado `x-signature` con HMAC-SHA256 y la clave secreta de la empresa (o la de
   `config(mercadopago.webhook_secret)`). Sin firma válida, o sin clave configurada, responde 401 y no hace nada.
2. **El aviso no se cree**: solo trae el ID del pago. EPOS consulta el pago a MercadoPago con el access token de la empresa
   y usa **ese** estado, importe y `external_reference` (el id de la venta).
3. **Qué hace**, con la venta bloqueada para que dos avisos simultáneos no se pisen:

| Estado del pago | Qué hace EPOS |
|---|---|
| `approved` | Registra el `SalePayment` (igual que el checkout), pasa la venta a contado y `Paid`. Si ese pago ya estaba registrado no hace nada (`TIE-13`) |
| `rejected` o `cancelled` | Cancela la venta si sigue pendiente y sin pagos (`TIE-14`) |
| `approved` que no se puede aplicar (la venta fue cancelada, ya está cubierta por otro pago o el importe no es el de la venta) | **Suma el importe al crédito del cliente**, una sola vez por pago, sin tocar la venta (`TIE-13`) |
| Otro (`in_process`, `pending`…) | Nada |

   Se ignoran (responde 200 para que MercadoPago no reintente) los avisos de otros temas, de ventas que no son de la tienda o que
   no existen. El crédito acreditado queda en la actividad del cliente y en el registro, con el ID del pago y de la venta. Si MercadoPago no responde, devuelve 500 y el aviso se reintenta.

El checkout y el webhook registran el pago por el mismo camino, así que un pago aprobado en el momento y avisado después no se duplica.

## Flujo 3c: Después de un pago aprobado

Cuando un pago queda registrado (en el checkout o por el aviso de MercadoPago, una sola vez por pago), EPOS encola el trabajo `FinishOnlinePurchase`. Ocurre **después** de confirmar el pago y nunca lo puede romper: si encolarlo o ejecutarlo falla, la compra ya está paga y confirmada (`TIE-18`, `TIE-20`).

1. **Factura automática** (`TIE-17`, `TIE-18`): solo si la empresa activó "Facturar automáticamente las compras online" (apagado por defecto). Usa `AfipService::autorizarFactura`, o sea la misma numeración con lock y las mismas reglas que la factura manual: una venta cancelada o ya autorizada no se factura de nuevo. Si ARCA no responde o rechaza, la venta **queda pagada y sin CAE**, y se autoriza a mano desde ventas; el error queda en el log, sin datos del cliente.
2. **Email de confirmación** (`TIE-19`, `TIE-20`): `PurchaseConfirmationMail`, en español y enviado desde el trabajo encolado, al email del cliente de la compra, con el detalle de lo comprado, el total, el estado de entrega y, si ya está facturada, el número y el CAE del comprobante. Se manda una sola vez por compra (`sales.confirmation_sent_at`); si el envío falla se reintenta y no afecta a la venta. No se manda si el cliente no tiene email.

```mermaid
flowchart LR
    P[Pago aprobado registrado] --> J[Cola: FinishOnlinePurchase]
    J --> F{Factura automática?}
    F -- sí --> A[Autoriza en ARCA]
    F -- no --> M
    A -- falla --> L[Queda sin CAE y en el log]
    A --> M[Email de confirmación]
    L --> M
```

## Flujo 4: Mis compras y portal del cliente

- **Mis compras** (`/my-purchases`): las ventas del cliente vinculado al usuario, con
  artículos y pagos, de la más nueva a la más vieja. Si el usuario no tiene un cliente asociado, la lista
  queda vacía.
- **Portal** (`client.dashboard`): las compras con su estado real (una cancelada figura como Cancelada), con
  entregas, 10 por página. `client.profile` permite cambiar nombre, teléfono y dirección, que también se
  actualizan en el cliente. No muestra saldo ni crédito.

## Configuración

| Qué | Dónde |
|---|---|
| Credenciales de MercadoPago | `settings/mercadopago`: `access_token`, `public_key` y ambiente (`sandbox` o `production`). El token nunca vuelve completo al navegador, solo un resumen. Si la empresa no cargó credenciales, se usan las de `config('mercadopago')` |
| Almacén y punto de venta de la tienda | Configuración de la empresa (`empresa`): `default_ecommerce_warehouse_id` y `default_ecommerce_point_of_sale_id` |
| Lista de precios online | La lista marcada `default_ecommerce`; solo una a la vez |
| Colores de la tienda | Configuración de la empresa (`empresa`): `shop_primary_color` y `shop_accent_color`, en formato `#RRGGBB` (`TIE-21`). Vacíos, la tienda se ve como siempre (violeta e índigo). Se aplican a los botones, vínculos y degradados de la tienda (`TIE-22`) |
| Factura automática | Configuración de la empresa: `auto_invoice_online`, apagado por defecto (`TIE-17`) |

## Gaps conocidos

| Qué | Detalle |
|---|---|
| **Solo la confirmación por email** | Al cliente se le avisa de la compra, pero ni la empresa recibe un aviso de venta nueva ni hay emails de cambio de estado de la entrega |
| **Sin reintento automático de la factura** | Si ARCA falla en la factura automática, hay que autorizarla a mano desde ventas |
| **Colores sin vista previa** | Los colores se eligen por código y la tienda se ve recién al guardar |
