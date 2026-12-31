import { ConfirmActionDialog } from '@/components/confirm-action-dialog';
import { DeleteConfirmationDialog } from '@/components/delete-confirmation-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { usePermission } from '@/hooks/use-permission';
import AppLayout from '@/layouts/app-layout';
import { isCancelled, paymentStatusMeta } from '@/lib/payment-status';
import { formatVoucher } from '@/lib/sale-number';
import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, Ban, CheckCircle, DollarSign, FileMinus, Package, Receipt, Trash2, XCircle } from 'lucide-react';

interface Warehouse {
    id: string;
    name: string;
}

interface Sale {
    id: string;
    invoice_number: number;
    voucher_letter: string;
    pos_number: number;
    total: number;
    subtotal: number;
    surcharge?: number;
    additional_discount?: number;
    date: string;
    payment_status: string;
    total_paid: number;
    pending_balance: number;
    cae?: string;
    cae_expiration?: string;
    afip_authorized?: boolean;
    credit_note?: {
        credit_note_number: number | null;
        pos_number: number;
        voucher_letter: string;
        cae: string | null;
        cae_expiration: string | null;
        reason: string | null;
    } | null;
    customer: { business_name: string };
    user: { name: string };
    products: Array<{
        id: string;
        name: string;
        sku: string;
        pivot: { quantity: number; unit_price: number; subtotal: number };
    }>;
    payments: Array<{
        id: string;
        amount: number;
        payment_method: string;
        payment_date: string;
        notes?: string;
    }>;
    deliveries: Array<{
        id: string;
        product_id: string;
        quantity: number;
        status: 'pending' | 'delivered' | 'cancelled';
        delivery_date: string;
        notes?: string;
        warehouse_id: string | null;
        warehouse: Warehouse | null;
        product: { sku: string; name: string };
    }>;
}

interface Props {
    factura: Sale;
    warehouses: Warehouse[];
}

const metodoPagoLabels: Record<string, string> = {
    efectivo: 'Efectivo',
    tarjeta_debito: 'Tarjeta de Débito',
    tarjeta_credito: 'Tarjeta de Crédito',
    transferencia: 'Transferencia',
    mercadopago: 'MercadoPago',
    cheque: 'Cheque',
};

