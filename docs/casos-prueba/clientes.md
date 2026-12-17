# Clientes

| Código | Prioridad | Quién | Flujo | Qué tiene que pasar | Rutas |
|---|---|---|---|---|---|
| CLI-01 | Alta | Vendedor | Dar de alta un cliente | Aparece en la lista y se lo puede elegir en una venta | customers.index, customers.create, customers.store |
| CLI-02 | Crítica | Vendedor | Ver el estado de cuenta | El saldo es lo vendido menos lo cobrado, sin las ventas canceladas | customers.show |
| CLI-03 | Alta | Vendedor | Dar de alta un cliente con datos incompletos | Marca qué falta y no lo guarda | customers.store |
| CLI-04 | Alta | Vendedor | Editar un cliente | Las ventas siguientes usan los datos nuevos | customers.edit, customers.update |
| CLI-05 | Media | Vendedor | Desactivar y reactivar un cliente | No se lo puede elegir en una venta mientras está inactivo | customers.toggle-active |
| CLI-06 | Media | Vendedor | Exportar el estado de cuenta | El PDF y el Excel dicen lo mismo que la pantalla | customers.export-pdf, customers.export-excel |
| CLI-07 | Crítica | Cliente | Ver su cuenta | Ve solo sus compras, con el estado real de cada una | client.dashboard, user.purchases |
| CLI-08 | Media | Cliente | Editar sus datos | Los guarda sin cambiar los de otro cliente | client.profile, client.profile.update |
