import { FormField } from '@/components/form-field';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { Head, useForm } from '@inertiajs/react';

interface User {
    id: string;
    name: string;
    email: string;
    role_id?: number;
    point_of_sale_id?: string | null;
}
interface Role {
    id: number;
    name: string;
}
interface PuntoVenta {
    id: string;
    name: string;
    pos_number: number;
    is_default: boolean;
}
interface Props {
    user: User;
    roles: Role[];
    puntosVenta: PuntoVenta[];
}

export default function Edit({ user, roles, puntosVenta }: Props) {
    const { data, setData, put, processing, errors } = useForm({
        name: user.name,
        email: user.email,
        role_id: user.role_id?.toString() || '',
        point_of_sale_id: user.point_of_sale_id?.toString() || '',
        password: '',
        password_confirmation: '',
    });

    const selectedRole = roles.find((r) => r.id.toString() === data.role_id);
    const isVendedor = selectedRole?.name === 'vendedor';

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        put(route('users.update', user.id));
    };

    return (
        <AppLayout>
            <Head title="Editar Usuario" />
            <div className="p-6">
                <Card className="max-w-2xl">
                    <CardHeader>
                        <CardTitle>Editar Usuario</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <form onSubmit={submit} className="space-y-4">
                            <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                                <FormField label="Nombre" htmlFor="name" error={errors.name}>
                                    <Input id="name" value={data.name} onChange={(e) => setData('name', e.target.value)} error={errors.name} />
                                </FormField>
                                <FormField label="Email" htmlFor="email" error={errors.email}>
                                    <Input
                                        id="email"
                                        type="email"
                                        value={data.email}
                                        onChange={(e) => setData('email', e.target.value)}
                                        error={errors.email}
                                    />
                                </FormField>
                                <FormField label="Rol" error={errors.role_id} className={isVendedor ? '' : 'md:col-span-2'}>
                                    <Select
                                        value={data.role_id}
                                        onValueChange={(v) => {
                                            setData('role_id', v);
                                            setData('point_of_sale_id', '');
                                        }}
                                    >
                                        <SelectTrigger error={errors.role_id}>
                                            <SelectValue placeholder="Seleccionar rol" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {roles.map((r) => (
                                                <SelectItem key={r.id} value={r.id.toString()}>
                                                    {r.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </FormField>
                                {isVendedor && (
                                    <FormField label="Punto de venta asignado *" error={errors.point_of_sale_id}>
                                        <Select value={data.point_of_sale_id} onValueChange={(v) => setData('point_of_sale_id', v)}>
                                            <SelectTrigger error={errors.point_of_sale_id}>
                                                <SelectValue placeholder="Seleccionar PV" />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {puntosVenta.map((p) => (
                                                    <SelectItem key={p.id} value={p.id.toString()}>
                                                        {p.name} (#{p.pos_number}){p.is_default ? ' — default' : ''}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                    </FormField>
                                )}
                                <FormField label="Contraseña nueva" htmlFor="password" error={errors.password}>
                                    <Input
                                        id="password"
                                        type="password"
                                        autoComplete="new-password"
                                        value={data.password}
                                        onChange={(e) => setData('password', e.target.value)}
                                        placeholder="Dejala vacía para no cambiarla"
                                        error={errors.password}
                                    />
                                </FormField>
                                <FormField label="Repetir contraseña nueva" htmlFor="password_confirmation">
                                    <Input
                                        id="password_confirmation"
                                        type="password"
                                        autoComplete="new-password"
                                        value={data.password_confirmation}
                                        onChange={(e) => setData('password_confirmation', e.target.value)}
                                    />
                                </FormField>
                            </div>
                            <div className="flex gap-2">
                                <Button type="submit" disabled={processing}>
                                    {processing ? 'Actualizando...' : 'Actualizar'}
                                </Button>
                                <Button type="button" variant="outline" onClick={() => window.history.back()}>
                                    Cancelar
                                </Button>
                            </div>
                        </form>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
