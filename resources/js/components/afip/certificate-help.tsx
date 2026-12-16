import { ChevronDown } from 'lucide-react';
import { type ReactNode } from 'react';

interface Question {
    title: string;
    answer: ReactNode;
    only?: 'homologacion' | 'production';
}

const questions: Question[] = [
    {
        title: '¿Qué necesito antes de empezar?',
        answer: (
            <p>
                El CUIT de la empresa, y el CUIT y la clave fiscal de la persona que va a hacer el trámite. La clave fiscal se usa solo en la página
                de ARCA: no la escribas en EPOS ni se la pases a nadie.
            </p>
        ),
    },
    {
        title: '¿Pruebas o producción?',
        answer: (
            <p>
                Homologación es el ambiente de pruebas: las facturas no tienen validez fiscal. Producción emite facturas reales. Cada ambiente
                necesita su propio certificado y sus propias autorizaciones.
            </p>
        ),
    },
    {
        title: 'No encuentro WSASS en ARCA',
        only: 'homologacion',
        answer: (
            <>
                <ol className="list-decimal space-y-1 pl-5">
                    <li>
                        Abrí <strong>Administrador de Relaciones de Clave Fiscal</strong>.
                    </li>
                    <li>
                        De los tres botones, tocá <strong>Adherir servicio</strong> (no «Nueva relación»).
                    </li>
                    <li>
                        Abrí <strong>ARCA</strong> → <strong>Servicios interactivos</strong> y elegí <strong>WSASS</strong>. Para encontrarlo, buscá
                        «WSASS» con Ctrl+F.
                    </li>
                    <li>Confirmá, cerrá sesión en ARCA y volvé a entrar.</li>
                </ol>
                <p>Tenés que entrar con el CUIT de una persona: con el de una sociedad no se puede habilitar.</p>
            </>
        ),
    },
    {
        title: 'ARCA dice «La autorización… ya existe»',
        answer: <p>No es un problema: ese servicio ya estaba habilitado. Cerrá sesión en ARCA, volvé a entrar y buscalo entre tus servicios.</p>,
    },
    {
        title: 'Toco un botón en ARCA y no pasa nada',
        answer: <p>ARCA abre los formularios en ventanas emergentes. Permitilas en tu navegador para ese sitio y probá de nuevo.</p>,
    },
    {
        title: '¿Qué copio y dónde lo pego?',
        only: 'homologacion',
        answer: (
            <>
                <p>
                    Abrí el pedido descargado con el Bloc de notas, copialo completo (con las líneas BEGIN y END) y pegalo en{' '}
                    <strong>Solicitud de certificado en formato PKCS#10</strong>.
                </p>
                <p>
                    Tocá <strong>Crear DN y obtener certificado</strong>. En <strong>Resultado</strong> aparece el certificado: copialo completo,
                    desde «-----BEGIN CERTIFICATE-----» hasta «-----END CERTIFICATE-----», y pegalo en el paso 3.
                </p>
            </>
        ),
    },
    {
        title: 'EPOS rechaza el certificado',
        answer: (
            <p>
                Tiene que ser el que ARCA generó con el último pedido de EPOS. Si después generaste otro pedido, o usaste un certificado anterior,
                repetí el paso 2 con el pedido actual.
            </p>
        ),
    },
    {
        title: '¿Qué servicios tengo que autorizar?',
        answer: (
            <>
                <ul className="list-disc space-y-1 pl-5">
                    <li>
                        <strong>wsfe</strong>: facturación electrónica. Es obligatorio para emitir facturas.
                    </li>
                    <li>
                        <strong>ws_sr_constancia_inscripcion</strong>: completa los datos de tus clientes a partir del CUIT. Es opcional.
                    </li>
                </ul>
                <p>Se autorizan de a uno. Hay otros con nombres parecidos, como wsfex o wsmtxca, que EPOS no usa.</p>
            </>
        ),
    },
    {
        title: 'Autoricé un servicio y sigue dando error',
        answer: (
            <p>
                Esperá unos minutos y tocá <strong>Verificar</strong>. Si sigue igual, revisá en ARCA que hayas elegido el alias correcto y que el
                CUIT representado sea el de la empresa que factura.
            </p>
        ),
    },
];

export function CertificateHelp({ environment }: { environment: 'homologacion' | 'production' }) {
    return (
        <section className="space-y-3 border-t pt-6">
            <h3 className="font-medium">Ayuda</h3>
            <div className="divide-y rounded-lg border">
                {questions
                    .filter(({ only }) => !only || only === environment)
                    .map(({ title, answer }) => (
                        <details key={title} className="group px-4 text-sm">
                            <summary className="flex cursor-pointer list-none items-center justify-between gap-3 py-3 font-medium [&::-webkit-details-marker]:hidden">
                                {title}
                                <ChevronDown className="size-4 shrink-0 text-muted-foreground transition-transform group-open:rotate-180" />
                            </summary>
                            <div className="space-y-2 pb-4 text-muted-foreground">{answer}</div>
                        </details>
                    ))}
            </div>
        </section>
    );
}
