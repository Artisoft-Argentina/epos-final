# Convenciones de código

Fuente única de las reglas de código de EPOS. Aplica a quien contribuye y a los asistentes de IA
(`CLAUDE.md` y `AGENTS.md` apuntan acá). Para levantar el entorno y correr los tests, ver
[setup-local.md](setup-local.md).

## Índice

1. [Idioma](#1-idioma)
2. [Naming y capa de datos](#2-naming-y-capa-de-datos)
3. [Backend](#3-backend)
4. [Frontend](#4-frontend)
5. [Casos de prueba](#5-casos-de-prueba)
6. [Calidad antes del PR](#6-calidad-antes-del-pr)

---

## 1. Idioma

| Contexto | Idioma |
|---|---|
| Código: clases, métodos, variables, rutas, columnas de BD, relaciones | **Inglés** |
| Archivos, componentes, props y funciones de React | **Inglés** |
| Texto visible al usuario: toasts, labels, errores de validación | **Español** |
| Comentarios | Español o inglés |

---

## 2. Naming y capa de datos

| Elemento | Regla | Ejemplo |
|---|---|---|
| Modelo | Singular, PascalCase | `Customer`, `SalePayment` |
| Relación | Inglés, camelCase | `customer()`, `payments()` |
| Controller | Singular + `Controller`. Métodos estándar `index/create/store/show/edit/update/destroy`; extra en camelCase | `toggleActive`, `exportExcel` |
| Ruta | Plural, kebab-case, inglés | `/customers/{customer}/account-statement` |
| Nombre de ruta | Con punto | `customers.toggle-active` |
| Parámetro de ruta | Singular | `{customer}`, `{sale}` |
| Tabla | Plural, snake_case | `sale_payments`, `price_lists` |
| Columna | snake_case | `business_name`, `tax_id` |
| Foreign key | `{model}_id` | `customer_id` |
| Booleano | Prefijo descriptivo, nunca `flag` | `active`, `is_authorized` |
| Variable PHP | camelCase | `$businessName`, `$salesByMonth` |

### Toda la capa de datos va en inglés

Columnas, atributos de modelos, claves de pivot y props que el backend envía a Inertia. No se mezclan
idiomas en el mismo recorrido.

| Modelo | Atributos canónicos |
|---|---|
| `Customer` | `business_name`, `fantasy_name`, `tax_id`, `dni`, `phone`, `email`, `address`, `tax_status` |
| `Product` | `name`, `sku`, `price`, `description`, `unit`, `tax_rate`, `barcode`, `min_stock`, `images`, `category`, `brand`, `priceLists` |
| `Sale` | `invoice_number`, `pos_number`, `voucher_letter`, `total`, `subtotal`, `customer`, `products`, `deliveries`, `sale_type` |
| `Delivery` | `quantity`, `delivery_date`, `actual_delivery_date`, `status`, `warehouse`, `product`, `sale` |
| `Order` | `order_number`, `pos_number`, `date`, `total`, `supplier`, `products`, `warehouse` |
| Categorías y marcas | `name` |

Si aparece código con nombres viejos (`razonsocial`, `nombre`, `cuit`, `numfactura`, `articulo.articulo`,
`codarticulo`, `precio`, `listas_precios`), es deuda heredada: corregirlo a esta convención.

Las variables locales en español son aceptables cuando aportan claridad de dominio (`$factura`,
`$articulo`), pero los **atributos** que se acceden son siempre en inglés (`$factura->invoice_number`). En
los módulos ya migrados las variables acompañan al modelo (`$sale`, `$delivery`).

### Migración a inglés: módulo por módulo

En los módulos ya migrados el inglés llega hasta la URL, los controllers y las carpetas de páginas. En los
que faltan siguen valiendo los nombres en español (`/articulos`, `ArticuloController`,
`Articulos/Create.tsx`) hasta que les toque.

- **Ventas: migrado.** `/sales`, `/quotes`, `/deliveries`, `sales.*`, `SaleController`, `Sales/`, etc.
- **Pendiente en ventas:** los campos del payload de entregas (`entregas`, `articulo_id`, `cantidad`,
  `fecha_entrega`, `observaciones`), porque obligan a tocar también los formularios.

### Permisos: se quedan en español, a propósito

`can:ventas.index`, `can:pagos.create`, `can:entregas.marcar-entregada`. Están desplegados en producción y
renombrarlos exige coordinar una migración por tenant con el deploy; en esa ventana los usuarios reciben
403 sin que quede un error registrado, a cambio de un beneficio solo estético.

**Un permiso nuevo se nombra en español aunque su ruta esté en inglés.** El nombre del permiso es el
string de `can:`, no el `->name()` de la ruta. El mapa de roles y permisos está en
`config/custom/permissions.php`.

---

## 3. Backend

### Arquitectura

**Controllers delgados.** Solo deben recibir el request, validar la entrada, llamar al Service
correspondiente y retornar la respuesta (Inertia render o redirect). **No deben contener lógica de
negocio**: nada de crear el modelo y encadenar a mano envío de mails, listas de precios por defecto, etc.

```php
public function store(Request $request): RedirectResponse
{
    $request->validate($this->rules($request));
    $this->customerService->create($request->validated());

    return redirect()->route('customers.index')->with('success', 'Cliente creado correctamente.');
}
```

**Services.** La lógica de negocio va en `app/Services/`, con nombre `{Model}Service` (`CustomerService`,
`SaleService`). Ahí viven también las transacciones (`DB::transaction`) y el `lockForUpdate()` en
operaciones concurrentes, como la numeración de comprobantes.

**Validaciones.** Las reglas van en un método privado `rules(Request $request): array` dentro del
controller, o en un `FormRequest` si son complejas o reutilizables. Las reglas pueden depender del request
(por ejemplo, `tax_id` obligatorio solo si `person_type` es `juridica`).

### Modelos

- Definir siempre `$fillable` explícitamente. Nunca usar `$guarded = []`.
- Definir `$casts` para los tipos que no son string: booleans, decimals y dates.
- Relaciones siempre en inglés y con tipo de retorno implícito.
- Usar `SoftDeletes` en los modelos que no deben eliminarse físicamente.

### Migraciones

- **En desarrollo sin producción:** modificar la migración existente y correr `migrate:fresh --seed`.
- **En producción:** crear una migración incremental nueva, **nunca modificar las existentes**.
- Las columnas nuevas siempre `nullable()`, salvo que sean estrictamente requeridas.
- Comentar el propósito de las columnas no obvias.
- Una sola carpeta, `database/migrations/` (sin subcarpetas), que se corre con `php artisan migrate`.

> Hoy EPOS ya tiene tenants en producción: una migración que se desplegó se trata siempre como "en
> producción". Solo se edita una migración existente si nunca llegó a ningún ambiente.

### Rutas

- Usar `Route::resource()` cuando aplique y agregar las rutas adicionales por separado
  (`Route::patch('customers/{customer}/toggle-active', ...)->name('customers.toggle-active')`).
- Van en `routes/web.php`, cada una con su permiso `can:` (ver [permisos](#permisos-se-quedan-en-español-a-propósito)).

### Respuestas

- **Inertia:** `Inertia::render('Customers/Index', ['customers' => $customers, 'filters' => $request->only([...])])`.
- **Redirect con toast:** `redirect()->route('customers.index')->with('success', 'Cliente creado correctamente.')`,
  o `back()->with('success', ...)`.
- **JSON (APIs):** `response()->json(['data' => $result])`; en error, `response()->json(['error' => '...'], 422)`.

### Otros

- **Single-tenant.** No hay multi-tenancy (se quitó `stancl/tenancy`). Cada empresa es un deploy separado,
  con su propia base PostgreSQL y dominio.
- **Exports** en `app/Exports/`: `maatwebsite/excel` para Excel y `barryvdh/laravel-dompdf` para PDF.
- **Logs y actividad:** usar `spatie/laravel-activitylog` para registrar operaciones importantes. No usar
  `Log::info()` para lógica de negocio, solo para debugging temporal.

### Buenas prácticas Laravel

- **Siempre `$request->validated()`.** Nunca `$request->all()` al crear o actualizar modelos.
- **Eager loading, sin N+1.** Siempre `with()` cuando se acceden relaciones en colecciones
  (`Customer::with(['city', 'state'])->paginate(15)`).
- **Paginación obligatoria en los index.** Nunca `->get()` sin límite en un listado; siempre
  `->paginate(15)->withQueryString()`.
- **Query scopes** para los filtros reutilizables (`scopeActive`, `scopeSearch`), en el modelo y no
  repetidos en cada controller: `$query->active()->search($request->search)`.
- **Inyección de dependencias por constructor** (`private readonly CustomerService $customerService`).
  Nunca instanciar con `new` dentro de un método.
- **Type hints siempre**: parámetros y retornos de todos los métodos (`create(array $data): Customer`,
  `findByTaxId(string $taxId): ?Customer`).
- **Accessors** para las transformaciones de datos: van en el modelo (`Attribute::make(get: ...)`), no en
  controllers ni en vistas.
- **Policies para la autorización.** La lógica va en Policies, no en controllers: `$this->authorize('update',
  $customer)` y nunca `if (auth()->user()->role !== 'admin') abort(403)`. Además, cada ruta lleva su `can:`.
- **Events y Listeners** para las acciones secundarias al flujo principal (emails, notificaciones, logs
  externos): `event(new CustomerCreated($customer))` en el Service y un Listener que la atienda. No inline
  en el controller o el service.
- **Route Model Binding siempre**, en lugar de buscar a mano con `findOrFail($id)`.

---

## 4. Frontend

### Design system

El design system de EPOS está definido en:

- [design-system/DESIGN.md](design-system/DESIGN.md): tokens, colores, tipografía, spacing, radius, sombras.
- [design-system/DESIGN-CONCEPTUAL.md](design-system/DESIGN-CONCEPTUAL.md): principios visuales y guía conceptual.
- `design_system/ui-kit.html`: referencia visual HTML de todos los componentes.
- `design_system/clients-ui-base/` y `design_system/products-ui-base/`: ejemplos de pantallas base por módulo.

**Antes de implementar cualquier pantalla nueva, consultar estos archivos.** La implementación de
referencia, con los componentes reales, está en `resources/js/pages/design-system.tsx`.

### Componentes

**Regla principal:** usar siempre los componentes existentes en `resources/js/components/ui/`. Nunca crear
estilos custom inline ni clases hardcodeadas que dupliquen lo que ya existe.

Disponibles en `resources/js/components/ui/`:

| Componente | Qué es |
|---|---|
| `alert` | Alertas semánticas (info, success, warning, destructive) |
| `badge` | Badges con variantes: default, success, warning, destructive, info, pending, outline |
| `button` | Botones: default, secondary, outline, ghost, destructive, destructive-soft |
| `card` | `Card`, `CardHeader`, `CardContent`, `CardTitle`, `CardDescription`, `CardFooter` |
| `checkbox` | Checkbox |
| `combobox` | Selector con búsqueda |
| `dialog` | Modal / Dialog |
| `input` | Input, con soporte para `startIcon`, `error` y `success` |
| `label` | Label |
| `select` | `Select`, `SelectTrigger`, `SelectContent`, `SelectItem` |
| `separator` | Separador visual |
| `switch` | Toggle switch |
| `tabs` | Tabs con variantes `pill` y `underline` |
| `textarea` | Textarea |
| `tooltip` | Tooltip |

Y en `resources/js/components/`:

| Componente | Qué es |
|---|---|
| `action-button` | Botón de acción con tooltip (para tablas) |
| `data-table` | Tabla de datos con Card integrada |
| `delete-confirmation-dialog` | Dialog de confirmación de eliminación |
| `form-field` | Wrapper de campo de formulario con label y error |
| `page-header` | Header de página con título, descripción y acciones |
| `pagination` | Paginación |

**Cuándo crear un componente nuevo:** solo si no existe y se va a reutilizar en más de una pantalla. Debe
seguir el mismo patrón de shadcn/ui y usar los tokens del design system.

También: `fetch` nativo con el header `X-CSRF-TOKEN` (de `<meta name="csrf-token">`) para los endpoints
propios; no se usa axios.

### Tokens y colores

Usar siempre las variables CSS definidas en `resources/css/app.css` a través de las clases de Tailwind.

```tsx
// ✅ Correcto
className="bg-primary text-primary-foreground"
className="bg-success-soft text-success"
className="bg-destructive-soft text-destructive"
className="bg-info-soft text-info"
className="text-muted-foreground"
className="border-border"

// ❌ Incorrecto: nunca hardcodear colores
className="bg-emerald-50 text-emerald-600"
className="bg-blue-100 text-blue-700"
className="text-[#0B7D6E]"
className="bg-gray-100" // usar bg-muted
```

### Layouts de pantallas

**Listado (Index):**
1. `PageHeader` con título, descripción y botón de acción principal.
2. KPI cards (si aplica), con el patrón de `design-system.tsx` sección 7.
3. Filtros y búsqueda.
4. `DataTable` con columnas y paginación.

**Formulario (Create / Edit):**
1. Breadcrumb manual (`Link > ChevronRight > span`).
2. Header con título, descripción y botones Cancelar/Guardar.
3. Grid `lg:grid-cols-3`: columna izquierda (2/3) con las secciones principales y columna derecha (1/3) con
   los datos secundarios.
4. Secciones con `Card gap-0 py-0`, con `CardHeader border-b` y `CardContent`.
5. Botones de acción repetidos al final del formulario.

**Detalle (Show):**
1. Breadcrumb.
2. `PageHeader` con nombre, badge de estado y acciones.
3. Cards de resumen / KPIs.
4. `Tabs variant="underline"` con el contenido por sección.

### Cards

Cuando se usa una Card con header y content propios, neutralizar el padding por defecto:
`Card className="gap-0 py-0"`, `CardHeader className="border-b border-border px-6 py-4"` y
`CardContent className="px-6 py-5"`. El título lleva un ícono (`size-4 text-primary`) y
`text-base font-semibold`.

### Tablas

Usar siempre el componente `DataTable`. No construir tablas HTML custom. Columnas estándar:

- Texto principal: `font-medium text-foreground`.
- Texto secundario: `text-muted-foreground`.
- Números: `tabular-nums`.
- Estados: `Badge` con variante semántica.
- Acciones: `ActionButton` con `Tooltip`.

### Formularios

- Usar `FormField` para cada campo (incluye label, error y hint).
- Usar `Input`, `Select`, `Combobox`, `Textarea`, `Switch` y `Checkbox` de `components/ui/`.
- Campos obligatorios: prop `required` en `FormField`.
- Errores de validación: prop `error` en `FormField` e `Input`.

### Breadcrumb

Todas las pantallas de detalle, creación y edición deben tener breadcrumb: un `Link` al módulo
(`hover:text-primary transition-colors`), un `ChevronRight` (`size-3.5`) y un `span` con la página actual
(`text-foreground font-medium`), todo en `text-sm text-muted-foreground`.

### Iconografía

Usar exclusivamente **Lucide React** (`lucide-react`). Tamaños estándar: `size-4` en formularios y texto,
`size-3.5` en acciones de tabla, `size-5` en KPIs.

### TypeScript

- **Tipado de props:** siempre una `interface` para las props de cada página y componente. Nunca `any`
  (`{ customers, filters }: any`). La única excepción aceptada son los `links` de la paginación de Laravel.
- **`interface` vs `type`:** `interface` para props de componentes y objetos de dominio (`Customer`, `Sale`,
  `Product`); `type` para uniones, aliases simples o tipos utilitarios (`type PersonType = 'fisica' | 'juridica'`).
- **Nullabilidad explícita:** siempre indicar cuándo un campo puede ser nulo (`fantasy_name: string | null`,
  `city: { id: number; name: string } | null`) y verificarlo antes de usarlo. Nunca asumir que existe.
- **Evitar:**
  - `any`: usar `unknown` con narrowing si el tipo es realmente desconocido.
  - `as any` para forzar tipos: indica un problema de diseño; tipar bien desde el origen.
  - `// @ts-ignore`: resolver el problema real.
  - Tipos inline complejos en JSX: extraerlos a una `interface`.
- **Tipado de retorno:** tipar el retorno de las funciones cuando no es obvio por inferencia
  (`const fmt = (n: number): string => ...`).

### Consistencia visual

- Border radius: definido por `--radius` en `app.css` (12px base).
- Sombras: `shadow-sm` en las cards, nunca sombras custom.
- Spacing: múltiplos de 4 (`gap-4`, `gap-6`, `p-4`, `p-6`).
- Tipografía: Instrument Sans, definida en `app.css`; no se importa manualmente.

### Modales vs. páginas completas

**Usar Modal (`Dialog`) cuando:**
- El formulario tiene **hasta 5 campos simples**.
- La acción es **rápida y contextual**: el usuario no debe perder el contexto de la pantalla actual.
- Son entidades **secundarias o auxiliares**: categorías, marcas, roles, pagos, imágenes.
- Se requiere **confirmación de una acción**: eliminar, activar, cambiar estado.

**Usar Página completa (Create/Edit) cuando:**
- El formulario tiene **más de 5 campos** o múltiples secciones.
- La entidad es **principal del sistema**: clientes, productos, ventas, compras, proveedores.
- El formulario tiene **lógica condicional** o relaciones complejas.
- El usuario necesita **concentración total** en la tarea.

| Caso | Recomendación |
|---|---|
| Crear categoría, marca, rol | Modal |
| Crear/editar cliente, producto, venta | Página completa |
| Registrar un pago | Modal |
| Confirmar eliminación | Modal (`DeleteConfirmationDialog`) |
| Agregar imagen a producto | Modal |
| Toggle de estado activo/inactivo | Inline (sin modal) |

**Reglas de implementación del modal:**
- Usar siempre el componente `Dialog` de `components/ui/dialog.tsx`.
- Todo modal debe tener `DialogTitle` y los botones Cancelar y Confirmar/Guardar.
- `DialogDescription` es opcional, pero recomendado para acciones destructivas.
- **No anidar modales.**
- El botón de confirmación refleja la acción: "Guardar", "Eliminar", "Confirmar". Nunca "OK".
- Estructura: `Dialog` → `DialogContent` → `DialogHeader` (`DialogTitle`, `DialogDescription`) → campos →
  `DialogFooter` (`Button variant="outline"` para Cancelar y `Button disabled={processing}` para Guardar).

---

## 5. Casos de prueba

Lo que cada usuario puede hacer, y qué tiene que pasar, está en un documento por módulo en
[../casos-prueba](../casos-prueba/README.md). Toda feature suma o actualiza sus casos **antes de
programar**, y escribe el test de los críticos y los altos con el código del caso al principio del nombre.
Con Claude, la skill `casos-prueba` escribe los tests a partir del documento.

```bash
make e2e             # todos (o, sin make: bash docker/e2e/correr.sh)
make e2e f=VEN       # un módulo; f=VEN-1 una sección, f=VEN-1.1 un caso
```

Dice qué casos pasan, cuáles fallan, cuáles no tienen test y qué rutas nuevas no están en ningún caso. En
Windows se corre desde Git Bash. Qué instalar y cómo correrlo en cada sistema:
[../casos-prueba/como-correr.md](../casos-prueba/como-correr.md). Usa una base descartable, así que no toca
los datos locales. Necesita el front compilado.

---

## 6. Calidad antes del PR

El orden del CI de lint es **Pint → Prettier → ESLint**; después corren los tests con Pest. Los comandos
están en [setup-local.md](setup-local.md#calidad-y-tests).

**SonarQube en local.** Antes de abrir un PR, la rama tiene que aprobar el análisis (con los contenedores
levantados): `make sonar`, o `npm run sonar`. Compara la rama con `dev` y lista los problemas nuevos. La
primera vez descarga alrededor de 1 GB.

| Condición, solo sobre el código nuevo | Límite |
|---|---|
| Problemas | 0 |
| Cobertura del backend | 80 % o más |
| Código duplicado | 3 % o menos |

- El detalle está en `http://127.0.0.1:9000`. El usuario y la clave se generan en `~/.artisoft-sonar.env`.
- Los registros quedan en `.sonar/`, fuera de git. Para apagarlo: `make sonar-down`.
- Si un aviso es incorrecto, no lo silencies en el código: explicalo en el PR.
