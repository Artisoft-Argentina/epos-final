import { DataTable, type Column } from '@/components/data-table';
import { PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { usePermission } from '@/hooks/use-permission';
import AppLayout from '@/layouts/app-layout';
import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    Building2,
    ChevronRight,
    CreditCard,
    Download,
    Edit,
    FileText,
    Link2,
    Mail,
    MapPin,
    Phone,
    Receipt,
    ShoppingBag,
    Smartphone,
    StickyNote,
    TrendingDown,
    Unlink,
    User,
    Wallet,
} from 'lucide-react';

/**
 * Movimiento del estado de cuenta: la venta es un débito, cada pago un crédito
 * y la anulación compensa el saldo de una venta cancelada. `balance` es el
 * saldo acumulado que ya viene calculado del backend.
 */
interface Movement {
    date: string;
    type: 'sale' | 'payment' | 'cancellation';
    description: string;
    sale_id: string;
    can_open: boolean;
    debit: number;
    credit: number;
    balance: number;
}
interface Customer {
    id: string;
    business_name: string;
    fantasy_name: string | null;
    person_type: string;
    tax_id: string | null;
    dni: string | null;
    email: string | null;
    phone: string | null;
    cellphone: string | null;
    address: string | null;
    zip_code: string | null;
    tax_status: string;
    notes: string | null;
    active: boolean;
    credit: number;
    created_at: string;
    city: { id: string; name: string } | null;
    state: { id: string; name: string } | null;
}
interface Summary {
    total_sales: number;
    total_paid: number;
    balance_due: number;
    credit: number;
}
interface LinkedUser {
    id: string;
    name: string;
    email: string;
}
interface Props {
    customer: Customer;
    linked_user: LinkedUser | null;
    movements: Movement[];
    summary: Summary;
}

// Los importes decimales viajan como string (columnas numeric de Postgres):
// hay que convertirlos antes de formatear u operar.
const fmt = (n: number | string) => `$${Number(n).toLocaleString('es-AR', { minimumFractionDigits: 2 })}`;

function InfoRow({ icon: Icon, label, value }: { icon: React.ElementType; label: string; value: string }) {
    return (
        <div className="flex gap-3">
            <Icon className="mt-0.5 size-4 shrink-0 text-muted-foreground" />
            <div>
                <p className="mb-0.5 text-xs text-muted-foreground">{label}</p>
                <p className="text-sm text-foreground">{value}</p>
            </div>
        </div>
    );
}

