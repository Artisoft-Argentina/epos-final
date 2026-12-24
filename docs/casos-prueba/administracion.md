# Administración

| Código | Prioridad | Quién | Flujo | Qué tiene que pasar | Rutas | Prueba |
|---|---|---|---|---|---|---|
| ADM-01 | Crítica | Superadministrador | Crear un usuario | Queda con su rol y, si es vendedor, con su punto de venta | users.index, users.create, users.store | Navegador |
| ADM-02 | Alta | Superadministrador | Abrir cada pantalla del menú | Todas cargan sin errores | admin.dashboard, telegram, chat.index | Navegador |
| ADM-03 | Crítica | Superadministrador | Cambiar el rol o eliminar un usuario | Pierde el acceso que tenía | users.show, users.edit, users.update, users.destroy | Feature |
| ADM-04 | Crítica | Superadministrador | Administrar los permisos de un rol | El cambio se aplica a quienes tienen ese rol | roles.* | Feature |
| ADM-05 | Alta | Superadministrador | Configurar la empresa | Los datos aparecen en las facturas y el formulario no puede cambiar las claves de MercadoPago | empresa.* | Feature |
| ADM-06 | Alta | Administrador | Administrar puntos de venta | Cada uno tiene su numeración y su almacén. Siempre hay uno predeterminado y activo, y no se elimina uno con ventas, vendedores o el de la tienda | puntos-venta.* | Feature |
| ADM-07 | Alta | Administrador | Ver y exportar el panel | Los totales excluyen las ventas canceladas y coinciden con el Excel | admin.dashboard, dashboard.export | Feature |
| ADM-08 | Alta | Administrador | Configurar MercadoPago | Guarda las claves y no vuelve a mostrar el token completo | mercadopago.* | Feature |
| ADM-09 | Media | Superadministrador | Ver la actividad | Dice quién cambió qué y cuándo, primero lo más reciente, y solo la ven administradores | activity-log.index | Feature |
| ADM-10 | Media | Vendedor | Preguntarle al asistente | Reenvía la charla al asistente y muestra su respuesta; si el asistente no responde, lo avisa | chat.send | Feature |
| ADM-11 | Media | Vendedor | Vincular Telegram | Con el código correcto queda vinculado; uno inválido o ya usado se rechaza y los intentos están limitados | telegram.verify | Feature |
| ADM-12 | Crítica | Administrador | Manejar el rol superadmin | Un administrador no puede crear ni editar un usuario con ese rol, ni editar o eliminar a un superadministrador. Un superadministrador sí | users.store, users.update, users.destroy | Feature |
| ADM-13 | Crítica | Administrador | Dar permisos a un rol | Solo se pueden dar los permisos que uno tiene, también al editar el propio rol. El superadministrador puede dar todos | roles.store, roles.update | Feature |
| ADM-14 | Crítica | Administrador | Eliminar un usuario | Nadie se elimina a sí mismo (se rechaza con un aviso y el usuario sigue); a otro usuario sí se lo puede eliminar | users.destroy | Feature |
| ADM-15 | Crítica | Superadministrador | Cambiar el propio rol | Se rechaza con un aviso: nadie se quita el acceso. A otro superadministrador sí se le puede cambiar | users.update | Feature |
| ADM-16 | Crítica | Administrador | Renombrar o eliminar un rol | `superadmin`, `admin`, `vendedor` y `cliente` no se renombran ni se eliminan, ni un rol con usuarios. Un rol propio sin usuarios sí | roles.update, roles.destroy | Feature |
| ADM-17 | Crítica | Administrador | Cambiar la contraseña de otro usuario al editarlo | La clave nueva (8 o más caracteres, repetida igual) reemplaza a la anterior y el usuario entra con ella; dejarla vacía no la cambia; una corta o mal repetida se rechaza y no cambia nada | users.update | Feature |
| ADM-18 | Crítica | Administrador | Cambiar la contraseña donde no corresponde | No se cambia la propia desde acá (para eso está pedir la actual en Configuración) ni la de un superadministrador siendo administrador; la sesión recordada del usuario se invalida | users.update | Feature |
| ADM-19 | Media | Administrador | Cambiar la contraseña de un usuario desde su ficha de edición | Escribe la clave nueva dos veces, guarda y el usuario puede entrar con ella | users.edit, users.update | Navegador |
| ADM-20 | Alta | Administrador | Modificar clientes, artículos, proveedores, puntos de venta, almacenes, listas de precios y la empresa | Queda un registro con quién lo hizo, el módulo y los campos que cambiaron con su valor anterior y el nuevo; si no cambia nada, no queda registro | activity-log.index | Feature |
| ADM-21 | Crítica | Administrador | Crear o editar usuarios y cambiar su rol o contraseña | Queda registrado el cambio de nombre, email, punto de venta y rol (antes y después) y que se cambió la contraseña, **sin** la contraseña ni el token de sesión en ningún registro | users.store, users.update | Feature |
| ADM-22 | Alta | Administrador | Cambiar los permisos de un rol, crearlo, renombrarlo o eliminarlo | Queda registrado qué permisos se agregaron y cuáles se quitaron | roles.store, roles.update, roles.destroy | Feature |
| ADM-23 | Crítica | Administrador | Guardar los datos de la empresa o las claves de MercadoPago | Se registra qué datos de la empresa cambiaron; de las claves solo que se cambiaron, nunca su valor | empresa.store, mercadopago.update | Feature |
| ADM-24 | Media | Administrador | Unir dos clientes duplicados | Queda registrado qué cliente se unió a cuál y cuántas ventas y presupuestos pasaron | customers.merge | Feature |
| ADM-25 | Media | Administrador | Ver el registro y filtrarlo por módulo o usuario | Cada fila dice el módulo, qué hizo en castellano y sobre qué entidad (con su nombre) y muestra los cambios; el filtro deja solo lo pedido | activity-log.index | Feature |
| ADM-26 | Media | Administrador | Editar un cliente y ver el cambio en el registro | El cambio aparece primero, con el campo, el valor anterior y el nuevo | customers.update, activity-log.index | Navegador |
| ADM-27 | Alta | Vendedor | Ver su inicio | Muestra lo que vendió este mes (total y cantidad, sin las canceladas), lo que le falta cobrar y sus entregas pendientes; solo de sus ventas, no las de otro vendedor | user.dashboard | Feature |
| ADM-28 | Media | Vendedor | Ver sus últimas ventas en el inicio | Lista sus 5 últimas ventas, la cancelada marcada como tal, sin ventas de otros vendedores | user.dashboard | Feature |
| ADM-29 | Media | Vendedor | Entrar a su inicio sin ser cliente | Ve sus ventas y no aparece el aviso de cliente vinculado ni el bloque de compras | user.dashboard | Navegador |
| ADM-30 | Crítica | Administrador | Generar el pedido de certificado de ARCA | Queda registrado quién lo pidió, el ambiente y el alias, **sin** la clave ni el contenido del pedido | afip.csr.store | Feature |
| ADM-31 | Crítica | Administrador | Instalar el certificado de ARCA, con el asistente o cargando certificado y clave a mano | Queda registrado quién lo instaló, cómo (asistente o a mano), el alias y el vencimiento, **sin** el certificado ni la clave; si se rechaza no queda registro | afip.certificate.store, afip.upload | Feature |
