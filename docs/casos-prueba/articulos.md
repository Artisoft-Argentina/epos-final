# Artículos y precios

| Código | Prioridad | Quién | Flujo | Qué tiene que pasar | Rutas | Prueba |
|---|---|---|---|---|---|---|
| ART-01 | Alta | Administrador | Dar de alta un artículo | Aparece en la lista y su precio sale del costo más el porcentaje de la lista | products.index, products.create, products.store | Navegador |
| ART-02 | Alta | Administrador | Crear una lista de precios | Calcula el precio de todos los artículos con su porcentaje | price-lists.index, price-lists.store | Navegador |
| ART-03 | Crítica | Administrador | Cambiar el costo de un artículo | Recalcula los precios automáticos y respeta los manuales | products.edit, products.update, products.show | Feature |
| ART-04 | Alta | Administrador | Fijar un precio a mano | Se usa en la venta y queda marcado como manual | price-lists.show, price-lists.override-price | Feature |
| ART-05 | Alta | Administrador | Recalcular o editar una lista | Cambia solo los precios automáticos, salvo que se pida lo contrario | price-lists.recalculate, price-lists.update | Feature |
| ART-06 | Media | Administrador | Eliminar una lista de precios | No permite eliminar la del mostrador ni la de la tienda | price-lists.destroy | Feature |
| ART-07 | Media | Administrador | Cargar y ordenar las imágenes | La primera es la principal, hay hasta 5 por artículo y la tienda muestra primero la principal | products.images.* | Feature |
| ART-08 | Alta | Administrador | Desactivar o eliminar un artículo | Deja de venderse y las ventas anteriores no cambian | products.toggle-active, products.destroy | Feature |
| ART-09 | Media | Administrador | Imprimir etiquetas con código | El código impreso (EAN o SKU) encuentra el artículo en el lector | products.barcode, products.qr, products.codes, products.print-labels, scanner.buscar | Feature |
| ART-10 | Media | Administrador | Administrar categorías y marcas | Se pueden crear, editar y desactivar; no se elimina una con artículos | categories.*, brands.* | Feature |
| ART-11 | Alta | Administrador | Ver el stock de un artículo repartido en varios almacenes | La lista, el detalle y los indicadores de stock bajo y sin stock suman todos los almacenes | products.index, products.show | Feature |
| ART-12 | Alta | Administrador | Reactivar un artículo que quedó sin precio en una lista creada mientras estaba desactivado | Al reactivarlo, con el botón o desde la edición, recibe su precio en esa lista; los precios que ya tenía no cambian | products.toggle-active, products.update, price-lists.store | Feature |
