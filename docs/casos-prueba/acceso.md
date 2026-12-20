# Acceso

| Código | Prioridad | Quién | Flujo | Qué tiene que pasar | Rutas | Prueba |
|---|---|---|---|---|---|---|
| ACC-01 | Crítica | Todos | Iniciar sesión | Cada rol llega a su panel: administración, ventas o cuenta del cliente | login, POST login, admin.dashboard, user.dashboard, client.dashboard | Navegador |
| ACC-02 | Crítica | Todos | Iniciar sesión con una contraseña incorrecta | Muestra el motivo y no entra | POST login | Navegador |
| ACC-03 | Crítica | Vendedor y cliente | Abrir una pantalla de otro rol | Responde 403 y no muestra datos | users.index, afip.settings, sales.index | Navegador |
| ACC-04 | Crítica | Visitante | Registrarse en la tienda | Crea la cuenta y no muestra compras hasta confirmar el email | register, POST register, verification.*, user.purchases | Navegador |
| ACC-05 | Alta | Todos | Recuperar la contraseña | Llega el enlace por email y la clave nueva permite entrar | password.request, password.email, password.reset, password.store | Feature |
| ACC-06 | Alta | Todos | Cerrar sesión | Vuelve a la tienda y las pantallas internas piden iniciar sesión | logout | Feature |
| ACC-07 | Media | Todos | Cambiar la contraseña | Pide la actual; con una incorrecta no la cambia | password.edit, password.update, password.confirm, POST confirm-password | Feature |
| ACC-08 | Media | Todos | Editar el perfil y la apariencia | Guarda nombre y email; si un cliente cambia el email, tiene que confirmarlo | profile.*, appearance | Feature |
