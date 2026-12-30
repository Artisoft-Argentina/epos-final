# Ventas — casos de prueba

Punto de venta, cobros, entregas, cancelación y presupuestos. Cada caso tiene
su test, que empieza con el mismo código: `it('VEN-1.1 …')`. Cómo se escribe y
cómo se corre está en el [README](README.md).

## Invariantes

Todo caso de abajo verifica, en el fondo, una de estas cuatro reglas:

1. **El saldo es el mismo en todas las pantallas.** Detalle de venta, estado de
   cuenta, PDF, Excel, portal del cliente y dashboard tienen que decir lo mismo
   para la misma venta.
2. **Una venta cancelada no factura, no adeuda y no vendió.** No suma a ningún
   total, no deja saldo, y sus productos no cuentan como vendidos.
3. **El crédito acreditado es exactamente lo cobrado en esa venta**, ni su total
   ni la suma de otras.
4. **El stock solo se mueve por entregas**, y toda salida tiene su movimiento
   registrado.

Los casos que la pantalla bloquea escondiendo un botón se prueban **contra el
servidor** (Feature): lo que importa es que el backend también los rechace, que
es lo que protege ante un doble clic o un llamado directo.

---

## 1. Cobro y saldo pendiente

**Rutas:** `sales.create`, `sales.store`, `sales.index`, `sales.show`, `sales.edit`, `sales.update`, `payments.create`, `payments.store`, `payments.destroy`

| Código | Prioridad | Quién | Caso | Pasos | Resultado esperado | Prueba |
|---|---|---|---|---|---|---|
| VEN-1.1 | Crítica | Vendedor | Venta con pago total | En el POS elegir cliente y artículo, cobrar el total y confirmar | Queda Pagada, de contado, con saldo $0 | Navegador |
| VEN-1.2 | Crítica | Vendedor | Venta con pago parcial | Igual que 1.1, pero cobrar $500 de una venta de $1.500 | Queda Parcial, a crédito, con un pago de $500 | Navegador |
| VEN-1.3 | Crítica | Vendedor | Venta sin pago | Registrar la venta con pago $0 | Queda Pendiente, a crédito, y no se crea ningún pago | Feature |
| VEN-1.4 | Alta | Vendedor | Segundo pago que no salda | Sobre una venta Parcial, pagar menos que el saldo | Sigue Parcial y el saldo baja exactamente lo pagado | Feature |
| VEN-1.5 | Crítica | Vendedor | Pago que salda el total | Desde la lista, Registrar pago por todo el saldo | Pasa a Pagada y el saldo queda en $0 | Navegador |
| VEN-1.6 | Alta | Vendedor | Eliminar un pago de una venta saldada | Eliminar uno de los dos pagos de una venta Pagada | Vuelve a Parcial y el saldo reaparece | Feature |
| VEN-1.7 | Alta | Vendedor | Eliminar el único pago | Eliminar el pago de una venta con un solo pago | Vuelve a Pendiente | Feature |
| VEN-1.8 | Crítica | Vendedor | Pago mayor al saldo | En Registrar pago, poner más que el saldo y guardar | El formulario muestra el error y no se crea el pago | Navegador |
| VEN-1.9 | Crítica | Vendedor | Pago inicial mayor al total | Enviar una venta con un pago mayor al total | Se rechaza antes de crear la venta | Feature |
| VEN-1.10 | Alta | Vendedor | Venta con dos o más pagos | Abrir el detalle de una venta con dos pagos | "Pagado" y "Saldo" muestran importes, nunca `$NaN` | Navegador |
| VEN-1.11 | Alta | Vendedor | Método de pago | Cobrar con cada método que ofrece la pantalla | Los seis métodos de la pantalla son los que acepta el servidor | Unit |
| VEN-1.12 | Alta | Vendedor | Recargo o descuento al vender | En el POS sumar un recargo y vender | El total y el pago incluyen el recargo | Feature |
| VEN-1.13 | Alta | Vendedor | Cambiar el recargo o descuento de una venta | Editar una venta con saldo y aplicarle un descuento | Recalcula el total y el saldo | Feature |
| VEN-1.14 | Crítica | Vendedor | Descuento que deja el total debajo de lo cobrado | Editar una venta Pagada y aplicarle un descuento | Se rechaza y la venta no cambia | Feature |

