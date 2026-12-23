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
| CLI-09 | Alta | Vendedor | Dar de alta o editar un cliente con un DNI o CUIT que ya tiene otro | Marca el campo con "Ya hay un cliente con ese DNI/CUIT" y no guarda; un cliente puede guardarse sin cambiar su propio documento | customers.store, customers.update | Feature |
| CLI-10 | Crítica | Cliente | Cambiar el email de su usuario | El cliente sigue viendo sus compras: el vínculo no depende del email; y un usuario sin cliente vinculado no ve las compras de quien tiene su mismo email | user.purchases | Feature |
| CLI-11 | Alta | Cliente | Registrarse en la tienda y comprar | Se crea un cliente vinculado al usuario; si ya había uno del local con ese email, se vincula recién al verificar el email (sin duplicarlo ni sacárselo a otro usuario, y no si hay dos con ese email); el checkout cobra a nombre del cliente vinculado | register, verification.verify, checkout.payment | Feature |
| CLI-12 | Media | Administrador | Vincular los clientes existentes con sus usuarios | Se vincula solo lo que coincide sin ambigüedad: dos clientes con el mismo email, o uno ya vinculado, quedan sin tocar | user.purchases | Feature |
| CLI-13 | Alta | Administrador | Crear o editar un cliente con el email de un usuario de la tienda | Se vincula solo si el usuario tiene el email verificado y todavía no tiene cliente | customers.store, customers.update | Feature |
| CLI-14 | Alta | Administrador | Vincular o desvincular un cliente con un usuario a mano | Vincula por el email del usuario; rechaza usuario inexistente, usuario o cliente ya vinculados; el vendedor no puede | customers.link-user, customers.unlink-user | Feature |
| CLI-15 | Alta | Cliente | Ir al checkout o pagar sin tener el email verificado | Redirige a verificar el email antes de mostrar o cobrar nada | checkout.index, checkout.payment | Feature |
| CLI-16 | Alta | Vendedor | Cargar un cliente con una condición IVA inventada o mal escrita | Se rechaza: la condición define la letra de la factura y solo se aceptan las cuatro conocidas (y los códigos cortos ya guardados) | customers.store, customers.update | Feature |
| CLI-17 | Media | Administrador | Buscar al usuario de la tienda para vincularlo con un cliente | Busca por nombre o email parcial entre los usuarios de la tienda sin cliente; no ofrece al personal del local ni a los ya vinculados; el vendedor no puede | customers.search-users | Feature |
| CLI-18 | Media | Administrador | Vincular un cliente con su usuario de la tienda desde la ficha | Escribe parte del nombre, elige al usuario de la lista y queda vinculado | customers.show, customers.search-users, customers.link-user | Navegador |
| CLI-19 | Alta | Administrador | Unir un cliente duplicado con el que se conserva | Las ventas y presupuestos del duplicado pasan al que se conserva, su crédito se suma, completa los datos que le faltaban y el duplicado deja de aparecer; el saldo del que queda es la suma de los dos y las ventas canceladas siguen sin sumar | customers.merge | Feature |
| CLI-20 | Alta | Administrador | Unir clientes en casos que no corresponden | Se rechaza unir un cliente consigo mismo, uno inexistente o ya unido, y dos que ya tienen cada uno su usuario de la tienda; si solo el duplicado tiene usuario, lo hereda el que se conserva; el vendedor no puede | customers.merge | Feature |
| CLI-21 | Media | Administrador | Buscar el cliente duplicado | Busca por nombre, documento o email entre los demás clientes, sin ofrecer al mismo cliente; exige al menos 2 letras; el vendedor no puede | customers.search-duplicates | Feature |
| CLI-22 | Media | Administrador | Unir un cliente duplicado desde la ficha | Busca al duplicado, lo elige, confirma, y la ficha muestra las ventas de ambos | customers.show, customers.search-duplicates, customers.merge | Navegador |
