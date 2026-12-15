import AppLayout from '@/layouts/app-layout';
import { Head } from '@inertiajs/react';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';

const PAYMENT_STATUS = {
    pending: { label: 'Pendiente', className: 'bg-yellow-100 text-yellow-800' },
    partial: { label: 'Parcial', className: 'bg-blue-100 text-blue-800' },
    paid: { label: 'Pagada', className: 'bg-green-100 text-green-800' },
    cancelled: { label: 'Cancelada', className: 'bg-red-100 text-red-800' },
};

interface Sale {
    id: string;
    invoice_number: string;
    date: string;
    total: number;
    payment_status: keyof typeof PAYMENT_STATUS;
    products: Array<{
        id: string;
        pivot: {
            name: string;
            quantity: number;
            unit_price: number;
            subtotal: number;
        };
    }>;
}

interface Props {
    sales: Sale[];
}

export default function UserPurchases({ sales }: Props) {
    return (
        <AppLayout>
            <Head title="Mis Compras" />
            <div className="container mx-auto px-4 py-8">
                <h1 className="text-3xl font-bold mb-8">Mis Compras</h1>

                {sales.length === 0 ? (
                    <Card>
                        <CardContent className="py-8 text-center">
                            <p className="text-gray-500">No tienes compras registradas</p>
                        </CardContent>
                    </Card>
                ) : (
                    <div className="space-y-6">
                        {sales.map((sale) => (
                            <Card key={sale.id}>
                                <CardHeader>
                                    <CardTitle className="flex justify-between items-center">
                                        <span>Factura #{sale.invoice_number}</span>
                                        <span className="text-sm font-normal text-gray-500">
                                            {new Date(sale.date).toLocaleDateString()}
                                        </span>
                                    </CardTitle>
                                </CardHeader>
                                <CardContent>
                                    <div className="space-y-4">
                                        {sale.products.map((p) => (
                                            <div key={p.id} className="flex justify-between items-center border-b pb-2">
                                                <div>
                                                    <p className="font-medium">{p.pivot.name}</p>
                                                    <p className="text-sm text-gray-500">
                                                        Cantidad: {p.pivot.quantity}
                                                    </p>
                                                </div>
                                                <span className="font-bold">
                                                    ${Number(p.pivot.subtotal).toFixed(2)}
                                                </span>
                                            </div>
                                        ))}
                                        <div className="flex justify-between items-center pt-4 border-t-2">
                                            <span className="text-xl font-bold">Total:</span>
                                            <span className="text-xl font-bold">
                                                ${Number(sale.total).toFixed(2)}
                                            </span>
                                        </div>
                                        <div className="flex justify-between items-center">
                                            <span>Estado:</span>
                                            <span className={`px-3 py-1 rounded ${PAYMENT_STATUS[sale.payment_status].className}`}>
                                                {PAYMENT_STATUS[sale.payment_status].label}
                                            </span>
                                        </div>
                                    </div>
                                </CardContent>
                            </Card>
                        ))}
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
