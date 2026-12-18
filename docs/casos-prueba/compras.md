# Compras

| Código | Prioridad | Quién | Flujo | Qué tiene que pasar | Rutas | Prueba |
|---|---|---|---|---|---|---|
| COM-01 | Alta | Administrador | Cargar una orden de compra | Aparece en la lista con su total y el stock no cambia | orders.index, orders.create, orders.store, orders.products | Navegador |
| COM-02 | Crítica | Administrador | Ingresar una orden al stock | Suma cada artículo una sola vez | orders.show, orders.convert-inventory | Navegador |
| COM-03 | Alta | Administrador | Editar o eliminar una orden | Una orden sin ingresar se edita y se elimina; una ya ingresada se rechaza con un aviso y no cambia, porque su stock ya se sumó | orders.edit, orders.update, orders.destroy | Feature |
| COM-04 | Media | Administrador | Administrar proveedores | Se pueden crear, editar y eliminar | suppliers.* | Navegador |
| COM-05 | Alta | Administrador | Ingresar mercadería desde el PDF de una factura | Muestra lo que leyó, permite corregirlo y recién al confirmar suma el stock | asistente-compras.* | Navegador |
| COM-06 | Crítica | Administrador | Ingresar una orden al stock con un envío doble o un fallo | La orden suma el stock una sola vez aunque se envíe dos veces y, si algo falla a mitad de camino, no queda ningún artículo ingresado ni la orden marcada | orders.convert-inventory | Feature |
