import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { usePermission } from '@/hooks/use-permission';
import AppLayout from '@/layouts/app-layout';
import { Head, router } from '@inertiajs/react';
import { PackageCheck, Truck, X } from 'lucide-react';

interface Product {
    id: string;
    name: string;
    code?: string;
}

interface TransferItem {
    id: string;
    product_id: string;
    product: Product;
    quantity: number;
    received_quantity: number | null;
}

interface Warehouse {
    id: string;
    name: string;
}

interface User {
    id: string;
    name: string;
}

interface Transfer {
    id: string;
    transfer_number: number;
    date: string;
    status: 'draft' | 'in_transit' | 'received' | 'cancelled';
    origin_warehouse: Warehouse;
    destination_warehouse: Warehouse;
    requested_by: User;
    received_by: User | null;
    items: TransferItem[];
    notes: string | null;
}

interface Props {
    transfer: Transfer;
}

const statusConfig: Record<string, { label: string; variant: 'default' | 'secondary' | 'outline' | 'destructive' }> = {
    draft: { label: 'Borrador', variant: 'secondary' },
    in_transit: { label: 'En tránsito', variant: 'default' },
    received: { label: 'Recibida', variant: 'outline' },
    cancelled: { label: 'Cancelada', variant: 'destructive' },
};

export default function Show({ transfer }: Props) {
    const { can } = usePermission();
    const s = statusConfig[transfer.status];

    const handleDispatch = () => {
        if (confirm('¿Despachar esta transferencia? Se descontará el stock del almacén origen.')) {
            router.post(route('transferencias.dispatch', transfer.id));
        }
    };

    const handleReceive = () => {
        if (confirm('¿Confirmar recepción? Se sumará el stock al almacén destino.')) {
            router.post(route('transferencias.receive', transfer.id));
        }
    };

    const handleCancel = () => {
        if (confirm('¿Cancelar esta transferencia?')) {
            router.post(route('transferencias.cancel', transfer.id));
        }
    };

    return (
        <AppLayout>
            <Head title={`Transferencia #${transfer.transfer_number}`} />
            <div className="flex max-w-3xl flex-col gap-6 p-6">
                <div className="flex items-center justify-between">
                    <div>
                        <h1 className="text-2xl font-semibold">
                            Transferencia <span className="font-mono">T-{String(transfer.transfer_number).padStart(5, '0')}</span>
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">{transfer.date}</p>
                    </div>
                    <Badge variant={s?.variant} className="text-sm">
                        {s?.label}
                    </Badge>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">Detalle</CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-3 text-sm">
                        <div className="flex items-center gap-2">
                            <span className="w-32 text-muted-foreground">Origen:</span>
                            <span className="font-medium">{transfer.origin_warehouse.name}</span>
                        </div>
                        <div className="flex items-center gap-2">
                            <span className="w-32 text-muted-foreground">Destino:</span>
                            <span className="font-medium">{transfer.destination_warehouse.name}</span>
                        </div>
                        <div className="flex items-center gap-2">
                            <span className="w-32 text-muted-foreground">Solicitado por:</span>
                            <span>{transfer.requested_by.name}</span>
                        </div>
                        {transfer.received_by && (
                            <div className="flex items-center gap-2">
                                <span className="w-32 text-muted-foreground">Recibido por:</span>
                                <span>{transfer.received_by.name}</span>
                            </div>
                        )}
                        {transfer.notes && (
                            <div className="flex items-start gap-2">
                                <span className="w-32 text-muted-foreground">Notas:</span>
                                <span>{transfer.notes}</span>
                            </div>
                        )}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">Ítems</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50">
                                <tr>
                                    <th className="px-3 py-2 text-left">Producto</th>
                                    <th className="w-28 px-3 py-2 text-center">Cantidad</th>
                                    {transfer.status === 'received' && <th className="w-28 px-3 py-2 text-center">Recibido</th>}
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {transfer.items.map((item) => (
                                    <tr key={item.id}>
                                        <td className="px-3 py-2">
                                            <span className="font-medium">{item.product.name}</span>
                                            {item.product.code && (
                                                <span className="ml-2 font-mono text-xs text-muted-foreground">{item.product.code}</span>
                                            )}
                                        </td>
                                        <td className="px-3 py-2 text-center">{item.quantity}</td>
                                        {transfer.status === 'received' && (
                                            <td className="px-3 py-2 text-center">
                                                {item.received_quantity ?? '-'}
                                                {item.received_quantity !== null && item.received_quantity < item.quantity && (
                                                    <span className="ml-2 text-xs font-medium text-red-600">
                                                        Faltan {item.quantity - item.received_quantity}
                                                    </span>
                                                )}
                                            </td>
                                        )}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </CardContent>
                </Card>

                {/* Acciones según estado */}
                <div className="flex gap-2">
                    {transfer.status === 'draft' && can('transferencias.dispatch') && (
                        <Button onClick={handleDispatch}>
                            <Truck className="mr-1 size-4" /> Despachar
                        </Button>
                    )}
                    {transfer.status === 'draft' && can('transferencias.cancel') && (
                        <Button variant="destructive" onClick={handleCancel}>
                            <X className="mr-1 size-4" /> Cancelar
                        </Button>
                    )}
                    {transfer.status === 'in_transit' && can('transferencias.receive') && (
                        <Button onClick={handleReceive}>
                            <PackageCheck className="mr-1 size-4" /> Confirmar Recepción
                        </Button>
                    )}
                    {transfer.status === 'in_transit' && can('transferencias.cancel') && (
                        <Button variant="destructive" onClick={handleCancel}>
                            <X className="mr-1 size-4" /> Cancelar
                        </Button>
                    )}
                    <Button variant="outline" onClick={() => window.history.back()}>
                        Volver
                    </Button>
                </div>
            </div>
        </AppLayout>
    );
}
