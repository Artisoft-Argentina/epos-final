import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import type { SharedData } from '@/types';
import { Head, useForm, usePage } from '@inertiajs/react';
import { useEffect } from 'react';
import { toast } from 'sonner';

interface Stock {
    id: string;
    quantity: number;
    product_id: string;
}

interface Product {
    id: string;
    name: string;
    sku: string;
}

interface Props {
    stock: Stock;
    products: Product[];
}

export default function Edit({ stock, products }: Props) {
    const page = usePage<SharedData>();
    const { data, setData, put, processing, errors } = useForm({
        quantity: stock.quantity.toString(),
        product_id: stock.product_id.toString(),
    });

    useEffect(() => {
        if (page.props.flash?.success) toast.success(page.props.flash.success);
        if (page.props.flash?.error) toast.error(page.props.flash.error);
    }, [page.props.flash]);

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        put(route('inventarios.update', stock.id));
    };

    return (
        <AppLayout>
            <Head title="Editar Inventario" />
            <Card className="m-6 max-w-lg">
                <CardHeader>
                    <CardTitle>Editar Inventario</CardTitle>
                </CardHeader>
                <CardContent>
                    <form onSubmit={submit} className="space-y-4">
                        <div>
                            <Label htmlFor="product_id">Artículo *</Label>
                            <Select value={data.product_id} onValueChange={(value) => setData('product_id', value)}>
                                <SelectTrigger>
                                    <SelectValue placeholder="Seleccionar artículo" />
                                </SelectTrigger>
                                <SelectContent>
                                    {products.map((p) => (
                                        <SelectItem key={p.id} value={p.id.toString()}>
                                            {p.sku} - {p.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            {errors.product_id && <p className="mt-1 text-sm text-red-600">{errors.product_id}</p>}
                        </div>
                        <div>
                            <Label htmlFor="quantity">Cantidad *</Label>
                            <Input
                                id="quantity"
                                type="number"
                                min="0"
                                value={data.quantity}
                                onChange={(e) => setData('quantity', e.target.value)}
                                error={errors.quantity}
                            />
                        </div>
                        <div className="flex gap-2">
                            <Button type="submit" disabled={processing}>
                                {processing ? 'Actualizando...' : 'Actualizar'}
                            </Button>
                            <Button type="button" variant="outline" onClick={() => window.history.back()}>
                                Cancelar
                            </Button>
                        </div>
                    </form>
                </CardContent>
            </Card>
        </AppLayout>
    );
}
