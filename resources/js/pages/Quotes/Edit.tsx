import QuoteForm, { type Customer, type Product } from '@/components/quotes/quote-form';
import AppLayout from '@/layouts/app-layout';
import { Head } from '@inertiajs/react';

interface Props {
    customers: Customer[];
    products: Product[];
    quote: {
        id: string;
        quote_number: number;
        customer_id: string;
        products: Array<{ id: string; pivot: { quantity: number; unit_price: number } }>;
    };
}

export default function Edit({ customers, products, quote }: Props) {
    const items = quote.products.map((product) => ({
        product_id: product.id,
        quantity: Number(product.pivot.quantity),
        price: Number(product.pivot.unit_price),
    }));

    return (
        <AppLayout>
            <Head title={`Editar Presupuesto #${quote.quote_number}`} />

            <div className="p-6">
                <h1 className="mb-6 text-2xl font-semibold text-gray-900 dark:text-white">Editar Presupuesto #{quote.quote_number}</h1>
                <QuoteForm
                    customers={customers}
                    products={products}
                    initialCustomerId={quote.customer_id}
                    initialItems={items}
                    submitUrl={route('quotes.update', quote.id)}
                    method="put"
                />
            </div>
        </AppLayout>
    );
}
