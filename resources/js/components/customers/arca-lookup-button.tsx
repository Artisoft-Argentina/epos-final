import { Button } from '@/components/ui/button';
import { Search } from 'lucide-react';

interface Props {
    lookup: { loading: boolean; error: string | null };
    onSearch: () => void;
}

/** Botón "Buscar en ARCA" con el aviso de error debajo. */
export function ArcaLookupButton({ lookup, onSearch }: Props) {
    return (
        <div className="flex flex-col gap-2 md:col-span-2">
            <Button type="button" variant="outline" className="w-fit" onClick={onSearch} disabled={lookup.loading}>
                <Search className="size-4" />
                {lookup.loading ? 'Buscando...' : 'Buscar en ARCA'}
            </Button>
            {lookup.error && (
                <p className="text-sm text-destructive" role="alert">
                    {lookup.error}
                </p>
            )}
        </div>
    );
}
