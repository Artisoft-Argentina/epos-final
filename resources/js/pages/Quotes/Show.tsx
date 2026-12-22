import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { usePermission } from '@/hooks/use-permission';
import AppLayout from '@/layouts/app-layout';
import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Pencil } from 'lucide-react';

interface Presupuesto {
    id: string;
    quote_number: number;
    sale_id?: string | null;
    total: number;
    subtotal: number;
    date: string;
    customer: {
        business_name: string;
        fantasy_name?: string | null;
    };
    user: {
        name: string;
    };
    products: Array<{
        id: string;
        name: string;
        sku: string;
        pivot: {
            quantity: number;
            unit_price: number;
            subtotal: number;
        };
    }>;
}

interface Props {
    presupuesto: Presupuesto;
}

export default function Show({ presupuesto }: Props) {
    const { can } = usePermission();

    return (
        <AppLayout>
            <Head title={`Presupuesto #${presupuesto.quote_number}`} />

            <div className="p-6">
                <div className="mb-6 flex items-center justify-between">
                    <div>
                        <h1 className="text-2xl font-bold">Presupuesto #{presupuesto.quote_number}</h1>
                        <p className="text-gray-600">Detalles del presupuesto</p>
                    </div>
                    <div className="flex gap-2">
                        {can('presupuestos.edit') && !presupuesto.sale_id && (
                            <Link href={route('quotes.edit', presupuesto.id)}>
                                <Button variant="outline">
                                    <Pencil className="mr-2 h-4 w-4" />
                                    Editar
                                </Button>
                            </Link>
                        )}
                        <Link href={route('quotes.index')}>
                            <Button variant="outline">
                                <ArrowLeft className="mr-2 h-4 w-4" />
                                Volver
                            </Button>
                        </Link>
                    </div>
                </div>

                <div className="mb-6 grid grid-cols-1 gap-6 md:grid-cols-2">
                    <Card>
                        <CardHeader>
                            <CardTitle>Información del Presupuesto</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <div>
                                <label className="text-sm font-medium text-gray-500">Cliente</label>
                                <p className="text-sm">{presupuesto.customer.fantasy_name || presupuesto.customer.business_name}</p>
                            </div>
                            <div>
                                <label className="text-sm font-medium text-gray-500">Vendedor</label>
                                <p className="text-sm">{presupuesto.user.name}</p>
                            </div>
                            <div>
                                <label className="text-sm font-medium text-gray-500">Fecha</label>
                                <p className="text-sm">{new Date(presupuesto.date).toLocaleDateString()}</p>
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle>Totales</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <div>
                                <label className="text-sm font-medium text-gray-500">Subtotal</label>
                                <p className="text-sm">${Number(presupuesto.subtotal).toFixed(2)}</p>
                            </div>
                            <div>
                                <label className="text-sm font-medium text-gray-500">Total</label>
                                <p className="text-lg font-bold">${Number(presupuesto.total).toFixed(2)}</p>
                            </div>
                        </CardContent>
                    </Card>
                </div>

                <Card className="mb-6">
                    <CardHeader>
                        <CardTitle>Artículos</CardTitle>
                        <CardDescription>
                            {presupuesto.products.length} artículo{presupuesto.products.length !== 1 ? 's' : ''}
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <div className="overflow-x-auto">
                            <table className="w-full">
                                <thead>
                                    <tr className="border-b">
                                        <th className="p-2 text-left">Código</th>
                                        <th className="p-2 text-left">Artículo</th>
                                        <th className="p-2 text-left">Cantidad</th>
                                        <th className="p-2 text-left">Precio Unit.</th>
                                        <th className="p-2 text-left">Subtotal</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {presupuesto.products.map((p) => (
                                        <tr key={p.id} className="border-b">
                                            <td className="p-2 font-mono text-sm">{p.sku}</td>
                                            <td className="p-2 font-medium">{p.name}</td>
                                            <td className="p-2">{p.pivot.quantity}</td>
                                            <td className="p-2">${Number(p.pivot.unit_price).toFixed(2)}</td>
                                            <td className="p-2">${Number(p.pivot.subtotal).toFixed(2)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
