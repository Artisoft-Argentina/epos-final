import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useForm } from '@inertiajs/react';
import { Plus, Save, Trash2, X } from 'lucide-react';
import { useRef, useState } from 'react';

export interface Customer {
    id: string;
    business_name: string;
    fantasy_name?: string | null;
}

export interface Product {
    id: string;
    name: string;
    sku: string;
    price: number;
    category?: { id: string; name: string } | null;
    brand?: { id: string; name: string } | null;
}

interface Props {
    customers: Customer[];
    products: Product[];
    initialCustomerId?: string;
    initialItems?: QuoteItem[];
    submitUrl: string;
    method: 'post' | 'put';
}

export interface QuoteItem {
    product_id: string;
    quantity: number;
    price: number;
}

export default function QuoteForm({ customers, products, initialCustomerId = '', initialItems = [], submitUrl, method }: Props) {
    const [quoteItems, setQuoteItems] = useState<QuoteItem[]>(initialItems);
    const [searchTerm, setSearchTerm] = useState('');
    const [filteredProducts, setFilteredProducts] = useState<Product[]>([]);
    const [showDropdown, setShowDropdown] = useState(false);
    const searchInputRef = useRef<HTMLInputElement>(null);

    const { data, setData, post, put, processing, errors } = useForm({
        customer_id: initialCustomerId,
        products: initialItems,
        total: initialItems.reduce((sum, item) => sum + item.quantity * item.price, 0),
    });

    const addItem = () => {
        setQuoteItems([...quoteItems, { product_id: '', quantity: 1, price: 0 }]);
    };

    const removeItem = (index: number) => {
        const newItems = quoteItems.filter((_, i) => i !== index);
        setQuoteItems(newItems);
        updateTotal(newItems);
    };

    const updateItem = (index: number, field: keyof QuoteItem, value: string | number) => {
        const newItems = [...quoteItems];
        newItems[index] = { ...newItems[index], [field]: value };

        if (field === 'product_id') {
            const product = products.find((a) => a.id.toString() === value);
            if (product) {
                newItems[index].price = Number(product.price);
            }
        }

        setQuoteItems(newItems);
        updateTotal(newItems);
    };

    const updateTotal = (items: QuoteItem[]) => {
        const total = items.reduce((sum, item) => sum + item.quantity * item.price, 0);
        setData('total', total);
        setData('products', items);
    };

    const calculateSubtotal = (item: QuoteItem) => {
        return item.quantity * item.price;
    };

    const handleSearch = (value: string) => {
        setSearchTerm(value);
        if (value.length > 0) {
            const filtered = products.filter(
                (product) => product.name.toLowerCase().includes(value.toLowerCase()) || product.sku.toLowerCase().includes(value.toLowerCase()),
            );
            setFilteredProducts(filtered);
            setShowDropdown(true);
        } else {
            setShowDropdown(false);
        }
    };

    const addProductFromSearch = (product: Product) => {
        const newItem: QuoteItem = {
            product_id: product.id.toString(),
            quantity: 1,
            price: Number(product.price),
        };
        const newItems = [...quoteItems, newItem];
        setQuoteItems(newItems);
        updateTotal(newItems);
        setSearchTerm('');
        setShowDropdown(false);
        if (searchInputRef.current) {
            searchInputRef.current.focus();
        }
    };

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        (method === 'post' ? post : put)(submitUrl);
    };

    return (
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
                                {customers.map((customer) => (
                                    <SelectItem key={customer.id} value={customer.id.toString()}>
                                        {customer.fantasy_name || customer.business_name}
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
                        <Button type="button" onClick={addItem} variant="outline">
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
                        {showDropdown && filteredProducts.length > 0 && (
                            <div className="absolute z-10 mt-1 max-h-60 w-full overflow-auto rounded-md border border-gray-200 bg-white shadow-lg dark:border-gray-700 dark:bg-gray-800">
                                {filteredProducts.map((product) => (
                                    <button
                                        key={product.id}
                                        type="button"
                                        className="flex w-full cursor-pointer items-center justify-between px-4 py-2 text-left text-gray-900 hover:bg-gray-50 dark:text-white dark:hover:bg-gray-700"
                                        onClick={() => addProductFromSearch(product)}
                                    >
                                        <span>
                                            {product.sku} - {product.name}
                                        </span>
                                        <span className="text-sm text-gray-500">${Number(product.price).toFixed(2)}</span>
                                    </button>
                                ))}
                            </div>
                        )}
                    </div>
                </CardHeader>
                <CardContent>
                    <div className="space-y-4">
                        {quoteItems.map((item, index) => (
                            <div key={index} className="grid grid-cols-1 gap-4 rounded-lg border p-4 md:grid-cols-7">
                                <div>
                                    <Label>Código</Label>
                                    <Input
                                        value={item.product_id ? products.find((a) => a.id.toString() === item.product_id)?.sku || '' : ''}
                                        readOnly
                                        className="bg-gray-50"
                                    />
                                </div>
                                <div className="md:col-span-2">
                                    <Label>Artículo</Label>
                                    <Select value={item.product_id} onValueChange={(value) => updateItem(index, 'product_id', value)}>
                                        <SelectTrigger>
                                            <SelectValue placeholder="Seleccionar artículo" />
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
                                <div className="max-w-20">
                                    <Label>Cant.</Label>
                                    <Input
                                        id={`quantity-${index}`}
                                        type="number"
                                        value={item.quantity}
                                        onChange={(e) => updateItem(index, 'quantity', Number.parseInt(e.target.value) || 0)}
                                        min="1"
                                        className="text-center"
                                    />
                                </div>
                                <div>
                                    <Label>Precio</Label>
                                    <Input
                                        type="number"
                                        step="0.01"
                                        value={item.price}
                                        onChange={(e) => updateItem(index, 'price', Number.parseFloat(e.target.value) || 0)}
                                    />
                                </div>
                                <div>
                                    <Label>Subtotal</Label>
                                    <Input value={`$${calculateSubtotal(item).toFixed(2)}`} readOnly className="bg-gray-50" />
                                </div>
                                <div className="flex items-end">
                                    <Button type="button" variant="outline" size="sm" onClick={() => removeItem(index)}>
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
                <Button type="submit" disabled={processing || quoteItems.length === 0}>
                    <Save className="mr-2 h-4 w-4" />
                    {processing ? 'Procesando...' : 'Guardar Presupuesto'}
                </Button>
                <Button type="button" variant="outline" onClick={() => window.history.back()}>
                    <X className="mr-2 h-4 w-4" />
                    Cancelar
                </Button>
            </div>
        </form>
    );
}
