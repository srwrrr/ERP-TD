<script setup lang="ts">
import DataTable from '@/components/app/DataTable.vue';
import FormField from '@/components/app/FormField.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import Pagination from '@/components/app/Pagination.vue';
import SelectInput from '@/components/app/SelectInput.vue';
import StatusBadge from '@/components/app/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { useCan } from '@/composables/useCan';
import { useFilters } from '@/composables/useFilters';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem, Paginated } from '@/types';
import { Head, router, useForm } from '@inertiajs/vue3';
import { Pencil, Plus, Trash2 } from 'lucide-vue-next';
import { ref } from 'vue';

interface Category {
    id: number;
    name: string;
    parent_id: number | null;
    parent: { id: number; name: string } | null;
    is_active: boolean;
    items_count: number;
}

const props = defineProps<{ categories: Paginated<Category>; parents: { id: number; name: string }[]; filters: { search?: string } }>();

const can = useCan();
const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Item', href: '/modules/item/items' },
    { title: 'Category', href: '/modules/item/category' },
];
const filters = useFilters({ search: props.filters.search ?? '' }, route('item.categories.index'));

const open = ref(false);
const editing = ref<Category | null>(null);
const form = useForm({ name: '', parent_id: '' as string | number, is_active: true as boolean });

function openCreate() {
    editing.value = null;
    form.reset();
    form.clearErrors();
    open.value = true;
}

function openEdit(c: Category) {
    editing.value = c;
    form.clearErrors();
    form.name = c.name;
    form.parent_id = c.parent_id ?? '';
    form.is_active = c.is_active;
    open.value = true;
}

function submit() {
    form.transform((d) => ({ ...d, parent_id: d.parent_id === '' ? null : d.parent_id }));
    const opts = { preserveScroll: true, onSuccess: () => (open.value = false) };
    if (editing.value) form.put(route('item.categories.update', editing.value.id), opts);
    else form.post(route('item.categories.store'), opts);
}

function remove(c: Category) {
    if (confirm(`Delete category "${c.name}"?`)) router.delete(route('item.categories.destroy', c.id), { preserveScroll: true });
}
</script>

<template>
    <Head title="Categories" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-5 p-4">
            <PageHeader title="Categories" description="Group items in a two-level tree.">
                <Button v-if="can('item.category.create')" @click="openCreate"><Plus /> Add category</Button>
            </PageHeader>

            <Input v-model="filters.search" placeholder="Search categories…" class="max-w-xs" />

            <DataTable :empty="!categories.data.length" empty-text="No categories yet.">
                <thead>
                    <tr>
                        <th>Category</th>
                        <th>Parent</th>
                        <th>Items</th>
                        <th>Status</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="c in categories.data" :key="c.id">
                        <td class="font-medium">{{ c.name }}</td>
                        <td class="text-muted-foreground">{{ c.parent?.name ?? '—' }}</td>
                        <td>{{ c.items_count }}</td>
                        <td><StatusBadge :value="c.is_active" /></td>
                        <td class="text-right">
                            <div class="flex justify-end gap-1">
                                <Button v-if="can('item.category.update')" variant="ghost" size="icon" @click="openEdit(c)"><Pencil /></Button>
                                <Button v-if="can('item.category.delete')" variant="ghost" size="icon" class="text-destructive" @click="remove(c)"
                                    ><Trash2
                                /></Button>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </DataTable>
            <Pagination :paginator="categories" />
        </div>

        <Dialog v-model:open="open">
            <DialogContent class="max-w-md">
                <DialogHeader
                    ><DialogTitle>{{ editing ? 'Edit category' : 'Add category' }}</DialogTitle></DialogHeader
                >
                <form class="grid gap-3" @submit.prevent="submit">
                    <FormField label="Name" :error="form.errors.name" required><Input v-model="form.name" /></FormField>
                    <FormField label="Parent category" :error="form.errors.parent_id">
                        <SelectInput v-model="form.parent_id">
                            <option value="">None (top level)</option>
                            <option v-for="p in parents.filter((p) => p.id !== editing?.id)" :key="p.id" :value="p.id">{{ p.name }}</option>
                        </SelectInput>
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
