# Stock

| Código | Prioridad | Quién | Flujo | Qué tiene que pasar | Rutas | Prueba |
|---|---|---|---|---|---|---|
| STK-01 | Crítica | Administrador | Ajustar el stock a mano | Exige el motivo, cambia la cantidad y deja el movimiento registrado | inventarios.index, inventarios.adjust | Navegador |
| STK-02 | Crítica | Administrador | Transferir mercadería entre almacenes | Al despachar baja en el origen; al recibir sube en el destino | transferencias.create, transferencias.store, transferencias.show, transferencias.dispatch, transferencias.receive | Navegador |
| STK-03 | Alta | Administrador | Cancelar una transferencia | Si ya se había despachado, el stock vuelve al origen | transferencias.index, transferencias.cancel, transferencias.destroy | Feature |
| STK-04 | Alta | Administrador | Ver los movimientos de un artículo | Cada cambio de stock tiene su movimiento y la suma da el stock actual | products.movements | Feature |
| STK-05 | Media | Administrador | Conciliar el stock | Iguala la cantidad con la suma de los movimientos, con un movimiento por la diferencia; si coincide no hace nada y si los movimientos suman menos que cero avisa en vez de fallar | inventarios.reconcile, inventarios.reconcile-all | Feature |
| STK-06 | Alta | Administrador | Cargar, editar y eliminar un registro de stock | Queda registrado quién lo cambió y por cuánto | inventarios.create, inventarios.store, inventarios.show, inventarios.edit, inventarios.update, inventarios.destroy | Feature |
| STK-07 | Media | Administrador | Administrar almacenes | No permite eliminar uno con stock | almacenes.* | Feature |
| STK-08 | Crítica | Administrador | Despachar, recibir o cancelar una transferencia | Sin stock en el origen o en el estado equivocado se rechaza con un aviso (no una página de error) y el stock no cambia; un envío doble mueve el stock una sola vez | transferencias.dispatch, transferencias.receive, transferencias.cancel | Feature |
| STK-09 | Crítica | Administrador | Recibir más de lo despachado | Se rechaza con un aviso: una transferencia no crea stock. Recibir menos o lo mismo sí funciona | transferencias.receive | Feature |
| STK-10 | Media | Administrador | Eliminar una transferencia | Una en borrador o cancelada se elimina; una despachada o recibida se rechaza con un aviso porque movió stock | transferencias.destroy | Feature |
| STK-11 | Media | Administrador | Recibir menos de lo despachado | El aviso, el movimiento y el detalle dicen cuántas unidades faltan; en el destino queda solo lo recibido | transferencias.receive | Feature |
| STK-12 | Media | Administrador | Recibir menos de lo despachado | El faltante queda registrado como merma (salida por ajuste) en el destino, con su motivo; el origen no cambia y recibir todo no genera merma | transferencias.receive | Feature |