export default function Show({ customer, linked_user: linkedUser, movements, summary }: Props) {
    const { can } = usePermission();
    const linkForm = useForm({ email: '' });

    const address = [customer.address, customer.city?.name, customer.state?.name, customer.zip_code].filter(Boolean).join(', ');

    const movementColumns: Column<Movement>[] = [
        {
            key: 'date',
            header: 'Fecha',
            render: (row) => (
                <span className="text-sm text-foreground tabular-nums">{new Date(`${row.date}T00:00:00`).toLocaleDateString('es-AR')}</span>
            ),
        },
        {
            key: 'description',
            header: 'Concepto',
            render: (row) => {
                const label = (
                    <span className={row.type === 'cancellation' ? 'text-sm text-muted-foreground line-through' : 'text-sm text-foreground'}>
                        {row.description}
                    </span>
                );

                return row.type === 'sale' && row.can_open && can('ventas.show') ? (
                    <Link href={route('sales.show', row.sale_id)} className="hover:underline">
                        {label}
                    </Link>
                ) : (
                    label
                );
            },
        },
        {
            key: 'debit',
            header: 'Débito',
            align: 'right',
            render: (row) => <span className="text-foreground tabular-nums">{row.debit ? fmt(row.debit) : '—'}</span>,
        },
        {
            key: 'credit',
            header: 'Crédito',
            align: 'right',
            render: (row) => <span className="text-success tabular-nums">{row.credit ? fmt(row.credit) : '—'}</span>,
        },
        {
            key: 'balance',
            header: 'Saldo',
            align: 'right',
            render: (row) => <span className="font-medium text-foreground tabular-nums">{fmt(row.balance)}</span>,
        },
    ];

    const summaryCards = [
        { label: 'Total Ventas', value: fmt(summary.total_sales), icon: ShoppingBag, iconBg: 'bg-primary/10', iconColor: 'text-primary' },
        { label: 'Total Cobrado', value: fmt(summary.total_paid), icon: Wallet, iconBg: 'bg-success-soft', iconColor: 'text-success' },
        {
            label: 'Saldo Pendiente',
            value: fmt(summary.balance_due),
            icon: TrendingDown,
            iconBg: 'bg-destructive-soft',
            iconColor: 'text-destructive',
        },
        { label: 'Crédito a Favor', value: fmt(summary.credit), icon: CreditCard, iconBg: 'bg-info-soft', iconColor: 'text-info' },
    ];

    return (
        <AppLayout>
            <Head title={customer.business_name} />
            <div className="flex flex-col gap-6 p-6">
                <div className="flex items-center gap-1.5 text-sm text-muted-foreground">
                    <Link href={route('customers.index')} className="transition-colors hover:text-primary">
                        Clientes
                    </Link>
                    <ChevronRight className="size-3.5" />
                    <span className="font-medium text-foreground">{customer.business_name}</span>
                </div>

                <PageHeader
                    title={customer.business_name}
                    description={`Cliente desde ${new Date(customer.created_at).toLocaleDateString('es-AR', { year: 'numeric', month: 'long' })}`}
                    actions={
                        <div className="flex items-center gap-2">
                            <Badge variant={customer.active ? 'success' : 'secondary'} dot>
                                {customer.active ? 'Activo' : 'Inactivo'}
                            </Badge>
                            {can('customers.export-excel') && (
                                <a href={route('customers.export-excel', customer.id)}>
                                    <Button variant="outline" size="sm">
                                        <Download className="size-4" /> Excel
                                    </Button>
                                </a>
                            )}
                            {can('customers.export-pdf') && (
                                <a href={route('customers.export-pdf', customer.id)}>
                                    <Button variant="outline" size="sm">
                                        <FileText className="size-4" /> PDF
                                    </Button>
                                </a>
                            )}
                            {can('customers.edit') && (
                                <Link href={route('customers.edit', customer.id)}>
                                    <Button size="sm">
                                        <Edit className="size-4" /> Editar
                                    </Button>
                                </Link>
                            )}
                        </div>
                    }
                />

                {/* Summary cards */}
                <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
                    {summaryCards.map((m) => (
                        <Card key={m.label} className="gap-0 py-0">
                            <CardContent className="flex flex-col gap-3 px-4 py-4">
                                <div className="flex items-center gap-2.5">
                                    <div className={`size-8 rounded-full ${m.iconBg} flex items-center justify-center`}>
                                        <m.icon className={`size-4 ${m.iconColor}`} />
                                    </div>
                                    <span className="text-sm font-medium text-muted-foreground">{m.label}</span>
                                </div>
                                <p className="text-xl font-bold tracking-tight text-foreground tabular-nums">{m.value}</p>
                            </CardContent>
                        </Card>
                    ))}
                </div>

                {/* Tabs */}
                <Tabs defaultValue="general" variant="underline">
                    <TabsList>
                        <TabsTrigger value="general">General</TabsTrigger>
                        <TabsTrigger value="history">Historial Comercial</TabsTrigger>
                    </TabsList>

                    <TabsContent value="general">
                        <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
                            <Card className="gap-0 py-0">
                                <CardHeader className="border-b border-border px-6 py-4">
                                    <CardTitle className="flex items-center gap-2 text-base font-semibold">
                                        <Receipt className="size-4 text-primary" />
                                        Datos Fiscales
                                    </CardTitle>
                                </CardHeader>
                                <CardContent className="flex flex-col gap-4 px-6 py-5">
                                    <InfoRow
                                        icon={customer.person_type === 'juridica' ? Building2 : User}
                                        label="Tipo"
                                        value={customer.person_type === 'juridica' ? 'Persona Jurídica' : 'Persona Física'}
                                    />
                                    {customer.tax_id && <InfoRow icon={CreditCard} label="CUIT / CUIL" value={customer.tax_id} />}
                                    {customer.dni && <InfoRow icon={CreditCard} label="DNI" value={customer.dni} />}
                                    <InfoRow icon={FileText} label="Condición IVA" value={customer.tax_status} />
                                </CardContent>
                            </Card>

                            <div className="flex flex-col gap-6">
                                <Card className="gap-0 py-0">
                                    <CardHeader className="border-b border-border px-6 py-4">
                                        <CardTitle className="flex items-center gap-2 text-base font-semibold">
                                            <Phone className="size-4 text-primary" />
                                            Contacto
                                        </CardTitle>
                                    </CardHeader>
                                    <CardContent className="flex flex-col gap-4 px-6 py-5">
                                        {customer.email && <InfoRow icon={Mail} label="Email" value={customer.email} />}
                                        {customer.phone && <InfoRow icon={Phone} label="Teléfono" value={customer.phone} />}
                                        {customer.cellphone && <InfoRow icon={Smartphone} label="Celular" value={customer.cellphone} />}
                                        {!customer.email && !customer.phone && !customer.cellphone && (
                                            <p className="text-sm text-muted-foreground">Sin datos de contacto.</p>
                                        )}
                                    </CardContent>
                                </Card>

                                {(linkedUser || can('customers.link-user')) && (
                                    <Card className="gap-0 py-0">
                                        <CardHeader className="border-b border-border px-6 py-4">
                                            <CardTitle className="flex items-center gap-2 text-base font-semibold">
                                                <Link2 className="size-4 text-primary" />
                                                Usuario de la tienda
                                            </CardTitle>
                                        </CardHeader>
                                        <CardContent className="flex flex-col gap-4 px-6 py-5">
                                            {linkedUser ? (
                                                <>
                                                    <InfoRow icon={User} label={linkedUser.name} value={linkedUser.email} />
                                                    {can('customers.unlink-user') && (
                                                        <Button
                                                            variant="outline"
                                                            size="sm"
                                                            onClick={() =>
                                                                router.delete(route('customers.unlink-user', customer.id), { preserveScroll: true })
                                                            }
                                                        >
                                                            <Unlink className="size-4" /> Desvincular
                                                        </Button>
                                                    )}
                                                </>
                                            ) : (
                                                <form
                                                    className="flex flex-col gap-2"
                                                    onSubmit={(e) => {
                                                        e.preventDefault();
                                                        linkForm.post(route('customers.link-user', customer.id), {
                                                            preserveScroll: true,
                                                            onSuccess: () => linkForm.reset(),
                                                        });
                                                    }}
                                                >
                                                    <p className="text-sm text-muted-foreground">
                                                        Sin usuario vinculado. Ingresá el email del usuario para vincularlo.
                                                    </p>
                                                    <Input
                                                        type="email"
                                                        value={linkForm.data.email}
                                                        onChange={(e) => linkForm.setData('email', e.target.value)}
                                                        placeholder="email@ejemplo.com"
                                                        error={linkForm.errors.email}
                                                    />
                                                    <Button type="submit" size="sm" disabled={linkForm.processing}>
                                                        <Link2 className="size-4" /> Vincular
                                                    </Button>
                                                </form>
                                            )}
                                        </CardContent>
                                    </Card>
                                )}

                                <Card className="gap-0 py-0">
                                    <CardHeader className="border-b border-border px-6 py-4">
                                        <CardTitle className="flex items-center gap-2 text-base font-semibold">
                                            <MapPin className="size-4 text-primary" />
                                            Domicilio
                                        </CardTitle>
                                    </CardHeader>
                                    <CardContent className="flex flex-col gap-4 px-6 py-5">
                                        {address ? (
                                            <InfoRow icon={MapPin} label="Dirección" value={address} />
                                        ) : (
                                            <p className="text-sm text-muted-foreground">Sin domicilio registrado.</p>
                                        )}
                                    </CardContent>
                                </Card>
                            </div>

                            <Card className="gap-0 py-0">
                                <CardHeader className="border-b border-border px-6 py-4">
                                    <CardTitle className="flex items-center gap-2 text-base font-semibold">
                                        <StickyNote className="size-4 text-primary" />
                                        Observaciones
                                    </CardTitle>
                                </CardHeader>
                                <CardContent className="px-6 py-5">
                                    {customer.notes ? (
                                        <p className="text-sm whitespace-pre-wrap text-foreground">{customer.notes}</p>
                                    ) : (
                                        <p className="text-sm text-muted-foreground">Sin observaciones.</p>
                                    )}
                                </CardContent>
                            </Card>
                        </div>
                    </TabsContent>

                    <TabsContent value="history">
                        <DataTable
                            columns={movementColumns}
                            data={movements}
                            keyExtractor={(row, index) => index}
                            title="Historial Comercial"
                            description="Ventas y cobros del cliente, con el saldo acumulado."
                            emptyMessage="No se registraron movimientos para este cliente."
                            footer={
                                <div className="flex w-full items-center justify-between">
                                    <span className="text-sm text-muted-foreground">{movements.length} movimientos</span>
                                    <span className="text-sm font-medium tabular-nums">Saldo pendiente: {fmt(summary.balance_due)}</span>
                                </div>
                            }
                        />
                    </TabsContent>
                </Tabs>
            </div>
        </AppLayout>
    );
}
