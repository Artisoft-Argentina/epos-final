import { FormField } from '@/components/form-field';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Switch } from '@/components/ui/switch';
import AppLayout from '@/layouts/app-layout';
import { Head, useForm } from '@inertiajs/react';

interface Warehouse {
    id: string;
    name: string;
}

interface Props {
    warehouses: Warehouse[];
}

export default function Create({ warehouses }: Props) {
    const { data, setData, post, processing, errors } = useForm({
        name: '',
        pos_number: '',
        warehouse_id: '',
        voucher_letter_default: 'B',
        next_invoice_number_a: '1',
        next_invoice_number_b: '1',
        next_invoice_number_c: '1',
        is_default: false,
        active: true,
    });

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        post(route('puntos-venta.store'));
    };

    return (
        <AppLayout>
            <Head title="Crear Punto de Venta" />
            <div className="p-6">
                <Card className="max-w-2xl">
                    <CardHeader>
                        <CardTitle>Crear Nuevo Punto de Venta</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <form onSubmit={submit} className="space-y-4">
                            <FormField label="Nombre" htmlFor="name" error={errors.name} required>
                                <Input
                                    id="name"
                                    value={data.name}
                                    onChange={(e) => setData('name', e.target.value)}
                                    placeholder="Ej: Caja 1 - Centro"
                                    error={errors.name}
                                />
                            </FormField>
                            <FormField label="Número de Punto de Venta (ARCA)" htmlFor="pos_number" error={errors.pos_number} required>
                                <Input
                                    id="pos_number"
                                    type="number"
                                    min="1"
                                    max="99999"
                                    value={data.pos_number}
                                    onChange={(e) => setData('pos_number', e.target.value)}
                                    placeholder="Ej: 2"
                                    error={errors.pos_number}
                                />
                            </FormField>
                            <FormField label="Almacén" htmlFor="warehouse_id" error={errors.warehouse_id} required>
                                <Select value={data.warehouse_id} onValueChange={(v) => setData('warehouse_id', v)}>
                                    <SelectTrigger>
                                        <SelectValue placeholder="Seleccionar almacén" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {warehouses.map((w) => (
                                            <SelectItem key={w.id} value={String(w.id)}>
                                                {w.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </FormField>
                            <FormField label="Letra por defecto" htmlFor="voucher_letter_default" error={errors.voucher_letter_default} required>
                                <Select value={data.voucher_letter_default} onValueChange={(v) => setData('voucher_letter_default', v)}>
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="A">A</SelectItem>
                                        <SelectItem value="B">B</SelectItem>
                                        <SelectItem value="C">C</SelectItem>
                                    </SelectContent>
                                </Select>
                            </FormField>
                            <div className="grid grid-cols-3 gap-4">
                                <FormField label="Próx. Nº A" htmlFor="next_invoice_number_a" error={errors.next_invoice_number_a}>
                                    <Input
                                        id="next_invoice_number_a"
                                        type="number"
                                        min="1"
                                        value={data.next_invoice_number_a}
                                        onChange={(e) => setData('next_invoice_number_a', e.target.value)}
                                    />
                                </FormField>
                                <FormField label="Próx. Nº B" htmlFor="next_invoice_number_b" error={errors.next_invoice_number_b}>
                                    <Input
                                        id="next_invoice_number_b"
                                        type="number"
                                        min="1"
                                        value={data.next_invoice_number_b}
                                        onChange={(e) => setData('next_invoice_number_b', e.target.value)}
                                    />
                                </FormField>
                                <FormField label="Próx. Nº C" htmlFor="next_invoice_number_c" error={errors.next_invoice_number_c}>
                                    <Input
                                        id="next_invoice_number_c"
                                        type="number"
                                        min="1"
                                        value={data.next_invoice_number_c}
                                        onChange={(e) => setData('next_invoice_number_c', e.target.value)}
                                    />
                                </FormField>
                            </div>
                            <div className="flex items-center gap-2">
                                <Switch id="is_default" checked={data.is_default} onCheckedChange={(v) => setData('is_default', v)} />
                                <Label htmlFor="is_default">Punto de venta por defecto</Label>
                            </div>
                            <div className="flex items-center gap-2">
                                <Switch id="active" checked={data.active} onCheckedChange={(v) => setData('active', v)} />
                                <Label htmlFor="active">Activo</Label>
                            </div>
                            <div className="flex gap-2">
                                <Button type="submit" disabled={processing}>
                                    {processing ? 'Creando...' : 'Crear'}
                                </Button>
                                <Button type="button" variant="outline" onClick={() => window.history.back()}>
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
