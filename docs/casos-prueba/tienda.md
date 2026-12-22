# Tienda

El formulario de tarjeta es de MercadoPago y no se abre en los tests. Los resultados del pago se prueban en `tests/Feature/CheckoutTest.php`.

| Código | Prioridad | Quién | Flujo | Qué tiene que pasar | Rutas | Prueba |
|---|---|---|---|---|---|---|
| TIE-01 | Crítica | Visitante | Sumar un artículo al carrito | El carrito lo muestra sin pedir que inicie sesión | shop.show, cart.add, cart.index | Navegador |
| TIE-02 | Alta | Visitante | Recorrer el catálogo | No aparecen los artículos sin publicar | shop.index | Navegador |
| TIE-03 | Crítica | Cliente | Revisar el pedido antes de pagar | El resumen coincide con el carrito | checkout.index | Navegador |
| TIE-04 | Crítica | Cliente | Iniciar sesión con artículos en el carrito | Entra y conserva el carrito | POST login, cart.index | Navegador |
| TIE-05 | Crítica | Visitante | Ver los precios | El listado y la ficha muestran el precio de la lista de la tienda | shop.index, shop.show | Navegador |
| TIE-06 | Alta | Visitante | Cambiar cantidades, quitar un artículo y vaciar el carrito | El total se actualiza | cart.update, cart.remove, cart.clear | Feature |
| TIE-07 | Crítica | Cliente | Pagar con un pago aprobado | Registra la venta, vacía el carrito y confirma la compra | checkout.payment, checkout.success, payment.status | Feature |
| TIE-08 | Crítica | Cliente | Pagar con un pago rechazado o en proceso | Explica qué pasó; el rechazado conserva el carrito y el pendiente no deja pagar dos veces | checkout.payment, checkout.failure, checkout.pending | Feature |
| TIE-09 | Crítica | Cliente | Comprar un artículo sin stock | Lo impide antes de cobrar: vuelve al carrito con un aviso que nombra el artículo, no crea la venta ni cobra | checkout.payment | Feature |
| TIE-10 | Alta | Cliente | Comprar un artículo desactivado o despublicado | La tienda no lo muestra ni lo agrega al carrito; si ya estaba en el carrito, el checkout lo rechaza antes de cobrar | shop.show, cart.add, checkout.payment | Feature |
| TIE-11 | Alta | Cliente | Ver el carrito con un artículo que dejó de estar a la venta | Lo marca como no disponible y no deja pasar al pago hasta quitarlo | cart.index | Feature |
| TIE-12 | Crítica | Cliente | Comprar lo último que queda cuando otra compra ya lo reservó | No se vende lo que otra compra con entrega pendiente ya reservó; se libera si esa compra se anula | checkout.payment | Feature |
