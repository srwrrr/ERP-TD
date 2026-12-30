<script setup lang="ts">
import DataTable from '@/components/app/DataTable.vue';
import FormField from '@/components/app/FormField.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import SelectInput from '@/components/app/SelectInput.vue';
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
    code: string;
    name: string;
    branch_id: number | null;
    warehouse_id: number;
    address: string | null;
    is_active: boolean;
    branch: { name: string } | null;
    warehouse: { name: string };
    counters_count: number;
}

defineProps<{ outlets: Row[]; branches: { id: number; name: string }[]; warehouses: { id: number; name: string; code: string }[] }>();

const can = useCan();
const breadcrumbs: BreadcrumbItem[] = [
    { title: 'POS', href: '/modules/pos/outlets' },
    { title: 'Outlets', href: '/modules/pos/outlets' },
];
const { open, editing, form, openCreate, openEdit, submit, remove } = useCrud<Row, Record<string, any>>(
    { store: 'pos.outlets.store', update: 'pos.outlets.update', destroy: 'pos.outlets.destroy' },
    { code: '', name: '', branch_id: '', warehouse_id: '', address: '', is_active: true as boolean },
    (r) => ({
        code: r.code,
        name: r.name,
        branch_id: r.branch_id ?? '',
        warehouse_id: r.warehouse_id,
        address: r.address ?? '',
        is_active: r.is_active,
    }),
    (d) => ({ ...d, branch_id: d.branch_id === '' ? null : d.branch_id }),
);
</script>

<template>
    <Head title="Outlets" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-5 p-4">
            <PageHeader title="Outlets" description="Shops that sell through POS. Each outlet sells from one warehouse.">
                <Button v-if="can('pos.outlets.create')" @click="openCreate"><Plus /> Add outlet</Button>
            </PageHeader>
            <DataTable :empty="!outlets.length" empty-text="No outlets yet.">
                <thead>
                    <tr>
                        <th>Outlet</th>
                        <th>Branch</th>
                        <th>Sells from</th>
                        <th>Counters</th>
                        <th>Status</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="o in outlets" :key="o.id">
                        <td>
                            <div class="font-medium">{{ o.name }}</div>
                            <div class="text-xs text-muted-foreground">{{ o.code }}</div>
                        </td>
                        <td>{{ o.branch?.name ?? '—' }}</td>
                        <td>{{ o.warehouse.name }}</td>
                        <td>{{ o.counters_count }}</td>
                        <td><StatusBadge :value="o.is_active" /></td>
                        <td class="text-right">
                            <div class="flex justify-end gap-1">
                                <Button v-if="can('pos.outlets.update')" variant="ghost" size="icon" @click="openEdit(o)"><Pencil /></Button>
                                <Button
                                    v-if="can('pos.outlets.delete')"
                                    variant="ghost"
                                    size="icon"
                                    class="text-destructive"
                                    @click="remove(o, o.name)"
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
                    ><DialogTitle>{{ editing ? 'Edit outlet' : 'Add outlet' }}</DialogTitle></DialogHeader
                >
                <form class="grid gap-3" @submit.prevent="submit">
                    <div class="grid gap-3 sm:grid-cols-2">
                        <FormField label="Code" :error="form.errors.code" required><Input v-model="form.code" /></FormField>
                        <FormField label="Name" :error="form.errors.name" required><Input v-model="form.name" /></FormField>
                    </div>
                    <FormField label="Branch" :error="form.errors.branch_id"
                        ><SelectInput v-model="form.branch_id"
                            ><option value="">No branch</option>
                            <option v-for="b in branches" :key="b.id" :value="b.id">{{ b.name }}</option></SelectInput
                        ></FormField
                    >
                    <FormField label="Sells from warehouse" :error="form.errors.warehouse_id" required
                        ><SelectInput v-model="form.warehouse_id"
                            ><option value="" disabled>Select…</option>
                            <option v-for="w in warehouses" :key="w.id" :value="w.id">{{ w.name }} ({{ w.code }})</option></SelectInput
                        ></FormField
                    >
                    <FormField label="Address" :error="form.errors.address"><Input v-model="form.address" /></FormField>
                    <label class="flex items-center gap-2 text-sm"
                        ><input v-model="form.is_active" type="checkbox" class="size-4 rounded border-input" /> Active</label
                    >
                    <DialogFooter
                        ><Button type="button" variant="outline" @click="open = false">Cancel</Button
                        ><Button type="submit" :disabled="form.processing">Save</Button></DialogFooter
                    >
                </form>
            </DialogContent>
        </Dialog>
    </AppLayout>
</template>
