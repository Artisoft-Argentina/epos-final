import { Pagination } from '@/components/pagination';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import type { PaginationLink } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { AlertTriangle, ArrowLeft, RefreshCw, TrendingDown, TrendingUp } from 'lucide-react';

interface Product {
    id: string;
    sku: string;
    name: string;
    category?: { name: string };
    brand?: { name: string };
}

interface Stock {
    id: string;
    quantity: number;
}

interface User {
    id: string;
    name: string;
}

interface Referenceable {
    id: string;
    // campos comunes según el tipo
    [key: string]: unknown;
}

interface Movement {
    id: string;
    type: string;
    quantity: number;
    reason: string | null;
    date: string;
    created_at: string;
    user: User | null;
    referenceable_type: string | null;
    referenceable_id: string | null;
    referenceable: Referenceable | null;
}

interface PaginatedMovements {
    data: Movement[];
    links: PaginationLink[];
    current_page: number;
    last_page: number;
}

interface Props {
    product: Product;
    stock: Stock | null;
    movements: PaginatedMovements;
    calculatedStock: number;
    types: Record<string, string>;
    backUrl: string;
    backLabel: string;
}

const ENTRY_TYPES = ['purchase_entry', 'assistant_entry', 'adjustment_entry', 'return', 'reconciliation_entry'];
const EXIT_TYPES = ['delivery_exit', 'pos_sale_exit', 'adjustment_exit', 'reconciliation_exit'];

function TypeBadge({ type, types }: { type: string; types: Record<string, string> }) {
    const isEntry = ENTRY_TYPES.includes(type);
    const isExit = EXIT_TYPES.includes(type);
    const isReturn = type === 'return';
    const variant = isReturn ? 'warning' : isEntry ? 'success' : isExit ? 'destructive' : 'secondary';
    const Icon = isReturn ? RefreshCw : isEntry ? TrendingUp : TrendingDown;
    return (
        <Badge variant={variant}>
            <Icon className="size-3" />
            {types[type] ?? type}
        </Badge>
    );
}

function QuantityCell({ type, quantity }: { type: string; quantity: number }) {
    const isEntry = ENTRY_TYPES.includes(type);
    return (
        <span className={`font-semibold tabular-nums ${isEntry ? 'text-success' : 'text-destructive'}`}>
            {isEntry ? '+' : '-'}
            {quantity}
        </span>
    );
}

function referenceLabel(movement: Movement): string {
    if (!movement.referenceable_type) return '—';

    const parts = movement.referenceable_type.split('\\');
    const model = parts[parts.length - 1];
    return `${model} #${movement.referenceable_id}`;
}

export default function Movements({ product, stock, movements, calculatedStock, types, backUrl, backLabel }: Props) {
    const currentStock = stock?.quantity ?? 0;
    const inconsistent = stock && movements.data.length > 0 && currentStock !== calculatedStock;

    return (
        <AppLayout>
            <Head title={`Movimientos — ${product.name}`} />

            <div className="space-y-6 p-6">
                {/* Cabecera */}
                <div className="flex items-center gap-4">
                    <Link href={backUrl}>
                        <Button variant="outline" size="sm">
                            <ArrowLeft className="mr-1 h-4 w-4" />
                            {backLabel}
                        </Button>
                    </Link>
                    <div>
                        <h1 className="text-2xl font-semibold text-gray-900 dark:text-gray-100">Movimientos de stock</h1>
                        <p className="text-sm text-gray-500 dark:text-gray-400">
                            {product.sku} — {product.name}
                        </p>
                    </div>
                </div>

                {/* Resumen de stock */}
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-sm font-medium text-gray-500">Stock actual</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <p className="text-3xl font-bold">{currentStock}</p>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-sm font-medium text-gray-500">Stock calculado (movimientos)</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <p className="text-3xl font-bold">{calculatedStock}</p>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-sm font-medium text-gray-500">Total movimientos</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <p className="text-3xl font-bold">
                                {movements.data.length > 0 ? (movements.last_page > 1 ? `${movements.data.length}+` : movements.data.length) : 0}
                            </p>
                        </CardContent>
                    </Card>
                </div>

                {/* Alerta de inconsistencia */}
                {inconsistent && (
                    <Alert variant="warning">
                        <AlertTriangle className="size-4" />
                        <AlertDescription>
                            <strong>Inconsistencia detectada:</strong> el stock actual ({currentStock}) difiere del stock calculado a partir de
                            movimientos ({calculatedStock}). Puede haber modificaciones de stock anteriores a la implementación de trazabilidad.
                        </AlertDescription>
                    </Alert>
                )}

                {/* Tabla de movimientos */}
                <Card>
                    <CardHeader>
                        <CardTitle>Historial de movimientos</CardTitle>
                    </CardHeader>
                    <CardContent className="p-0">
                        {movements.data.length === 0 ? (
                            <div className="py-12 text-center text-sm text-gray-500">No hay movimientos registrados para este artículo.</div>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead>
                                        <tr className="border-b bg-gray-50 dark:bg-gray-800/50">
                                            <th className="px-4 py-3 text-left font-medium text-gray-600 dark:text-gray-300">Fecha</th>
                                            <th className="px-4 py-3 text-left font-medium text-gray-600 dark:text-gray-300">Tipo</th>
                                            <th className="px-4 py-3 text-right font-medium text-gray-600 dark:text-gray-300">Cantidad</th>
                                            <th className="px-4 py-3 text-left font-medium text-gray-600 dark:text-gray-300">Usuario</th>
                                            <th className="px-4 py-3 text-left font-medium text-gray-600 dark:text-gray-300">Referencia</th>
                                            <th className="px-4 py-3 text-left font-medium text-gray-600 dark:text-gray-300">Motivo</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-gray-100 dark:divide-gray-700">
                                        {movements.data.map((mov) => (
                                            <tr key={mov.id} className="transition-colors hover:bg-gray-50 dark:hover:bg-gray-800/30">
                                                <td className="px-4 py-3 whitespace-nowrap text-gray-600 dark:text-gray-300">
                                                    {new Date(mov.created_at).toLocaleDateString('es-AR', {
                                                        day: '2-digit',
                                                        month: '2-digit',
                                                        year: 'numeric',
                                                        hour: '2-digit',
                                                        minute: '2-digit',
                                                    })}
                                                </td>
                                                <td className="px-4 py-3">
                                                    <TypeBadge type={mov.type} types={types} />
                                                </td>
                                                <td className="px-4 py-3 text-right">
                                                    <QuantityCell type={mov.type} quantity={mov.quantity} />
                                                </td>
                                                <td className="px-4 py-3 text-gray-700 dark:text-gray-300">{mov.user?.name ?? '—'}</td>
                                                <td className="px-4 py-3 text-xs text-gray-500 dark:text-gray-400">{referenceLabel(mov)}</td>
                                                <td className="px-4 py-3 text-xs text-gray-500 dark:text-gray-400">{mov.reason ?? '—'}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </CardContent>
                </Card>

                {movements.last_page > 1 && <Pagination links={movements.links} />}
            </div>
        </AppLayout>
    );
}
