import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Plus, Trash2 } from 'lucide-react';
import { useEffect, useState } from 'react';

export interface Supplier {
    id: string;
    business_name: string;
}

export interface Warehouse {
    id: string;
    name: string;
    is_default: boolean;
}

interface Product {
    id: string;
    sku: string;
    name: string;
    price: number;
}

export interface OrderDetail {
    product_id: string | null;
    quantity: number;
    unit_price: number;
}

export interface OrderFormValues {
    pos_number: number;
    order_number: string;
    date: string;
    supplier_id: string;
    warehouse_id: string;
    notes: string;
    details: OrderDetail[];
}

interface Props {
    initialValues: OrderFormValues;
    suppliers: Supplier[];
    warehouses: Warehouse[];
    title: string;
    backUrl: string;
    submitLabel: string;
    method: 'post' | 'put';
    submitUrl: string;
}

const blankDetail = (): OrderDetail => ({ product_id: null, quantity: 1, unit_price: 0 });

/** Formulario de una orden de compra, compartido por el alta y la edición. */
export function OrderForm({ initialValues, suppliers, warehouses, title, backUrl, submitLabel, method, submitUrl }: Props) {
    const { data, setData, submit, processing, errors } = useForm<OrderFormValues>(initialValues);
    const [products, setProducts] = useState<Product[]>([]);
    const [loadingProducts, setLoadingProducts] = useState(false);

    useEffect(() => {
        if (!data.supplier_id) {
            setProducts([]);
            return;
        }

        setLoadingProducts(true);
        fetch(route('orders.products', data.supplier_id))
            .then((response) => response.json())
            .then(setProducts)
            .catch((error) => console.error('Error cargando artículos:', error))
            .finally(() => setLoadingProducts(false));
    }, [data.supplier_id]);

    const removeDetail = (index: number) => {
        setData(
            'details',
            data.details.filter((_, i) => i !== index),
        );
    };

    const updateDetail = (index: number, field: keyof OrderDetail, value: string | number) => {
        const details = [...data.details];
        details[index] = { ...details[index], [field]: value };

        if (field === 'product_id') {
            const product = products.find((p) => p.id === value);
            if (product) {
                details[index].unit_price = product.price;
            }
        }

        setData('details', details);
    };

    const total = data.details.reduce((sum, detail) => sum + detail.quantity * detail.unit_price, 0);

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        submit(method, submitUrl);
    };

    const productPlaceholder = !data.supplier_id
        ? 'Seleccione un proveedor primero'
        : loadingProducts
          ? 'Cargando artículos...'
          : 'Seleccionar artículo';

    return (
        <AppLayout>
            <Head title={title} />

            <div className="p-6">
                <div className="mb-6 flex items-center gap-4">
                    <Link
                        href={backUrl}
                        className="inline-flex items-center justify-center rounded-md border border-input bg-background p-2 text-sm hover:bg-accent"
                    >
                        <ArrowLeft className="h-4 w-4" />
                    </Link>
                    <h1 className="text-2xl font-bold">{title}</h1>
                </div>

                <form onSubmit={handleSubmit} className="space-y-6">
                    <Card>
                        <CardHeader>
                            <CardTitle>Información General</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <div className="grid grid-cols-1 gap-4 md:grid-cols-4">
                                <div>
                                    <Label htmlFor="pos_number">Punto de Venta</Label>
                                    <Input
                                        id="pos_number"
                                        type="number"
                                        value={data.pos_number}
                                        onChange={(e) => setData('pos_number', Number.parseInt(e.target.value) || 1)}
                                        error={errors.pos_number}
                                    />
                                </div>
                                <div>
                                    <Label htmlFor="order_number">Nro. de Orden</Label>
                                    <Input
                                        id="order_number"
                                        type="number"
                                        value={data.order_number}
                                        onChange={(e) => setData('order_number', e.target.value)}
                                        error={errors.order_number}
                                    />
                                </div>
                                <div>
                                    <Label htmlFor="date">Fecha</Label>
                                    <Input
                                        id="date"
                                        type="date"
                                        value={data.date}
                                        onChange={(e) => setData('date', e.target.value)}
                                        error={errors.date}
                                    />
                                </div>
                                <div>
                                    <Label htmlFor="supplier_id">Proveedor</Label>
                                    <Select
                                        value={data.supplier_id}
                                        onValueChange={(value) => {
                                            setData((current) => ({ ...current, supplier_id: value, details: [blankDetail()] }));
                                        }}
                                    >
                                        <SelectTrigger>
                                            <SelectValue placeholder="Seleccionar proveedor" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {suppliers.map((supplier) => (
                                                <SelectItem key={supplier.id} value={supplier.id.toString()}>
                                                    {supplier.business_name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    {errors.supplier_id && <p className="mt-1 text-sm text-red-600">{errors.supplier_id}</p>}
                                </div>
                            </div>
                            <div>
                                <Label htmlFor="warehouse_id">Almacén destino</Label>
                                <Select value={data.warehouse_id} onValueChange={(v) => setData('warehouse_id', v)}>
                                    <SelectTrigger>
                                        <SelectValue placeholder="Seleccionar almacén" />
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
                                {errors.warehouse_id && <p className="mt-1 text-sm text-red-600">{errors.warehouse_id}</p>}
                            </div>
                            <div>
                                <Label htmlFor="notes">Observaciones</Label>
                                <Input
                                    id="notes"
                                    value={data.notes}
                                    onChange={(e) => setData('notes', e.target.value)}
                                    placeholder="Observaciones opcionales"
                                    error={errors.notes}
                                />
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <div className="flex items-center justify-between">
                                <CardTitle>Artículos</CardTitle>
                                <Button
                                    type="button"
                                    onClick={() => setData('details', [...data.details, blankDetail()])}
                                    variant="outline"
                                    size="sm"
                                >
                                    <Plus className="mr-2 h-4 w-4" />
                                    Agregar Artículo
                                </Button>
                            </div>
                        </CardHeader>
                        <CardContent>
                            <div className="space-y-4">
                                {data.details.map((detail, index) => (
                                    <div key={index} className="grid grid-cols-1 gap-4 rounded-lg border p-4 md:grid-cols-5">
                                        <div className="md:col-span-2">
                                            <Label>Artículo</Label>
                                            <Select
                                                value={detail.product_id?.toString() || ''}
                                                onValueChange={(value) => updateDetail(index, 'product_id', value)}
                                                disabled={!data.supplier_id || loadingProducts}
                                            >
                                                <SelectTrigger>
                                                    <SelectValue placeholder={productPlaceholder} />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    {products.map((product) => (
                                                        <SelectItem key={product.id} value={product.id.toString()}>
                                                            {product.sku} - {product.name}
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
                                                value={detail.quantity}
                                                onChange={(e) => updateDetail(index, 'quantity', Number.parseInt(e.target.value) || 1)}
                                            />
                                        </div>
                                        <div>
                                            <Label>Precio Unitario</Label>
                                            <Input
                                                type="number"
                                                step="0.01"
                                                min="0"
                                                value={detail.unit_price}
                                                onChange={(e) => updateDetail(index, 'unit_price', Number.parseFloat(e.target.value) || 0)}
                                            />
                                        </div>
                                        <div className="flex items-end">
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                onClick={() => removeDetail(index)}
                                                disabled={data.details.length === 1}
                                            >
                                                <Trash2 className="h-4 w-4" />
                                            </Button>
                                        </div>
                                    </div>
                                ))}
                            </div>

                            <div className="mt-4 rounded-lg bg-gray-50 p-4">
                                <div className="flex items-center justify-between">
                                    <span className="font-semibold">Total:</span>
                                    <span className="text-xl font-bold">${total.toLocaleString('es-AR', { minimumFractionDigits: 2 })}</span>
                                </div>
                            </div>
                        </CardContent>
                    </Card>

                    <div className="flex justify-end gap-4">
                        <Link href={backUrl}>
                            <Button variant="outline">Cancelar</Button>
                        </Link>
                        <Button type="submit" disabled={processing}>
                            {submitLabel}
                        </Button>
                    </div>
                </form>
            </div>
        </AppLayout>
    );
}
