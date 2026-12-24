import QuoteForm, { type Customer, type Product } from '@/components/quotes/quote-form';
import AppLayout from '@/layouts/app-layout';
import { Head } from '@inertiajs/react';

interface Props {
    customers: Customer[];
    products: Product[];
}

export default function Create({ customers, products }: Props) {
    return (
        <AppLayout>
            <Head title="Nuevo Presupuesto" />

            <div className="p-6">
                <h1 className="mb-6 text-2xl font-semibold text-gray-900 dark:text-white">Nuevo Presupuesto</h1>
                <QuoteForm customers={customers} products={products} submitUrl={route('quotes.store')} method="post" />
            </div>
        </AppLayout>
    );
}
