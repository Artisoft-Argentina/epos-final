import { LucideIcon } from 'lucide-react';
import type { Config } from 'ziggy-js';

export interface Auth {
    user: User;
    permissions?: string[];
    is_vendedor?: boolean;
    is_admin?: boolean;
    is_superadmin?: boolean;
}

/** Mensajes de la última acción. */
export interface Flash {
    success?: string | null;
    error?: string | null;
    info?: string | null;
}

export interface BreadcrumbItem {
    title: string;
    href: string;
}

export interface NavGroup {
    title: string;
    items: NavItem[];
}

export interface NavItem {
    title: string;
    href?: string;
    icon?: LucideIcon | null;
    isActive?: boolean;
    items?: NavItem[];
    permission?: string;
}

/** Enlaces de paginación de Laravel. */
export interface PaginationLink {
    url: string | null;
    label: string;
    active: boolean;
}

export interface PaginationMeta {
    total: number;
    current_page?: number;
    last_page?: number;
    per_page?: number;
    from?: number | null;
    to?: number | null;
    links?: PaginationLink[];
}

export interface SharedData {
    name: string;
    quote: { message: string; author: string };
    auth: Auth;
    ziggy: Config & { location: string };
    sidebarOpen: boolean;
    flash?: Flash;
    /** Días hasta el vencimiento del certificado de ARCA; null si no hay o el usuario no lo administra. */
    afipCertificateDaysLeft?: number | null;
    /** Colores de la tienda online; null deja los de siempre. */
    shop?: { primary_color: string | null; accent_color: string | null };
    [key: string]: unknown;
}

export interface User {
    id: string;
    name: string;
    email: string;
    avatar?: string;
    email_verified_at: string | null;
    created_at: string;
    updated_at: string;
    permissions: string[];
    roles: { id: string; name: string }[];
    is_vendedor: boolean;
    is_admin: boolean;
    is_superadmin: boolean;
    tour_completed?: boolean;
    [key: string]: unknown;
}
