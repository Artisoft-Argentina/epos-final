import { OrderForm, type Supplier, type Warehouse } from '@/components/orders/order-form';

interface Order {
    id: string;
    pos_number: number;
    order_number: number;
    date: string;
    supplier_id: string;
    warehouse_id: string | null;
    notes: string | null;
    converted_to_inventory: boolean;
    products: Array<{ id: string; product_id: string; quantity: number; unit_price: number }>;
}

interface Props {
    order: Order;
    suppliers: Supplier[];
    warehouses: Warehouse[];
}

export default function Edit({ order, suppliers, warehouses }: Props) {
    const defaultWarehouse = warehouses.find((w) => w.is_default) ?? warehouses[0];
    const fullNumber = `${order.pos_number.toString().padStart(4, '0')}-${order.order_number.toString().padStart(8, '0')}`;

    return (
        <OrderForm
            title={`Editar Orden ${fullNumber}`}
            backUrl={route('orders.show', order.id)}
            submitLabel="Actualizar Orden"
            method="put"
            submitUrl={route('orders.update', order.id)}
            suppliers={suppliers}
            warehouses={warehouses}
            initialValues={{
                pos_number: order.pos_number,
                order_number: order.order_number.toString(),
                date: order.date,
                supplier_id: order.supplier_id.toString(),
                warehouse_id: order.warehouse_id ? String(order.warehouse_id) : defaultWarehouse ? String(defaultWarehouse.id) : '',
                notes: order.notes || '',
                details: order.products.map((p) => ({ product_id: p.product_id, quantity: p.quantity, unit_price: Number(p.unit_price) })),
            }}
        />
    );
}
