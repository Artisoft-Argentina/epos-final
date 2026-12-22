import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { router } from '@inertiajs/react';
import { Link2 } from 'lucide-react';
import { useEffect, useState } from 'react';

interface FoundUser {
    id: string;
    name: string;
    email: string;
}

/** Busca usuarios de la tienda sin cliente por nombre o email y vincula el que se elija. */
export function UserLinkSearch({ customerId }: { customerId: string }) {
    const [query, setQuery] = useState('');
    const [results, setResults] = useState<FoundUser[]>([]);
    const [linking, setLinking] = useState(false);

    useEffect(() => {
        if (query.trim().length < 2) {
            setResults([]);
            return;
        }
        const timer = setTimeout(async () => {
            const response = await fetch(route('customers.search-users', { q: query.trim() }), { headers: { Accept: 'application/json' } });
            setResults(response.ok ? await response.json() : []);
        }, 300);
        return () => clearTimeout(timer);
    }, [query]);

    const link = (user: FoundUser) => {
        router.post(
            route('customers.link-user', customerId),
            { email: user.email },
            { preserveScroll: true, onStart: () => setLinking(true), onFinish: () => setLinking(false) },
        );
    };

    return (
        <div className="flex flex-col gap-2">
            <p className="text-sm text-muted-foreground">Sin usuario vinculado. Buscá al usuario de la tienda por nombre o email.</p>
            <Input id="user-link-query" value={query} onChange={(e) => setQuery(e.target.value)} placeholder="Nombre o email" />
            {query.trim().length >= 2 && results.length === 0 && (
                <p className="text-sm text-muted-foreground">No hay usuarios de la tienda sin cliente que coincidan.</p>
            )}
            {results.map((user) => (
                <div key={user.id} className="flex items-center justify-between gap-2 rounded-md border border-border px-3 py-2">
                    <div className="min-w-0">
                        <p className="truncate text-sm font-medium text-foreground">{user.name}</p>
                        <p className="truncate text-xs text-muted-foreground">{user.email}</p>
                    </div>
                    <Button type="button" size="sm" disabled={linking} onClick={() => link(user)}>
                        <Link2 className="size-4" /> Vincular
                    </Button>
                </div>
            ))}
        </div>
    );
}
