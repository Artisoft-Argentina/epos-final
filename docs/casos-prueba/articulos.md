# Artículos y precios

| Código | Prioridad | Quién | Flujo | Qué tiene que pasar | Rutas | Prueba |
|---|---|---|---|---|---|---|
| ART-01 | Alta | Administrador | Dar de alta un artículo | Aparece en la lista y su precio sale del costo más el porcentaje de la lista | products.index, products.create, products.store | Navegador |
| ART-02 | Alta | Administrador | Crear una lista de precios | Calcula el precio de todos los artículos con su porcentaje | price-lists.index, price-lists.store | Navegador |
| ART-03 | Crítica | Administrador | Cambiar el costo de un artículo | Recalcula los precios automáticos y respeta los manuales | products.edit, products.update, products.show | Feature |
| ART-04 | Alta | Administrador | Fijar un precio a mano | Se usa en la venta y queda marcado como manual | price-lists.show, price-lists.override-price | Navegador |
| ART-05 | Alta | Administrador | Recalcular o editar una lista | Cambia solo los precios automáticos, salvo que se pida lo contrario | price-lists.recalculate, price-lists.update | Navegador |
| ART-06 | Media | Administrador | Eliminar una lista de precios | No permite eliminar la del mostrador ni la de la tienda | price-lists.destroy | Navegador |
| ART-07 | Media | Administrador | Cargar y ordenar las imágenes | La principal es la que muestra la tienda | products.images.* | Navegador |
| ART-08 | Alta | Administrador | Desactivar o eliminar un artículo | Deja de venderse y las ventas anteriores no cambian | products.toggle-active, products.destroy | Navegador |
| ART-09 | Media | Administrador | Imprimir etiquetas con código | El código impreso encuentra el artículo en el lector | products.barcode, products.qr, products.codes, products.print-labels | Navegador |
| ART-10 | Media | Administrador | Administrar categorías y marcas | Se pueden crear, editar y desactivar | categories.*, brands.* | Navegador |
