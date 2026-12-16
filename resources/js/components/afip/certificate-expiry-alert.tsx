import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import { AlertTriangle } from 'lucide-react';

const WARNING_DAYS = 30;

/** Avisa a quien administra ARCA que el certificado está por vencer. */
export function CertificateExpiryAlert() {
    const { afipCertificateDaysLeft: daysLeft } = usePage<SharedData>().props;

    if (daysLeft === null || daysLeft === undefined || daysLeft > WARNING_DAYS) {
        return null;
    }

    const expired = daysLeft < 0;
    const detail = expired ? 'No se pueden emitir facturas electrónicas.' : daysLeft === 0 ? 'Vence hoy.' : `Días restantes: ${daysLeft}.`;

    return (
        <div className="px-4 pt-4">
            <Alert variant={expired ? 'destructive' : 'warning'}>
                <AlertTriangle />
                <AlertTitle>{expired ? 'El certificado de ARCA está vencido' : 'El certificado de ARCA está por vencer'}</AlertTitle>
                <AlertDescription>
                    <p>
                        {detail}{' '}
                        <Link href={route('afip.settings')} className="font-medium underline">
                            Renovar certificado
                        </Link>
                    </p>
                </AlertDescription>
            </Alert>
        </div>
    );
}
