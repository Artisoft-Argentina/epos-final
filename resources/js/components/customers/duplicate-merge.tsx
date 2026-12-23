import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { router } from '@inertiajs/react';
import { Merge } from 'lucide-react';
import { useEffect, useState } from 'react';

interface FoundCustomer {
    id: string;
    business_name: string;
    tax_id: string | null;
    dni: string | null;
    email: string | null;
}

/** Busca otro cliente por nombre, documento o email y lo une al de esta ficha, que es el que se conserva. */
export function DuplicateMerge({ customerId }: { customerId: string }) {
    const [query, setQuery] = useState('');
    const [results, setResults] = useState<FoundCustomer[]>([]);
    const [selected, setSelected] = useState<FoundCustomer | null>(null);
    const [merging, setMerging] = useState(false);

    useEffect(() => {
        if (query.trim().length < 2) {
            setResults([]);
            return;
        }
        const timer = setTimeout(async () => {
            const response = await fetch(route('customers.search-duplicates', { q: query.trim(), except: customerId }), {
                headers: { Accept: 'application/json' },
            });
            setResults(response.ok ? await response.json() : []);
        }, 300);
        return () => clearTimeout(timer);
    }, [query, customerId]);

    const merge = () => {
        if (!selected) {
            return;
        }
        router.post(
            route('customers.merge', customerId),
            { duplicate_id: selected.id },
            { preserveScroll: true, onStart: () => setMerging(true), onFinish: () => setMerging(false) },
        );
    };

    return (
        <div className="flex flex-col gap-2">
            <p className="text-sm text-muted-foreground">
                ¿Está cargado dos veces? Buscá el duplicado por nombre, documento o email: sus ventas y presupuestos pasan a este cliente.
            </p>
            <Input id="duplicate-search-query" value={query} onChange={(e) => setQuery(e.target.value)} placeholder="Nombre, documento o email" />
            {query.trim().length >= 2 && results.length === 0 && (
                <p className="text-sm text-muted-foreground">No hay otros clientes que coincidan.</p>
            )}
            {results.map((customer) => (
                <div key={customer.id} className="flex items-center justify-between gap-2 rounded-md border border-border px-3 py-2">
                    <div className="min-w-0">
                        <p className="truncate text-sm font-medium text-foreground">{customer.business_name}</p>
                        <p className="truncate text-xs text-muted-foreground">
                            {[customer.tax_id ?? customer.dni, customer.email].filter(Boolean).join(' · ') || 'Sin documento ni email'}
                        </p>
                    </div>
                    <Button type="button" size="sm" variant="outline" onClick={() => setSelected(customer)}>
                        <Merge className="size-4" /> Unir
                    </Button>
                </div>
            ))}

            <Dialog open={selected !== null} onOpenChange={(open) => !open && setSelected(null)}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Unir con {selected?.business_name}</DialogTitle>
                        <DialogDescription>
                            Las ventas, los presupuestos y el crédito de ese cliente pasan a esta ficha y él deja de aparecer en los listados. No se
                            puede deshacer.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setSelected(null)}>
                            Volver
                        </Button>
                        <Button onClick={merge} disabled={merging}>
                            {merging ? 'Uniendo...' : 'Unir clientes'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </div>
    );
}
