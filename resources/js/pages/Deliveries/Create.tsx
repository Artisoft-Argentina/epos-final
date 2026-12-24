import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { Head, useForm } from '@inertiajs/react';
import { Plus, Save, Trash2, X } from 'lucide-react';
import { useState } from 'react';

interface Warehouse {
    id: string;
    name: string;
    is_default: boolean;
}

interface DeliverySale {
    id: string;
    invoice_number: number;
    customer: {
        business_name: string;
        fantasy_name?: string | null;
    };
    products: Array<{
        id: string;
        name: string;
        sku: string;
        pivot: {
            quantity: number;
        };
    }>;
    deliveries: Array<{
        id: string;
        product_id: string;
        quantity: number;
        status: 'pending' | 'delivered' | 'cancelled';
        delivery_date: string;
    }>;
}

interface Props {
    sale: DeliverySale;
    warehouses: Warehouse[];
}

interface DeliveryItem {
    product_id: string;
    quantity: number;
    warehouse_id: string;
}

export default function Create({ sale, warehouses }: Props) {
    const defaultWarehouseId = warehouses.find((w) => w.is_default)?.id ?? warehouses[0]?.id ?? null;
    const [deliveries, setDeliveries] = useState<DeliveryItem[]>([
        { product_id: '', quantity: 1, warehouse_id: defaultWarehouseId ? String(defaultWarehouseId) : '' },
    ]);

    const { data, setData, post, processing, errors } = useForm({
        deliveries,
        delivery_date: new Date().toISOString().split('T')[0],
        notes: '',
    });

    const getDeliveredQuantity = (productId: string) => {
        return sale.deliveries.filter((d) => d.product_id === productId && d.status === 'delivered').reduce((sum, d) => sum + d.quantity, 0);
    };

    const getPendingQuantity = (productId: string) => {
        const product = sale.products.find((p) => p.id === productId);
        const soldQuantity = product?.pivot.quantity || 0;
        const deliveredQuantity = getDeliveredQuantity(productId);
        return soldQuantity - deliveredQuantity;
    };

    const addDelivery = () => {
        const newDeliveries = [...deliveries, { product_id: '', quantity: 1, warehouse_id: defaultWarehouseId ? String(defaultWarehouseId) : '' }];
        setDeliveries(newDeliveries);
        setData('deliveries', newDeliveries);
    };

    const removeDelivery = (index: number) => {
        const newDeliveries = deliveries.filter((_, i) => i !== index);
        setDeliveries(newDeliveries);
        setData('deliveries', newDeliveries);
    };

    const updateDelivery = (index: number, field: keyof DeliveryItem, value: string | number) => {
        const newDeliveries = [...deliveries];
        newDeliveries[index] = { ...newDeliveries[index], [field]: value };
        setDeliveries(newDeliveries);
        setData('deliveries', newDeliveries);
    };

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        post(route('deliveries.store', sale.id));
    };

    return (
        <AppLayout>
            <Head title="Registrar Entrega" />

            <div className="p-6">
                <div className="mb-6">
                    <h1 className="text-2xl font-semibold text-gray-900">Registrar Entrega</h1>
                    <p className="text-gray-600">
                        Factura #{sale.invoice_number} - {sale.customer.fantasy_name || sale.customer.business_name}
                    </p>
                </div>

                <div className="mb-6 grid grid-cols-1 gap-6 lg:grid-cols-2">
                    {/* Artículos de la Venta */}
                    <Card>
                        <CardHeader>
                            <CardTitle>Artículos de la Venta</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="space-y-3">
                                {sale.products.map((product) => {
                                    const pendingQuantity = getPendingQuantity(product.id);
                                    return (
                                        <div key={product.id} className="flex items-center justify-between rounded bg-gray-50 p-3">
                                            <div>
                                                <p className="font-medium">
                                                    {product.sku} - {product.name}
                                                </p>
                                                <p className="text-sm text-gray-600">
                                                    Vendido: {product.pivot.quantity} | Entregado: {getDeliveredQuantity(product.id)} | Pendiente:{' '}
                                                    {pendingQuantity}
                                                </p>
                                            </div>
                                            <span
                                                className={`rounded px-2 py-1 text-xs ${
                                                    pendingQuantity === 0 ? 'bg-green-100 text-green-800' : 'bg-yellow-100 text-yellow-800'
                                                }`}
                                            >
                                                {pendingQuantity === 0 ? 'Completo' : 'Pendiente'}
                                            </span>
                                        </div>
                                    );
                                })}
                            </div>
                        </CardContent>
                    </Card>

                    {/* Formulario de Entrega */}
                    <Card>
                        <CardHeader>
                            <CardTitle>Información de Entrega</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <div>
                                <Label htmlFor="delivery_date">Fecha de Entrega *</Label>
                                <Input
                                    id="delivery_date"
                                    type="date"
                                    value={data.delivery_date}
                                    onChange={(e) => setData('delivery_date', e.target.value)}
                                />
                                {errors.delivery_date && <p className="mt-1 text-sm text-red-600">{errors.delivery_date}</p>}
                            </div>

                            <div>
                                <Label htmlFor="notes">Observaciones</Label>
                                <Input
                                    id="notes"
                                    value={data.notes}
                                    onChange={(e) => setData('notes', e.target.value)}
                                    placeholder="Observaciones adicionales..."
                                />
                            </div>
                        </CardContent>
                    </Card>
                </div>

                {/* Artículos a Entregar */}
                <Card>
                    <CardHeader>
                        <div className="flex items-center justify-between">
                            <CardTitle>Artículos a Entregar</CardTitle>
                            <Button type="button" onClick={addDelivery} variant="outline">
                                <Plus className="mr-2 h-4 w-4" />
                                Agregar Artículo
                            </Button>
                        </div>
                    </CardHeader>
                    <CardContent>
                        <form onSubmit={submit} className="space-y-4">
                            {deliveries.map((delivery, index) => (
                                <div key={index} className="grid grid-cols-1 gap-4 rounded-lg border p-4 md:grid-cols-4">
                                    <div>
                                        <Label>Artículo</Label>
                                        <Select value={delivery.product_id} onValueChange={(v) => updateDelivery(index, 'product_id', v)}>
                                            <SelectTrigger>
                                                <SelectValue placeholder="Seleccionar artículo" />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {sale.products
                                                    .filter((p) => getPendingQuantity(p.id) > 0)
                                                    .map((product) => (
                                                        <SelectItem key={product.id} value={product.id.toString()}>
                                                            {product.sku} - {product.name} (Pendiente: {getPendingQuantity(product.id)})
                                                        </SelectItem>
                                                    ))}
                                            </SelectContent>
                                        </Select>
                                    </div>
                                    <div>
                                        <Label>Almacén</Label>
                                        <Select value={delivery.warehouse_id} onValueChange={(v) => updateDelivery(index, 'warehouse_id', v)}>
                                            <SelectTrigger>
                                                <SelectValue placeholder="Almacén" />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {warehouses.map((w) => (
                                                    <SelectItem key={w.id} value={String(w.id)}>
                                                        {w.name}
                                                        {w.is_default ? ' (default)' : ''}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                    </div>
                                    <div>
                                        <Label>Cantidad</Label>
                                        <Input
                                            type="number"
                                            min="1"
                                            max={delivery.product_id ? getPendingQuantity(delivery.product_id) : 1}
                                            value={delivery.quantity}
                                            onChange={(e) => updateDelivery(index, 'quantity', Number.parseInt(e.target.value) || 1)}
                                        />
                                    </div>
                                    <div className="flex items-end">
                                        <Button type="button" variant="outline" size="sm" onClick={() => removeDelivery(index)}>
                                            <Trash2 className="h-4 w-4" />
                                        </Button>
                                    </div>
                                </div>
                            ))}

                            <div className="flex gap-3 pt-4">
                                <Button type="submit" disabled={processing}>
                                    <Save className="mr-2 h-4 w-4" />
                                    {processing ? 'Registrando...' : 'Registrar Entrega'}
                                </Button>
                                <Button type="button" variant="outline" onClick={() => window.history.back()}>
                                    <X className="mr-2 h-4 w-4" />
                                    Cancelar
                                </Button>
                            </div>
                        </form>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
