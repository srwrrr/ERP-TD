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
import { useCrud } from '@/composables/useCrud';
import { useFilters } from '@/composables/useFilters';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem, Paginated } from '@/types';
import { Head } from '@inertiajs/vue3';
import { Pencil, Plus, Trash2 } from 'lucide-vue-next';

interface Row {
    id: number;
    supplier_code: string;
    name: string;
    email: string | null;
    phone: string | null;
    address: string | null;
    bin: string | null;
    country: string | null;
    status: string;
    purchase_orders_count: number;
}

const props = defineProps<{ suppliers: Paginated<Row>; filters: { search?: string; status?: string } }>();

const can = useCan();
const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Purchase', href: '/modules/purchase/suppliers' },
    { title: 'Suppliers', href: '/modules/purchase/suppliers' },
];
const filters = useFilters({ search: props.filters.search ?? '', status: props.filters.status ?? '' }, route('purchase.suppliers.index'));
const { open, editing, form, openCreate, openEdit, submit, remove } = useCrud<Row, Record<string, any>>(
    { store: 'purchase.suppliers.store', update: 'purchase.suppliers.update', destroy: 'purchase.suppliers.destroy' },
    { name: '', email: '', phone: '', address: '', bin: '', country: '', status: 'active' },
    (r) => ({
        name: r.name,
        email: r.email ?? '',
        phone: r.phone ?? '',
        address: r.address ?? '',
        bin: r.bin ?? '',
        country: r.country ?? '',
        status: r.status,
    }),
);
</script>

<template>
    <Head title="Suppliers" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-5 p-4">
            <PageHeader title="Suppliers" description="Local and overseas vendors you buy stock from.">
                <Button v-if="can('purchase.suppliers.create')" @click="openCreate"><Plus /> Add supplier</Button>
            </PageHeader>

            <div class="flex flex-wrap gap-2">
                <Input v-model="filters.search" placeholder="Search name, code or phone…" class="max-w-xs" />
                <SelectInput v-model="filters.status" class="w-36"
                    ><option value="">Any status</option>
                    <option value="active">Active</option>
                    <option value="inactive">Inactive</option></SelectInput
                >
            </div>

            <DataTable :empty="!suppliers.data.length" empty-text="No suppliers found.">
                <thead>
                    <tr>
                        <th>Supplier</th>
                        <th>Contact</th>
                        <th>Country</th>
                        <th>Orders</th>
                        <th>Status</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="s in suppliers.data" :key="s.id">
                        <td>
                            <div class="font-medium">{{ s.name }}</div>
                            <div class="text-xs text-muted-foreground">{{ s.supplier_code }}</div>
                        </td>
                        <td>
                            <div>{{ s.phone ?? '—' }}</div>
                            <div class="text-xs text-muted-foreground">{{ s.email }}</div>
                        </td>
                        <td>{{ s.country ?? '—' }}</td>
                        <td>{{ s.purchase_orders_count }}</td>
                        <td><StatusBadge :value="s.status" /></td>
                        <td class="text-right">
                            <div class="flex justify-end gap-1">
                                <Button v-if="can('purchase.suppliers.update')" variant="ghost" size="icon" @click="openEdit(s)"><Pencil /></Button>
                                <Button
                                    v-if="can('purchase.suppliers.delete')"
                                    variant="ghost"
                                    size="icon"
                                    class="text-destructive"
                                    @click="remove(s, s.name)"
                                    ><Trash2
                                /></Button>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </DataTable>
            <Pagination :paginator="suppliers" />
        </div>

        <Dialog v-model:open="open">
            <DialogContent class="max-w-lg">
                <DialogHeader
                    ><DialogTitle>{{ editing ? 'Edit supplier' : 'Add supplier' }}</DialogTitle></DialogHeader
                >
                <form class="grid gap-3 sm:grid-cols-2" @submit.prevent="submit">
                    <FormField label="Name" :error="form.errors.name" required class="sm:col-span-2"><Input v-model="form.name" /></FormField>
                    <FormField label="Phone" :error="form.errors.phone"><Input v-model="form.phone" /></FormField>
                    <FormField label="Email" :error="form.errors.email"><Input v-model="form.email" type="email" /></FormField>
                    <FormField label="Country" :error="form.errors.country"><Input v-model="form.country" /></FormField>
                    <FormField label="BIN" :error="form.errors.bin"><Input v-model="form.bin" /></FormField>
                    <FormField label="Address" :error="form.errors.address" class="sm:col-span-2"><Input v-model="form.address" /></FormField>
                    <FormField label="Status" :error="form.errors.status"
                        ><SelectInput v-model="form.status"
                            ><option value="active">Active</option>
                            <option value="inactive">Inactive</option></SelectInput
                        ></FormField
                    >
                    <DialogFooter class="sm:col-span-2">
                        <Button type="button" variant="outline" @click="open = false">Cancel</Button>
                        <Button type="submit" :disabled="form.processing">Save</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </AppLayout>
</template>
