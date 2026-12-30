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
import AppLayout from '@/layouts/AppLayout.vue';
import { formatNumber } from '@/lib/format';
import type { BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/vue3';
import { Pencil, Plus, Trash2 } from 'lucide-vue-next';
import { ref } from 'vue';

interface Warehouse {
    id: number;
    code: string;
    name: string;
    address: string | null;
    city: string | null;
    phone: string | null;
    manager_name: string | null;
    is_active: boolean;
    is_default: boolean;
    branch_id: number | null;
    branch: string | null;
    units: number;
}

defineProps<{ warehouses: Warehouse[]; branches: { id: number; name: string }[] }>();

const can = useCan();
const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Inventory', href: '/modules/inventory/stock-summary' },
    { title: 'Warehouses', href: '/modules/inventory/warehouses' },
];

const open = ref(false);
const editing = ref<Warehouse | null>(null);
const form = useForm({
    code: '',
    name: '',
    branch_id: '' as string | number,
    address: '',
    city: '',
    phone: '',
    manager_name: '',
    is_active: true,
    is_default: false,
});

function openCreate() {
    editing.value = null;
    form.reset();
    form.clearErrors();
    open.value = true;
}

function openEdit(w: Warehouse) {
    editing.value = w;
    form.clearErrors();
    Object.assign(form, {
        code: w.code,
        name: w.name,
        branch_id: w.branch_id ?? '',
        address: w.address ?? '',
        city: w.city ?? '',
        phone: w.phone ?? '',
        manager_name: w.manager_name ?? '',
        is_active: w.is_active,
        is_default: w.is_default,
    });
    open.value = true;
}

function submit() {
    form.transform((d) => ({ ...d, branch_id: d.branch_id === '' ? null : d.branch_id }));
    const opts = { preserveScroll: true, onSuccess: () => (open.value = false) };
    if (editing.value) form.put(route('inventory.warehouses.update', editing.value.id), opts);
    else form.post(route('inventory.warehouses.store'), opts);
}

function remove(w: Warehouse) {
    if (confirm(`Delete warehouse "${w.name}"?`)) router.delete(route('inventory.warehouses.destroy', w.id), { preserveScroll: true });
}
</script>

<template>
    <Head title="Warehouses" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-5 p-4">
            <PageHeader title="Warehouses" description="Places where stock is held: stores, showrooms and back rooms.">
                <Button v-if="can('inventory.warehouses.create')" @click="openCreate"><Plus /> Add warehouse</Button>
            </PageHeader>

            <DataTable :empty="!warehouses.length" empty-text="No warehouses.">
                <thead>
                    <tr>
                        <th>Warehouse</th>
                        <th>Branch</th>
                        <th>City</th>
                        <th>Manager</th>
                        <th>Units</th>
                        <th>Status</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="w in warehouses" :key="w.id">
                        <td>
                            <div class="font-medium">
                                {{ w.name }}
                                <span v-if="w.is_default" class="ml-1 rounded bg-primary/10 px-1.5 py-0.5 text-xs text-primary">default</span>
                            </div>
                            <div class="text-xs text-muted-foreground">{{ w.code }}</div>
                        </td>
                        <td>{{ w.branch ?? '—' }}</td>
                        <td>{{ w.city ?? '—' }}</td>
                        <td>{{ w.manager_name ?? '—' }}</td>
                        <td class="tabular-nums">{{ formatNumber(w.units) }}</td>
                        <td><StatusBadge :value="w.is_active" /></td>
                        <td class="text-right">
                            <div class="flex justify-end gap-1">
                                <Button v-if="can('inventory.warehouses.update')" variant="ghost" size="icon" @click="openEdit(w)"><Pencil /></Button>
                                <Button
                                    v-if="can('inventory.warehouses.delete')"
                                    variant="ghost"
                                    size="icon"
                                    class="text-destructive"
                                    @click="remove(w)"
                                    ><Trash2
                                /></Button>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </DataTable>
        </div>

        <Dialog v-model:open="open">
            <DialogContent class="max-w-lg">
                <DialogHeader
                    ><DialogTitle>{{ editing ? 'Edit warehouse' : 'Add warehouse' }}</DialogTitle></DialogHeader
                >
                <form class="grid gap-3 sm:grid-cols-2" @submit.prevent="submit">
                    <FormField label="Code" :error="form.errors.code" required><Input v-model="form.code" /></FormField>
                    <FormField label="Name" :error="form.errors.name" required><Input v-model="form.name" /></FormField>
                    <FormField label="Branch" :error="form.errors.branch_id" class="sm:col-span-2">
                        <SelectInput v-model="form.branch_id">
                            <option value="">No branch</option>
                            <option v-for="b in branches" :key="b.id" :value="b.id">{{ b.name }}</option>
                        </SelectInput>
                    </FormField>
                    <FormField label="Address" :error="form.errors.address" class="sm:col-span-2"><Input v-model="form.address" /></FormField>
                    <FormField label="City"><Input v-model="form.city" /></FormField>
                    <FormField label="Phone"><Input v-model="form.phone" /></FormField>
                    <FormField label="Manager" class="sm:col-span-2"><Input v-model="form.manager_name" /></FormField>
                    <label class="flex items-center gap-2 text-sm"
                        ><input v-model="form.is_active" type="checkbox" class="size-4 rounded border-input" /> Active</label
                    >
                    <label class="flex items-center gap-2 text-sm"
                        ><input v-model="form.is_default" type="checkbox" class="size-4 rounded border-input" /> Default warehouse</label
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
