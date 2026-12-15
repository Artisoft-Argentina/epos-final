import { CertificateHelp } from '@/components/afip/certificate-help';
import InputError from '@/components/input-error';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { useForm } from '@inertiajs/react';
import { AlertTriangle, Copy, Download } from 'lucide-react';
import { type FormEvent, type ReactNode, useState } from 'react';
import { toast } from 'sonner';

type Environment = 'homologacion' | 'production';

export interface AfipCertificate {
    alias: string;
    holder_tax_id: string;
    expires_at: string;
    days_left: number;
}

export interface AfipPendingRequest {
    environment: Environment;
    tax_id: string;
    holder_tax_id: string;
    business_name: string;
    alias: string;
    created_at: string;
    csr: string;
}

interface Props {
    company: { business_name?: string | null; tax_id?: string | null };
    environment: Environment;
    certificate: AfipCertificate | null;
    pending: AfipPendingRequest | null;
    onInstalled: () => void;
}

const ARCA_URL = 'https://auth.afip.gob.ar/contribuyente_/login.xhtml';

export function CertificateWizard({ company, environment, certificate, pending, onInstalled }: Props) {
    const [editing, setEditing] = useState(false);

    let content: ReactNode;
    if (editing || (!certificate && !pending)) {
        content = (
            <RequestForm
                company={company}
                environment={environment}
                certificate={certificate}
                pending={pending}
                onDone={() => setEditing(false)}
                onCancel={certificate || pending ? () => setEditing(false) : undefined}
            />
        );
    } else if (pending) {
        content = <PendingRequest pending={pending} onInstalled={onInstalled} onRestart={() => setEditing(true)} />;
    } else if (certificate) {
        content = (
            <InstalledCertificate certificate={certificate} environment={environment} taxId={company.tax_id} onRenew={() => setEditing(true)} />
        );
    }

    return (
        <Card>
            <CardHeader>
                <CardTitle>Asistente de certificado</CardTitle>
                <CardDescription>Conectá EPOS con ARCA para emitir facturas electrónicas. Nunca te vamos a pedir tu clave fiscal.</CardDescription>
            </CardHeader>
            <CardContent className="space-y-8">
                {content}
                <CertificateHelp environment={pending?.environment ?? environment} />
            </CardContent>
        </Card>
    );
}

