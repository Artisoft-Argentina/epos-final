# Acceso y permisos

Cómo se entra al sistema, qué ve cada rol y cómo se controlan los permisos. La administración de usuarios y
roles está en [administracion.md](administracion.md).

> **Qué se verifica y cómo:** los casos están en [../casos-prueba/acceso.md](../casos-prueba/acceso.md)
> (`ACC-*`). Los flujos de autenticación estándar se cubren en `tests/Feature/Auth/`.

## Roles

| Rol | Es | Entra a | Qué ve |
|---|---|---|---|
| `superadmin` | Dueño o responsable del deploy | `admin.dashboard` | **Todo**, sin pasar por permisos (`Gate::before`) |
| `admin` | Administrador de la empresa | `admin.dashboard` | Todos los módulos de la empresa, incluidos usuarios, roles, datos de la empresa y registro de actividad (según `config/custom/permissions.php`) |
| `vendedor` | Usuario del mostrador | `user.dashboard` | Ventas, presupuestos, clientes, pagos y entregas; **solo sus ventas, de su punto de venta**; chat |
| `cliente` | Comprador de la tienda online | `client.dashboard` | Su portal: compras y perfil |

El rol "principal" de un usuario es el que decide a dónde va y qué restricciones lleva (`isVendedor()`,
`isAdmin()`).

## Permisos

EPOS usa permisos granulares de **Spatie Permission**:

- Cada ruta lleva un middleware `can:<permiso>` (por ejemplo, `can:ventas.index`). Sin el permiso, responde
  **403** y no muestra datos (`ACC-03`).
- Los permisos de cada rol están definidos en `config/custom/permissions.php`; el comando
  `php artisan app:create-roles-and-permissions` crea los roles y permisos y **los sincroniza** con ese archivo.
  Los permisos se pueden editar también desde la pantalla de roles ([administracion.md](administracion.md)),
  pero **volver a correr el comando pisa esos cambios**.
- **Los permisos nuevos se nombran en español**, aunque la ruta esté en inglés (ver
  [convenciones](../desarrollo/convenciones.md#permisos-se-quedan-en-español-a-propósito)).
- El `superadmin` no depende de la lista: `Gate::before` le concede cualquier habilidad.

## Flujo 1: Iniciar sesión

`POST /login` (`ACC-01`, `ACC-02`):

1. Valida email y contraseña con límite de intentos (`RateLimiter`); una contraseña incorrecta muestra el
   motivo y no entra.
2. Regenera la sesión y **fusiona el carrito** de la sesión con el del usuario ([ecommerce.md](ecommerce.md),
   `TIE-04`).
3. Redirige a `dashboard`, que reparte según el rol:

```mermaid
flowchart LR
    L[dashboard] --> C{Rol}
    C -->|cliente| CD[client.dashboard]
    C -->|admin o superadmin| AD[admin.dashboard]
    C -->|vendedor u otro| UD[user.dashboard]
```

Si el usuario venía de una pantalla protegida (por ejemplo, el checkout), vuelve a ella (`intended`).

## Flujo 2: Registrarse en la tienda

`POST /register` (`ACC-04`):

1. Valida nombre, email único en minúsculas y contraseña confirmada.
2. Crea el usuario con el rol **`cliente`**.
3. **Vincula la cuenta con un cliente** (`customers.user_id`): usa el del local que tenga ese email y todavía
   no tenga usuario, o crea uno nuevo ("Consumidor Final"). Así el portal y "Mis compras" encuentran sus ventas ([clientes.md](clientes.md)).
4. Manda el email de confirmación. Si el correo falla, la cuenta queda creada y puede pedirlo de nuevo.
5. Inicia sesión.

Mientras no confirme el email, las pantallas con middleware `verified` (portal, "Mis compras", todo el
panel) no están disponibles (`ACC-04`). Los usuarios que crea un administrador nacen **ya verificados**.

## Flujo 3: Recuperar y cambiar la contraseña

- **Recuperar** (`ACC-05`): pide el email, llega un enlace firmado y la clave nueva permite entrar. Los pedidos
  de verificación y de reenvío tienen límite (6 por minuto).
- **Cambiar** (`ACC-07`, `settings/password`): pide la contraseña actual; con una incorrecta no la cambia.
- **Confirmar contraseña** (`confirm-password`): para acciones sensibles.

## Flujo 4: Perfil, apariencia y cierre de sesión

- **Perfil** (`ACC-08`, `settings/profile`): nombre y email. Si **cambia el email**, se pierde la verificación y
  hay que confirmarlo de nuevo. Un cliente puede eliminar su propia cuenta pidiendo la contraseña; un empleado (admin o vendedor) no: se lo elimina un administrador desde Usuarios (`ACC-08`).
- **Apariencia**: claro, oscuro o del sistema.
- **Cerrar sesión** (`ACC-06`): invalida la sesión y vuelve a la tienda; las pantallas internas piden iniciar
  sesión otra vez.

## Reglas

1. Toda pantalla interna exige sesión y un permiso `can:`.
2. Un usuario ve solo lo que su rol permite; el vendedor, además, solo sus ventas y su punto de venta.
3. Un usuario nuevo del sistema por registro es siempre `cliente`; los demás roles los asigna un administrador.

## Gaps conocidos

| Qué | Detalle |
|---|---|
| **El vínculo se crea al registrarse** | Un cliente cargado por un administrador queda ligado a quien se registre con su email, sin esperar a que lo verifique (las pantallas del portal sí exigen verificación) |
| **El vendedor no tiene Telegram ni asistente de compras** | Sus permisos no los incluyen. Ver [ia-y-telegram.md](ia-y-telegram.md) |
| **Restablecer permisos pisa los cambios hechos en pantalla** | Correr `app:create-roles-and-permissions` vuelve a dejar solo lo de `config/custom/permissions.php` |
| **Algunos nombres de rutas de permisos siguen en español** | Quedan por la migración pendiente |
