# Facturación electrónica (ARCA)

Cómo EPOS obtiene el CAE de una venta, cómo se configura el certificado y qué queda bloqueado una vez
autorizada. ARCA es el nombre actual de AFIP: el código y las rutas todavía dicen `afip`.

> **Qué se verifica y cómo:** los casos están en [../casos-prueba/arca.md](../casos-prueba/arca.md) (`ARC-*`).
> Los reintentos, los cortes de conexión y el cálculo del IVA se prueban en
> `tests/Feature/AfipAuthorizationTest.php`, contra un ARCA simulado. La venta en sí, en
> [ventas.md](ventas.md).

## Quién puede hacer qué

| Acción | Rol | Permiso |
|---|---|---|
| Autorizar una venta | `vendedor`, `admin`, `superadmin` | `afip.authorize` |
| Emitir una nota de crédito | `admin`, `superadmin` | `notas-credito.store` |
| Descargar el PDF de una venta autorizada | `vendedor`, `admin`, `superadmin` | `facturas.pdf` |
| Configurar certificados y ver el estado de los servicios | `admin`, `superadmin` | `afip.settings`, `afip.upload`, `afip.health` |

## Configuración

**Datos de la empresa** (tabla `settings`, un solo registro): `tax_id` (CUIT), `tax_status` (condición IVA),
`pos_number` y `afip_environment`. El ambiente vale `homologacion` o `production`; si no hay registro, se usa
`config('afip.environment')` (`AFIP_ENVIRONMENT`, por defecto `homologacion`).

**Certificado** en `storage/app/private/afip/` (una empresa por deploy, con permisos `0600`):

| Archivo | Qué es |
|---|---|
| `cert.pem`, `key.pem` | Par activo con el que EPOS se identifica ante ARCA |
| `previous_cert.pem`, `previous_key.pem` | Copia del par anterior, por si hay que volver atrás |
| `pending.json`, `pending_request.csr`, `pending_key.pem` | Pedido de certificado en curso (ver abajo) |
| `token_*.json` | Tokens de autenticación guardados (11 h) |

En homologación se usa el certificado de prueba; en producción hace falta uno real emitido por ARCA.

## Flujo 1: Obtener el certificado con el asistente

Pantalla `settings/afip` (`afip.settings`). El usuario nunca ve la clave privada (`ARC-05`).

```mermaid
sequenceDiagram
    actor Admin
    participant EPOS
    participant ARCA
    Admin->>EPOS: Genera el pedido (ambiente, CUIT, alias)
    EPOS->>EPOS: Crea clave RSA 2048 y el CSR<br/>(la clave queda guardada, sin exponerse)
    Admin->>EPOS: Descarga el .csr
    Admin->>ARCA: Sube el .csr y obtiene el certificado
    Admin->>ARCA: Autoriza el certificado para el servicio WSFE
    Admin->>EPOS: Sube el certificado emitido
    EPOS->>EPOS: Valida que corresponde a la clave,<br/>que no está vencido y que es del mismo CUIT
    EPOS->>EPOS: Activa el par, guarda copia del anterior,<br/>borra los tokens y aplica CUIT y ambiente
```

- `POST settings/afip/csr` genera el pedido. Uno nuevo **reemplaza** al anterior sin completar.
- `GET settings/afip/csr` descarga el `.csr` pendiente.
- `POST settings/afip/certificate` instala el certificado. Se rechaza si no hay un pedido en curso, si no es un
  certificado (por ejemplo, se subió el CSR), si no corresponde a la clave del pedido, si está vencido o si
  pertenece a otro CUIT. Al instalar, actualiza el CUIT y el ambiente de la empresa.

**Alternativa manual** (`POST settings/afip/upload`, `ARC-06`): subir `cert.pem` y `key.pem` generados fuera de
EPOS. Se validan igual (que coincidan entre sí y que no estén vencidos).

Los certificados se cargan **solo** desde la configuración de ARCA (`settings/afip`). La pantalla "Empresa" (`empresa.store`, `ARC-09`) no los recibe: ignora los archivos de certificado o clave que le lleguen y muestra un enlace a esa configuración.

## Flujo 2: Estado de los servicios

`GET settings/afip/health` (`ARC-07`) devuelve tres chequeos:

| Chequeo | Qué verifica |
|---|---|
| `certificados` | Que existan, sean legibles y cuántos días faltan: aviso a menos de 30 días, error si vencieron |
| `wsfe` | Que se pueda obtener token de facturación |
| `padron` | Que se pueda obtener token del servicio de constancia de inscripción |

La pantalla `settings/afip` (`ARC-21`) muestra el CUIT con el que se factura: el de la empresa o, si no tiene, el de respaldo de `AFIP_CUIT`, rotulado como tal.

Distingue "el certificado no coincide con el CUIT" de "el certificado es válido pero falta autorizarlo para el
servicio" (paso 4 del asistente).

