import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Head } from '@inertiajs/react';
import { Printer } from 'lucide-react';

interface Label {
    product: {
        id: string;
        sku: string;
        name: string;
        price: number;
        category?: { id: string; name: string } | null;
        brand?: { id: string; name: string } | null;
    };
    barcode: string;
    qr_code: string;
    barcode_image: string;
    qr_image: string;
}

interface Props {
    labels: Label[];
}

export default function PrintLabels({ labels }: Props) {
    const handlePrint = () => {
        window.print();
    };

    return (
        <>
            <Head title="Imprimir Etiquetas" />

            <div className="min-h-screen bg-white">
                {/* Botón de imprimir - solo visible en pantalla */}
                <div className="border-b p-4 print:hidden">
                    <Button onClick={handlePrint} className="flex items-center gap-2">
                        <Printer className="h-4 w-4" />
                        Imprimir Etiquetas
                    </Button>
                </div>

                {/* Etiquetas para imprimir */}
                <div className="grid grid-cols-2 gap-4 p-4 print:grid-cols-3 print:gap-2 print:p-2">
                    {labels.map((label) => (
                        <Card key={label.product.id} className="border border-gray-300 print:break-inside-avoid">
                            <CardContent className="p-3 print:p-2">
                                <div className="space-y-2 text-center">
                                    {/* Nombre del producto */}
                                    <h3 className="truncate text-sm font-bold print:text-xs">{label.product.name}</h3>

                                    {/* Código del artículo */}
                                    <p className="text-xs text-gray-600 print:text-[10px]">Código: {label.product.sku}</p>

                                    {/* Código de barras */}
                                    <div className="flex justify-center">
                                        <img
                                            src={`data:image/png;base64,${label.barcode_image}`}
                                            alt="Código de barras"
                                            className="h-8 max-w-full print:h-6"
                                        />
                                    </div>

                                    {/* Código de barras en texto */}
                                    <p className="font-mono text-xs print:text-[8px]">{label.barcode}</p>

                                    {/* Código QR */}
                                    <div className="flex justify-center">
                                        <img
                                            src={`data:image/svg+xml;base64,${label.qr_image}`}
                                            alt="Código QR"
                                            className="h-16 w-16 print:h-12 print:w-12"
                                        />
                                    </div>

                                    {/* Precio */}
                                    <p className="text-lg font-bold print:text-sm">${label.product.price}</p>

                                    {/* Categoría y marca */}
                                    <div className="text-xs text-gray-500 print:text-[8px]">
                                        <p>{label.product.category?.name ?? '-'}</p>
                                        <p>{label.product.brand?.name ?? '-'}</p>
                                    </div>
                                </div>
                            </CardContent>
                        </Card>
                    ))}
                </div>
            </div>

            <style jsx>{`
                @media print {
                    @page {
                        size: A4;
                        margin: 0.5cm;
                    }

                    body {
                        -webkit-print-color-adjust: exact;
                        print-color-adjust: exact;
                    }
                }
            `}</style>
        </>
    );
}
