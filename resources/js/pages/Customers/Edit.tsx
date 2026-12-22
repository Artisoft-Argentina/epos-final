import { CustomerForm } from '@/components/customers/customer-form';
import { useForm } from '@inertiajs/react';

interface Customer {
    id: string;
    business_name: string;
    fantasy_name: string | null;
    person_type: string;
    tax_id: string | null;
    dni: string | null;
    phone: string | null;
    cellphone: string | null;
    email: string | null;
    address: string | null;
    zip_code: string | null;
    city_id: string | null;
    state_id: string | null;
    tax_status: string;
    notes: string | null;
    active: boolean;
}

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
    customer: Customer;
    states: State[];
    cities: City[];
}

export default function Edit({ customer, states, cities }: Props) {
    const form = useForm({
        business_name: customer.business_name,
        fantasy_name: customer.fantasy_name ?? '',
        person_type: customer.person_type,
        tax_id: customer.tax_id ?? '',
        dni: customer.dni ?? '',
        phone: customer.phone ?? '',
        cellphone: customer.cellphone ?? '',
        email: customer.email ?? '',
        address: customer.address ?? '',
        zip_code: customer.zip_code ?? '',
        city_id: customer.city_id?.toString() ?? '',
        state_id: customer.state_id?.toString() ?? '',
        tax_status: customer.tax_status,
        notes: customer.notes ?? '',
        active: customer.active,
    });

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        form.put(route('customers.update', customer.id));
    };

    return (
        <CustomerForm
            headTitle="Editar Cliente"
            breadcrumb={customer.business_name}
            title="Editar Cliente"
            subtitle="Actualizá la información del cliente."
            submitLabel="Guardar Cambios"
            form={form}
            onSubmit={submit}
            states={states}
            cities={cities}
        />
    );
}
