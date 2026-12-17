# Compras y proveedores

Proveedores, órdenes de compra, ingreso de mercadería al stock y el asistente de compras con IA. Cómo queda
el stock y sus movimientos está en [inventario.md](inventario.md).

> **Qué se verifica y cómo:** los casos están en [../casos-prueba/compras.md](../casos-prueba/compras.md)
> (`COM-*`). La lectura del PDF se prueba en `tests/Feature/AsistenteComprasTest.php`.

## Quién puede hacer qué

`admin` y `superadmin` (permisos `suppliers.*`, `orders.*`, `asistente-compras.*`). El vendedor y el cliente no
tienen acceso.

## Pantallas y rutas

| Pantalla | Ruta |
|---|---|
| Proveedores | `/suppliers` (lista, alta, detalle, edición, baja) |
| Órdenes de compra | `/orders` (lista, alta, detalle, edición, baja) |
| Artículos de un proveedor | `GET /orders/products/{supplier}` (JSON) |
| Ingresar al stock | `POST /orders/{order}/convert-inventory` |
| Asistente de compras | `GET /asistente-compras`, `POST /asistente-compras/process`, `POST /asistente-compras/add-inventory` |

## Flujo 1: Proveedores

Alta, edición y baja (`COM-04`). Son obligatorios la razón social, el CUIT, el domicilio y el teléfono. La baja
es lógica y no revisa si el proveedor tiene artículos u órdenes. El proveedor de un artículo se usa para
armar las órdenes (solo se ofrecen los artículos de ese proveedor) y para reconocer ítems en el asistente.

## Flujo 2: Orden de compra

`POST /orders` (`COM-01`): registra lo que se le compra a un proveedor.

- **Datos:** punto de venta y número del comprobante del proveedor (los carga el usuario), fecha, proveedor,
  **almacén de destino** (el predeterminado si falta) y notas.
- **Detalle:** artículos del proveedor con cantidad ≥ 1 y precio unitario ≥ 0. Cada línea guarda una **copia**
  del código del proveedor, SKU, nombre, unidad, alícuota y precio.
- **Totales:** subtotal = Σ cantidad × precio; el total es igual (sin recargo ni descuento).
- **No toca el stock.** La orden es un registro hasta que se ingresa.

**Editar** (`COM-03`) reemplaza todo el detalle por el nuevo y recalcula el total. **Eliminar** hace un borrado
lógico. Ninguna de las dos cosas mueve stock, aunque la orden ya se haya ingresado.

## Flujo 3: Ingresar la orden al stock

`POST /orders/{order}/convert-inventory` (`COM-02`), una sola vez por orden:

1. Si la orden ya fue convertida (`converted_to_inventory`), se rechaza.
2. Toma el almacén de la orden (o el predeterminado). Si no hay ninguno, se rechaza.
3. Por cada línea, registra un movimiento `purchase_entry` en ese almacén, ligado a la orden.
4. Marca la orden como convertida.

```mermaid
flowchart LR
    A[Cargar orden de compra] --> B[Recibir la mercadería]
    B --> C[Convertir a inventario]
    C --> D[purchase_entry por línea:<br/>sube el stock del almacén]
    C --> E[Orden marcada como convertida:<br/>no se puede ingresar de nuevo]
```

## Flujo 4: Asistente de compras con IA

Ingresa mercadería leyendo una factura o remito en PDF o imagen (`COM-05`).

```mermaid
sequenceDiagram
    actor Admin
    participant EPOS
    participant IA as Groq (llama-3.3-70b)
    Admin->>EPOS: Sube el archivo (PDF o imagen, hasta 10 MB)
    EPOS->>EPOS: Extrae el texto (PDF directo, imagen con OCR)
    EPOS->>IA: Pide los datos en JSON
    IA-->>EPOS: Proveedor, fecha, número e ítems
    EPOS->>EPOS: Reconoce cada ítem contra el catálogo
    EPOS-->>Admin: Muestra lo leído, ítem por ítem
    Admin->>EPOS: Corrige y confirma
    EPOS->>EPOS: assistant_entry por ítem en el almacén predeterminado
```

1. **Subir** (`POST /asistente-compras/process`): PDF, JPG, PNG, GIF, BMP o TIFF, hasta 10 MB. Del PDF se extrae
   el texto; de una imagen, con Tesseract (español e inglés), que **tiene que estar instalado en el
   servidor**.
2. **Leer con IA:** el texto se manda a Groq pidiendo una estructura fija: proveedor (nombre y CUIT), fecha,
   número, ítems (código, descripción, cantidad, precio unitario) y totales. Si no responde un JSON válido, se
   muestra el error.
3. **Reconocer los ítems:** cada ítem se busca en el catálogo por **código de proveedor**, después por **SKU** y
   por último por **nombre** (coincidencia parcial; toma el primero). Marca cuáles se encontraron.
4. **Revisar y confirmar:** el usuario ve lo que se leyó, ajusta y confirma. **Nada toca el stock hasta
   confirmar.**
5. **Ingresar** (`POST /asistente-compras/add-inventory`): cada ítem confirmado (con artículo y cantidad ≥ 1)
   suma stock con un movimiento `assistant_entry`, **siempre en el almacén predeterminado**, con el motivo
   "Ingreso por asistente IA". Cada ítem va en su propia transacción: si uno falla, los demás igual se
   ingresan y los errores se devuelven aparte.

Configuración: requiere `GROQ_API_KEY` (`AI_PROVIDER`). Si falta, el asistente avisa que no está configurado.

## Reglas

1. Una orden solo se ingresa una vez.
2. El stock solo cambia con un movimiento; el asistente no ingresa nada sin confirmación.
3. Una orden no modifica el costo del artículo ni sus precios.

## Gaps conocidos

| Qué | Detalle |
|---|---|
| **Convertir una orden no es atómico** | `convertToInventory` recorre las líneas sin transacción ni bloqueo: si una falla a mitad de camino quedan ingresadas algunas y la orden sin marcar; y dos envíos simultáneos pueden ingresarla dos veces. Ver SCRUM-40 |
| **Remito y orden son lo mismo** | El modelo `Order` hace de orden de compra y de remito: no hay estado "pedida / recibida parcialmente" ni recepción parcial. Ver SCRUM-41 |
| **Editar o eliminar una orden ya ingresada no revierte el stock** | `COM-03` pide que no cambie "sin aviso", pero tampoco avisa |
| **El asistente corta el texto** | Solo se manda a la IA los primeros 2.000 caracteres del documento: una factura larga pierde los últimos ítems |
| **El asistente no vincula nada** | Ni crea la orden, ni usa el proveedor leído (aunque acepta `supplier_id`, no lo usa), ni actualiza costos o precios. Solo suma stock |
| **Ingreso parcial sin aviso claro** | `add-inventory` responde `success: true` aun cuando algunos ítems fallaron; el detalle va en `errors` |
| **El reconocimiento por nombre es laxo** | Una coincidencia parcial puede asignar el artículo equivocado; por eso la revisión del usuario es obligatoria |
| **Sin costo ni precio de compra** | Recibir mercadería a un precio distinto no actualiza `cost` ([precios.md](precios.md)) |
| **Nombres en español** | El payload de órdenes (`detalles`, `articulo_id`) y del asistente (`articulo_id`, `cantidad`, `descripcion`) sigue en español. Pendiente de la migración a inglés |
| **La lista de órdenes no pagina** | `OrderController@index` devuelve todas con `->get()` |