**1.10** es la regresión de sumar textos: con un solo pago el error no se nota.
Probar siempre con dos.

## 2. Entregas y stock

**Rutas:** `deliveries.index`, `deliveries.create`, `deliveries.store`, `deliveries.mark-delivered`, `deliveries.cancel`, `deliveries.destroy`, `deliveries.update-warehouse`, `products.stock-by-warehouse`

| Código | Prioridad | Quién | Caso | Pasos | Resultado esperado | Prueba |
|---|---|---|---|---|---|---|
| VEN-2.1 | Crítica | Vendedor | Venta con entrega automática | Vender con la entrega automática marcada | La entrega queda Entregada, baja el stock y queda el movimiento de salida | Feature |
| VEN-2.2 | Crítica | Vendedor | Venta sin entrega automática | Desmarcar la entrega automática y vender | La entrega queda Pendiente y el stock no cambia | Navegador |
| VEN-2.3 | Crítica | Vendedor | Marcar entregada una pendiente | En Entregas, Marcar entregada y confirmar | Pasa a Entregada, recién ahí baja el stock y sale de las pendientes | Navegador |
| VEN-2.4 | Crítica | Vendedor | Marcar entregada dos veces | Repetir la acción sobre una entrega ya entregada | Se rechaza: hay un solo movimiento y el stock bajó una sola vez | Feature |
| VEN-2.5 | Crítica | Vendedor | Entregar más de lo vendido | Registrar una entrega por más de lo pendiente | Se rechaza y no se crea la entrega | Feature |
| VEN-2.6 | Crítica | Vendedor | Venta con stock insuficiente | Vender 50 de un artículo con 10 | Avisa que falta stock y no queda nada: ni venta, ni entregas, ni movimientos | Navegador |
| VEN-2.7 | Crítica | Vendedor | Salida que dejaría el stock negativo | Registrar una salida mayor al stock | Se rechaza y no se registra el movimiento | Feature |
| VEN-2.8 | Alta | Vendedor | Entregar una parte de la venta | En una venta de 3 pendientes, entregar 2 | Baja 2 del stock y queda 1 por entregar | Feature |
| VEN-2.9 | Media | Vendedor | Cancelar, eliminar o cambiar de almacén una entrega pendiente | Desde Entregas, usar cada acción sobre una pendiente | El stock no cambia | Feature |
| VEN-2.10 | Crítica | Vendedor | Marcar entregada una pendiente que ya salió en parte | En una venta de 3 con 2 ya entregadas, marcar entregada una pendiente de 3 | Se rechaza, dice cuánto falta y el stock no cambia: nunca sale más de lo vendido | Feature |
| VEN-2.11 | Crítica | Vendedor | Revertir una entrega hecha | En una venta de 3 con 2 entregadas, revertir esa entrega desde la venta | Vuelven 2 al stock y quedan 3 por entregar | Feature |
| VEN-2.12 | Alta | Vendedor | Confirmar una pendiente que cambió mientras tanto | Abrir una pendiente de 3, registrar otra entrega de 2 y confirmar la primera | Se rechaza, avisa que ahora es de 1 y el stock no cambia | Feature |
| VEN-2.13 | Crítica | Vendedor | Ver las entregas | Abrir Entregas con ventas propias, de otro vendedor, de otro punto de venta y de la tienda online | Ve solo las de sus ventas, de su punto de venta. El administrador las ve todas | Feature |
| VEN-2.14 | Crítica | Vendedor | Operar una entrega de una venta ajena | Registrar, marcar entregada, cancelar, eliminar o cambiar de almacén una entrega de otro vendedor | Se rechaza y no cambian ni la entrega ni el stock. El administrador sí puede | Feature |

## 3. Cancelación

**Rutas:** `sales.cancel`

