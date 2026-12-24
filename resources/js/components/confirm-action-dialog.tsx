import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { router } from '@inertiajs/react';
import { cloneElement, isValidElement, type ReactElement, useState } from 'react';

type Method = 'patch' | 'put' | 'post' | 'delete';

interface ConfirmActionDialogProps {
    url: string;
    method?: Method;
    title: string;
    description?: string;
    confirmLabel?: string;
    processingLabel?: string;
    /** Campo de texto opcional que se envía junto con la acción (por ejemplo, un motivo). */
    field?: { name: string; label: string; placeholder?: string; maxLength?: number };
    confirmVariant?: React.ComponentProps<typeof Button>['variant'];
    /** Elemento que dispara el diálogo (Button, ActionButton, etc.). Se le inyecta onClick. */
    trigger: ReactElement;
}

/**
 * Diálogo de confirmación genérico para acciones que mutan estado por cualquier
 * método HTTP (PATCH/PUT/POST/DELETE). Para eliminar registros usar
 * DeleteConfirmationDialog; este sirve para acciones como "Cancelar venta".
 */
export function ConfirmActionDialog({
    url,
    method = 'post',
    title,
    description,
    confirmLabel = 'Confirmar',
    processingLabel = 'Procesando...',
    confirmVariant = 'destructive',
    field,
    trigger,
}: ConfirmActionDialogProps) {
    const [open, setOpen] = useState(false);
    const [processing, setProcessing] = useState(false);
    const [fieldValue, setFieldValue] = useState('');

    const submit = () => {
        setProcessing(true);
        router.visit(url, {
            method,
            data: field ? { [field.name]: fieldValue } : {},
            preserveScroll: true,
            onFinish: () => {
                setProcessing(false);
                setOpen(false);
                setFieldValue('');
            },
        });
    };

    return (
        <>
            {isValidElement(trigger) ? cloneElement(trigger as ReactElement<{ onClick?: () => void }>, { onClick: () => setOpen(true) }) : null}

            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>{title}</DialogTitle>
                        {description && <DialogDescription>{description}</DialogDescription>}
                    </DialogHeader>
                    {field && (
                        <div className="grid gap-2">
                            <Label htmlFor={`confirm-action-${field.name}`}>{field.label}</Label>
                            <Input
                                id={`confirm-action-${field.name}`}
                                value={fieldValue}
                                onChange={(event) => setFieldValue(event.target.value)}
                                placeholder={field.placeholder}
                                maxLength={field.maxLength}
                            />
                        </div>
                    )}
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setOpen(false)}>
                            Volver
                        </Button>
                        <Button variant={confirmVariant} onClick={submit} disabled={processing}>
                            {processing ? processingLabel : confirmLabel}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}
