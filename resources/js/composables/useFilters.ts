import { router } from '@inertiajs/vue3';
import { useDebounceFn } from '@vueuse/core';
import { reactive, watch } from 'vue';

/**
 * Keeps list filters in the URL: any change re-queries the current page (debounced) and resets paging.
 * Empty values are dropped from the query string.
 */
export function useFilters<T extends Record<string, string | number | null | undefined>>(initial: T, url: string) {
    const filters = reactive({ ...initial }) as T;

    const apply = useDebounceFn(() => {
        const query = Object.fromEntries(Object.entries(filters).filter(([, v]) => v !== '' && v !== null && v !== undefined));
        router.get(url, query, { preserveState: true, preserveScroll: true, replace: true });
    }, 300);

    watch(filters, apply, { deep: true });

    return filters;
}
