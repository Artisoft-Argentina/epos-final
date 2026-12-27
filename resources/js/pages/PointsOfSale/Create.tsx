import { PointOfSaleForm } from '@/components/puntos-venta/point-of-sale-form';
import AppLayout from '@/layouts/app-layout';
import { Head, useForm } from '@inertiajs/react';

interface Props {
    warehouses: { id: string; name: string }[];
}

export default function Create({ warehouses }: Props) {
    const { data, setData, post, processing, errors } = useForm({
        name: '',
        pos_number: '',
        warehouse_id: '',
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
                <PointOfSaleForm
                    title="Crear Nuevo Punto de Venta"
                    data={data}
                    setData={setData}
                    errors={errors}
                    processing={processing}
                    warehouses={warehouses}
                    submitLabel="Crear"
                    busyLabel="Creando..."
                    onSubmit={submit}
                />
            </div>
        </AppLayout>
    );
}
