import { CustomerForm } from '@/components/customers/customer-form';
import { useForm } from '@inertiajs/react';

interface State {
    id: string;
    name: string;
}
interface City {
    id: string;
    name: string;
    state_id: string;
}
interface Props {
    states: State[];
    cities: City[];
}

export default function Create({ states, cities }: Props) {
    const form = useForm({
        business_name: '',
        fantasy_name: '',
        person_type: 'fisica',
        tax_id: '',
        dni: '',
        phone: '',
        cellphone: '',
        email: '',
        address: '',
        zip_code: '',
        city_id: '',
        state_id: '',
        tax_status: '',
        notes: '',
        active: true,
    });

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        form.post(route('customers.store'));
    };

    return (
        <CustomerForm
            headTitle="Nuevo Cliente"
            breadcrumb="Nuevo Cliente"
            title="Nuevo Cliente"
            subtitle="Completá los datos para registrar un nuevo cliente."
            submitLabel="Guardar Cliente"
            form={form}
            onSubmit={submit}
            states={states}
            cities={cities}
        />
    );
}
