import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { Head } from '@inertiajs/react';
import { Camera, CheckCircle2, FileText, Image, Loader2, Package, Upload, XCircle } from 'lucide-react';
import { useState } from 'react';

interface PdfItem {
    code: string;
    found?: boolean;
    product_name?: string;
    product_code?: string;
    description: string;
    quantity: number;
    unit_price: number;
    subtotal: number;
}

interface InventoryResult {
    success?: boolean;
    added?: Array<{ product: string; quantity: number }>;
    errors?: string[];
}

interface PdfResult {
    document_type: string;
    number: string;
    date: string;
    supplier: {
        name: string;
        tax_id: string;
        address: string;
        phone: string;
    };
    items: PdfItem[];
    subtotal: number;
    taxes: number;
    total: number;
}

export default function AsistenteComprasIndex() {
    const [file, setFile] = useState<File | null>(null);
    const [loading, setLoading] = useState(false);
    const [addingInventory, setAddingInventory] = useState(false);
    const [result, setResult] = useState<PdfResult | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [inventoryResult, setInventoryResult] = useState<InventoryResult | null>(null);
    const [preview, setPreview] = useState<string | null>(null);

    const handleItemChange = (index: number, field: keyof PdfItem, value: string | number) => {
        if (!result) return;
        const newItems = [...result.items];
        newItems[index] = { ...newItems[index], [field]: value };
        setResult({ ...result, items: newItems });
    };

    const handleFileChange = (e: React.ChangeEvent<HTMLInputElement>) => {
        if (e.target.files && e.target.files[0]) {
            const selectedFile = e.target.files[0];
            setFile(selectedFile);
            setResult(null);
            setError(null);
            setInventoryResult(null);

            // Preview para imágenes
            if (selectedFile.type.startsWith('image/')) {
                const reader = new FileReader();
                reader.onloadend = () => setPreview(reader.result as string);
                reader.readAsDataURL(selectedFile);
            } else {
                setPreview(null);
            }
        }
    };

    const handleCapture = (e: React.ChangeEvent<HTMLInputElement>) => {
        handleFileChange(e);
    };

    const handleUpload = async () => {
        if (!file) return;

        setLoading(true);
        setError(null);
        const formData = new FormData();
        formData.append('file', file);

        try {
            const response = await fetch('/asistente-compras/process', {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
                    Accept: 'application/json',
                },
                body: formData,
            });

            const contentType = response.headers.get('content-type');
            if (!contentType || !contentType.includes('application/json')) {
                const text = await response.text();
                console.error('Respuesta no-JSON:', text);
                throw new Error('La respuesta no es JSON válido');
            }

            const data = await response.json();

            if (response.ok && data.success) {
                setResult(data.data);
            } else {
                setError(data.error || data.message || 'Error al procesar el archivo');
            }
        } catch (error) {
            console.error('Error:', error);
            setError(error instanceof Error ? error.message : 'Error al procesar el archivo');
        } finally {
            setLoading(false);
        }
    };

    const handleAddToInventory = async () => {
        if (!result) return;

        setAddingInventory(true);
        setInventoryResult(null);

        const found = result.items.filter((item) => item.found);
        const skipped = found.filter((item) => item.quantity === 0).map((item) => `«${item.description}» tiene cantidad 0 y no se agregó.`);

        try {
            const response = await fetch('/asistente-compras/add-inventory', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
                },
                body: JSON.stringify({
                    items: found.filter((item) => item.quantity !== 0),
                    supplier_id: null,
                }),
            });

            const data = await response.json();
            // Las validaciones llegan como { campo: [mensajes] }.
            const errors = Object.values(data.errors ?? {}).flat();
            if (!response.ok && errors.length === 0) errors.push(data.message || 'Error al agregar al inventario');
            setInventoryResult({ ...data, errors: [...errors, ...skipped] });
        } catch (error) {
            console.error('Error:', error);
            setInventoryResult({ success: false, errors: ['Error al agregar al inventario'] });
        } finally {
            setAddingInventory(false);
        }
    };

    return (
        <AppLayout>
            <Head title="Asistente Compras" />
            <div className="mx-auto max-w-6xl p-6">
                <div className="mb-6">
                    <h1 className="text-3xl font-bold">Asistente de Compras</h1>
                    <p className="mt-2 text-muted-foreground">
                        Sube un PDF o toma una foto de la factura/orden de compra para procesarlo automáticamente con IA
                    </p>
                    <div className="mt-4 rounded-lg border border-blue-200 bg-blue-50 p-4">
                        <div className="flex items-start gap-3">
                            <Image className="mt-0.5 h-5 w-5 text-blue-600" />
                            <div className="text-sm text-blue-800">
                                <p className="mb-1 font-medium">✨ Procesamiento inteligente con IA</p>
                                <ul className="space-y-1 text-blue-700">
                                    <li>• Extrae automáticamente datos de facturas y órdenes de compra</li>
                                    <li>• Reconoce texto en imágenes usando OCR</li>
                                    <li>• Busca y actualiza productos en tu inventario</li>
                                    <li>• Soporta PDF y fotos (JPG, PNG, etc.)</li>
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>

                <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
                    <Card className="p-6">
                        <div className="space-y-6">
                            <div className="rounded-lg border-2 border-dashed p-8 text-center">
                                <input type="file" accept=".pdf,image/*" onChange={handleFileChange} className="hidden" id="file-upload" />
                                <input
                                    type="file"
                                    accept="image/*"
                                    capture="environment"
                                    onChange={handleCapture}
                                    className="hidden"
                                    id="camera-capture"
                                />

                                {file ? (
                                    <div className="flex flex-col items-center gap-2">
                                        {preview ? (
                                            <img src={preview} alt="Preview" className="max-h-32 rounded" />
                                        ) : (
                                            <FileText className="h-12 w-12 text-primary" />
                                        )}
                                        <p className="font-medium">{file.name}</p>
                                        <p className="text-sm text-muted-foreground">{(file.size / 1024 / 1024).toFixed(2)} MB</p>
                                    </div>
                                ) : (
                                    <div className="space-y-4">
                                        <div className="flex flex-col items-center gap-2">
                                            <Upload className="h-12 w-12 text-muted-foreground" />
                                            <p className="font-medium">Sube un archivo</p>
                                        </div>
                                        <div className="flex justify-center gap-2">
                                            <label htmlFor="file-upload">
                                                <Button type="button" variant="outline" size="sm" asChild>
                                                    <span className="cursor-pointer">
                                                        <FileText className="mr-2 h-4 w-4" />
                                                        Seleccionar archivo
                                                    </span>
                                                </Button>
                                            </label>
                                            <label htmlFor="camera-capture">
                                                <Button type="button" variant="outline" size="sm" asChild>
                                                    <span className="cursor-pointer">
                                                        <Camera className="mr-2 h-4 w-4" />
                                                        Tomar foto
                                                    </span>
                                                </Button>
                                            </label>
                                        </div>
                                        <p className="text-sm text-muted-foreground">PDF o imagen (JPG, PNG, etc.) - máx. 10MB</p>
                                    </div>
                                )}
                            </div>

                            <Button onClick={handleUpload} disabled={!file || loading} className="w-full">
                                {loading ? (
                                    <>
                                        <Loader2 className="mr-2 h-4 w-4 animate-spin" />
                                        Procesando...
                                    </>
                                ) : (
                                    'Procesar Archivo'
                                )}
                            </Button>

                            {error && (
                                <Card className="border-destructive bg-destructive/10 p-4">
                                    <div className="flex items-center gap-2 text-destructive">
                                        <XCircle className="h-5 w-5" />
                                        <p className="text-sm">{error}</p>
                                    </div>
                                </Card>
                            )}
                        </div>
                    </Card>

                    {result && (
                        <Card className="p-6">
                            <div className="space-y-4">
                                <div className="mb-4 flex items-center gap-2 text-green-600">
                                    <CheckCircle2 className="h-5 w-5" />
                                    <h3 className="font-semibold">Documento procesado</h3>
                                </div>

                                <div className="space-y-3">
                                    <div>
                                        <p className="text-sm text-muted-foreground">Tipo</p>
                                        <p className="font-medium capitalize">{result.document_type}</p>
                                    </div>
                                    <div>
                                        <p className="text-sm text-muted-foreground">Número</p>
                                        <p className="font-medium">{result.number}</p>
                                    </div>
                                    <div>
                                        <p className="text-sm text-muted-foreground">Fecha</p>
                                        <p className="font-medium">{result.date}</p>
                                    </div>
                                    <div>
                                        <p className="text-sm text-muted-foreground">Proveedor</p>
                                        <p className="font-medium">{result.supplier?.name}</p>
                                        {result.supplier?.tax_id && <p className="text-sm">CUIT: {result.supplier.tax_id}</p>}
                                    </div>
                                    <div>
                                        <p className="mb-2 text-sm text-muted-foreground">Items ({result.items?.length || 0})</p>
                                        <div className="max-h-96 space-y-3 overflow-y-auto">
                                            {result.items?.map((item, i) => (
                                                <div
                                                    key={i}
                                                    className={`rounded-lg border p-3 ${item.found ? 'border-green-500 bg-green-50' : 'border-red-500 bg-red-50'}`}
                                                >
                                                    <div className="mb-2 flex items-center gap-2">
                                                        <p className="text-sm font-medium">{item.description}</p>
                                                        {item.found ? (
                                                            <CheckCircle2 className="h-4 w-4 text-green-600" />
                                                        ) : (
                                                            <XCircle className="h-4 w-4 text-red-600" />
                                                        )}
                                                    </div>
                                                    {item.found && item.product_name && (
                                                        <p className="mb-2 text-xs text-green-600">
                                                            ✓ {item.product_name} ({item.product_code})
                                                        </p>
                                                    )}
                                                    {!item.found && <p className="mb-2 text-xs text-red-600">✗ Artículo no encontrado</p>}
                                                    <div className="grid grid-cols-3 gap-2">
                                                        <div>
                                                            <label className="text-xs text-muted-foreground">Código</label>
                                                            <Input
                                                                type="text"
                                                                value={item.code}
                                                                onChange={(e) => handleItemChange(i, 'code', e.target.value)}
                                                                className="h-8 text-sm"
                                                            />
                                                        </div>
                                                        <div>
                                                            <label className="text-xs text-muted-foreground">Cantidad</label>
                                                            <Input
                                                                type="number"
                                                                value={item.quantity}
                                                                onChange={(e) =>
                                                                    handleItemChange(i, 'quantity', Number.parseFloat(e.target.value) || 0)
                                                                }
                                                                className="h-8 text-sm"
                                                            />
                                                        </div>
                                                        <div>
                                                            <label className="text-xs text-muted-foreground">Precio Unit.</label>
                                                            <Input
                                                                type="number"
                                                                value={item.unit_price}
                                                                onChange={(e) =>
                                                                    handleItemChange(i, 'unit_price', Number.parseFloat(e.target.value) || 0)
                                                                }
                                                                className="h-8 text-sm"
                                                            />
                                                        </div>
                                                    </div>
                                                </div>
                                            ))}
                                        </div>
                                    </div>
                                    <div className="border-t pt-3">
                                        <div className="flex justify-between">
                                            <p className="text-sm">Subtotal</p>
                                            <p className="font-medium">${result.subtotal}</p>
                                        </div>
                                        <div className="flex justify-between">
                                            <p className="text-sm">IVA</p>
                                            <p className="font-medium">${result.taxes}</p>
                                        </div>
                                        <div className="flex justify-between text-lg font-bold">
                                            <p>Total</p>
                                            <p>${result.total}</p>
                                        </div>
                                    </div>

                                    <Button onClick={handleAddToInventory} disabled={addingInventory} className="mt-4 w-full">
                                        {addingInventory ? (
                                            <>
                                                <Loader2 className="mr-2 h-4 w-4 animate-spin" />
                                                Agregando...
                                            </>
                                        ) : (
                                            <>
                                                <Package className="mr-2 h-4 w-4" />
                                                Agregar al Inventario
                                            </>
                                        )}
                                    </Button>

                                    {inventoryResult && (
                                        <Card
                                            className={`mt-4 p-4 ${inventoryResult.success ? 'border-green-200 bg-green-50' : 'border-red-200 bg-red-50'}`}
                                        >
                                            {inventoryResult.added && inventoryResult.added.length > 0 && (
                                                <div className="mb-2">
                                                    <p className="mb-1 font-semibold text-green-700">✓ Agregados:</p>
                                                    {inventoryResult.added.map((item, i) => (
                                                        <p key={i} className="text-sm text-green-600">
                                                            {item.product}: +{item.quantity} unidades
                                                        </p>
                                                    ))}
                                                </div>
                                            )}
                                            {inventoryResult.errors && inventoryResult.errors.length > 0 && (
                                                <div>
                                                    <p className="mb-1 font-semibold text-red-700">✗ Errores:</p>
                                                    {inventoryResult.errors.map((err, i) => (
                                                        <p key={i} className="text-sm text-red-600">
                                                            {err}
                                                        </p>
                                                    ))}
                                                </div>
                                            )}
                                        </Card>
                                    )}
                                </div>
                            </div>
                        </Card>
                    )}
                </div>
            </div>
        </AppLayout>
    );
}
