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
import { Pencil, Plus, Trash2 } from 'lucide-vue-next';
import { ref } from 'vue';

interface Brand {
    id: number;
    name: string;
    slug: string;
    is_active: boolean;
    items_count: number;
}

const props = defineProps<{ brands: Paginated<Brand>; stats: { total: number; active: number; inactive: number }; filters: { search?: string } }>();

const can = useCan();
const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Item', href: '/modules/item/items' },
    { title: 'Brand', href: '/modules/item/brand' },
];
const filters = useFilters({ search: props.filters.search ?? '' }, route('item.brands.index'));

const open = ref(false);
const editing = ref<Brand | null>(null);
const form = useForm({ name: '', is_active: true as boolean });

function openCreate() {
    editing.value = null;
    form.reset();
    form.clearErrors();
    open.value = true;
}

function openEdit(b: Brand) {
    editing.value = b;
    form.clearErrors();
    form.name = b.name;
    form.is_active = b.is_active;
    open.value = true;
}

function submit() {
    const opts = { preserveScroll: true, onSuccess: () => (open.value = false) };
    if (editing.value) form.put(route('item.brands.update', editing.value.id), opts);
    else form.post(route('item.brands.store'), opts);
}

function remove(b: Brand) {
    if (confirm(`Delete brand "${b.name}"?`)) router.delete(route('item.brands.destroy', b.id), { preserveScroll: true });
}
</script>

<template>
    <Head title="Brands" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-5 p-4">
            <PageHeader title="Brands" description="Manufacturers and labels your items belong to.">
                <Button v-if="can('item.brand.create')" @click="openCreate"><Plus /> Add brand</Button>
            </PageHeader>

            <div class="grid gap-3 sm:grid-cols-3">
                <div class="rounded-xl border bg-card p-3 shadow-sm">
                    <div class="text-xs text-muted-foreground">Total brands</div>
                    <div class="text-2xl font-semibold">{{ stats.total }}</div>
                </div>
                <div class="rounded-xl border bg-card p-3 shadow-sm">
                    <div class="text-xs text-muted-foreground">Active</div>
                    <div class="text-2xl font-semibold">{{ stats.active }}</div>
                </div>
                <div class="rounded-xl border bg-card p-3 shadow-sm">
                    <div class="text-xs text-muted-foreground">Inactive</div>
                    <div class="text-2xl font-semibold">{{ stats.inactive }}</div>
                </div>
            </div>

            <Input v-model="filters.search" placeholder="Search brands…" class="max-w-xs" />

            <DataTable :empty="!brands.data.length" empty-text="No brands yet.">
                <thead>
                    <tr>
                        <th>Brand</th>
                        <th>Items</th>
                        <th>Status</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="b in brands.data" :key="b.id">
                        <td class="font-medium">{{ b.name }}</td>
                        <td>{{ b.items_count }}</td>
                        <td><StatusBadge :value="b.is_active" /></td>
                        <td class="text-right">
                            <div class="flex justify-end gap-1">
                                <Button v-if="can('item.brand.update')" variant="ghost" size="icon" @click="openEdit(b)"><Pencil /></Button>
                                <Button v-if="can('item.brand.delete')" variant="ghost" size="icon" class="text-destructive" @click="remove(b)"
                                    ><Trash2
                                /></Button>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </DataTable>
            <Pagination :paginator="brands" />
        </div>

        <Dialog v-model:open="open">
            <DialogContent class="max-w-md">
                <DialogHeader
                    ><DialogTitle>{{ editing ? 'Edit brand' : 'Add brand' }}</DialogTitle></DialogHeader
                >
                <form class="grid gap-3" @submit.prevent="submit">
                    <FormField label="Name" :error="form.errors.name" required><Input v-model="form.name" /></FormField>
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