| Código | Prioridad | Quién | Caso | Pasos | Resultado esperado | Prueba |
|---|---|---|---|---|---|---|
| VEN-3.1 | Crítica | Vendedor | Cancelar una venta con la entrega hecha | Desde la lista, Cancelar venta y confirmar | Queda Cancelada, vuelve el stock y queda el movimiento de devolución | Navegador |
| VEN-3.2 | Crítica | Vendedor | Cancelar una venta con la entrega pendiente | Cancelar una venta sin entregar | La entrega pasa a Cancelada y el stock no cambia | Feature |
| VEN-3.3 | Crítica | Vendedor | Cancelar una venta con pagos | Cancelar una venta cobrada, con otra venta cobrada del mismo cliente | El crédito sube exactamente lo cobrado en esa venta y los pagos quedan como histórico | Feature |
| VEN-3.4 | Alta | Vendedor | Cancelar una venta sin pagos | Cancelar una venta sin cobrar | El crédito del cliente no cambia | Feature |
| VEN-3.5 | Crítica | Vendedor | Cancelar dos veces | Cancelar de nuevo una venta cancelada que tenía pagos | Se rechaza y no acredita otra vez | Feature |
| VEN-3.6 | Crítica | Vendedor | Pagar una venta cancelada | Abrir Registrar pago o enviar el pago | Redirige con un error y no se crea el pago | Feature |
| VEN-3.7 | Alta | Vendedor | Editar una venta cancelada | Abrir Editar o enviar el cambio | Redirige a la lista con un error y la venta no cambia | Feature |
| VEN-3.8 | Crítica | Vendedor | Entregar una venta cancelada | Registrar una entrega o marcarla entregada | No se crea la entrega ni se mueve el stock | Feature |
| VEN-3.9 | Crítica | Vendedor | Eliminar un pago de una venta cancelada | Eliminar uno de sus pagos | El pago sigue vigente | Feature |
| VEN-3.10 | Crítica | Vendedor | Cancelar una venta autorizada en ARCA | Cancelar una venta con CAE | Se rechaza: no se cancela un comprobante autorizado | Feature |
| VEN-3.11 | Alta | Vendedor | El registro no se borra | Volver a la lista después de cancelar | La venta sigue en la lista, como Cancelada | Feature |

**3.5** solo es concluyente con una venta **que tenga pagos**: si el control no
existiera, el crédito se duplicaría. Con una venta sin pagos el caso pasa igual
y no prueba nada.

## 4. Consistencia entre pantallas

Con **una venta cancelada que tuvo pagos** y **otra vigente con saldo**, todas
las pantallas tienen que decir lo mismo. Las rutas están en los módulos de cada
pantalla.

| Código | Prioridad | Quién | Caso | Pasos | Resultado esperado | Prueba |
|---|---|---|---|---|---|---|
| VEN-4.1 | Alta | Vendedor | Detalle de una venta cancelada | Abrir el detalle | No muestra saldo a cobrar y aclara lo acreditado | Navegador |
| VEN-4.2 | Crítica | Administrador | Estado de cuenta: tarjetas | Abrir el estado de cuenta del cliente | Total de ventas y saldo excluyen la cancelada; el crédito muestra lo acreditado | Navegador |
| VEN-4.3 | Crítica | Administrador | Estado de cuenta: movimientos | Recorrer los movimientos | Débito por venta, crédito por pago y anulación que compensa; el saldo de la última fila es igual al de la tarjeta | Navegador |
| VEN-4.4 | Media | Administrador | PDF del estado de cuenta | Descargar el PDF | Mismos importes que la pantalla | Feature |
| VEN-4.5 | Media | Administrador | Excel del estado de cuenta | Descargar el Excel | Mismos importes que la pantalla | Feature |
| VEN-4.6 | Alta | Cliente | Portal del cliente | Entrar como cliente | Lista sus compras con el estado real; la cancelada figura como Cancelada | Navegador |
| VEN-4.6b | Media | Vendedor | Inicio del vendedor que también es cliente | Entrar con un vendedor cuyo email es el de un cliente | El resumen excluye las canceladas y muestra el crédito | Feature |
| VEN-4.7 | Alta | Administrador | Dashboard | Abrir el dashboard | Total de ventas, tendencia, ranking de vendedores y de productos excluyen la cancelada | Navegador |
| VEN-4.8 | Alta | Administrador | Dashboard: saldo de impagas | Abrir el dashboard | Suma solo las ventas Pendientes y Parciales | Navegador |
| VEN-4.9 | Alta | Administrador | Lista de ventas | Mirar la fila de una venta cancelada | No ofrece editar, pagar, entregar, ARCA ni cancelar | Navegador |

**4.3** es el chequeo más barato para detectar cualquier desvío: si el acumulado
no cierra con la tarjeta, algo quedó fuera del criterio.

## 5. Numeración e identificación

**Rutas:** `puntos-venta.set-active`

