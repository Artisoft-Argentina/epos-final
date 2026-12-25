import { ActionButton } from '@/components/action-button';
import { DataTable, type Column } from '@/components/data-table';
import { DeleteConfirmationDialog } from '@/components/delete-confirmation-dialog';
import { PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { usePermission } from '@/hooks/use-permission';
import AppLayout from '@/layouts/app-layout';
import type { SharedData } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { AlertTriangle, Edit, History, Package, Plus, SlidersHorizontal, Warehouse as WarehouseIcon } from 'lucide-react';
import { useEffect, useState } from 'react';
import { toast } from 'sonner';

interface Stock {
    id: string;
    quantity: number;
    calculated_quantity: number;
    product_id: string;
    warehouse_id: string;
    product?: { name: string; sku: string };
    warehouse?: { id: string; name: string; code: string };
}

interface WarehouseOption {
    id: string;
    name: string;
    code: string;
    is_default: boolean;
}

interface Props {
    stocks: Stock[];
    warehouses: WarehouseOption[];
    selected_warehouse_id: string | null;
}

interface AdjustState {
    stockId: string;
    productName: string;
    type: 'entry' | 'exit';
    quantity: string;
    reason: string;
}

export default function Index({ stocks, warehouses, selected_warehouse_id }: Props) {
    const page = usePage<SharedData>();
    const { can } = usePermission();
    const [adjustModal, setAdjustModal] = useState<AdjustState | null>(null);
    const [adjusting, setAdjusting] = useState(false);

    useEffect(() => {
        if (page.props.flash?.success) toast.success(page.props.flash.success);
        if (page.props.flash?.info) toast.info(page.props.flash.info);
        if (page.props.flash?.error) toast.error(page.props.flash.error);
    }, [page.props.flash]);

    const hasAnyDiff = stocks.some((s) => s.quantity !== s.calculated_quantity);

    const handleAdjustSubmit = () => {
        if (!adjustModal) return;
        if (!adjustModal.quantity || Number.parseInt(adjustModal.quantity) <= 0) {
            toast.error('La cantidad debe ser mayor a 0.');
            return;
        }
        if (!adjustModal.reason.trim()) {
            toast.error('El motivo es obligatorio.');
            return;
        }
        const quantity = adjustModal.type === 'entry' ? Number.parseInt(adjustModal.quantity) : -Number.parseInt(adjustModal.quantity);
        setAdjusting(true);
        router.post(
            route('inventarios.adjust', adjustModal.stockId),
            { quantity, reason: adjustModal.reason },
            {
                onFinish: () => {
                    setAdjusting(false);
                    setAdjustModal(null);
                },
            },
        );
    };

    const handleWarehouseChange = (value: string) => {
        const params = value === 'all' ? {} : { warehouse_id: value };
        router.get(route('inventarios.index'), params, { preserveState: true, preserveScroll: true });
    };

    const columns: Column<Stock>[] = [
        {
            key: 'product',
            header: 'Artículo',
            render: (row) => (
                <div>
                    <p className="font-medium text-foreground">{row.product?.name ?? '-'}</p>
                    <p className="text-xs text-muted-foreground">{row.product?.sku}</p>
                </div>
            ),
        },
        {
            key: 'warehouse',
            header: 'Almacén',
            render: (row) => (
                <div className="flex items-center gap-2">
                    <WarehouseIcon className="size-4 text-muted-foreground" />
                    <span className="text-foreground">{row.warehouse?.name ?? '-'}</span>
                </div>
            ),
        },
        {
            key: 'quantity',
            header: 'Stock actual',
            render: (row) => (
                <div className="flex items-center gap-2">
                    <Package className="size-4 text-muted-foreground" />
                    <span className="font-semibold text-foreground tabular-nums">{row.quantity}</span>
                </div>
            ),
        },
        {
            key: 'calculated_quantity',
            header: 'Stock calculado',
            render: (row) => <span className="font-semibold text-foreground tabular-nums">{row.calculated_quantity}</span>,
        },
        {
            key: 'status',
            header: 'Estado',
            render: (row) => {
                const diff = row.calculated_quantity - row.quantity;
                if (diff === 0) return <Badge variant="success">OK</Badge>;
                return <Badge variant="warning">{diff > 0 ? `Falta: ${diff}` : `Sobra: ${Math.abs(diff)}`}</Badge>;
            },
        },
        {
            key: 'actions',
            header: 'Acciones',
            align: 'right',
            render: (row) => {
                const diff = row.calculated_quantity - row.quantity;
                return (
                    <div className="flex items-center gap-1">
                        {can('inventarios.reconcile') && diff !== 0 && (
                            <ActionButton
                                variant="outline"
                                title="Conciliar"
                                className="border-warning/30 text-warning hover:bg-warning-soft"
                                onClick={() => router.post(route('inventarios.reconcile', row.id))}
                            >
                                <AlertTriangle className="size-3.5" />
                            </ActionButton>
                        )}
                        {can('inventarios.adjust') && (
                            <ActionButton
                                title="Ajuste manual"
                                onClick={() =>
                                    setAdjustModal({
                                        stockId: row.id,
                                        productName: row.product?.name ?? '-',
                                        type: 'entry',
                                        quantity: '',
                                        reason: '',
                                    })
                                }
                            >
                                <SlidersHorizontal className="size-3.5" />
                            </ActionButton>
                        )}
                        <Link href={route('products.movements', row.product_id) + '?from=inventarios'}>
                            <ActionButton title="Movimientos">
                                <History className="size-3.5" />
                            </ActionButton>
                        </Link>
                        {can('inventarios.edit') && (
                            <Link href={route('inventarios.edit', row.id)}>
                                <ActionButton title="Editar">
                                    <Edit className="size-3.5" />
                                </ActionButton>
                            </Link>
                        )}
                        {can('inventarios.destroy') && (
                            <DeleteConfirmationDialog
                                url={route('inventarios.destroy', row.id)}
                                title="Eliminar inventario"
                                description={`¿Está seguro que desea eliminar el inventario de ${row.product?.name}?`}
                            />
                        )}
                    </div>
                );
            },
        },
    ];

    return (
        <AppLayout>
            <Head title="Inventarios" />
            <div className="flex flex-col gap-6 p-6">
                <PageHeader
                    title="Inventarios"
                    actions={
                        <>
                            {can('inventarios.reconcile-all') && hasAnyDiff && (
                                <Button
                                    variant="outline"
                                    className="border-warning/30 text-warning hover:bg-warning-soft"
                                    onClick={() => router.post(route('inventarios.reconcile-all'))}
                                >
                                    <AlertTriangle className="size-4" /> Conciliar Todo
                                </Button>
                            )}
                            {can('inventarios.create') && (
                                <Link href={route('inventarios.create')}>
                                    <Button>
                                        <Plus className="size-4" /> Nuevo Inventario
                                    </Button>
                                </Link>
                            )}
                        </>
                    }
                />

                <div className="flex flex-col gap-2 sm:flex-row sm:items-center">
                    <Label htmlFor="warehouse-filter" className="sm:min-w-[120px]">
                        Filtrar por almacén
                    </Label>
                    <Select value={selected_warehouse_id ? String(selected_warehouse_id) : 'all'} onValueChange={handleWarehouseChange}>
                        <SelectTrigger id="warehouse-filter" className="sm:max-w-xs">
                            <SelectValue placeholder="Todos los almacenes" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">Todos los almacenes</SelectItem>
                            {warehouses.map((w) => (
                                <SelectItem key={w.id} value={String(w.id)}>
                                    {w.name}
                                    {w.is_default ? ' (default)' : ''}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>

                <DataTable columns={columns} data={stocks} keyExtractor={(row) => row.id} emptyMessage="No hay inventarios registrados." />
            </div>

            <Dialog
                open={!!adjustModal}
                onOpenChange={(open) => {
                    if (!open) setAdjustModal(null);
                }}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Ajuste manual — {adjustModal?.productName}</DialogTitle>
                    </DialogHeader>
                    <div className="space-y-4 py-2">
                        <div>
                            <Label>Tipo de ajuste</Label>
                            <div className="mt-1 flex gap-2">
                                <Button
                                    type="button"
                                    variant={adjustModal?.type === 'entry' ? 'default' : 'outline'}
                                    className="flex-1"
                                    onClick={() => setAdjustModal((p) => (p ? { ...p, type: 'entry' } : null))}
                                >
                                    + Ingreso
                                </Button>
                                <Button
                                    type="button"
                                    variant={adjustModal?.type === 'exit' ? 'destructive' : 'outline'}
                                    className="flex-1"
                                    onClick={() => setAdjustModal((p) => (p ? { ...p, type: 'exit' } : null))}
                                >
                                    − Egreso
                                </Button>
                            </div>
                        </div>
                        <div className="space-y-2">
                            <Label htmlFor="adjust-quantity">Cantidad</Label>
                            <Input
                                id="adjust-quantity"
                                type="number"
                                min="1"
                                placeholder="Ej: 5"
                                value={adjustModal?.quantity ?? ''}
                                onChange={(e) => setAdjustModal((p) => (p ? { ...p, quantity: e.target.value } : null))}
                            />
                        </div>
                        <div className="space-y-2">
                            <Label htmlFor="adjust-reason">Motivo *</Label>
                            <Input
                                id="adjust-reason"
                                placeholder="Ej: Rotura, merma, corrección..."
                                value={adjustModal?.reason ?? ''}
                                onChange={(e) => setAdjustModal((p) => (p ? { ...p, reason: e.target.value } : null))}
                            />
                        </div>
                    </div>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setAdjustModal(null)}>
                            Cancelar
                        </Button>
                        <Button onClick={handleAdjustSubmit} disabled={adjusting}>
                            {adjusting ? 'Aplicando...' : 'Aplicar ajuste'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
