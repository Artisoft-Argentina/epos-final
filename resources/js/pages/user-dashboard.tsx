import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { paymentStatusMeta } from '@/lib/payment-status';
import { formatCurrency } from '@/lib/utils';
import { Head, Link } from '@inertiajs/react';

interface Product {
    name: string;
    quantity: number;
    price: number;
    subtotal: number;
}

interface Payment {
    date: string;
    amount: number;
    method: string;
}

interface Delivery {
    date: string;
    status: string;
    address: string;
}

interface Invoice {
    id: string;
    number: number;
    date: string;
    total: number;
    paid: string;
    total_paid: number;
    pending_balance: number;
    cancelled: boolean;
    products: Product[];
    payments: Payment[];
    deliveries: Delivery[];
}

interface Summary {
    total_purchases: number;
    total_paid: number;
    pending_balance: number;
    credit: number;
    pending_deliveries: number;
    total_invoices: number;
}

interface Customer {
    name: string;
    email: string;
}

interface RecentSale {
    id: string;
    number: number | null;
    date: string;
    customer: string | null;
    total: number;
    status: string | null;
    cancelled: boolean;
}

interface SellerSummary {
    sold_this_month: number;
    sales_this_month: number;
    to_collect: number;
    pending_deliveries: number;
    latest: RecentSale[];
}