| Código | Prioridad | Quién | Caso | Pasos | Resultado esperado | Prueba |
|---|---|---|---|---|---|---|
| VEN-5.1 | Crítica | Vendedor | Dos ventas seguidas | Registrar dos ventas | Números correlativos y el contador del punto de venta avanza | Feature |
| VEN-5.2 | Crítica | Vendedor | Cliente Responsable Inscripto o Monotributo | Venderle | Letra A | Unit |
| VEN-5.3 | Crítica | Vendedor | Cliente Consumidor Final o Exento | Venderle | Letra B | Unit |
| VEN-5.4 | Crítica | Vendedor | Cliente sin condición de IVA | Venderle | Letra B | Unit |
| VEN-5.5 | Alta | Vendedor | Identificación en pantalla | Mirar la venta en la lista | Muestra el comprobante completo (`B 0001-00000001`), nunca `#N` | Navegador |
| VEN-5.6 | Alta | Vendedor | Diálogo de cancelación | Tocar Cancelar venta | Nombra comprobante, cliente e importe, y avisa que no se puede deshacer | Navegador |
| VEN-5.7 | Alta | Administrador | Vender desde otro punto de venta | Elegir otro punto de venta como activo y vender | Numera con el contador de ese punto de venta | Feature |

**5.5 y 5.6** existen porque el `#N` solo se confunde con el id de la URL, y eso
ya provocó cancelar la factura equivocada.

## 6. Concurrencia

Necesitan conexiones paralelas reales: un test de un solo proceso no los puede
probar. Hoy están cubiertos por diseño (`lockForUpdate` y relectura del saldo
después del bloqueo), pero **sin ninguna verificación**.

| Código | Prioridad | Quién | Caso | Pasos | Resultado esperado | Prueba |
|---|---|---|---|---|---|---|
| VEN-6.1 | Crítica | Vendedor | Doble envío del pago | Enviar dos veces el formulario de pago | Un solo pago; nunca sobrepago | Feature |
| VEN-6.2 | Crítica | Vendedor | Dos pagos a la vez que juntos superan el saldo | Enviar los dos al mismo tiempo | El segundo se rechaza | Feature |
| VEN-6.3 | Crítica | Vendedor | Doble envío de una entrega | Enviar dos veces Registrar entrega | Descuenta una sola vez | Feature |
| VEN-6.4 | Crítica | Vendedor | Dos ventas a la vez del último artículo | Vender la última unidad desde dos cajas | Solo una prospera | Feature |
| VEN-6.5 | Crítica | Vendedor | Dos ventas a la vez en el mismo punto de venta | Vender desde dos cajas | Números distintos, sin duplicados | Feature |

## 7. En el mostrador

**Rutas:** `scanner.*`

| Código | Prioridad | Quién | Caso | Pasos | Resultado esperado | Prueba |
|---|---|---|---|---|---|---|
| VEN-7.1 | Alta | Vendedor | Sumar artículos con el lector de códigos | Escanear el código de barras de un artículo | El código exacto agrega el artículo sin elegirlo de la lista | Navegador |
| VEN-7.2 | Alta | Vendedor | Vender desde el celular | El mismo recorrido de 1.1, en una pantalla de celular | La venta queda Pagada | Navegador |
| VEN-7.3 | Alta | Vendedor | Artículo sin precio en la lista elegida | Elegir una lista donde el artículo no tiene precio y buscarlo | La ficha dice «Sin precio en esta lista» y no se puede agregar | Navegador |
| VEN-7.4 | Alta | Vendedor | Cambiar de lista con un artículo que no tiene precio en la nueva | Cargar un artículo y cambiar a una lista donde no tiene precio | El renglón avisa «Sin precio en esta lista» y no deja continuar hasta quitarlo o cambiar de lista | Navegador |
| VEN-7.5 | Alta | Vendedor | El servidor rechaza la venta | Confirmar una venta con un precio por debajo del costo | El diálogo se cierra y el error se ve en el comprobante; no se crea la venta | Navegador |

## 8. Ventas de otro vendedor

**Rutas:** `sales.index`, `sales.show`, `sales.edit`, `sales.update`, `sales.cancel`, `sales.pdf`, `sales.receipt`, `payments.create`, `payments.store`, `payments.destroy`, `afip.authorize`, `customers.show`

