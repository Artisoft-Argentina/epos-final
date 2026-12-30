# Facturación electrónica

Los tests usan un ARCA simulado. Los reintentos, los cortes de conexión y el cálculo del IVA se prueban en `tests/Feature/AfipAuthorizationTest.php`.

| Código | Prioridad | Quién | Flujo | Qué tiene que pasar | Rutas | Prueba |
|---|---|---|---|---|---|---|
| ARC-01 | Crítica | Vendedor | Autorizar una venta | Muestra el CAE, toma el número que dio ARCA y permite bajar el PDF | afip.authorize | Navegador |
| ARC-02 | Crítica | Vendedor | Autorizar una venta que ARCA rechaza | Muestra el motivo y permite reintentar | afip.authorize | Navegador |
| ARC-03 | Crítica | Vendedor | Cancelar una factura autorizada | Lo impide y la venta queda igual | sales.cancel | Navegador |
| ARC-04 | Crítica | Vendedor | Bajar el PDF de la factura | Trae CAE, vencimiento, letra e importes de la venta | sales.pdf | Feature |
| ARC-05 | Crítica | Administrador | Obtener el certificado con el asistente | Genera el pedido, instala el certificado y nunca muestra la clave privada | afip.settings, afip.csr.*, afip.certificate.store | Feature |
| ARC-06 | Alta | Administrador | Cargar a mano certificado y clave | Rechaza los que no corresponden entre sí | afip.upload | Feature |
| ARC-07 | Alta | Administrador | Ver el estado de los servicios | Distingue qué servicio está conectado y cuál falta habilitar: certificados, facturación (WSFE) y padrón autenticado. Ya no consulta el padrón público de ARCA, que dejó de existir | afip.health | Feature |
| ARC-08 | Alta | Vendedor | Buscar los datos de un cliente por CUIT | Completa el formulario; si no lo encuentra, avisa y deja cargar a mano | afip.consultar-cuit | Feature |
| ARC-09 | Alta | Administrador | Guardar los datos de la empresa con archivos de certificado y clave adjuntos | La pantalla de la empresa no instala certificados: ignora los archivos, no escribe nada en `storage/app/private/afip/` y guarda los demás datos; los certificados se cargan solo desde la configuración de ARCA | empresa.store | Feature |
| ARC-10 | Media | Vendedor | Buscar los datos de un cliente ya cargado por su CUIT | La edición del cliente también tiene el botón; si ARCA no lo encuentra avisa y conserva los datos que había | customers.edit, afip.consultar-cuit | Navegador |
| ARC-11 | Crítica | Administrador | Emitir la nota de crédito de una factura autorizada | Emite en ARCA una nota de crédito del mismo tipo (A, B o C) por el total, asociada a la factura, y guarda su número, CAE y vencimiento. Se numera aparte de las facturas | credit-notes.store | Feature |
| ARC-12 | Crítica | Administrador | Efectos de la nota de crédito | Con el CAE, la factura queda cancelada: el stock entregado vuelve al almacén, lo pagado se acredita al cliente y la venta deja de contar en los totales | credit-notes.store | Feature |
| ARC-13 | Crítica | Administrador | Emitir una nota de crédito que no corresponde | Sin CAE, de una venta cancelada, de una factura que ya tiene nota o sin el permiso: no llama a ARCA ni crea nada | credit-notes.store | Feature |
| ARC-14 | Crítica | Administrador | Nota de crédito rechazada o sin respuesta | Si ARCA rechaza, muestra el motivo y la venta queda igual. Si no responde, el reintento verifica el número enviado y toma la nota ya emitida en lugar de duplicarla | credit-notes.store | Feature |
| ARC-15 | Alta | Administrador | Bajar el PDF de la nota de crédito | Trae el título, el tipo de comprobante, su número y su CAE; sin nota autorizada no se genera | credit-notes.pdf | Feature |
| ARC-16 | Alta | Administrador | Emitir la nota de crédito desde el detalle de la venta | Pide confirmación, emite la nota, muestra su CAE y deja la venta cancelada sin el botón | sales.show, credit-notes.store | Navegador |
| ARC-17 | Alta | Administrador | Indicar el motivo de la nota de crédito | El diálogo pide un motivo opcional (hasta 255 caracteres): se guarda en la nota y se ve en el detalle de la venta. Con un motivo más largo no llama a ARCA ni crea nada | credit-notes.store, sales.show | Feature |
| ARC-18 | Alta | Administrador | Escribir el motivo en el diálogo | El diálogo de la nota de crédito tiene el campo de motivo; lo escrito queda en la nota y se ve en el detalle | sales.show, credit-notes.store | Navegador |
| ARC-19 | Alta | Vendedor | Saber por qué falla el botón Buscar en ARCA | Si falta el certificado, si el servicio de constancia no está autorizado, si ARCA no encuentra el número (en homologación aclara que solo hay CUITs de prueba) o no responde, el aviso dice qué hacer; si falla por otro motivo, en homologación el aviso suma el detalle técnico de ARCA y en producción no; una persona sin domicilio fiscal igual completa lo que haya | afip.consultar-cuit | Feature |
| ARC-20 | Media | Vendedor | Buscar un CUIT que ARCA devuelve sin nombre | La razón social queda vacía, sin la coma suelta, y el formulario se completa con lo demás | afip.consultar-cuit | Feature |
| ARC-21 | Media | Administrador | Ver el CUIT en la configuración de ARCA | Muestra el CUIT con el que se factura: el de la empresa y, si la empresa no cargó uno, el de respaldo del servidor, avisando que es de respaldo | afip.settings | Feature |