export default function UserDashboard({
    seller,
    invoices,
    summary,
    customer,
}: {
    seller: SellerSummary;
    invoices: Invoice[];
    summary: Summary | null;
    customer: Customer | null;
}) {
    return (
        <AppLayout>
            <Head title="Inicio" />

            <div className="space-y-6">
                <div>
                    <h1 className="text-3xl font-bold">Inicio</h1>
                    <p className="text-muted-foreground">Lo que vendiste este mes</p>
                </div>

                <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-4">
                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-sm font-medium">Vendido este mes</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold">{formatCurrency(seller.sold_this_month)}</div>
                            <p className="text-xs text-muted-foreground">{seller.sales_this_month} ventas</p>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-sm font-medium">Por cobrar</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold text-orange-600">{formatCurrency(seller.to_collect)}</div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-sm font-medium">Entregas pendientes</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold">{seller.pending_deliveries}</div>
                        </CardContent>
                    </Card>
                </div>

                <div className="space-y-2">
                    <h2 className="text-xl font-semibold">Últimas ventas</h2>
                    {seller.latest.length === 0 ? (
                        <Card>
                            <CardContent className="py-8 text-center text-muted-foreground">Todavía no registraste ventas</CardContent>
                        </Card>
                    ) : (
                        <Card>
                            <CardContent className="divide-y py-2">
                                {seller.latest.map((sale) => (
                                    <div key={sale.id} className="flex items-center justify-between gap-4 py-2 text-sm">
                                        <div>
                                            <Link href={route('sales.show', sale.id)} className="font-medium hover:underline">
                                                {sale.customer ?? 'Sin cliente'}
                                            </Link>
                                            <p className="text-muted-foreground">{sale.date}</p>
                                        </div>
                                        <div className="flex items-center gap-3">
                                            <Badge variant={paymentStatusMeta(sale.status ?? '').variant}>
                                                {paymentStatusMeta(sale.status ?? '').label}
                                            </Badge>
                                            <span className="font-semibold">{formatCurrency(sale.total)}</span>
                                        </div>
                                    </div>
                                ))}
                            </CardContent>
                        </Card>
                    )}
                </div>

                {customer && summary && (
                    <>
                        <div>
                            <h2 className="text-2xl font-bold">Mi cuenta como cliente</h2>
                            <p className="text-muted-foreground">
                                {customer.name} - {customer.email}
                            </p>
                        </div>

                        {/* Summary */}
                        <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-4">
                            <Card>
                                <CardHeader className="pb-2">
                                    <CardTitle className="text-sm font-medium">Total Compras</CardTitle>
                                </CardHeader>
                                <CardContent>
                                    <div className="text-2xl font-bold">{formatCurrency(summary.total_purchases)}</div>
                                    <p className="text-xs text-muted-foreground">{summary.total_invoices} facturas</p>
                                </CardContent>
                            </Card>

                            <Card>
                                <CardHeader className="pb-2">
                                    <CardTitle className="text-sm font-medium">Total Pagado</CardTitle>
                                </CardHeader>
                                <CardContent>
                                    <div className="text-2xl font-bold text-green-600">{formatCurrency(summary.total_paid)}</div>
                                </CardContent>
                            </Card>

                            <Card>
                                <CardHeader className="pb-2">
                                    <CardTitle className="text-sm font-medium">Saldo Pendiente</CardTitle>
                                </CardHeader>
                                <CardContent>
                                    <div className="text-2xl font-bold text-orange-600">{formatCurrency(summary.pending_balance)}</div>
                                </CardContent>
                            </Card>

                            <Card>
                                <CardHeader className="pb-2">
                                    <CardTitle className="text-sm font-medium">Entregas Pendientes</CardTitle>
                                </CardHeader>
                                <CardContent>
                                    <div className="text-2xl font-bold">{summary.pending_deliveries}</div>
                                </CardContent>
                            </Card>
                        </div>

                        {/* Facturas */}
                        <div className="space-y-4">
                            <h2 className="text-xl font-semibold">Mis Facturas</h2>

                            {invoices.length === 0 ? (
                                <Card>
                                    <CardContent className="py-8 text-center text-muted-foreground">No tienes facturas registradas</CardContent>
                                </Card>
                            ) : (
                                invoices.map((invoice) => (
                                    <Card key={invoice.id}>
                                        <CardHeader>
                                            <div className="flex items-center justify-between">
                                                <div>
                                                    <CardTitle>Factura #{invoice.number}</CardTitle>
                                                    <p className="text-sm text-muted-foreground">{invoice.date}</p>
                                                </div>
                                                <div className="text-right">
                                                    <div className="text-2xl font-bold">{formatCurrency(invoice.total)}</div>
                                                    <Badge variant={paymentStatusMeta(invoice.paid).variant}>
                                                        {paymentStatusMeta(invoice.paid).label}
                                                    </Badge>
                                                </div>
                                            </div>
                                        </CardHeader>
                                        <CardContent className="space-y-4">
                                            {/* Artículos */}
                                            <div>
                                                <h4 className="mb-2 font-semibold">Productos</h4>
                                                <div className="space-y-1">
                                                    {invoice.products.map((item, idx) => (
                                                        <div key={idx} className="flex justify-between text-sm">
                                                            <span>
                                                                {item.name} x{item.quantity}
                                                            </span>
                                                            <span>{formatCurrency(item.subtotal)}</span>
                                                        </div>
                                                    ))}
                                                </div>
                                            </div>

                                            {/* Pagos */}
                                            {invoice.payments.length > 0 && (
                                                <div>
                                                    <h4 className="mb-2 font-semibold">Pagos</h4>
                                                    <div className="space-y-1">
                                                        {invoice.payments.map((payment, idx) => (
                                                            <div key={idx} className="flex justify-between text-sm">
                                                                <span>
                                                                    {payment.date} - {payment.method}
                                                                </span>
                                                                <span className="text-green-600">{formatCurrency(payment.amount)}</span>
                                                            </div>
                                                        ))}
                                                        <div className="flex justify-between border-t pt-1 font-semibold">
                                                            <span>Saldo Pendiente</span>
                                                            <span className="text-orange-600">{formatCurrency(invoice.pending_balance)}</span>
                                                        </div>
                                                    </div>
                                                </div>
                                            )}

                                            {/* Entregas */}
                                            {invoice.deliveries.length > 0 && (
                                                <div>
                                                    <h4 className="mb-2 font-semibold">Entregas</h4>
                                                    <div className="space-y-1">
                                                        {invoice.deliveries.map((delivery, idx) => (
                                                            <div key={idx} className="text-sm">
                                                                <div className="flex justify-between">
                                                                    <span>{delivery.date}</span>
                                                                    <Badge variant={delivery.status === 'entregada' ? 'default' : 'secondary'}>
                                                                        {delivery.status}
                                                                    </Badge>
                                                                </div>
                                                                <p className="text-muted-foreground">{delivery.address}</p>
                                                            </div>
                                                        ))}
                                                    </div>
                                                </div>
                                            )}
                                        </CardContent>
                                    </Card>
                                ))
                            )}
                        </div>
                    </>
                )}
            </div>
        </AppLayout>
    );
}
