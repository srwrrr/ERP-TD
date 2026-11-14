import type { LucideIcon } from 'lucide-vue-next';

export interface AuthUser {
    id: number;
    name: string;
    email: string;
    role: string | null;
    has_full_access: boolean;
    /** Used only to show/hide UI. The backend enforces every permission itself. */
    permissions: string[];
    branches: { id: number; name: string; code: string }[];
    avatar?: string;
    email_verified_at?: string | null;
}

export interface Auth {
    user: AuthUser;
}

export interface BreadcrumbItem {
    title: string;
    href: string;
}

export interface NavItem {
    title: string;
    href: string;
    icon?: LucideIcon;
    isActive?: boolean;
}

export interface SidebarModule {
    name: string;
    slug: string;
    icon: string;
    screens: { name: string; url: string }[];
}

export interface SharedData {
    [key: string]: unknown;
    name: string;
    auth: Auth;
    modules: SidebarModule[];
    flash: { success: string | null; error: string | null };
    ziggy: {
        location: string;
        url: string;
        port: null | number;
        defaults: Record<string, unknown>;
        routes: Record<string, string>;
    };
}

export type User = AuthUser;

export type BreadcrumbItemType = BreadcrumbItem;

/** Laravel paginator payload. */
export interface Paginated<T> {
    data: T[];
    current_page: number;
    last_page: number;
    from: number | null;
    to: number | null;
    total: number;
    links: { url: string | null; label: string; active: boolean }[];
}
