import { FormField } from '@/components/form-field';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Combobox } from '@/components/ui/combobox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { Head, Link, useForm } from '@inertiajs/react';
import { Building2, ChevronRight, MapPin, Phone, Receipt, Save, Search, SlidersHorizontal, User } from 'lucide-react';
import { useEffect, useState } from 'react';

interface State {
    id: string;
    name: string;
}
interface City {
    id: string;
    name: string;
    state_id: string;
}
interface Props {
    states: State[];
    cities: City[];
}

const TAX_STATUS_OPTIONS = ['Responsable Inscripto', 'Monotributo', 'Exento', 'Consumidor Final'];

export default function Create({ states, cities }: Props) {
    const { data, setData, post, processing, errors } = useForm({
        business_name: '',
        fantasy_name: '',
        person_type: 'fisica',
        tax_id: '',
        dni: '',
        phone: '',
        cellphone: '',
        email: '',
        address: '',
        zip_code: '',
        city_id: '',
        state_id: '',
        tax_status: '',
        notes: '',
        active: true,
    });

    const [filteredCities, setFilteredCities] = useState<City[]>([]);
    const [lookup, setLookup] = useState<{ loading: boolean; error: string | null }>({ loading: false, error: null });
    const [pendingCityId, setPendingCityId] = useState<string | null>(null);

    useEffect(() => {
        if (data.state_id) {
            setFilteredCities(cities.filter((c) => c.state_id.toString() === data.state_id));
        } else {
            setFilteredCities([]);
        }
        setData('city_id', pendingCityId ?? '');
        setPendingCityId(null);
    }, [data.state_id]);

    const lookupTaxId = async () => {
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
            const found = body.data;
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

    const stateOptions = states.map((s) => ({ value: s.id.toString(), label: s.name }));
    const cityOptions = filteredCities.map((c) => ({ value: c.id.toString(), label: c.name }));

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        post(route('customers.store'));
    };

    return (
        <AppLayout>
            <Head title="Nuevo Cliente" />
            <div className="flex flex-col gap-6 p-6">
                {/* Header */}
                <div className="flex flex-col justify-between gap-4 md:flex-row md:items-center">
                    <div>
                        <div className="mb-1 flex items-center gap-1.5 text-sm text-muted-foreground">
                            <Link href={route('customers.index')} className="transition-colors hover:text-primary">
                                Clientes
                            </Link>
                            <ChevronRight className="size-3.5" />
                            <span className="font-medium text-foreground">Nuevo Cliente</span>
                        </div>
                        <h1 className="text-2xl font-bold tracking-tight text-foreground">Nuevo Cliente</h1>
                        <p className="mt-0.5 text-sm text-muted-foreground">Completá los datos para registrar un nuevo cliente.</p>
                    </div>
                    <div className="flex items-center gap-2">
                        <Link href={route('customers.index')}>
                            <Button variant="outline">Cancelar</Button>
                        </Link>
                        <Button onClick={submit} disabled={processing}>
                            <Save className="size-4" />
                            {processing ? 'Guardando...' : 'Guardar Cliente'}
                        </Button>
                    </div>
                </div>

                <form onSubmit={submit}>
                    <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
                        {/* Left column */}
                        <div className="flex flex-col gap-6 lg:col-span-2">
                            {/* Identity */}
                            <Card className="gap-0 py-0">
                                <CardHeader className="border-b border-border px-6 py-4">
                                    <CardTitle className="flex items-center gap-2 text-base font-semibold">
                                        {data.person_type === 'juridica' ? (
                                            <Building2 className="size-4 text-primary" />
                                        ) : (
                                            <User className="size-4 text-primary" />
                                        )}
                                        Identificación
                                    </CardTitle>
                                </CardHeader>
                                <CardContent className="grid grid-cols-1 gap-5 px-6 py-5 md:grid-cols-2">
                                    <div className="space-y-2 md:col-span-2">
                                        <Label>Tipo de Persona</Label>
                                        <div className="flex gap-6 pt-1">
                                            {(['fisica', 'juridica'] as const).map((type) => (
                                                <label key={type} className="group flex cursor-pointer items-center gap-2.5">
                                                    <div
                                                        className={cn(
                                                            'flex size-4 items-center justify-center rounded-full border-2 transition-colors',
                                                            data.person_type === type
                                                                ? 'border-primary bg-primary'
                                                                : 'border-input bg-card group-hover:border-primary/50',
                                                        )}
                                                    >
                                                        {data.person_type === type && <div className="size-1.5 rounded-full bg-white" />}
                                                    </div>
                                                    <input
                                                        type="radio"
                                                        name="person_type"
                                                        value={type}
                                                        checked={data.person_type === type}
                                                        onChange={() => setData('person_type', type)}
                                                        className="sr-only"
                                                    />
                                                    <span className="text-sm font-medium text-foreground">
                                                        {type === 'fisica' ? 'Persona Física' : 'Persona Jurídica'}
                                                    </span>
                                                </label>
                                            ))}
                                        </div>
                                    </div>

                                    <FormField
                                        label="Nombre / Razón Social"
                                        htmlFor="business_name"
                                        error={errors.business_name}
                                        required
                                        className="md:col-span-2"
                                    >
                                        <Input
                                            id="business_name"
                                            value={data.business_name}
                                            onChange={(e) => setData('business_name', e.target.value)}
                                            placeholder={data.person_type === 'juridica' ? 'Ej. Empresa S.A.' : 'Ej. Juan Pérez'}
                                            error={errors.business_name}
                                        />
                                    </FormField>

                                    <FormField label="Nombre Fantasía" htmlFor="fantasy_name" error={errors.fantasy_name} className="md:col-span-2">
                                        <Input
                                            id="fantasy_name"
                                            value={data.fantasy_name}
                                            onChange={(e) => setData('fantasy_name', e.target.value)}
                                            placeholder="Nombre comercial (opcional)"
                                            error={errors.fantasy_name}
                                        />
                                    </FormField>

                                    {data.person_type === 'juridica' ? (
                                        <FormField label="CUIT / CUIL" htmlFor="tax_id" error={errors.tax_id} required>
                                            <Input
                                                id="tax_id"
                                                value={data.tax_id}
                                                onChange={(e) => setData('tax_id', e.target.value.replace(/\D/g, '').slice(0, 13))}
                                                placeholder="Ej. 30123456789"
                                                error={errors.tax_id}
                                            />
                                        </FormField>
                                    ) : (
                                        <>
                                            <FormField label="DNI" htmlFor="dni" error={errors.dni} required>
                                                <Input
                                                    id="dni"
                                                    value={data.dni}
                                                    onChange={(e) => setData('dni', e.target.value.replace(/\D/g, '').slice(0, 8))}
                                                    placeholder="Ej. 12345678"
                                                    error={errors.dni}
                                                />
                                            </FormField>
                                            <FormField label="CUIT / CUIL" htmlFor="tax_id" error={errors.tax_id}>
                                                <Input
                                                    id="tax_id"
                                                    value={data.tax_id}
                                                    onChange={(e) => setData('tax_id', e.target.value.replace(/\D/g, '').slice(0, 13))}
                                                    placeholder="Ej. 20123456789 (opcional)"
                                                    error={errors.tax_id}
                                                />
                                            </FormField>
                                        </>
                                    )}

                                    <div className="flex flex-col gap-2 md:col-span-2">
                                        <Button type="button" variant="outline" className="w-fit" onClick={lookupTaxId} disabled={lookup.loading}>
                                            <Search className="size-4" />
                                            {lookup.loading ? 'Buscando...' : 'Buscar en ARCA'}
                                        </Button>
                                        {lookup.error && (
                                            <p className="text-sm text-destructive" role="alert">
                                                {lookup.error}
                                            </p>
                                        )}
                                    </div>
                                </CardContent>
                            </Card>

                            {/* Contacto */}
                            <Card className="gap-0 py-0">
                                <CardHeader className="border-b border-border px-6 py-4">
                                    <CardTitle className="flex items-center gap-2 text-base font-semibold">
                                        <Phone className="size-4 text-primary" />
                                        Contacto
                                    </CardTitle>
                                </CardHeader>
                                <CardContent className="grid grid-cols-1 gap-5 px-6 py-5 md:grid-cols-2">
                                    <FormField label="Teléfono" htmlFor="phone" error={errors.phone}>
                                        <Input
                                            id="phone"
                                            type="tel"
                                            value={data.phone}
                                            onChange={(e) => setData('phone', e.target.value)}
                                            placeholder="Ej. 011 4444-5555"
                                            error={errors.phone}
                                        />
                                    </FormField>
                                    <FormField label="Celular" htmlFor="cellphone" error={errors.cellphone}>
                                        <Input
                                            id="cellphone"
                                            type="tel"
                                            value={data.cellphone}
                                            onChange={(e) => setData('cellphone', e.target.value)}
                                            placeholder="Ej. 11 15-2222-3333"
                                            error={errors.cellphone}
                                        />
                                    </FormField>
                                    <FormField label="Email" htmlFor="email" error={errors.email} className="md:col-span-2">
                                        <Input
                                            id="email"
                                            type="email"
                                            value={data.email}
                                            onChange={(e) => setData('email', e.target.value)}
                                            placeholder="correo@ejemplo.com"
                                            error={errors.email}
                                        />
                                    </FormField>
                                </CardContent>
                            </Card>

                            {/* Domicilio */}
                            <Card className="gap-0 py-0">
                                <CardHeader className="border-b border-border px-6 py-4">
                                    <CardTitle className="flex items-center gap-2 text-base font-semibold">
                                        <MapPin className="size-4 text-primary" />
                                        Domicilio
                                    </CardTitle>
                                </CardHeader>
                                <CardContent className="grid grid-cols-1 gap-5 px-6 py-5 md:grid-cols-2">
                                    <FormField label="Dirección" htmlFor="address" error={errors.address} className="md:col-span-2">
                                        <Input
                                            id="address"
                                            value={data.address}
                                            onChange={(e) => setData('address', e.target.value)}
                                            placeholder="Calle, Número, Piso, Depto"
                                            error={errors.address}
                                        />
                                    </FormField>
                                    <FormField label="Provincia" error={errors.state_id}>
                                        <Combobox
                                            options={stateOptions}
                                            value={data.state_id}
                                            onValueChange={(v) => setData('state_id', v)}
                                            placeholder="Seleccionar provincia..."
                                            searchPlaceholder="Buscar provincia..."
                                            emptyMessage="No se encontró la provincia."
                                            error={errors.state_id}
                                        />
                                    </FormField>
                                    <FormField label="Localidad" error={errors.city_id}>
                                        <Combobox
                                            options={cityOptions}
                                            value={data.city_id}
                                            onValueChange={(v) => setData('city_id', v)}
                                            placeholder="Seleccionar localidad..."
                                            searchPlaceholder="Buscar localidad..."
                                            emptyMessage="No se encontró la localidad."
                                            disabled={!data.state_id}
                                            error={errors.city_id}
                                        />
                                    </FormField>
                                    <FormField label="Código Postal" htmlFor="zip_code" error={errors.zip_code}>
                                        <Input
                                            id="zip_code"
                                            value={data.zip_code}
                                            onChange={(e) => setData('zip_code', e.target.value)}
                                            placeholder="Ej. 1000"
                                            error={errors.zip_code}
                                        />
                                    </FormField>
                                </CardContent>
                            </Card>
                        </div>

                        {/* Right column */}
                        <div className="flex flex-col gap-6">
                            {/* Tax */}
                            <Card className="gap-0 py-0">
                                <CardHeader className="border-b border-border px-6 py-4">
                                    <CardTitle className="flex items-center gap-2 text-base font-semibold">
                                        <Receipt className="size-4 text-primary" />
                                        Fiscal
                                    </CardTitle>
                                </CardHeader>
                                <CardContent className="px-6 py-5">
                                    <FormField label="Condición frente al IVA" error={errors.tax_status} required>
                                        <Select value={data.tax_status} onValueChange={(v) => setData('tax_status', v)}>
                                            <SelectTrigger className={errors.tax_status ? 'border-destructive' : ''}>
                                                <SelectValue placeholder="Seleccionar condición..." />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {TAX_STATUS_OPTIONS.map((o) => (
                                                    <SelectItem key={o} value={o}>
                                                        {o}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                    </FormField>
                                </CardContent>
                            </Card>

                            {/* Commercial */}
                            <Card className="gap-0 py-0">
                                <CardHeader className="border-b border-border px-6 py-4">
                                    <CardTitle className="flex items-center gap-2 text-base font-semibold">
                                        <SlidersHorizontal className="size-4 text-primary" />
                                        Comercial
                                    </CardTitle>
                                </CardHeader>
                                <CardContent className="flex flex-col gap-5 px-6 py-5">
                                    <div className="flex items-center justify-between">
                                        <div>
                                            <p className="text-sm font-medium text-foreground">Estado</p>
                                            <p className="mt-0.5 text-xs text-muted-foreground">Habilita al cliente para operar</p>
                                        </div>
                                        <div className="flex items-center gap-2">
                                            <Badge variant={data.active ? 'success' : 'secondary'} dot>
                                                {data.active ? 'Activo' : 'Inactivo'}
                                            </Badge>
                                            <Switch checked={data.active} onCheckedChange={(v) => setData('active', v)} />
                                        </div>
                                    </div>
                                    <FormField label="Observaciones internas" htmlFor="notes" error={errors.notes}>
                                        <Textarea
                                            id="notes"
                                            value={data.notes}
                                            onChange={(e) => setData('notes', e.target.value)}
                                            placeholder="Notas adicionales sobre el cliente..."
                                            rows={4}
                                        />
                                    </FormField>
                                </CardContent>
                            </Card>
                        </div>
                    </div>
                    <div className="flex items-center justify-end gap-2 pt-2">
                        <Link href={route('customers.index')}>
                            <Button variant="outline">Cancelar</Button>
                        </Link>
                        <Button onClick={submit} disabled={processing}>
                            <Save className="size-4" />
                            {processing ? 'Guardando...' : 'Guardar Cliente'}
                        </Button>
                    </div>
                </form>
            </div>
        </AppLayout>
    );
}
