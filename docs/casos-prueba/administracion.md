# Administración

| Código | Prioridad | Quién | Flujo | Qué tiene que pasar | Rutas |
|---|---|---|---|---|---|
| ADM-01 | Crítica | Superadministrador | Crear un usuario | Queda con su rol y, si es vendedor, con su punto de venta | users.index, users.create, users.store |
| ADM-02 | Alta | Superadministrador | Abrir cada pantalla del menú | Todas cargan sin errores | admin.dashboard, telegram, chat.index |
| ADM-03 | Crítica | Superadministrador | Cambiar el rol o eliminar un usuario | Pierde el acceso que tenía | users.show, users.edit, users.update, users.destroy |
| ADM-04 | Crítica | Superadministrador | Administrar los permisos de un rol | El cambio se aplica a quienes tienen ese rol | roles.* |
| ADM-05 | Alta | Superadministrador | Configurar la empresa | Los datos aparecen en las facturas | empresa.* |
| ADM-06 | Alta | Administrador | Administrar puntos de venta | Cada uno tiene su numeración y su almacén | puntos-venta.* |
| ADM-07 | Alta | Administrador | Ver y exportar el panel | Los totales excluyen las ventas canceladas y coinciden con el Excel | admin.dashboard, dashboard.export |
| ADM-08 | Alta | Administrador | Configurar MercadoPago | Guarda las claves y no vuelve a mostrar el token completo | mercadopago.* |
| ADM-09 | Media | Superadministrador | Ver la actividad | Dice quién cambió qué y cuándo | activity-log.index |
| ADM-10 | Media | Vendedor | Preguntarle al asistente | Responde con datos del sistema; si falta la clave de IA, lo avisa | chat.send |
| ADM-11 | Media | Vendedor | Vincular Telegram | Con el código correcto queda vinculado | telegram.verify |
