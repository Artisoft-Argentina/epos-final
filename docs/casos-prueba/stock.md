# Stock

| Código | Prioridad | Quién | Flujo | Qué tiene que pasar | Rutas |
|---|---|---|---|---|---|
| STK-01 | Crítica | Administrador | Ajustar el stock a mano | Exige el motivo, cambia la cantidad y deja el movimiento registrado | inventarios.index, inventarios.adjust |
| STK-02 | Crítica | Administrador | Transferir mercadería entre almacenes | Al despachar baja en el origen; al recibir sube en el destino | transferencias.create, transferencias.store, transferencias.show, transferencias.dispatch, transferencias.receive |
| STK-03 | Alta | Administrador | Cancelar una transferencia | Si ya se había despachado, el stock vuelve al origen | transferencias.index, transferencias.cancel, transferencias.destroy |
| STK-04 | Alta | Administrador | Ver los movimientos de un artículo | Cada cambio de stock tiene su movimiento y la suma da el stock actual | products.movements |
| STK-05 | Media | Administrador | Conciliar el stock | Iguala la cantidad con la suma de los movimientos | inventarios.reconcile, inventarios.reconcile-all |
| STK-06 | Alta | Administrador | Cargar, editar y eliminar un registro de stock | Queda registrado quién lo cambió y por cuánto | inventarios.create, inventarios.store, inventarios.show, inventarios.edit, inventarios.update, inventarios.destroy |
| STK-07 | Media | Administrador | Administrar almacenes | No permite eliminar uno con stock | almacenes.* |