## Autenticación con ARCA

`AfipWebService::getAuth()` pide un token a WSAA firmando un TRA con el certificado. El token se guarda en
caché y en archivo durante **11 horas** y se reutiliza; cuando vence, se pide otro. Si cambian el CUIT o el
ambiente, el token guardado se descarta. Instalar un certificado nuevo también borra los tokens.

## Flujo 2b: Consultar un CUIT

En el alta de un cliente, el botón **Buscar en ARCA** (`POST /afip/consultar-cuit`, `ARC-08`) toma el CUIT (o el DNI,
si es una persona física sin CUIT) y completa razón social, domicilio, código postal, condición IVA, provincia y
localidad. Pueden usarlo los roles con `afip.consultar-cuit` (administrador y vendedor).

- Consulta el padrón de ARCA con el certificado de la empresa (servicio "Constancia de Inscripción"). El servicio
  público que se usaba antes ya no existe, y no se consulta.
- Acepta 11 dígitos (CUIT) u 8 (DNI); otra cosa se rechaza sin consultar.
- Una persona sin domicilio fiscal en el padrón igual completa la razón social y lo que haya.
- Si no se puede, el aviso dice qué hacer (`ARC-19`): cargar el certificado, autorizar el servicio en ARCA, revisar
  el número o probar más tarde. En **homologación** el padrón solo conoce CUITs de prueba de ARCA (por ejemplo
  `30000000007`); con uno real contesta que no existe.
- Si falla por un motivo que no reconoce, en **homologación** el aviso suma el detalle técnico de ARCA (`Detalle: …`)
  para poder diagnosticar; en **producción** queda el aviso genérico, sin detalle (`ARC-19`).
- Si ARCA contesta sin nombre ni apellido (pasa con algunos CUITs de prueba), la razón social queda vacía, no `,`
  (`ARC-20`).
- No guarda nada: solo completa el formulario y deja cargar los datos a mano.

## Flujo 3: Autorizar una venta

Botón "Autorizar AFIP" en la lista de ventas (solo si la venta no tiene CAE ni está cancelada) →
`POST /afip/authorize/{sale}` → `AfipService::autorizarFactura()` (`ARC-01`, `ARC-02`).

```mermaid
flowchart TD
    A[Autorizar venta] --> B{¿Ya tiene CAE<br/>o está cancelada?}
    B -->|sí| X[Error: no se puede autorizar]
    B -->|no| C[Lock por punto de venta<br/>una factura a la vez]
    C -->|no libera en 15 s| Y[Error: hay otra factura autorizándose]
    C --> D{¿Quedó un envío<br/>sin confirmar?}
    D -->|sí| E[Consulta ese número en ARCA]
    E -->|existe, mismo total y documento,<br/>y su CAE no es de otra venta| Z[Toma ese CAE: no emite otra factura]
    E -->|no existe o no coincide| F
    D -->|no| F[Arma el comprobante]
    F --> G[Pide a ARCA el último número y suma 1]
    G --> H[Guarda afip_voucher: lo que se va a enviar]
    H --> I[Solicita el CAE]
    I -->|aprobado| J[Guarda CAE, vencimiento, número oficial,<br/>letra y afip_authorized]
    I -->|rechazado| K[Borra afip_voucher y muestra el motivo]
    I -->|sin respuesta o error 500-502| L[Deja afip_voucher puesto:<br/>el reintento verifica antes de emitir]
```

### Cómo se arma el comprobante

| Dato | Regla |
|---|---|
| **Tipo** | `A` = 1, `B` = 6, `C` = 11. La letra se recalcula al autorizar (`Sale::resolveVoucherLetter`): empresa monotributista o exenta → `C`; si no, según la condición IVA del cliente |
| **Documento** | CUIT (tipo 80) si el CUIT del cliente tiene 11 dígitos; DNI (96) si hay uno de 7 u 8 dígitos (en el campo DNI o, a veces cargado ahí, en el de CUIT); si no, sin identificar (99) |
| **Factura A** | Exige un CUIT válido del cliente; si no, se rechaza antes de enviar |
| **Condición IVA del receptor** | Responsable Inscripto = 1, Monotributo = 6, Exento = 4, cualquier otra = 5 (Consumidor Final) |
| **Importes** | Los precios **incluyen IVA**. El IVA se discrimina por alícuota; el recargo y el descuento de la venta se reparten entre las alícuotas según su peso, de modo que neto + IVA = total. La de mayor importe absorbe el redondeo |
| **Factura C** | No discrimina IVA: neto = total, IVA = 0 y no se envía el nodo `Iva` |
| **Alícuotas aceptadas** | 0 %, 2,5 %, 5 %, 10,5 %, 21 % y 27 %. Un artículo con otra alícuota bloquea la autorización con un mensaje que lo nombra |
| **Otros** | Concepto 1 (productos), moneda `PES` con cotización 1, fecha del comprobante = fecha de la venta |

