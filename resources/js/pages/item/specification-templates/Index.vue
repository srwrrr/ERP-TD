<script setup lang="ts">
import DataTable from '@/components/app/DataTable.vue';
import FormField from '@/components/app/FormField.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import Pagination from '@/components/app/Pagination.vue';
import StatusBadge from '@/components/app/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { useCan } from '@/composables/useCan';
import { useFilters } from '@/composables/useFilters';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem, Paginated } from '@/types';
import { Head, router, useForm } from '@inertiajs/vue3';
import { Pencil, Plus, Trash2, X } from 'lucide-vue-next';
import { computed, ref } from 'vue';

interface Row {
    group: string | null;
    label: string;
}
interface Template {
    id: number;
    name: string;
    description: string | null;
    is_active: boolean;
    rows: Row[];
}

const props = defineProps<{ templates: Paginated<Template>; stats: { total: number; active: number }; filters: { search?: string } }>();

const can = useCan();
const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Item', href: '/modules/item/items' },
    { title: 'Specification Templates', href: '/modules/item/specification-templates' },
];
const filters = useFilters({ search: props.filters.search ?? '' }, route('item.specification-templates.index'));

const open = ref(false);
const editing = ref<Template | null>(null);
const form = useForm({ name: '', description: '', is_active: true as boolean, rows: [] as { group: string; label: string }[] });
const rowError = computed(
    () =>
        Object.entries(form.errors as Record<string, string>)
            .filter(([k]) => k.startsWith('rows'))
            .map(([, v]) => v)[0],
);

function openCreate() {
    editing.value = null;
    form.reset();
    form.clearErrors();
    form.rows = [{ group: '', label: '' }];
    open.value = true;
}

function openEdit(t: Template) {
    editing.value = t;
    form.clearErrors();
    Object.assign(form, {
        name: t.name,
        description: t.description ?? '',
        is_active: t.is_active,
        rows: t.rows.map((r) => ({ group: r.group ?? '', label: r.label })),
    });
    open.value = true;
}

function submit() {
    const opts = { preserveScroll: true, onSuccess: () => (open.value = false) };
    if (editing.value) form.put(route('item.specification-templates.update', editing.value.id), opts);
    else form.post(route('item.specification-templates.store'), opts);
}

function remove(t: Template) {
    if (confirm(`Delete template "${t.name}"?`)) router.delete(route('item.specification-templates.destroy', t.id), { preserveScroll: true });
}

const groupsOf = (t: Template) => [...new Set(t.rows.map((r) => r.group).filter(Boolean))].join(', ');
</script>

<template>
    <Head title="Specification Templates" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-5 p-4">
            <PageHeader title="Specification Templates" description="The specification rows an item of a given kind should list, in order.">
                <Button v-if="can('item.specification-templates.create')" @click="openCreate"><Plus /> Add template</Button>
            </PageHeader>

            <div class="flex flex-wrap items-center gap-3">
                <Input v-model="filters.search" placeholder="Search templates…" class="max-w-xs" />
                <span class="text-sm text-muted-foreground">{{ stats.total }} templates · {{ stats.active }} active</span>
            </div>

            <DataTable :empty="!templates.data.length" empty-text="No templates yet.">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Description</th>
                        <th>Rows</th>
                        <th>Groups</th>
                        <th>Status</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="t in templates.data" :key="t.id">
                        <td class="font-medium">{{ t.name }}</td>
                        <td class="text-muted-foreground">{{ t.description ?? '—' }}</td>
                        <td>{{ t.rows.length }}</td>
                        <td class="max-w-xs truncate text-muted-foreground">{{ groupsOf(t) || '—' }}</td>
                        <td><StatusBadge :value="t.is_active" /></td>
                        <td class="text-right">
                            <div class="flex justify-end gap-1">
                                <Button v-if="can('item.specification-templates.update')" variant="ghost" size="icon" @click="openEdit(t)"
                                    ><Pencil
                                /></Button>
                                <Button
                                    v-if="can('item.specification-templates.delete')"
                                    variant="ghost"
                                    size="icon"
                                    class="text-destructive"
                                    @click="remove(t)"
                                    ><Trash2
                                /></Button>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </DataTable>
            <Pagination :paginator="templates" />
        </div>

        <Dialog v-model:open="open">
            <DialogContent class="max-h-[90vh] max-w-xl overflow-y-auto">
                <DialogHeader
                    ><DialogTitle>{{ editing ? 'Edit template' : 'Add template' }}</DialogTitle></DialogHeader
                >
                <form class="grid gap-3" @submit.prevent="submit">
                    <FormField label="Name" :error="form.errors.name" required><Input v-model="form.name" placeholder="Keyboard" /></FormField>
                    <FormField label="Description" :error="form.errors.description"><Input v-model="form.description" /></FormField>
                    <FormField label="Rows (group is optional)" :error="rowError" required>
                        <div class="grid gap-2">
                            <div v-for="(r, i) in form.rows" :key="i" class="flex gap-2">
                                <Input v-model="r.group" placeholder="Group, e.g. Connectivity" class="w-2/5" />
                                <Input v-model="r.label" placeholder="Label, e.g. Bluetooth version" />
                                <Button type="button" variant="ghost" size="icon" :aria-label="`Remove row ${i + 1}`" @click="form.rows.splice(i, 1)"
                                    ><X
                                /></Button>
                            </div>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                class="justify-self-start"
                                @click="form.rows.push({ group: form.rows.at(-1)?.group ?? '', label: '' })"
                            >
                                <Plus /> Add row
                            </Button>
                        </div>
                    </FormField>
                    <label class="flex items-center gap-2 text-sm"
                        ><input v-model="form.is_active" type="checkbox" class="size-4 rounded border-input" /> Active</label
                    >
                    <DialogFooter>
                        <Button type="button" variant="outline" @click="open = false">Cancel</Button>
                        <Button type="submit" :disabled="form.processing">Save</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </AppLayout>
</template>
