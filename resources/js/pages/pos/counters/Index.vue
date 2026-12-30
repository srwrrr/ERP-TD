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
    outlet_id: number;
    code: string;
    name: string;
    is_active: boolean;
    outlet: string;
}

defineProps<{ counters: Row[]; outlets: { id: number; name: string }[] }>();

const can = useCan();
const breadcrumbs: BreadcrumbItem[] = [
    { title: 'POS', href: '/modules/pos/outlets' },
    { title: 'Counter Setup', href: '/modules/pos/counters' },
];
const { open, editing, form, openCreate, openEdit, submit, remove } = useCrud<Row, Record<string, any>>(
    { store: 'pos.counters.store', update: 'pos.counters.update', destroy: 'pos.counters.destroy' },
    { outlet_id: '', code: '', name: '', is_active: true as boolean },
    (r) => ({ outlet_id: r.outlet_id, code: r.code, name: r.name, is_active: r.is_active }),
);
</script>

<template>
    <Head title="Counter Setup" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-5 p-4">
            <PageHeader title="Counter Setup" description="Tills inside an outlet. A cashier opens a session on one counter.">
                <Button v-if="can('pos.counters.create')" @click="openCreate"><Plus /> Add counter</Button>
            </PageHeader>
            <DataTable :empty="!counters.length" empty-text="No counters yet.">
                <thead>
                    <tr>
                        <th>Counter</th>
                        <th>Outlet</th>
                        <th>Status</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="c in counters" :key="c.id">
                        <td>
                            <div class="font-medium">{{ c.name }}</div>
                            <div class="text-xs text-muted-foreground">{{ c.code }}</div>
                        </td>
                        <td>{{ c.outlet }}</td>
                        <td><StatusBadge :value="c.is_active" /></td>
                        <td class="text-right">
                            <div class="flex justify-end gap-1">
                                <Button v-if="can('pos.counters.update')" variant="ghost" size="icon" @click="openEdit(c)"><Pencil /></Button>
                                <Button
                                    v-if="can('pos.counters.delete')"
                                    variant="ghost"
                                    size="icon"
                                    class="text-destructive"
                                    @click="remove(c, c.name)"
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
                    ><DialogTitle>{{ editing ? 'Edit counter' : 'Add counter' }}</DialogTitle></DialogHeader
                >
                <form class="grid gap-3" @submit.prevent="submit">
                    <FormField label="Outlet" :error="form.errors.outlet_id" required
                        ><SelectInput v-model="form.outlet_id"
                            ><option value="" disabled>Select outlet…</option>
                            <option v-for="o in outlets" :key="o.id" :value="o.id">{{ o.name }}</option></SelectInput
                        ></FormField
                    >
                    <div class="grid gap-3 sm:grid-cols-2">
                        <FormField label="Code" :error="form.errors.code" required><Input v-model="form.code" /></FormField>
                        <FormField label="Name" :error="form.errors.name" required><Input v-model="form.name" /></FormField>
                    </div>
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