| Código | Prioridad | Quién | Caso | Pasos | Resultado esperado | Prueba |
|---|---|---|---|---|---|---|
| VEN-8.1 | Crítica | Vendedor | Ver la lista de ventas | Abrir Ventas con ventas propias, de otro vendedor y de otro punto de venta | Ve solo las suyas, de su punto de venta o convertidas de un presupuesto. El administrador las ve todas | Feature |
| VEN-8.2 | Crítica | Vendedor | Operar una venta ajena | Abrir, editar, cobrar, eliminar un pago, cancelar, autorizar en ARCA, bajar el PDF o bajar el recibo de una venta de otro vendedor | Se rechaza y no cambian la venta, los pagos ni el stock. El administrador sí puede | Feature |
| VEN-8.3 | Media | Vendedor | Ver la cuenta de un cliente que le compró a otro | Abrir la ficha del cliente | La cuenta suma todas las ventas, pero solo las propias tienen enlace | Feature |

## 9. Recibo de la venta

**Rutas:** `sales.receipt`

Comprobante **no fiscal** de lo que se llevó el cliente: datos de la empresa,
artículos, totales y pagos. Es independiente de la factura de ARCA (`sales.pdf`,
casos `ARC-04`): se puede pedir con o sin CAE y no la reemplaza.

| Código | Prioridad | Quién | Caso | Pasos | Resultado esperado | Prueba |
|---|---|---|---|---|---|---|
| VEN-9.1 | Alta | Vendedor | Bajar el recibo | Abrir el recibo de una venta vigente | Responde un PDF (A4) que se muestra en el navegador | Feature |
| VEN-9.2 | Alta | Vendedor | Datos de la empresa | Abrir el recibo | Trae nombre de fantasía o razón social, CUIT, condición IVA, domicilio, teléfono y email cargados en Empresa | Feature |
| VEN-9.3 | Alta | Vendedor | Logo | Abrir el recibo con logo cargado y sin logo | Con logo lo muestra; sin logo (o con el archivo faltante) genera igual, sin error | Feature |
| VEN-9.4 | Crítica | Vendedor | Pagos y saldo | Abrir el recibo de una venta con dos pagos | Lista cada pago (fecha, medio, importe), y *Pagado* y *Saldo* son los del detalle de la venta, nunca `$NaN` | Feature |
| VEN-9.5 | Alta | Vendedor | Venta saldada y venta sin pagos | Abrir el recibo de una venta Pagada y de una sin pagos | La saldada lleva el sello PAGADA y saldo $0; la sin pagos omite la sección de pagos y su saldo es el total | Feature |
| VEN-9.6 | Alta | Vendedor | Pago eliminado | Eliminar un pago y abrir el recibo | El pago eliminado no aparece y el saldo lo refleja | Feature |
| VEN-9.7 | Alta | Vendedor | Total con recargo o descuento | Abrir el recibo de una venta con recargo y descuento | Muestra subtotal, recargo, descuento y un total igual al de la venta | Feature |
| VEN-9.8 | Alta | Vendedor | Venta sin autorizar en ARCA | Abrir el recibo de una venta sin CAE | Se genera, dice "Documento no válido como factura" y no muestra datos de factura | Feature |
| VEN-9.9 | Alta | Vendedor | Venta ya autorizada | Abrir el recibo de una venta con CAE | Se genera con el número vigente y cita "Factura electrónica N° … · CAE …"; la factura fiscal (`sales.pdf`) sigue siendo otro PDF y no cambia | Feature |
| VEN-9.10 | Crítica | Vendedor | Venta cancelada | Abrir el recibo de una venta cancelada | Se rechaza con un error y no genera PDF | Feature |
| VEN-9.11 | Crítica | Cliente | Sin permiso | Un usuario con rol cliente pide el recibo de una venta | Responde 403 | Feature |
| VEN-9.12 | Media | Vendedor | Cliente sin CUIT ni domicilio | Abrir el recibo de una venta a Consumidor Final sin esos datos | Se genera sin errores y sin dejar campos vacíos con etiqueta | Feature |
| VEN-9.13 | Media | Vendedor | Venta con muchos artículos | Abrir el recibo de una venta con 40 líneas | Se genera sin cortar filas y el último artículo aparece | Feature |
| VEN-9.14 | Alta | Vendedor | Botón Recibo | Mirar el detalle y la lista de una venta vigente y de una cancelada | La vigente ofrece Recibo en ambas pantallas; la cancelada no | Navegador |