function RequestForm({
    company,
    environment,
    certificate,
    pending,
    onDone,
    onCancel,
}: Omit<Props, 'onInstalled'> & { onDone: () => void; onCancel?: () => void }) {
    const { data, setData, post, processing, errors } = useForm({
        environment: pending?.environment ?? environment,
        business_name: pending?.business_name ?? company.business_name ?? '',
        tax_id: pending?.tax_id ?? company.tax_id ?? '',
        holder_tax_id: pending?.holder_tax_id ?? certificate?.holder_tax_id ?? '',
        alias: pending?.alias ?? certificate?.alias ?? 'epos',
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        post(route('afip.csr.store'), { preserveScroll: true, onSuccess: onDone });
    };

    return (
        <form onSubmit={submit} className="space-y-5">
            <h3 className="font-medium">Paso 1 de 4: generar el pedido</h3>

            {pending && (
                <Alert variant="warning">
                    <AlertTriangle />
                    <AlertTitle>Ya hay un pedido en curso</AlertTitle>
                    <AlertDescription>Si generás otro, el certificado que obtengas con el pedido anterior no va a servir.</AlertDescription>
                </Alert>
            )}

            <div className="grid gap-5 sm:grid-cols-2">
                <div className="grid content-start gap-2">
                    <Label htmlFor="environment">Ambiente</Label>
                    <Select value={data.environment} onValueChange={(value) => setData('environment', value as Environment)}>
                        <SelectTrigger id="environment">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="homologacion">Homologación (pruebas)</SelectItem>
                            <SelectItem value="production">Producción (facturas reales)</SelectItem>
                        </SelectContent>
                    </Select>
                    <InputError message={errors.environment} />
                </div>

                <div className="grid content-start gap-2">
                    <Label htmlFor="business_name">Razón social</Label>
                    <Input id="business_name" value={data.business_name} onChange={(e) => setData('business_name', e.target.value)} />
                    <InputError message={errors.business_name} />
                </div>

                <div className="grid content-start gap-2">
                    <Label htmlFor="tax_id">CUIT de la empresa que factura</Label>
                    <Input id="tax_id" inputMode="numeric" value={data.tax_id} onChange={(e) => setData('tax_id', e.target.value)} />
                    <InputError message={errors.tax_id} />
                </div>

                <div className="grid content-start gap-2">
                    <Label htmlFor="holder_tax_id">CUIT del titular del certificado</Label>
                    <Input
                        id="holder_tax_id"
                        inputMode="numeric"
                        value={data.holder_tax_id}
                        onChange={(e) => setData('holder_tax_id', e.target.value)}
                    />
                    <p className="text-xs text-muted-foreground">
                        {data.environment === 'homologacion'
                            ? 'El de la persona que va a entrar a ARCA con su clave fiscal. No puede ser el de una sociedad.'
                            : 'Normalmente, el mismo de la empresa.'}
                    </p>
                    <InputError message={errors.holder_tax_id} />
                </div>

                <div className="grid content-start gap-2">
                    <Label htmlFor="alias">Alias</Label>
                    <Input id="alias" value={data.alias} onChange={(e) => setData('alias', e.target.value)} />
                    <p className="text-xs text-muted-foreground">
                        {certificate
                            ? 'Si vas a renovar, dejá el mismo alias para conservar las autorizaciones.'
                            : 'Un nombre para reconocer el certificado en ARCA.'}
                    </p>
                    <InputError message={errors.alias} />
                </div>
            </div>

            <div className="flex gap-3">
                <Button type="submit" disabled={processing}>
                    {processing ? 'Generando...' : 'Generar pedido'}
                </Button>
                {onCancel && (
                    <Button type="button" variant="outline" onClick={onCancel}>
                        Cancelar
                    </Button>
                )}
            </div>
        </form>
    );
}

function PendingRequest({ pending, onInstalled, onRestart }: { pending: AfipPendingRequest; onInstalled: () => void; onRestart: () => void }) {
    const { data, setData, post, processing, errors } = useForm<{ certificate: string; certificate_file: File | null }>({
        certificate: '',
        certificate_file: null,
    });

    const copyRequest = async () => {
        try {
            await navigator.clipboard.writeText(pending.csr);
            toast.success('Pedido copiado');
        } catch {
            // El portapapeles solo está disponible en HTTPS o localhost.
            toast.error('No se pudo copiar. Descargá el archivo y copiá su contenido.');
        }
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        post(route('afip.certificate.store'), { preserveScroll: true, forceFormData: true, onSuccess: onInstalled });
    };

    return (
        <div className="space-y-8">
            <section className="space-y-4">
                <h3 className="font-medium">Paso 2 de 4: obtener el certificado en ARCA</h3>

                <div className="flex flex-wrap gap-3">
                    <Button asChild variant="outline">
                        <a href={route('afip.csr.download')}>
                            <Download className="h-4 w-4" /> Descargar pedido
                        </a>
                    </Button>
                    <Button type="button" variant="outline" onClick={copyRequest}>
                        <Copy className="h-4 w-4" /> Copiar pedido
                    </Button>
                </div>

                <ol className="list-decimal space-y-2 pl-5 text-sm">
                    <li>
                        Entrá a{' '}
                        <a href={ARCA_URL} target="_blank" rel="noreferrer" className="font-medium underline">
                            ARCA con clave fiscal
                        </a>
                        {pending.environment === 'homologacion' && `, con el CUIT ${pending.holder_tax_id}`}.
                    </li>
                    {pending.environment === 'homologacion' ? (
                        <>
                            <li>
                                Abrí el servicio <strong>WSASS</strong> (Autogestión de certificados para homologación). Si no aparece, mirá «No
                                encuentro WSASS en ARCA» en la ayuda de abajo.
                            </li>
                            <li>
                                Elegí <strong>Nuevo Certificado</strong> y poné el alias <strong>{pending.alias}</strong>. Si ese alias ya existe, usá{' '}
                                <strong>Agregar certificado a alias</strong>.
                            </li>
                            <li>
                                Pegá el pedido y tocá <strong>Crear DN y obtener certificado</strong>. El certificado aparece en{' '}
                                <strong>Resultado</strong>: copialo completo.
                            </li>
                        </>
                    ) : (
                        <>
                            <li>
                                Abrí <strong>Administración de Certificados Digitales</strong> y elegí la empresa. Si no aparece, agregalo desde el{' '}
                                <strong>Administrador de Relaciones de Clave Fiscal</strong>.
                            </li>
                            <li>
                                Elegí <strong>Agregar Alias</strong>, poné <strong>{pending.alias}</strong> y subí el pedido descargado. Si ese alias
                                ya existe, abrí su detalle y usá <strong>Agregar Certificado</strong>.
                            </li>
                            <li>
                                Abrí el detalle del alias con <strong>Ver</strong> y descargá el certificado (archivo .crt).
                            </li>
                        </>
                    )}
                </ol>
            </section>

            <form onSubmit={submit} className="space-y-4">
                <h3 className="font-medium">Paso 3 de 4: cargar el certificado</h3>

                <div className="grid gap-2">
                    <Label htmlFor="certificate_file">Archivo del certificado (.crt o .pem)</Label>
                    <Input
                        id="certificate_file"
                        type="file"
                        accept=".crt,.pem,.cer"
                        onChange={(e) => setData('certificate_file', e.target.files?.[0] ?? null)}
                    />
                    <InputError message={errors.certificate_file} />
                </div>

                <div className="grid gap-2">
                    <Label htmlFor="certificate">O pegá el texto del certificado</Label>
                    <Textarea
                        id="certificate"
                        rows={5}
                        className="font-mono text-xs"
                        placeholder="-----BEGIN CERTIFICATE-----"
                        value={data.certificate}
                        disabled={Boolean(data.certificate_file)}
                        onChange={(e) => setData('certificate', e.target.value)}
                    />
                    <InputError message={errors.certificate} />
                </div>

                <div className="flex flex-wrap gap-3">
                    <Button type="submit" disabled={processing || (!data.certificate.trim() && !data.certificate_file)}>
                        {processing ? 'Verificando...' : 'Instalar certificado'}
                    </Button>
                    <Button type="button" variant="ghost" onClick={onRestart}>
                        Generar otro pedido
                    </Button>
                </div>
            </form>
        </div>
    );
}

function InstalledCertificate({
    certificate,
    environment,
    taxId,
    onRenew,
}: {
    certificate: AfipCertificate;
    environment: Environment;
    taxId?: string | null;
    onRenew: () => void;
}) {
    const expiresAt = new Date(certificate.expires_at).toLocaleDateString('es-AR');

    return (
        <div className="space-y-6">
            <div className="flex flex-wrap items-center justify-between gap-4 rounded-lg border p-4 text-sm">
                <div>
                    <p className="font-medium">Certificado «{certificate.alias}»</p>
                    <p className="text-muted-foreground">
                        Titular: {certificate.holder_tax_id}. {certificate.days_left < 0 ? 'Venció' : 'Vence'} el {expiresAt}.
                    </p>
                </div>
                <Button type="button" variant="outline" onClick={onRenew}>
                    Renovar o cambiar
                </Button>
            </div>

            <section className="space-y-4">
                <h3 className="font-medium">Paso 4 de 4: autorizar los servicios en ARCA</h3>
                <p className="text-sm text-muted-foreground">
                    Se hace una sola vez por alias. Si «Facturación Electrónica (WSFE)» figura como operativo, ya está listo.
                </p>
                {environment === 'homologacion' ? (
                    <ol className="list-decimal space-y-2 pl-5 text-sm">
                        <li>
                            En <strong>WSASS</strong>, elegí <strong>Crear autorización a servicio</strong>.
                        </li>
                        <li>
                            Elegí el alias <strong>{certificate.alias}</strong> y, en CUIT representado, poné <strong>{taxId}</strong>.
                        </li>
                        <li>
                            Elegí el servicio <strong>wsfe</strong> (facturación electrónica) y tocá <strong>Crear autorización de acceso</strong>.
                        </li>
                        <li>
                            Opcional: repetí los pasos con <strong>ws_sr_constancia_inscripcion</strong> para completar los datos de tus clientes por
                            CUIT.
                        </li>
                    </ol>
                ) : (
                    <ol className="list-decimal space-y-2 pl-5 text-sm">
                        <li>
                            En ARCA, abrí <strong>Administrador de Relaciones de Clave Fiscal</strong> y elegí la empresa.
                        </li>
                        <li>
                            Elegí <strong>Nueva Relación</strong>, presioná <strong>Buscar</strong> y abrí <strong>ARCA</strong> →{' '}
                            <strong>Web Services</strong>.
                        </li>
                        <li>
                            Elegí el servicio de <strong>Facturación Electrónica</strong>.
                        </li>
                        <li>
                            Presioná el segundo <strong>Buscar</strong>, elegí el certificado <strong>{certificate.alias}</strong> y confirmá.
                        </li>
                        <li>
                            Opcional: repetí los pasos con <strong>ws_sr_constancia_inscripcion</strong> (consulta de constancia de inscripción) para
                            completar los datos de tus clientes por CUIT.
                        </li>
                    </ol>
                )}
                <p className="text-sm text-muted-foreground">Después presioná «Verificar» en Estado de Servicios AFIP.</p>
            </section>
        </div>
    );
}
