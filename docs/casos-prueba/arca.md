# Facturación electrónica

Los tests usan un ARCA simulado. Los reintentos, los cortes de conexión y el cálculo del IVA se prueban en `tests/Feature/AfipAuthorizationTest.php`.

| Código | Prioridad | Quién | Flujo | Qué tiene que pasar | Rutas |
|---|---|---|---|---|---|
| ARC-01 | Crítica | Vendedor | Autorizar una venta | Muestra el CAE, toma el número que dio ARCA y permite bajar el PDF | afip.authorize |
| ARC-02 | Crítica | Vendedor | Autorizar una venta que ARCA rechaza | Muestra el motivo y permite reintentar | afip.authorize |
| ARC-03 | Crítica | Vendedor | Cancelar una factura autorizada | Lo impide y la venta queda igual | sales.cancel |
| ARC-04 | Crítica | Vendedor | Bajar el PDF de la factura | Trae CAE, vencimiento, letra e importes de la venta | sales.pdf |
| ARC-05 | Crítica | Administrador | Obtener el certificado con el asistente | Genera el pedido, instala el certificado y nunca muestra la clave privada | afip.settings, afip.csr.*, afip.certificate.store |
| ARC-06 | Alta | Administrador | Cargar a mano certificado y clave | Rechaza los que no corresponden entre sí | afip.upload |
| ARC-07 | Alta | Administrador | Ver el estado de los servicios | Distingue qué servicio está conectado y cuál falta habilitar | afip.health |
| ARC-08 | Alta | Vendedor | Buscar los datos de un cliente por CUIT | Completa el formulario; si no lo encuentra, avisa y deja cargar a mano | afip.consultar-cuit |
