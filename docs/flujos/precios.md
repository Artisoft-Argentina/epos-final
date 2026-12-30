# Listas de precios

Cómo se calcula el precio de venta de un artículo, cómo se recalcula cuando cambia el costo y qué listas usan
el POS y la tienda online. El artículo en sí (alta, imágenes, códigos) está en
[articulos.md](articulos.md).

> **Qué se verifica y cómo:** los casos están en [../casos-prueba/articulos.md](../casos-prueba/articulos.md)
> (`ART-01` a `ART-06` y `ART-12`). El cálculo se prueba en `tests/Feature/PriceServiceTest.php`.

## Quién puede hacer qué

Solo `admin` y `superadmin` (permisos `price-lists.*`). El vendedor no administra listas: elige una al vender.

## Idea central

**No existe un "precio" en el artículo.** El precio de venta siempre sale de una lista de precios. El artículo
tiene un **costo** (obligatorio) y, opcionalmente, un **% de ganancia** propio (`markup_percent`); cada lista
guarda el precio ya calculado de cada artículo en la tabla `price_list_products`, así las ventas y la tienda
leen un valor materializado y nunca recalculan al vuelo.

| Dónde | Campo | Qué es |
|---|---|---|
| `products` | `cost` | Costo unitario. Obligatorio |
| `products` | `markup_percent` | % de ganancia del artículo. Opcional |
| `price_lists` | `percentage` | % base de la lista |
| `price_lists` | `pricing_strategy` | `list` o `product` (ver abajo) |
| `price_lists` | `default_pos`, `default_ecommerce` | Lista que usa el POS / la tienda. Solo una de cada una |
| `price_list_products` | `price` | Precio materializado. Nunca es nulo |
| `price_list_products` | `is_manual` | `true` si alguien lo editó a mano |
| `price_history` | — | Cada cambio de costo o de precio, con quién lo hizo |

## La fórmula

```
Estrategia "list":     precio = costo × (1 + porcentaje de la lista / 100)
Estrategia "product":  precio = costo × (1 + (markup del artículo o, si no tiene, el de la lista) / 100)
```

El resultado se redondea a 2 decimales (`PriceService::resolvePrice`).

## Flujo 1: Crear un artículo

`ProductService::create()` guarda el artículo y llama a `PriceService::generateForProduct()`, que crea su
precio en **todas las listas activas** con `is_manual = false` (`ART-01`).

## Flujo 2: Cambiar el costo o el % de ganancia de un artículo

`ProductService::update()` detecta qué cambió:

- **Cambió el costo:** `PriceService::updateCost()` guarda el costo, registra el cambio (`cost_update`) y
  recalcula el precio en todas las listas activas, **solo donde `is_manual = false`** (`ART-03`). Por cada
  precio que cambió registra un `bulk_recalculation`.
- **Cambió solo el % de ganancia:** recalcula los precios automáticos (solo afecta a las listas con estrategia
  `product`).
- Los precios **manuales quedan intactos**.

Si el costo nuevo es igual al anterior (con tolerancia de medio centavo), no hace nada.

### Reactivar un artículo

Un artículo desactivado no recibe precio cuando se crea una lista (solo se calculan los activos). Al reactivarlo,
con el botón de activar o desde el formulario de edición, `PriceService::fillMissingPrices()` le crea el precio
automático en las listas activas donde todavía no tiene uno (`ART-12`). Los precios que ya tenía, manuales o no,
no se tocan.

## Flujo 3: Fijar un precio a mano

En el detalle de una lista, `POST /price-lists/{lista}/override-price` (`ART-04`): guarda el precio, lo marca
`is_manual = true` y registra un `price_override`. Acepta cualquier valor mayor a 0 (cero se rechaza): **no se compara con el costo**
(el piso contra el costo se aplica recién al vender, ver [ventas.md](ventas.md)).

## Flujo 4: Recalcular una lista

`POST /price-lists/{lista}/recalculate` con una estrategia (`ART-05`):

| Estrategia | Qué hace |
|---|---|
| `all` ("Recalcular todos") | Aplica la fórmula a todos los artículos activos, **pisa los manuales** y los vuelve a automáticos |
| `auto_only` ("Solo automáticos") | Recalcula solo donde `is_manual = false`; respeta lo editado a mano |

En ambos casos usa la estrategia de la propia lista. Solo se recalculan los artículos **activos**.

## Flujo 5: Crear y editar una lista

- **Crear** (`ART-02`): nombre, porcentaje, estrategia y si es la predeterminada del POS o de la tienda.
  Marcar una como predeterminada **desmarca a la anterior**. Al guardar, calcula el precio de todos los
  artículos activos (`recalculate all`).
- **Editar:** mismas reglas. Si cambió el porcentaje (a partir de medio punto de diferencia) o la estrategia,
  recalcula con `auto_only`: los precios manuales se respetan.

## Flujo 6: Eliminar una lista

`DELETE /price-lists/{lista}` (`ART-06`) se rechaza si la lista:

1. tiene **ventas asociadas**;
2. es la **última activa**;
3. es la predeterminada del POS o de la tienda (hay que asignar otra antes).

Si se elimina, es **borrado lógico** (también sus precios): se conserva todo y se puede restaurar.

## Cómo usa cada canal las listas

| Canal | Qué lista usa |
|---|---|
| **POS** | La que el vendedor elige al armar la venta; la pantalla propone la `default_pos`. **La lista es obligatoria**: sin lista no se factura. El precio de cada línea sale de ahí (puede bajarse, nunca por debajo del costo) y se **copia a la línea de la venta** (`unit_price`): los cambios futuros no tocan ventas pasadas. La venta guarda además su `price_list_id` |
| **Tienda online** | La `default_ecommerce`; si no hay, la del POS; si tampoco, la primera lista del artículo; si no está en ninguna, `0`. Ver [ecommerce.md](ecommerce.md) |

## Reglas

1. Siempre debe haber al menos una lista activa, con una predeterminada del POS y otra de la tienda (se
   impone al eliminar).
2. El precio de una lista nunca es nulo.
3. Un precio manual solo lo pisa un "Recalcular todos".
4. Una venta guarda el precio al que se vendió, no la lista.

## Gaps conocidos

| Qué | Detalle |
|---|---|
| **El historial de precios no se consulta en ningún lado** | `price_history` se escribe en cada cambio, pero ninguna pantalla ni reporte lo lee |
| **Sin reporte de márgenes** | La pantalla de la lista muestra el margen de cada artículo (`(precio − costo) / costo`), pero no hay un reporte aparte ni una alerta cuando un precio manual queda bajo el costo |
| **Porcentaje sin límite** | La lista acepta cualquier número en `percentage`, incluso negativo |
| **Las listas no se pueden activar ni desactivar** | La tabla `price_lists` tiene el campo `active`, pero el formulario de listas no lo acepta, así que desde la pantalla todas las listas quedan activas. Si algún día se agrega ese interruptor, hay que completar los precios que falten al activar una lista: hoy una lista inactiva no recibe los precios de los artículos nuevos, y al activarla seguirían sin precio hasta apretar «Recalcular» |
| **Las compras no actualizan el costo** | El costo del artículo se cambia a mano; recibir una orden de compra o usar el asistente de compras no lo modifica ([compras.md](compras.md)) |
