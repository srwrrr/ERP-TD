<script setup lang="ts">
import DataTable from '@/components/app/DataTable.vue';
import FormField from '@/components/app/FormField.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import StatusBadge from '@/components/app/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { useCan } from '@/composables/useCan';
import { useCrud } from '@/composables/useCrud';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';
import { Head } from '@inertiajs/vue3';
import { Pencil, Plus, Trash2 } from 'lucide-vue-next';

interface Row {
    id: number;
    name: string;
    is_active: boolean;
    customers_count: number;
}

defineProps<{ types: Row[] }>();

const can = useCan();
const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Customer', href: '/modules/customer/customers' },
    { title: 'Customer Types', href: '/modules/customer/customer-types' },
];
const { open, editing, form, openCreate, openEdit, submit, remove } = useCrud<Row, Record<string, any>>(
    { store: 'customer.types.store', update: 'customer.types.update', destroy: 'customer.types.destroy' },
    { name: '', is_active: true as boolean },
    (r) => ({ name: r.name, is_active: r.is_active }),
);
</script>

<template>
    <Head title="Customer Types" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-5 p-4">
            <PageHeader title="Customer Types" description="Group customers, for example Retail, Wholesale or Corporate.">
                <Button v-if="can('customer.customer-types.create')" @click="openCreate"><Plus /> Add type</Button>
            </PageHeader>
            <DataTable :empty="!types.length" empty-text="No customer types yet.">
                <thead>
                    <tr>
                        <th>Type</th>
                        <th>Customers</th>
                        <th>Status</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="t in types" :key="t.id">
                        <td class="font-medium">{{ t.name }}</td>
                        <td>{{ t.customers_count }}</td>
                        <td><StatusBadge :value="t.is_active" /></td>
                        <td class="text-right">
                            <div class="flex justify-end gap-1">
                                <Button v-if="can('customer.customer-types.update')" variant="ghost" size="icon" @click="openEdit(t)"
                                    ><Pencil
                                /></Button>
                                <Button
                                    v-if="can('customer.customer-types.delete')"
                                    variant="ghost"
                                    size="icon"
                                    class="text-destructive"
                                    @click="remove(t, t.name)"
                                    ><Trash2
                                /></Button>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </DataTable>
        </div>
        <Dialog v-model:open="open">
            <DialogContent class="max-w-md">
                <DialogHeader
                    ><DialogTitle>{{ editing ? 'Edit customer type' : 'Add customer type' }}</DialogTitle></DialogHeader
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
