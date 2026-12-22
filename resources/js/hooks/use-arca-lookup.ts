import { useState } from 'react';

interface LookupFields {
    person_type: string;
    tax_id: string;
    dni: string;
    business_name: string;
    address: string;
    zip_code: string;
    tax_status: string;
    state_id: string;
}

interface Found {
    business_name?: string;
    address?: string;
    zip_code?: string;
    tax_status?: string;
    state_id?: string | number | null;
    city_id?: string | number | null;
}

/**
 * Busca los datos de un cliente en el padrón de ARCA y completa el formulario.
 * La localidad queda pendiente: hay que aplicarla cuando se cargan las de la provincia nueva.
 */
export function useArcaLookup<T extends LookupFields>(data: T, setData: (update: (current: T) => T) => void) {
    const [lookup, setLookup] = useState<{ loading: boolean; error: string | null }>({ loading: false, error: null });
    const [pendingCityId, setPendingCityId] = useState<string | null>(null);

    const search = async () => {
        const cuit = data.person_type === 'juridica' || data.tax_id ? data.tax_id : data.dni;
        setLookup({ loading: true, error: null });
        try {
            const response = await fetch(route('afip.consultar-cuit'), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
                },
                body: JSON.stringify({ cuit }),
            });
            const body = await response.json();
            if (!response.ok || !body.success) {
                setLookup({ loading: false, error: body.error || 'No se encontraron datos para ese número. Podés cargarlos a mano.' });
                return;
            }
            const found: Found = body.data;
            setData((current) => ({
                ...current,
                business_name: found.business_name || current.business_name,
                address: found.address || current.address,
                zip_code: found.zip_code || current.zip_code,
                tax_status: found.tax_status || current.tax_status,
                state_id: found.state_id ? String(found.state_id) : current.state_id,
            }));
            if (found.city_id) {
                setPendingCityId(String(found.city_id));
            }
            setLookup({ loading: false, error: null });
        } catch {
            setLookup({ loading: false, error: 'No se pudo consultar a ARCA. Podés cargar los datos a mano.' });
        }
    };

    return { lookup, search, pendingCityId, clearPendingCityId: () => setPendingCityId(null) };
}
