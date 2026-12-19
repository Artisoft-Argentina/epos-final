# Artículos

Catálogo de productos: alta y edición, categorías y marcas, imágenes, códigos de barras y QR, etiquetas y
escáner. Cómo se fija el precio está en [precios.md](precios.md); el stock, en [inventario.md](inventario.md).

> **Qué se verifica y cómo:** los casos están en [../casos-prueba/articulos.md](../casos-prueba/articulos.md)
> (`ART-*`). El escáner en el mostrador se verifica en `VEN-7.1`.

En el código el artículo se llama `Product` (`/products`); la interfaz lo muestra como "Artículo".

## Quién puede hacer qué

`admin` y `superadmin` administran artículos, categorías, marcas, imágenes y etiquetas (`products.*`,
`categories.*`, `brands.*`). El escáner (`scanner.*`) también lo usa el vendedor en el POS.

## Pantallas y rutas

| Pantalla | Ruta |
|---|---|
| Lista, alta, detalle, edición | `/products`, `/products/create`, `/products/{product}`, `/products/{product}/edit` |
| Activar o desactivar | `PATCH /products/{product}/toggle-active` |
| Eliminar | `DELETE /products/{product}` |
| Imágenes | `POST /products/{product}/images`, `DELETE /products/images/{image}`, `POST /products/images/{image}/set-primary`, `POST /products/{product}/images/order` |
| Códigos y etiquetas | `GET /products/{product}/barcode`, `/qr`, `/codes`, `POST /products/print-labels` |
| Movimientos de stock del artículo | `GET /products/{product}/movements` ([inventario.md](inventario.md)) |
| Stock por almacén | `GET /products/{product}/stock-by-warehouse` (JSON, lo usa el POS) |
| Categorías y marcas | `/categories`, `/brands` (modal; también `toggle-active`) |
| Escáner | `GET /scanner`, `POST /scanner/buscar` |

## Datos de un artículo

| Campo | Regla |
|---|---|
| `name`, `unit`, `category_id` | Obligatorios |
| `sku` | Opcional y único. Si no se carga, se autogenera correlativo: `ART-000001`, `ART-000002`… (cuenta también los eliminados). **No se puede cambiar al editar** |
| `ean` | Opcional y único, hasta 14 caracteres (EAN/GTIN comercial) |
| `cost` | Obligatorio, ≥ 0 ([precios.md](precios.md)) |
| `markup_percent` | Opcional, 0 a 999,99 |
| `tax_rate` | Obligatorio, ≥ 0: alícuota de IVA. ARCA solo acepta 0, 2,5, 5, 10,5, 21 y 27 ([facturacion-arca.md](facturacion-arca.md)) |
| `min_stock` | Obligatorio, entero ≥ 0 |
| `brand_id`, `supplier_id`, `supplier_code` | Opcionales |
| `active` | Si está activo se puede **vender en el POS** |
| `published` | Si está publicado se muestra en la **tienda online** |
| Imágenes | Hasta 5 por artículo, JPG, PNG, GIF o WebP de hasta 5 MB |

## Flujo 1: Alta de un artículo

`ProductService::create()` (`ART-01`):

1. Genera el SKU si falta.
2. Crea el artículo.
3. **Stock inicial (opcional):** si se marcó "controlar stock", crea el registro de stock en el almacén elegido
   (o en el predeterminado) y, si la cantidad inicial es mayor a 0, registra un movimiento de **ajuste de
   entrada** con el motivo "Stock inicial al crear producto".
4. **Imágenes:** procesa y guarda cada una; la elegida como principal es la que indique `primary_image_index`
   (si es la primera carga).
5. **Precios:** genera el precio en todas las listas activas.

Un artículo sin "controlar stock" no tiene registro de stock: figura con stock 0 y no se puede entregar hasta que
se cargue.

## Flujo 2: Edición

Se guarda todo menos el SKU. Si cambió el costo o el % de ganancia, se recalculan los precios automáticos
(`ART-03`, [precios.md](precios.md)). Se pueden sumar imágenes hasta completar las 5.

## Flujo 3: Activar, desactivar, eliminar

- **Desactivar** (`toggle-active`): el artículo deja de ofrecerse en el POS y **no se puede vender**: la venta se
  rechaza aunque se arme por fuera del POS. No se borra nada. Al **volver a activarlo** se recalculan sus precios
  automáticos (mientras estuvo inactivo no se recalculaban con la lista).
- **Eliminar:** borrado lógico. Las ventas anteriores no cambian: cada línea guarda su propia copia del nombre, el
  SKU, la unidad, el precio y la alícuota, y la venta (y sus entregas) siguen mostrando el artículo eliminado
  (`ART-08`).

## Flujo 4: Imágenes

La primera imagen que se sube a un artículo pasa a ser la principal. Se puede cambiar la principal
(`set-primary`), reordenar (`order`) o eliminar; al eliminar se borran también las versiones mediana y
miniatura. La tienda muestra primero la principal y después por orden (`ART-07`).

## Flujo 5: Códigos, etiquetas y escáner

- **Código de un artículo** = `ean`; si no tiene, el `sku`; y en último caso, su id. Con él se generan el
  código de barras (Code128, PNG) y el QR (SVG).
- **Etiqueta individual** (`/products/{product}/codes`): PDF de 80 × 140 mm con ambos códigos.
- **Etiquetas en lote** (`POST /products/print-labels`): PDF A4 con los artículos elegidos (`ART-09`).
- **Escáner** (`POST /scanner/buscar`): recibe un código y devuelve el artículo con su categoría, marca, stock,
  precios e imágenes; 404 si no existe. En el POS, el código exacto agrega el artículo a la venta sin elegirlo
  de la lista (`VEN-7.1`).

## Categorías y marcas

Alta, edición, activar/desactivar y eliminación (borrado lógico), todo desde un modal (`ART-10`). Solo se
ofrecen en los formularios las que están activas.

## Reglas

1. El precio nunca está en el artículo: siempre sale de una lista.
2. Una venta guarda su propia copia de los datos del artículo.
3. El SKU no cambia una vez creado.

## Gaps conocidos

| Qué | Detalle |
|---|---|
| **El escáner no busca por EAN** | La etiqueta imprime el `ean` (o el `sku`), pero `CodigoService::buscarArticuloPorCodigo` busca en `barcode`, `qr_code` y `sku`, y ningún formulario completa `barcode` ni `qr_code`. Un artículo con EAN se encuentra por SKU, no por el código que lleva impreso |
| **El stock en la lista usa un solo almacén** | `Product::stock` es una relación de uno solo; con stock en varios almacenes, los indicadores "stock bajo" y "sin stock" de la lista y el detalle no suman todos |
| **La subida de imágenes por API no respeta el tope de 5** | `POST /products/{product}/images` valida el formato y el tamaño, pero no cuántas imágenes tiene ya el artículo; el tope solo se aplica al editar el formulario |
| **Eliminar una categoría o marca no mira sus artículos** | Se hace el borrado lógico sin revisar si tienen artículos asignados |
| **La tienda ignora `active`** | Solo filtra por `published`. Ver [ecommerce.md](ecommerce.md#gaps-conocidos) |
| **Códigos en español** | `CodigoController` y `CodigoService` conservan nombres en español (`generarCodigos`, `buscarPorCodigo`, el payload `articulos` y `articulo`). Pendiente de la migración a inglés |
