# Compras

| Código | Prioridad | Quién | Flujo | Qué tiene que pasar | Rutas |
|---|---|---|---|---|---|
| COM-01 | Alta | Administrador | Cargar una orden de compra | Aparece en la lista con su total y el stock no cambia | orders.index, orders.create, orders.store, orders.products |
| COM-02 | Crítica | Administrador | Ingresar una orden al stock | Suma cada artículo una sola vez | orders.show, orders.convert-inventory |
| COM-03 | Media | Administrador | Editar o eliminar una orden | El stock ya ingresado no cambia sin aviso | orders.edit, orders.update, orders.destroy |
| COM-04 | Media | Administrador | Administrar proveedores | Se pueden crear, editar y eliminar | suppliers.* |
| COM-05 | Alta | Administrador | Ingresar mercadería desde el PDF de una factura | Muestra lo que leyó, permite corregirlo y recién al confirmar suma el stock | asistente-compras.* |
