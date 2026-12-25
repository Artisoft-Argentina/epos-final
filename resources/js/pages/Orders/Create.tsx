import { OrderForm, type Supplier, type Warehouse } from '@/components/orders/order-form';

interface Props {
    suppliers: Supplier[];
    warehouses: Warehouse[];
}

export default function Create({ suppliers, warehouses }: Props) {
    const defaultWarehouse = warehouses.find((w) => w.is_default) ?? warehouses[0];

    return (
        <OrderForm
            title="Nueva Orden de Compra"
            backUrl={route('orders.index')}
            submitLabel="Guardar Orden"
            method="post"
            submitUrl={route('orders.store')}
            suppliers={suppliers}
            warehouses={warehouses}
            initialValues={{
                pos_number: 1,
                order_number: '',
                date: new Date().toISOString().split('T')[0],
                supplier_id: '',
                warehouse_id: defaultWarehouse ? String(defaultWarehouse.id) : '',
                notes: '',
                details: [{ product_id: null, quantity: 1, unit_price: 0 }],
            }}
        />
    );
}