**9.4** repite la regla 1: el saldo del recibo sale de `total_paid` y
`pending_balance`, igual que el detalle. Probar siempre con dos pagos.

**El recibo muestra los pagos al momento de pedirlo.** Un PDF ya descargado no se
actualiza si después se registra otro pago: por eso lleva la fecha y hora de
emisión.

---

## Presupuestos

**Rutas:** `quotes.*`

| Código | Prioridad | Quién | Caso | Pasos | Resultado esperado | Prueba |
|---|---|---|---|---|---|---|
| PRE-1.1 | Alta | Vendedor | Crear un presupuesto | Elegir cliente y artículo y guardar | Aparece en la lista con su total y el stock no cambia | Navegador |
| PRE-1.2 | Alta | Vendedor | Convertir un presupuesto en venta | Desde la lista, Convertir a venta y aceptar | Crea la venta pendiente de pago, con los mismos artículos e importes | Navegador |
| PRE-1.3 | Media | Vendedor | Ver y eliminar un presupuesto | Abrir el detalle y eliminar desde la lista | El detalle muestra cliente, líneas y total; al eliminarlo desaparece de la lista sin tocar el stock ni crear ventas. Para corregirlo se edita (`PRE-1.10`) | Feature |
| PRE-1.4 | Crítica | Vendedor | Ver la lista de presupuestos | Abrir Presupuestos con presupuestos propios y de otro vendedor | Ve solo los suyos. El administrador los ve todos | Feature |
| PRE-1.5 | Crítica | Vendedor | Operar el presupuesto de otro vendedor | Abrir, eliminar o convertir en venta el presupuesto de otro vendedor | Se rechaza: el presupuesto sigue y no se crea ninguna venta. El administrador sí puede | Feature |
| PRE-1.6 | Crítica | Vendedor | Convertir dos veces el mismo presupuesto | Convertir un presupuesto y volver a convertirlo | Se crea una sola venta; el segundo intento se rechaza con un aviso y la deuda del cliente no se duplica. En la lista el presupuesto queda marcado como convertido | Feature |
| PRE-1.7 | Crítica | Vendedor | Numeración y datos de la venta convertida | Convertir un presupuesto | La venta toma el número siguiente del contador de su punto de venta y letra, lleva punto de venta y almacén, y deja las entregas pendientes de los artículos | Feature |
| PRE-1.8 | Alta | Vendedor | Convertir un presupuesto con un precio por debajo del costo | Convertir un presupuesto cuyo precio es menor al costo del artículo | Se rechaza con el mismo aviso que una venta común; no se crea la venta y el presupuesto sigue sin convertir | Feature |
| PRE-1.9 | Alta | Vendedor | Numeración de los presupuestos | Crear varios presupuestos, eliminar el último y crear otro, y crear uno desde un punto de venta distinto | Cada presupuesto toma el número siguiente sin repetir, ni siquiera el de uno eliminado; lleva el punto de venta del vendedor (el principal si no tiene) | Feature |
| PRE-1.10 | Alta | Vendedor | Editar un presupuesto | Abrir Editar en un presupuesto sin convertir, cambiar cliente, artículos o cantidades y guardar | Se actualizan cliente, líneas y total, y el presupuesto conserva su número. Un presupuesto ya convertido en venta no se edita, ni el de otro vendedor (el administrador sí); no toca stock ni crea ventas | Feature |
| PRE-1.11 | Media | Vendedor | Editar un presupuesto desde la lista | En la lista, Editar, cambiar la cantidad y guardar | Vuelve a la lista con el total actualizado y el stock sin cambios | Navegador |

---

## Fuera de alcance

Facturación ARCA (en [arca.md](arca.md)), tienda y pago con MercadoPago (en
[tienda.md](tienda.md)).

Dos huecos conocidos, que no son errores de este circuito pero conviene tener a
la vista:

- **El crédito a favor es informativo.** Queda registrado en el cliente y se
  muestra en el estado de cuenta, pero no se descuenta solo en una venta futura.
- **El cliente no ve su saldo.** El portal lista las compras con su estado, pero
  no muestra saldo pendiente ni crédito a favor: para conocerlos hay que pedirle
  el estado de cuenta al administrador.
