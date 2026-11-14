import { router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

type RouteNames = { store: string; update: string; destroy: string };

/**
 * Create/edit dialog plumbing shared by simple master-data pages.
 * `defaults` is the empty form; `fill(row)` maps a table row onto the form when editing.
 * `clean` can adjust the payload just before it is sent (e.g. turn '' into null).
 */
export function useCrud<TRow extends { id: number }, TForm extends Record<string, any>>(
    names: RouteNames,
    defaults: TForm,
    fill: (row: TRow) => Partial<TForm>,
    clean?: (data: TForm) => Record<string, any>,
) {
    const open = ref(false);
    const editing = ref<TRow | null>(null);
    const form = useForm<TForm>({ ...defaults });

    function openCreate() {
        editing.value = null;
        form.defaults({ ...defaults }).reset();
        form.clearErrors();
        open.value = true;
    }

    function openEdit(row: TRow) {
        editing.value = row;
        form.clearErrors();
        Object.assign(form, { ...defaults, ...fill(row) });
        open.value = true;
    }

    function submit() {
        if (clean) form.transform((d) => clean(d as TForm) as any);
        const opts = { preserveScroll: true, onSuccess: () => (open.value = false) };
        if (editing.value) form.put(route(names.update, editing.value.id), opts);
        else form.post(route(names.store), opts);
    }

    function remove(row: TRow, label: string) {
        if (confirm(`Delete ${label}?`)) router.delete(route(names.destroy, row.id), { preserveScroll: true });
    }

    return { open, editing, form, openCreate, openEdit, submit, remove };
}
