import QuoteForm, { type Articulo, type Cliente } from '@/components/quotes/quote-form';
import AppLayout from '@/layouts/app-layout';
import { Head } from '@inertiajs/react';

interface Props {
    clientes: Cliente[];
    articulos: Articulo[];
    presupuesto: {
        id: string;
        quote_number: number;
        customer_id: string;
        products: Array<{ id: string; pivot: { quantity: number; unit_price: number } }>;
    };
}

export default function Edit({ clientes, articulos, presupuesto }: Props) {
    const items = presupuesto.products.map((product) => ({
        articulo_id: product.id,
        cantidad: Number(product.pivot.quantity),
        precio: Number(product.pivot.unit_price),
    }));

    return (
        <AppLayout>
            <Head title={`Editar Presupuesto #${presupuesto.quote_number}`} />

            <div className="p-6">
                <h1 className="mb-6 text-2xl font-semibold text-gray-900 dark:text-white">Editar Presupuesto #{presupuesto.quote_number}</h1>
                <QuoteForm
                    clientes={clientes}
                    articulos={articulos}
                    initialCustomerId={presupuesto.customer_id}
                    initialItems={items}
                    submitUrl={route('quotes.update', presupuesto.id)}
                    method="put"
                />
            </div>
        </AppLayout>
    );
}
