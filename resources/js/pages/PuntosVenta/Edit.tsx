import { PointOfSaleForm } from '@/components/puntos-venta/point-of-sale-form';
import AppLayout from '@/layouts/app-layout';
import { Head, useForm } from '@inertiajs/react';

interface Warehouse {
    id: string;
    name: string;
}

interface PuntoVenta {
    id: string;
    name: string;
    pos_number: number;
    warehouse_id: string;
    next_invoice_number_a: number;
    next_invoice_number_b: number;
    next_invoice_number_c: number;
    is_default: boolean;
    active: boolean;
}

interface Props {
    puntoVenta: PuntoVenta;
    warehouses: Warehouse[];
}

export default function Edit({ puntoVenta, warehouses }: Props) {
    const { data, setData, put, processing, errors } = useForm({
        name: puntoVenta.name,
        pos_number: String(puntoVenta.pos_number),
        warehouse_id: String(puntoVenta.warehouse_id),
        next_invoice_number_a: String(puntoVenta.next_invoice_number_a),
        next_invoice_number_b: String(puntoVenta.next_invoice_number_b),
        next_invoice_number_c: String(puntoVenta.next_invoice_number_c),
        is_default: puntoVenta.is_default,
        active: puntoVenta.active,
    });

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        put(route('puntos-venta.update', puntoVenta.id));
    };

    return (
        <AppLayout>
            <Head title={`Editar ${puntoVenta.name}`} />
            <div className="p-6">
                <PointOfSaleForm
                    title="Editar Punto de Venta"
                    data={data}
                    setData={setData}
                    errors={errors}
                    processing={processing}
                    warehouses={warehouses}
                    submitLabel="Actualizar"
                    busyLabel="Actualizando..."
                    onSubmit={submit}
                />
            </div>
        </AppLayout>
    );
}
