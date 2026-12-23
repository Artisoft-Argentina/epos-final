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
| TIE-13 | Crítica | MercadoPago | Avisa que un pago que estaba en proceso se aprobó | La venta pendiente registra el pago, pasa a contado y queda pagada; si el aviso llega dos veces, o después de que el checkout ya registró el pago, no se duplica; si la venta ya estaba cancelada o el importe no coincide, el importe se suma al crédito del cliente una sola vez y la venta no cambia | mercadopago.webhook | Feature |
| TIE-14 | Alta | MercadoPago | Avisa que un pago que estaba en proceso se rechazó o canceló | La venta pendiente sin pagos se cancela y sus entregas pendientes se anulan; una venta ya pagada no se toca; los estados intermedios no cambian nada | mercadopago.webhook | Feature |
| TIE-15 | Crítica | MercadoPago | Avisos que no se pueden creer o no corresponden | Sin firma válida (faltante, alterada o sin clave configurada) responde 401 y no consulta ni cambia nada; con firma válida se ignoran los avisos de otros temas, de ventas que no son de la tienda o inexistentes | mercadopago.webhook | Feature |
| TIE-16 | Media | Administrador | Cargar la clave secreta del webhook | Se guarda sin mostrarla de vuelta; si se deja vacía al guardar las credenciales no se borra la anterior; la pantalla muestra la dirección a cargar en MercadoPago y si está configurada | mercadopago.settings, mercadopago.update | Feature |
| TIE-17 | Alta | Cliente | Pagar con la factura automática activada | Al aprobarse el pago, en el checkout o por el aviso de MercadoPago, la venta se autoriza en ARCA y queda con su CAE; con la opción apagada (por defecto) no se factura; un aviso repetido o una venta cancelada no facturan de nuevo | checkout.payment, mercadopago.webhook | Feature |
| TIE-18 | Crítica | Cliente | Pagar cuando ARCA no responde o rechaza la factura | La compra se confirma igual: la venta queda pagada y sin CAE, lista para autorizarla a mano; el checkout no falla ni se pierde el pago | checkout.payment, mercadopago.webhook | Feature |
| TIE-19 | Alta | Cliente | Recibir la confirmación de la compra | Al aprobarse el pago llega un email en español con el detalle de lo comprado, el total y, si ya está facturada, el comprobante; sale desde el trabajo encolado, una sola vez por compra, y no se manda si el cliente no tiene email | checkout.payment, mercadopago.webhook | Feature |
| TIE-20 | Crítica | Cliente | Que un fallo del email no rompa la compra | Si el envío falla, el pago queda registrado, el checkout confirma igual y el aviso de MercadoPago responde 200; el email se reintenta | checkout.payment, mercadopago.webhook | Feature |
| TIE-21 | Media | Administrador | Elegir los colores de la tienda y activar la factura automática | Guarda dos colores en formato `#RRGGBB` y la opción de facturar solo; rechaza colores mal escritos; vacíos vuelven a los colores de siempre; el vendedor no puede | empresa.store | Feature |
| TIE-22 | Media | Visitante | Ver la tienda con los colores de la empresa | El catálogo recibe los colores configurados (o ninguno, y se ve como siempre) y los aplica a los botones, vínculos y degradados | shop.index | Feature |
