import type { SharedData } from '@/types';
import { usePage } from '@inertiajs/vue3';

/** UI-only permission check (hides buttons). The backend re-checks every request. */
export function useCan() {
    const page = usePage<SharedData>();

    return (slug: string): boolean => {
        const user = page.props.auth.user;

        return !!user && (user.has_full_access || user.permissions.includes(slug));
    };
}
