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

El checkout exige sesión y el permiso `checkout.*`. El catálogo y el carrito no llevan permiso: son públicos.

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
está en ninguna lista, el precio es `0`. El carrito y el checkout resuelven ese precio en el servidor
(`Cart::resolveProductPrice`) y **no envían al navegador las demás listas** (por ejemplo, la mayorista).
Ver [precios.md](precios.md).

## Flujo 1: Carrito

- **Visitante:** el carrito se guarda en la tabla `carts` asociado a la **sesión** (`session_id`).
- **Con sesión iniciada:** se asocia al **usuario** (`user_id`), así persiste entre sesiones y dispositivos.
- Agregar un producto que ya está en el carrito **suma la cantidad**. Cambiar la cantidad exige un entero ≥ 1.
- Un artículo ajeno no se puede tocar: modificar o quitar un ítem que no es del usuario o de la sesión da 403.
- Los productos dados de baja desaparecen del carrito y del conteo (`whereHas('product')`).

Casos: `TIE-01`, `TIE-06`.

## Flujo 2: Iniciar sesión con el carrito lleno

Al iniciar sesión, el carrito de la sesión se fusiona con el del usuario: los productos repetidos suman
cantidad y los demás pasan al usuario (`TIE-04`). **Hoy falla**: ver *Gaps conocidos*.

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

Pasos en detalle (`CheckoutController@createPayment`), casos `TIE-03`, `TIE-07`, `TIE-08`:

1. **Requisitos:** sesión iniciada y carrito no vacío. Si no, vuelve al login o al carrito.
2. **Cliente:** `Customer::firstOrCreate` por el **email del usuario**; si es nuevo, se crea con el nombre del
   usuario y condición "Consumidor Final". Es el vínculo entre usuario y cliente: "Mis compras" y el portal
   buscan al cliente por ese mismo email.
3. **Venta:** `SaleService::create()` con `sale_type = ecommerce`, el punto de venta y el almacén
   configurados para la tienda (`default_ecommerce_point_of_sale_id`, `default_ecommerce_warehouse_id`) y el
   precio online de cada artículo. Nace `Pending`, con una entrega `pending` por artículo con fecha estimada
   a 3 días; **no toca el stock**. Se aplica el mismo piso de precio que en el POS.
4. **Pago:** crea el pago en MercadoPago con el access token de la empresa y `external_reference` = id de la
   venta.
5. **Resultado:**

| MercadoPago responde | Qué hace EPOS |
|---|---|
| `approved` | En una transacción: crea el `SalePayment` (medio `mercadopago`, nota con el ID del pago), pasa la venta a contado y `Paid`, y **vacía el carrito**. Redirige a `success` |
| `rejected` o `cancelled` | **Cancela la venta** (sus entregas pendientes pasan a canceladas) y redirige a `failure`; el carrito queda para reintentar |
| Cualquier otro estado (`in_process`, `pending`) | Vacía el carrito para que no pague dos veces; la venta queda `Pending` y redirige a `pending` |
| Error de la API con código 4xx | Se trata como rechazo |
| Cualquier otra falla (red, 5xx) | Se trata como "no sé si se cobró": igual que `pending` |

6. **Después:** la pantalla `pending` puede consultar `GET /payment/{id}/status`, que trae el estado actual
   desde MercadoPago. **EPOS no se entera solo de que un pago pendiente se aprobó**: ver *Gaps conocidos*.

Si falla la creación de la venta (por ejemplo, un precio por debajo del costo), no se llega a cobrar y va a
`failure` con el mensaje.

## Flujo 4: Mis compras y portal del cliente

- **Mis compras** (`/my-purchases`): las ventas del cliente cuyo email coincide con el del usuario, con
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

## Gaps conocidos

Los tres primeros están marcados como *falla conocida* en los tests (`skip`); cuando se arreglen, el test se
reactiva y es la prueba del arreglo.

| Qué | Detalle |
|---|---|
| **Iniciar sesión con el carrito lleno da error 500** (`TIE-04`) | `AuthenticatedSessionController@store` fusiona los carritos con la columna `articulo_id`, que ya no existe (ahora es `product_id`). La función correcta, `EcommerceController::mergeSessionCart`, existe pero nadie la llama. Ver SCRUM-44 |
| **La tienda muestra artículos sin publicar** (`TIE-02`) | `EcommerceController@index` y `show` no filtran por `published`, ni por `active`, así que un artículo que no debería verse online aparece |
| **La tienda no recibe el precio** (`TIE-05`) | El catálogo y la ficha muestran `NaN`: no resuelven el precio online como sí lo hacen el carrito y el checkout |
| **Se pueden vender artículos sin stock** (`TIE-09`) | El checkout crea la venta sin verificar el stock disponible: las entregas nacen pendientes y no descuentan. Ver SCRUM-45 |
| **No hay webhook de MercadoPago** | Un pago `pending` o `in_process` que se aprueba después **nunca actualiza la venta**: queda `Pending` para siempre. La pantalla `pending` solo consulta el estado a pedido. Ver SCRUM-47 y SCRUM-64 |
| **No se factura sola** | El pago aprobado deja la venta `Paid`, pero la factura en ARCA hay que autorizarla a mano desde ventas ([facturacion-arca.md](facturacion-arca.md)) |
| **Sin notificación por email** | Ni al cliente ni a la empresa se les envía confirmación de la compra |
| **Marca y colores** | La empresa carga su logo en la configuración, pero no hay campos para los colores de la tienda. Ver SCRUM-50 |
