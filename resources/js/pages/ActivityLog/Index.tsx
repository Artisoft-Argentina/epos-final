import { DataTable, type Column } from '@/components/data-table';
import { PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import type { PaginationLink } from '@/types';
import { Head, router } from '@inertiajs/react';

type Values = Record<string, unknown>;

interface Properties {
    label?: string;
    attributes?: Values;
    old?: Values;
    added?: string[];
    removed?: string[];
    duplicate?: string;
    sales?: number;
    quotes?: number;
}

interface Activity {
    id: number;
    log_name: string;
    description: string;
    subject_type: string | null;
    subject_id: string | null;
    properties: Properties;
    created_at: string;
    causer?: { name: string } | null;
}

interface Option {
    value: string;
    label: string;
}

interface Props {
    activities: { data: Activity[]; links: PaginationLink[]; current_page: number; last_page: number };
    filters: { module: string | null; user: string | null };
    modules: Option[];
    users: { id: string; name: string }[];
}

const ACTIONS: Record<string, string> = {
    created: 'Creó',
    updated: 'Modificó',
    deleted: 'Eliminó',
    restored: 'Restauró',
    role_changed: 'Cambió el rol de',
    password_changed: 'Cambió la contraseña de',
    permissions_changed: 'Cambió los permisos del rol',
    renamed: 'Renombró el rol',
    merged: 'Unió clientes en',
    mercadopago_changed: 'Cambió la configuración de',
    afip_request_generated: 'Generó el pedido de certificado de',
    afip_certificate_installed: 'Instaló el certificado de',
    received: 'Recibió',
    dispatched: 'Despachó',
    cancelled: 'Canceló',
    delivered: 'Completó la entrega de',
};

const ENTITIES: Record<string, string> = {
    ventas: 'la venta',
    default: 'la venta',
    clientes: 'el cliente',
    articulos: 'el artículo',
    proveedores: 'el proveedor',
    almacenes: 'el almacén',
    'puntos-venta': 'el punto de venta',
    'listas-precios': 'la lista de precios',
    usuarios: 'el usuario',
    roles: '',
    empresa: 'la empresa',
    compras: 'la orden de compra',
    transferencias: 'la transferencia',
    entregas: 'la entrega de la venta',
};

const FIELDS: Record<string, string> = {
    business_name: 'Razón social',
    fantasy_name: 'Nombre de fantasía',
    name: 'Nombre',
    tax_id: 'CUIT',
    dni: 'DNI',
    phone: 'Teléfono',
    cellphone: 'Celular',
    email: 'Email',
    address: 'Domicilio',
    zip_code: 'Código postal',
    tax_status: 'Condición IVA',
    credit: 'Crédito',
    active: 'Activo',
    notes: 'Notas',
    user_id: 'Usuario de la tienda',
    sku: 'Código',
    cost: 'Costo',
    markup_percent: 'Margen',
    tax_rate: 'IVA',
    min_stock: 'Stock mínimo',
    unit: 'Unidad',
    published: 'Publicado',
    percentage: 'Porcentaje',
    pos_number: 'Número de punto de venta',
    is_default: 'Predeterminado',
    point_of_sale_id: 'Punto de venta',
    role: 'Rol',
    trade_name: 'Nombre comercial',
    gross_income_tax: 'Ingresos brutos',
    afip_environment: 'Ambiente ARCA',
};

const formatValue = (value: unknown): string => {
    if (value === null || value === undefined || value === '') {
        return '—';
    }
    if (typeof value === 'boolean') {
        return value ? 'Sí' : 'No';
    }
    return String(value);
};

/** Lista legible de lo que cambió: "Teléfono: 111 → 222", permisos agregados y quitados, o lo que se unió. */
function Changes({ activity }: { activity: Activity }) {
    const { attributes, old, added, removed, duplicate, sales, quotes } = activity.properties ?? {};
    const lines: string[] = [];

    if (activity.description === 'updated' || activity.description === 'role_changed' || activity.description === 'renamed') {
        Object.entries(attributes ?? {}).forEach(([field, value]) => {
            lines.push(`${FIELDS[field] ?? field}: ${formatValue(old?.[field])} → ${formatValue(value)}`);
        });
    }
    if (added?.length) {
        lines.push(`Agregó: ${added.join(', ')}`);
    }
    if (removed?.length) {
        lines.push(`Quitó: ${removed.join(', ')}`);
    }
    if (duplicate) {
        lines.push(`Unió «${duplicate}» (${sales ?? 0} ventas, ${quotes ?? 0} presupuestos)`);
    }

    if (lines.length === 0) {
        return <span className="text-muted-foreground">—</span>;
    }

    return (
        <ul className="flex flex-col gap-0.5 text-xs">
            {lines.map((line) => (
                <li key={line}>{line}</li>
            ))}
        </ul>
    );
}

export default function Index({ activities, filters, modules, users }: Props) {
    const moduleLabel = (logName: string) => modules.find((m) => m.value === logName)?.label ?? (logName === 'default' ? 'Ventas' : logName);

    const applyFilter = (params: Record<string, string>) => {
        router.get(route('activity-log.index'), { ...filters, ...params }, { preserveState: true, replace: true });
    };

    const columns: Column<Activity>[] = [
        {
            key: 'created_at',
            header: 'Fecha',
            render: (row) => <span className="text-xs text-muted-foreground tabular-nums">{new Date(row.created_at).toLocaleString('es-AR')}</span>,
        },
        {
            key: 'causer',
            header: 'Usuario',
            render: (row) => <span className="font-medium text-foreground">{row.causer?.name || 'Sistema'}</span>,
        },
        {
            key: 'log_name',
            header: 'Módulo',
            render: (row) => <Badge variant="secondary">{moduleLabel(row.log_name)}</Badge>,
        },
        {
            key: 'description',
            header: 'Acción',
            render: (row) => {
                const action = ACTIONS[row.description] ?? row.description;
                const entity = ENTITIES[row.log_name] ?? '';
                const label = row.properties?.label;
                return (
                    <span className="text-foreground">
                        {action} {entity} {label && <strong>{label}</strong>}
                    </span>
                );
            },
        },
        {
            key: 'changes',
            header: 'Cambios',
            render: (row) => <Changes activity={row} />,
        },
    ];

    return (
        <AppLayout>
            <Head title="Registro de Actividad" />
            <div className="flex flex-col gap-6 p-6">
                <PageHeader title="Registro de Actividad" description="Quién cambió qué y cuándo" />
                <div className="flex flex-col gap-3 sm:flex-row">
                    <Select value={filters.module ?? 'all'} onValueChange={(v) => applyFilter({ module: v === 'all' ? '' : v })}>
                        <SelectTrigger className="w-full sm:w-56">
                            <SelectValue placeholder="Módulo" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">Todos los módulos</SelectItem>
                            {modules.map((m) => (
                                <SelectItem key={m.value} value={m.value}>
                                    {m.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <Select value={filters.user ?? 'all'} onValueChange={(v) => applyFilter({ user: v === 'all' ? '' : v })}>
                        <SelectTrigger className="w-full sm:w-56">
                            <SelectValue placeholder="Usuario" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">Todos los usuarios</SelectItem>
                            {users.map((u) => (
                                <SelectItem key={u.id} value={u.id}>
                                    {u.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>
                <DataTable columns={columns} data={activities.data} keyExtractor={(row) => row.id} emptyMessage="No hay actividad registrada." />
            </div>
        </AppLayout>
    );
}
