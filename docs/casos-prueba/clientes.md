# Clientes

| Código | Prioridad | Quién | Flujo | Qué tiene que pasar | Rutas | Prueba |
|---|---|---|---|---|---|---|
| CLI-01 | Alta | Vendedor | Dar de alta un cliente | Aparece en la lista y se lo puede elegir en una venta | customers.index, customers.create, customers.store | Navegador |
| CLI-02 | Crítica | Vendedor | Ver el estado de cuenta | El saldo es lo vendido menos lo cobrado, sin las ventas canceladas | customers.show | Navegador |
| CLI-03 | Alta | Vendedor | Dar de alta un cliente con datos incompletos | Marca qué falta y no lo guarda | customers.store | Feature |
| CLI-04 | Alta | Vendedor | Editar un cliente | Las ventas siguientes usan los datos nuevos | customers.edit, customers.update | Feature |
| CLI-05 | Media | Vendedor | Desactivar y reactivar un cliente | No se lo puede elegir en una venta mientras está inactivo | customers.toggle-active | Feature |
| CLI-06 | Media | Vendedor | Exportar el estado de cuenta | El PDF y el Excel dicen lo mismo que la pantalla | customers.export-pdf, customers.export-excel | Feature |
| CLI-07 | Crítica | Cliente | Ver su cuenta | Ve solo sus compras, con el estado real de cada una | client.dashboard, user.purchases | Feature |
| CLI-08 | Media | Cliente | Editar sus datos | Los guarda sin cambiar los de otro cliente | client.profile, client.profile.update | Feature |
| CLI-09 | Alta | Vendedor | Dar de alta o editar un cliente con un DNI o CUIT que ya tiene otro | Guardar el formulario con el documento repetido | Marca el campo con "Ya hay un cliente con ese DNI/CUIT" y no guarda; el cliente puede guardarse sin cambiar el suyo | customers.store, customers.update | Feature |