export default function Show({ factura, warehouses }: Props) {
    const { can } = usePermission();
    const totalPagado = factura.payments?.reduce((sum, p) => sum + Number(p.amount), 0) || 0;
    const saldoPendiente = Number(factura.total) - totalPagado;

    const changeWarehouse = (deliveryId: string, warehouseId: string) => {
        router.patch(route('deliveries.update-warehouse', deliveryId), { warehouse_id: warehouseId }, { preserveScroll: true });
    };

    const marcarEntregada = (deliveryId: string, warehouseId: string | null, quantity: number) => {
        if (!warehouseId) return;
        if (confirm('¿Confirmar entrega? Se descontará el stock del almacén seleccionado.')) {
            router.post(route('deliveries.mark-delivered', deliveryId), { warehouse_id: warehouseId, quantity });
        }
    };

    const cancelarEntrega = (deliveryId: string) => {
        if (confirm('¿Cancelar esta entrega?')) {
            router.post(route('deliveries.cancel', deliveryId));
        }
    };

    const hasPendingDeliveries = factura.deliveries?.some((d) => d.status === 'pending');
    const totalVendido = factura.products?.reduce((sum, p) => sum + p.pivot.quantity, 0) || 0;
    const totalEntregado = factura.deliveries?.filter((d) => d.status === 'delivered').reduce((sum, d) => sum + d.quantity, 0) || 0;
    const cancelada = isCancelled(factura.payment_status);
    const showDeliveryButton = !cancelada && (hasPendingDeliveries || totalEntregado < totalVendido);
    const estadoMeta = paymentStatusMeta(factura.payment_status);
    // Comprobante completo: el "#N" pelado se confunde con el id de la URL.
    const voucher = formatVoucher(factura.voucher_letter, factura.pos_number, factura.invoice_number);

    return (
        <AppLayout>
            <Head title={`Venta ${voucher}`} />
            <div className="p-6">
                <div className="mb-6 flex items-center justify-between">
                    <div>
                        <h1 className="text-2xl font-bold">Venta {voucher}</h1>
                        <p className="text-gray-600">Detalles de la venta</p>
                    </div>
                    <div className="flex gap-2">
                        <Link href={route('sales.index')}>
                            <Button variant="outline">
                                <ArrowLeft className="mr-2 h-4 w-4" />
                                Volver
                            </Button>
                        </Link>
                        {can('ventas.recibo') && !cancelada && (
                            <a href={route('sales.receipt', factura.id)} target="_blank" rel="noreferrer">
                                <Button variant="outline">
                                    <Receipt className="mr-2 h-4 w-4" />
                                    Recibo
                                </Button>
                            </a>
                        )}
                        {can('entregas.create') && showDeliveryButton && (
                            <Link href={route('deliveries.create', factura.id)}>
                                <Button variant="outline">
                                    <Package className="mr-2 h-4 w-4" />
                                    Registrar Entrega
                                </Button>
                            </Link>
                        )}
                        {can('pagos.create') && !cancelada && saldoPendiente > 0 && (
                            <Link href={route('payments.create', factura.id)}>
                                <Button>
                                    <DollarSign className="mr-2 h-4 w-4" />
                                    Registrar Pago
                                </Button>
                            </Link>
                        )}
                        {can('notas-credito.store') && !cancelada && factura.cae && (
                            <ConfirmActionDialog
                                url={route('credit-notes.store', factura.id)}
                                title={factura.credit_note ? 'Reintentar nota de crédito' : 'Emitir nota de crédito'}
                                description={`¿Emitir en ARCA la nota de crédito de la ${voucher} de ${factura.customer.business_name} por ${Number(factura.total).toFixed(2)}? Anula la factura por completo: se restaurará el inventario entregado y se acreditará lo pagado al cliente. No se puede deshacer.`}
                                field={{ name: 'reason', label: 'Motivo (opcional)', placeholder: 'Ej.: devolución de mercadería', maxLength: 255 }}
                                confirmLabel="Emitir nota de crédito"
                                processingLabel="Emitiendo..."
                                trigger={
                                    <Button variant="destructive-soft">
                                        <FileMinus className="mr-2 h-4 w-4" />
                                        {factura.credit_note ? 'Reintentar nota de crédito' : 'Emitir nota de crédito'}
                                    </Button>
                                }
                            />
                        )}
                        {can('ventas.destroy') && !cancelada && !factura.cae && (
                            <ConfirmActionDialog
                                url={route('sales.cancel', factura.id)}
                                method="patch"
                                title="Cancelar venta"
                                description={`¿Cancelar la ${voucher} de ${factura.customer.business_name} por $${Number(factura.total).toFixed(2)}? Se restaurará el inventario entregado y se acreditará lo pagado al cliente. La cancelación no se puede deshacer.`}
                                confirmLabel="Cancelar venta"
                                processingLabel="Cancelando..."
                                trigger={
                                    <Button variant="destructive-soft">
                                        <Ban className="mr-2 h-4 w-4" />
                                        Cancelar Venta
                                    </Button>
                                }
                            />
                        )}
                    </div>
                </div>

                <div className="mb-6 grid grid-cols-1 gap-6 md:grid-cols-2">
                    <Card>
                        <CardHeader>
                            <CardTitle>Información de la Venta</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <div>
                                <span className="block text-sm font-medium text-gray-500">Cliente</span>
                                <p className="text-sm">{factura.customer.business_name}</p>
                            </div>
                            <div>
                                <span className="block text-sm font-medium text-gray-500">Vendedor</span>
                                <p className="text-sm">{factura.user.name}</p>
                            </div>
                            <div>
                                <span className="block text-sm font-medium text-muted-foreground">Estado</span>
                                <p className="mt-1 text-sm">
                                    <Badge variant={estadoMeta.variant}>{estadoMeta.label}</Badge>
                                </p>
                            </div>
                            <div>
                                <span className="block text-sm font-medium text-gray-500">Fecha</span>
                                <p className="text-sm">{new Date(factura.date).toLocaleDateString()}</p>
                            </div>
                            {factura.cae && (
                                <div>
                                    <span className="block text-sm font-medium text-gray-500">CAE</span>
                                    <p className="font-mono text-sm">{factura.cae}</p>
                                </div>
                            )}
                            {factura.cae_expiration && (
                                <div>
                                    <span className="block text-sm font-medium text-gray-500">Vencimiento CAE</span>
                                    <p className="text-sm">{factura.cae_expiration}</p>
                                </div>
                            )}
                            {factura.credit_note?.cae && (
                                <div>
                                    <span className="block text-sm font-medium text-gray-500">Nota de crédito</span>
                                    <p className="text-sm">
                                        {formatVoucher(
                                            factura.credit_note.voucher_letter,
                                            factura.credit_note.pos_number,
                                            factura.credit_note.credit_note_number ?? 0,
                                        )}{' '}
                                        — CAE <span className="font-mono">{factura.credit_note.cae}</span>{' '}
                                        <a href={route('credit-notes.pdf', factura.id)} className="text-primary hover:underline">
                                            Descargar PDF
                                        </a>
                                    </p>
                                    {factura.credit_note.reason && <p className="text-sm text-gray-500">Motivo: {factura.credit_note.reason}</p>}
                                </div>
                            )}
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader>
                            <CardTitle>Totales</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <div>
                                <span className="block text-sm font-medium text-gray-500">Subtotal</span>
                                <p className="text-sm">${Number(factura.subtotal).toFixed(2)}</p>
                            </div>
                            {factura.surcharge && Number(factura.surcharge) > 0 && (
                                <div>
                                    <span className="block text-sm font-medium text-gray-500">Recargo</span>
                                    <p className="text-sm text-orange-600">+${Number(factura.surcharge).toFixed(2)}</p>
                                </div>
                            )}
                            {factura.additional_discount && Number(factura.additional_discount) > 0 && (
                                <div>
                                    <span className="block text-sm font-medium text-gray-500">Descuento</span>
                                    <p className="text-sm text-green-600">-${Number(factura.additional_discount).toFixed(2)}</p>
                                </div>
                            )}
                            <div>
                                <span className="block text-sm font-medium text-gray-500">Total</span>
                                <p className="text-lg font-bold">${Number(factura.total).toFixed(2)}</p>
                            </div>
                            <div>
                                <span className="block text-sm font-medium text-gray-500">Total Pagado</span>
                                <p className="text-sm font-semibold text-green-600">${totalPagado.toFixed(2)}</p>
                            </div>
                            {/* Una venta cancelada no adeuda: lo pagado se acreditó al cliente. */}
                            {cancelada
                                ? totalPagado > 0 && (
                                      <div>
                                          <span className="block text-sm font-medium text-muted-foreground">Saldo Pendiente</span>
                                          <p className="text-sm text-muted-foreground">
                                              Venta cancelada — ${totalPagado.toFixed(2)} acreditados al cliente
                                          </p>
                                      </div>
                                  )
                                : saldoPendiente > 0 && (
                                      <div>
                                          <span className="block text-sm font-medium text-muted-foreground">Saldo Pendiente</span>
                                          <p className="text-lg font-bold text-destructive">${saldoPendiente.toFixed(2)}</p>
                                      </div>
                                  )}
                        </CardContent>
                    </Card>
                </div>

                <Card className="mb-6">
                    <CardHeader>
                        <CardTitle>Artículos</CardTitle>
                        <CardDescription>
                            {factura.products.length} artículo{factura.products.length !== 1 ? 's' : ''}
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <div className="overflow-x-auto">
                            <table className="w-full">
                                <thead>
                                    <tr className="border-b">
                                        <th className="p-2 text-left">SKU</th>
                                        <th className="p-2 text-left">Artículo</th>
                                        <th className="p-2 text-left">Cantidad</th>
                                        <th className="p-2 text-left">Precio Unit.</th>
                                        <th className="p-2 text-left">Subtotal</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {factura.products.map((product) => (
                                        <tr key={product.id} className="border-b">
                                            <td className="p-2 font-mono text-sm">{product.sku}</td>
                                            <td className="p-2 font-medium">{product.name}</td>
                                            <td className="p-2">{product.pivot.quantity}</td>
                                            <td className="p-2">${Number(product.pivot.unit_price).toFixed(2)}</td>
                                            <td className="p-2">${Number(product.pivot.subtotal).toFixed(2)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </CardContent>
                </Card>

                {factura.payments && factura.payments.length > 0 && (
                    <Card className="mb-6">
                        <CardHeader>
                            <CardTitle>Pagos Realizados</CardTitle>
                            <CardDescription>
                                {factura.payments.length} pago{factura.payments.length !== 1 ? 's' : ''}
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <div className="overflow-x-auto">
                                <table className="w-full">
                                    <thead>
                                        <tr className="border-b">
                                            <th className="p-2 text-left">Monto</th>
                                            <th className="p-2 text-left">Método</th>
                                            <th className="p-2 text-left">Fecha</th>
                                            <th className="p-2 text-left">Notas</th>
                                            <th className="p-2 text-right">Acciones</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {factura.payments.map((payment) => (
                                            <tr key={payment.id} className="border-b">
                                                <td className="p-2 font-medium">${Number(payment.amount).toFixed(2)}</td>
                                                <td className="p-2">{metodoPagoLabels[payment.payment_method] || payment.payment_method}</td>
                                                <td className="p-2">{new Date(payment.payment_date).toLocaleDateString()}</td>
                                                <td className="p-2">{payment.notes || '-'}</td>
                                                <td className="p-2 text-right">
                                                    {can('pagos.destroy') && (
                                                        <DeleteConfirmationDialog
                                                            url={route('payments.destroy', payment.id)}
                                                            title="Eliminar pago"
                                                            description={`¿Está seguro que desea eliminar este pago de $${Number(payment.amount).toFixed(2)}?`}
                                                            trigger={
                                                                <Button variant="outline" size="sm">
                                                                    <Trash2 className="h-4 w-4" />
                                                                </Button>
                                                            }
                                                        />
                                                    )}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </CardContent>
                    </Card>
                )}

                {factura.deliveries && factura.deliveries.length > 0 && (
                    <Card>
                        <CardHeader>
                            <CardTitle>Entregas</CardTitle>
                            <CardDescription>
                                {factura.deliveries.filter((d) => d.status === 'delivered').length} entregada
                                {factura.deliveries.filter((d) => d.status === 'delivered').length !== 1 ? 's' : ''}
                                {factura.deliveries.some((d) => d.status === 'pending') && (
                                    <>
                                        {' '}
                                        · {factura.deliveries.filter((d) => d.status === 'pending').length} pendiente
                                        {factura.deliveries.filter((d) => d.status === 'pending').length !== 1 ? 's' : ''}
                                    </>
                                )}
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <div className="overflow-x-auto">
                                <table className="w-full">
                                    <thead>
                                        <tr className="border-b">
                                            <th className="p-2 text-left">Artículo</th>
                                            <th className="p-2 text-left">Cantidad</th>
                                            <th className="p-2 text-left">Almacén</th>
                                            <th className="p-2 text-left">Estado</th>
                                            <th className="p-2 text-left">Fecha</th>
                                            <th className="p-2 text-right">Acciones</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {factura.deliveries.map((delivery) => (
                                            <tr key={delivery.id} className="border-b">
                                                <td className="p-2">
                                                    <p className="font-medium">{delivery.product.name}</p>
                                                    <p className="font-mono text-xs text-muted-foreground">{delivery.product.sku}</p>
                                                </td>
                                                <td className="p-2">{delivery.quantity}</td>
                                                <td className="p-2">
                                                    {delivery.status === 'pending' ? (
                                                        <Select
                                                            value={delivery.warehouse_id ? String(delivery.warehouse_id) : ''}
                                                            onValueChange={(v) => changeWarehouse(delivery.id, v)}
                                                        >
                                                            <SelectTrigger className="h-8 w-40 text-xs">
                                                                <SelectValue placeholder="Seleccionar..." />
                                                            </SelectTrigger>
                                                            <SelectContent>
                                                                {warehouses.map((w) => (
                                                                    <SelectItem key={w.id} value={String(w.id)}>
                                                                        {w.name}
                                                                    </SelectItem>
                                                                ))}
                                                            </SelectContent>
                                                        </Select>
                                                    ) : (
                                                        <span className="text-sm">{delivery.warehouse?.name ?? '-'}</span>
                                                    )}
                                                </td>
                                                <td className="p-2">
                                                    <Badge
                                                        variant={
                                                            delivery.status === 'delivered'
                                                                ? 'success'
                                                                : delivery.status === 'cancelled'
                                                                  ? 'destructive'
                                                                  : 'warning'
                                                        }
                                                    >
                                                        {delivery.status === 'delivered'
                                                            ? 'Entregada'
                                                            : delivery.status === 'cancelled'
                                                              ? 'Cancelada'
                                                              : 'Pendiente'}
                                                    </Badge>
                                                </td>
                                                <td className="p-2 text-sm">{new Date(delivery.delivery_date).toLocaleDateString()}</td>
                                                <td className="p-2 text-right">
                                                    {delivery.status === 'pending' && can('entregas.marcar-entregada') && (
                                                        <div className="flex items-center justify-end gap-1">
                                                            <Button
                                                                variant="outline"
                                                                size="sm"
                                                                className="border-green-200 text-green-600 hover:bg-green-50"
                                                                onClick={() => marcarEntregada(delivery.id, delivery.warehouse_id, delivery.quantity)}
                                                                disabled={!delivery.warehouse_id}
                                                                title="Marcar entregada"
                                                            >
                                                                <CheckCircle className="h-4 w-4" />
                                                            </Button>
                                                            {can('entregas.cancelar') && (
                                                                <Button
                                                                    variant="outline"
                                                                    size="sm"
                                                                    className="border-destructive/20 text-destructive hover:bg-destructive/5"
                                                                    onClick={() => cancelarEntrega(delivery.id)}
                                                                    title="Cancelar"
                                                                >
                                                                    <XCircle className="h-4 w-4" />
                                                                </Button>
                                                            )}
                                                        </div>
                                                    )}
                                                    {delivery.status === 'delivered' && can('entregas.destroy') && (
                                                        <DeleteConfirmationDialog
                                                            url={route('deliveries.destroy', delivery.id)}
                                                            title="Revertir entrega"
                                                            description={`¿Revertir la entrega de ${delivery.quantity} unidades de ${delivery.product.name}? Se devolverá el stock.`}
                                                            trigger={
                                                                <Button variant="outline" size="sm">
                                                                    <Trash2 className="h-4 w-4" />
                                                                </Button>
                                                            }
                                                        />
                                                    )}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </CardContent>
                    </Card>
                )}
            </div>
        </AppLayout>
    );
}
