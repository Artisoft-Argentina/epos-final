import { usePage } from '@inertiajs/react';
import { toast } from 'sonner';
import { useEffect } from 'react';
import type { SharedData } from '@/types';

export function useToast() {
    const { flash } = usePage<SharedData>().props;

    useEffect(() => {
        if (flash?.success) {
            toast.success(flash.success);
        }
        if (flash?.error) {
            toast.error(flash.error);
        }
    }, [flash?.success, flash?.error]);
}