Se rechaza antes de enviar si el total es ≤ 0 o la venta no tiene artículos.

### Qué se guarda al autorizar

`cae`, `cae_expiration`, `voucher_code`, `voucher_letter`, `afip_authorized = true` y `invoice_number`. **El
número oficial de ARCA reemplaza al interno** que tomó la venta al crearse (ver
[ventas.md](ventas.md#flujo-1-crear-una-venta-pos)).

### Qué pasa si falla

| Situación | Resultado |
|---|---|
| ARCA **rechaza** la factura | Se muestra el motivo (observaciones de ARCA) y se borra `afip_voucher`; se puede reintentar |
| Error **interno** de ARCA (500 a 502) o respuesta incompleta | No cuenta como rechazo: se trata como "no sé si salió" |
| **Sin conexión o sin respuesta** | `afip_voucher` queda guardado (`tipo-puntoVenta-número-documento`). La venta **no se puede editar ni cancelar** hasta confirmar. Al reintentar se consulta ese número en ARCA: si ya estaba emitido (mismo total y documento, y su CAE no pertenece a otra venta) se toma ese CAE en lugar de emitir una factura duplicada |
| La venta **cambió** de total mientras se autorizaba | Se aborta y pide reintentar |
| Dos autorizaciones **a la vez** en el mismo punto de venta | La segunda espera hasta 15 s; si no, avisa que hay otra en curso |

## Después de autorizar

- La venta **no se edita ni se cancela** (`VEN-3.10`, `ARC-03`): se anula con una nota de crédito (ver abajo). Los pagos sí se pueden seguir registrando.
- Se habilita el **PDF** (`GET /sales/{sale}/pdf`, `ARC-04`): datos de la empresa y del cliente, artículos,
  totales y CAE. Sin CAE, no se genera.

## Flujo 4: Nota de crédito

Botón "Emitir nota de crédito" en el detalle de una venta autorizada → `POST /sales/{sale}/credit-note` →
`CreditNoteService::issue()` (`ARC-11` a `ARC-18`). Es **total**: anula la factura completa (una sola nota por factura).

- **Motivo:** el diálogo pide un motivo opcional (hasta 255 caracteres). Se guarda en `credit_notes.reason` y se muestra junto a la nota en el detalle de la venta (`ARC-17`, `ARC-18`).
- **Comprobante:** misma letra, cliente e importes que la factura, con tipo A = 3, B = 8, C = 13 y la factura original en
  `CbtesAsoc` (tipo, punto de venta, número, CUIT de la empresa y fecha). La fecha es la de hoy. ARCA numera las notas
  aparte de las facturas, por punto de venta y tipo; comparten el lock de las facturas.
- **Se rechaza antes de enviar** si la venta no tiene CAE, está cancelada o ya tiene una nota autorizada (`ARC-13`).
- **Si ARCA rechaza**, muestra el motivo y no se guarda nada. **Si no responde**, queda una nota sin CAE con el número
  enviado: el reintento consulta ese número y, si ya estaba emitido con el mismo total y documento, toma su CAE en lugar
  de emitir otra (`ARC-14`).
- **Con el CAE**, en la misma transacción la venta queda sin efecto igual que al cancelarla: repone el stock entregado
  (movimiento `return`), cancela las entregas pendientes, acredita lo pagado como crédito del cliente y pasa a
  `cancelled` (`ARC-12`). La nota queda en `credit_notes` (`sale_id` único).
- **PDF:** `GET /sales/{sale}/credit-note/pdf` usa la plantilla de la factura con el título "NOTA DE CRÉDITO" (`ARC-15`).

## También usan este servicio

El bot de Telegram y el asistente de IA pueden autorizar una factura (`AuthorizeInvoiceFunction`): ver
[ia-y-telegram.md](ia-y-telegram.md).

## Gaps conocidos

| Qué | Detalle |
|---|---|
| **Sin notas de débito ni notas de crédito parciales** | La nota de crédito anula la factura completa; no hay notas de débito ni devoluciones parciales. Una factura con nota no se vuelve a facturar: se hace una venta nueva |
| **Solo productos, solo pesos** | Concepto fijo en 1 (no servicios) y moneda `PES` |
| **El token se renueva al vencer, no por agenda** | Se pide uno nuevo cuando se agotan las 11 h de caché. Ver SCRUM-61 |
| **El health check usa `ReflectionMethod`** | Para llamar métodos privados de `AfipWebService`. Ver SCRUM-62 |
| **CUIT de respaldo en `config/afip.php`** | Si la empresa no tiene `tax_id`, se usa `AFIP_CUIT` (el `.env.example` trae uno de prueba) |
| **Nombre del ambiente** | El valor guardado es `production` (no `produccion`) |
| **Certificados por tenant** | Un solo certificado por deploy; el robustecimiento del almacenamiento está en SCRUM-63 |
