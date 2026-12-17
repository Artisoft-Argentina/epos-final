import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { Head, useForm } from '@inertiajs/react';
import { Plus, Save, Trash2, X } from 'lucide-react';
import { useRef, useState } from 'react';

interface Cliente {
    id: string;
    business_name: string;
    fantasy_name?: string | null;
}

interface Articulo {
    id: string;
    name: string;
    sku: string;
    price: number;
    category?: { id: string; name: string } | null;
    brand?: { id: string; name: string } | null;
}

interface Props {
    clientes: Cliente[];
    articulos: Articulo[];
}

interface ArticuloPresupuesto {
    articulo_id: string;
    cantidad: number;
    precio: number;
}

export default function Create({ clientes, articulos }: Props) {
    const [articulosPresupuesto, setArticulosPresupuesto] = useState<ArticuloPresupuesto[]>([]);
    const [searchTerm, setSearchTerm] = useState('');
    const [filteredArticulos, setFilteredArticulos] = useState<Articulo[]>([]);
    const [showDropdown, setShowDropdown] = useState(false);
    const searchInputRef = useRef<HTMLInputElement>(null);

    const { data, setData, post, processing, errors } = useForm({
        customer_id: '',
        articulos: [] as ArticuloPresupuesto[],
        total: 0,
    });

    const addArticulo = () => {
        setArticulosPresupuesto([...articulosPresupuesto, { articulo_id: '', cantidad: 1, precio: 0 }]);
    };

    const removeArticulo = (index: number) => {
        const newItems = articulosPresupuesto.filter((_, i) => i !== index);
        setArticulosPresupuesto(newItems);
        updateTotal(newItems);
    };

    const updateArticulo = (index: number, field: keyof ArticuloPresupuesto, value: string | number) => {
        const newItems = [...articulosPresupuesto];
        newItems[index] = { ...newItems[index], [field]: value };

        if (field === 'articulo_id') {
            const articulo = articulos.find((a) => a.id.toString() === value);
            if (articulo) {
                newItems[index].precio = Number(articulo.price);
            }
        }

        setArticulosPresupuesto(newItems);
        updateTotal(newItems);
    };

    const updateTotal = (items: ArticuloPresupuesto[]) => {
        const total = items.reduce((sum, item) => sum + item.cantidad * item.precio, 0);
        setData('total', total);
        setData('articulos', items);
    };

    const calcularSubtotal = (item: ArticuloPresupuesto) => {
        return item.cantidad * item.precio;
    };

    const handleSearch = (value: string) => {
        setSearchTerm(value);
        if (value.length > 0) {
            const filtered = articulos.filter(
                (articulo) => articulo.name.toLowerCase().includes(value.toLowerCase()) || articulo.sku.toLowerCase().includes(value.toLowerCase()),
            );
            setFilteredArticulos(filtered);
            setShowDropdown(true);
        } else {
            setShowDropdown(false);
        }
    };

    const addArticuloFromSearch = (articulo: Articulo) => {
        const newItem: ArticuloPresupuesto = {
            articulo_id: articulo.id.toString(),
            cantidad: 1,
            precio: Number(articulo.price),
        };
        const newItems = [...articulosPresupuesto, newItem];
        setArticulosPresupuesto(newItems);
        updateTotal(newItems);
        setSearchTerm('');
        setShowDropdown(false);
        if (searchInputRef.current) {
            searchInputRef.current.focus();
        }
    };

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        post(route('quotes.store'));
    };

    return (
        <AppLayout>
            <Head title="Nuevo Presupuesto" />

            <div className="p-6">
                <h1 className="mb-6 text-2xl font-semibold text-gray-900 dark:text-white">Nuevo Presupuesto</h1>

                <form onSubmit={submit} className="space-y-6">
                    {/* Cliente */}
                    <Card>
                        <CardHeader>
                            <CardTitle>Información del Presupuesto</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="max-w-md">
                                <Label htmlFor="customer_id">Cliente *</Label>
                                <Select value={data.customer_id} onValueChange={(value) => setData('customer_id', value)}>
                                    <SelectTrigger>
                                        <SelectValue placeholder="Seleccionar cliente" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {clientes.map((cliente) => (
                                            <SelectItem key={cliente.id} value={cliente.id.toString()}>
                                                {cliente.fantasy_name || cliente.business_name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                {errors.customer_id && <p className="mt-1 text-sm text-red-600">{errors.customer_id}</p>}
                            </div>
                        </CardContent>
                    </Card>

                    {/* Artículos */}
                    <Card>
                        <CardHeader>
                            <div className="flex items-center justify-between">
                                <CardTitle>Artículos</CardTitle>
                                <Button type="button" onClick={addArticulo} variant="outline">
                                    <Plus className="mr-2 h-4 w-4" />
                                    Agregar Línea
                                </Button>
                            </div>
                            <div className="relative mt-4">
                                <Label>Búsqueda Rápida</Label>
                                <Input
                                    ref={searchInputRef}
                                    type="text"
                                    placeholder="Buscar artículo por código o nombre..."
                                    value={searchTerm}
                                    onChange={(e) => handleSearch(e.target.value)}
                                    className="mt-1"
                                />
                                {showDropdown && filteredArticulos.length > 0 && (
                                    <div className="absolute z-10 mt-1 max-h-60 w-full overflow-auto rounded-md border border-gray-200 bg-white shadow-lg dark:border-gray-700 dark:bg-gray-800">
                                        {filteredArticulos.map((articulo) => (
                                            <div
                                                key={articulo.id}
                                                className="flex cursor-pointer items-center justify-between px-4 py-2 text-gray-900 hover:bg-gray-50 dark:text-white dark:hover:bg-gray-700"
                                                onClick={() => addArticuloFromSearch(articulo)}
                                            >
                                                <span>
                                                    {articulo.sku} - {articulo.name}
                                                </span>
                                                <span className="text-sm text-gray-500">${Number(articulo.price).toFixed(2)}</span>
                                            </div>
                                        ))}
                                    </div>
                                )}
                            </div>
                        </CardHeader>
                        <CardContent>
                            <div className="space-y-4">
                                {articulosPresupuesto.map((item, index) => (
                                    <div key={index} className="grid grid-cols-1 gap-4 rounded-lg border p-4 md:grid-cols-7">
                                        <div>
                                            <Label>Código</Label>
                                            <Input
                                                value={item.articulo_id ? articulos.find((a) => a.id.toString() === item.articulo_id)?.sku || '' : ''}
                                                readOnly
                                                className="bg-gray-50"
                                            />
                                        </div>
                                        <div className="md:col-span-2">
                                            <Label>Artículo</Label>
                                            <Select value={item.articulo_id} onValueChange={(value) => updateArticulo(index, 'articulo_id', value)}>
                                                <SelectTrigger>
                                                    <SelectValue placeholder="Seleccionar artículo" />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    {articulos.map((articulo) => (
                                                        <SelectItem key={articulo.id} value={articulo.id.toString()}>
                                                            {articulo.sku} - {articulo.name}
                                                        </SelectItem>
                                                    ))}
                                                </SelectContent>
                                            </Select>
                                        </div>
                                        <div className="max-w-20">
                                            <Label>Cant.</Label>
                                            <Input
                                                type="number"
                                                value={item.cantidad}
                                                onChange={(e) => updateArticulo(index, 'cantidad', parseInt(e.target.value) || 0)}
                                                min="1"
                                                className="text-center"
                                            />
                                        </div>
                                        <div>
                                            <Label>Precio</Label>
                                            <Input
                                                type="number"
                                                step="0.01"
                                                value={item.precio}
                                                onChange={(e) => updateArticulo(index, 'precio', parseFloat(e.target.value) || 0)}
                                            />
                                        </div>
                                        <div>
                                            <Label>Subtotal</Label>
                                            <Input value={`$${calcularSubtotal(item).toFixed(2)}`} readOnly className="bg-gray-50" />
                                        </div>
                                        <div className="flex items-end">
                                            <Button type="button" variant="outline" size="sm" onClick={() => removeArticulo(index)}>
                                                <Trash2 className="h-4 w-4" />
                                            </Button>
                                        </div>
                                    </div>
                                ))}
                            </div>

                            <div className="mt-6 flex justify-end">
                                <div className="text-xl font-bold">Total: ${data.total.toFixed(2)}</div>
                            </div>
                        </CardContent>
                    </Card>

                    {/* Botones */}
                    <div className="flex gap-3">
                        <Button type="submit" disabled={processing || articulosPresupuesto.length === 0}>
                            <Save className="mr-2 h-4 w-4" />
                            {processing ? 'Procesando...' : 'Guardar Presupuesto'}
                        </Button>
                        <Button type="button" variant="outline" onClick={() => window.history.back()}>
                            <X className="mr-2 h-4 w-4" />
                            Cancelar
                        </Button>
                    </div>
                </form>
            </div>
        </AppLayout>
    );
}
