import { useState } from 'react';
import { Head } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Upload, FileText, Loader2, CheckCircle2, XCircle, Package, Camera, Image } from 'lucide-react';

interface PdfItem {
    codigo: string;
    encontrado?: boolean;
    articulo_nombre?: string;
    codarticulo?: string;
    descripcion: string;
    cantidad: number;
    precio_unitario: number;
    subtotal: number;
}

interface InventoryResult {
    success?: boolean;
    added?: Array<{ articulo: string; cantidad: number }>;
    errors?: string[];
}

interface PdfResult {
    tipo_documento: string;
    numero: string;
    fecha: string;
    proveedor: {
        nombre: string;
        cuit: string;
        direccion: string;
        telefono: string;
    };
    items: PdfItem[];
    subtotal: number;
    iva: number;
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
                    'Accept': 'application/json',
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

        const found = result.items.filter((item) => item.encontrado);
        const skipped = found.filter((item) => item.cantidad === 0).map((item) => `«${item.descripcion}» tiene cantidad 0 y no se agregó.`);

        try {
            const response = await fetch('/asistente-compras/add-inventory', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
                },
                body: JSON.stringify({
                    items: found.filter((item) => item.cantidad !== 0),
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
            <div className="p-6 max-w-6xl mx-auto">
                <div className="mb-6">
                    <h1 className="text-3xl font-bold">Asistente de Compras</h1>
                    <p className="text-muted-foreground mt-2">
                        Sube un PDF o toma una foto de la factura/orden de compra para procesarlo automáticamente con IA
                    </p>
                    <div className="mt-4 p-4 bg-blue-50 border border-blue-200 rounded-lg">
                        <div className="flex items-start gap-3">
                            <Image className="w-5 h-5 text-blue-600 mt-0.5" />
                            <div className="text-sm text-blue-800">
                                <p className="font-medium mb-1">✨ Procesamiento inteligente con IA</p>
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

                <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
                    <Card className="p-6">
                        <div className="space-y-6">
                            <div className="border-2 border-dashed rounded-lg p-8 text-center">
                                <input
                                    type="file"
                                    accept=".pdf,image/*"
                                    onChange={handleFileChange}
                                    className="hidden"
                                    id="file-upload"
                                />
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
                                            <FileText className="w-12 h-12 text-primary" />
                                        )}
                                        <p className="font-medium">{file.name}</p>
                                        <p className="text-sm text-muted-foreground">
                                            {(file.size / 1024 / 1024).toFixed(2)} MB
                                        </p>
                                    </div>
                                ) : (
                                    <div className="space-y-4">
                                        <div className="flex flex-col items-center gap-2">
                                            <Upload className="w-12 h-12 text-muted-foreground" />
                                            <p className="font-medium">Sube un archivo</p>
                                        </div>
                                        <div className="flex gap-2 justify-center">
                                            <label htmlFor="file-upload">
                                                <Button type="button" variant="outline" size="sm" asChild>
                                                    <span className="cursor-pointer">
                                                        <FileText className="w-4 h-4 mr-2" />
                                                        Seleccionar archivo
                                                    </span>
                                                </Button>
                                            </label>
                                            <label htmlFor="camera-capture">
                                                <Button type="button" variant="outline" size="sm" asChild>
                                                    <span className="cursor-pointer">
                                                        <Camera className="w-4 h-4 mr-2" />
                                                        Tomar foto
                                                    </span>
                                                </Button>
                                            </label>
                                        </div>
                                        <p className="text-sm text-muted-foreground">
                                            PDF o imagen (JPG, PNG, etc.) - máx. 10MB
                                        </p>
                                    </div>
                                )}
                            </div>

                            <Button
                                onClick={handleUpload}
                                disabled={!file || loading}
                                className="w-full"
                            >
                                {loading ? (
                                    <>
                                        <Loader2 className="w-4 h-4 mr-2 animate-spin" />
                                        Procesando...
                                    </>
                                ) : (
                                    'Procesar Archivo'
                                )}
                            </Button>

                            {error && (
                                <Card className="p-4 bg-destructive/10 border-destructive">
                                    <div className="flex items-center gap-2 text-destructive">
                                        <XCircle className="w-5 h-5" />
                                        <p className="text-sm">{error}</p>
                                    </div>
                                </Card>
                            )}
                        </div>
                    </Card>

                    {result && (
                        <Card className="p-6">
                            <div className="space-y-4">
                                <div className="flex items-center gap-2 text-green-600 mb-4">
                                    <CheckCircle2 className="w-5 h-5" />
                                    <h3 className="font-semibold">Documento procesado</h3>
                                </div>

                                <div className="space-y-3">
                                    <div>
                                        <p className="text-sm text-muted-foreground">Tipo</p>
                                        <p className="font-medium capitalize">{result.tipo_documento}</p>
                                    </div>
                                    <div>
                                        <p className="text-sm text-muted-foreground">Número</p>
                                        <p className="font-medium">{result.numero}</p>
                                    </div>
                                    <div>
                                        <p className="text-sm text-muted-foreground">Fecha</p>
                                        <p className="font-medium">{result.fecha}</p>
                                    </div>
                                    <div>
                                        <p className="text-sm text-muted-foreground">Proveedor</p>
                                        <p className="font-medium">{result.proveedor?.nombre}</p>
                                        {result.proveedor?.cuit && (
                                            <p className="text-sm">CUIT: {result.proveedor.cuit}</p>
                                        )}
                                    </div>
                                    <div>
                                        <p className="text-sm text-muted-foreground mb-2">Items ({result.items?.length || 0})</p>
                                        <div className="space-y-3 max-h-96 overflow-y-auto">
                                            {result.items?.map((item, i) => (
                                                <div key={i} className={`border rounded-lg p-3 ${item.encontrado ? 'border-green-500 bg-green-50' : 'border-red-500 bg-red-50'}`}>
                                                    <div className="flex items-center gap-2 mb-2">
                                                        <p className="font-medium text-sm">{item.descripcion}</p>
                                                        {item.encontrado ? (
                                                            <CheckCircle2 className="w-4 h-4 text-green-600" />
                                                        ) : (
                                                            <XCircle className="w-4 h-4 text-red-600" />
                                                        )}
                                                    </div>
                                                    {item.encontrado && item.articulo_nombre && (
                                                        <p className="text-xs text-green-600 mb-2">✓ {item.articulo_nombre} ({item.codarticulo})</p>
                                                    )}
                                                    {!item.encontrado && (
                                                        <p className="text-xs text-red-600 mb-2">✗ Artículo no encontrado</p>
                                                    )}
                                                    <div className="grid grid-cols-3 gap-2">
                                                        <div>
                                                            <label className="text-xs text-muted-foreground">Código</label>
                                                            <Input
                                                                type="text"
                                                                value={item.codigo}
                                                                onChange={(e) => handleItemChange(i, 'codigo', e.target.value)}
                                                                className="h-8 text-sm"
                                                            />
                                                        </div>
                                                        <div>
                                                            <label className="text-xs text-muted-foreground">Cantidad</label>
                                                            <Input
                                                                type="number"
                                                                value={item.cantidad}
                                                                onChange={(e) => handleItemChange(i, 'cantidad', parseFloat(e.target.value) || 0)}
                                                                className="h-8 text-sm"
                                                            />
                                                        </div>
                                                        <div>
                                                            <label className="text-xs text-muted-foreground">Precio Unit.</label>
                                                            <Input
                                                                type="number"
                                                                value={item.precio_unitario}
                                                                onChange={(e) => handleItemChange(i, 'precio_unitario', parseFloat(e.target.value) || 0)}
                                                                className="h-8 text-sm"
                                                            />
                                                        </div>
                                                    </div>
                                                </div>
                                            ))}
                                        </div>
                                    </div>
                                    <div className="pt-3 border-t">
                                        <div className="flex justify-between">
                                            <p className="text-sm">Subtotal</p>
                                            <p className="font-medium">${result.subtotal}</p>
                                        </div>
                                        <div className="flex justify-between">
                                            <p className="text-sm">IVA</p>
                                            <p className="font-medium">${result.iva}</p>
                                        </div>
                                        <div className="flex justify-between text-lg font-bold">
                                            <p>Total</p>
                                            <p>${result.total}</p>
                                        </div>
                                    </div>

                                    <Button
                                        onClick={handleAddToInventory}
                                        disabled={addingInventory}
                                        className="w-full mt-4"
                                    >
                                        {addingInventory ? (
                                            <>
                                                <Loader2 className="w-4 h-4 mr-2 animate-spin" />
                                                Agregando...
                                            </>
                                        ) : (
                                            <>
                                                <Package className="w-4 h-4 mr-2" />
                                                Agregar al Inventario
                                            </>
                                        )}
                                    </Button>

                                    {inventoryResult && (
                                        <Card className={`p-4 mt-4 ${inventoryResult.success ? 'bg-green-50 border-green-200' : 'bg-red-50 border-red-200'}`}>
                                            {inventoryResult.added && inventoryResult.added.length > 0 && (
                                                <div className="mb-2">
                                                    <p className="font-semibold text-green-700 mb-1">✓ Agregados:</p>
                                                    {inventoryResult.added.map((item, i) => (
                                                        <p key={i} className="text-sm text-green-600">
                                                            {item.articulo}: +{item.cantidad} unidades
                                                        </p>
                                                    ))}
                                                </div>
                                            )}
                                            {inventoryResult.errors && inventoryResult.errors.length > 0 && (
                                                <div>
                                                    <p className="font-semibold text-red-700 mb-1">✗ Errores:</p>
                                                    {inventoryResult.errors.map((err, i) => (
                                                        <p key={i} className="text-sm text-red-600">{err}</p>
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
