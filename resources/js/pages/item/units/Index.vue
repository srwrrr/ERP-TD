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
import { useFilters } from '@/composables/useFilters';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/vue3';
import { Pencil, Plus, Trash2 } from 'lucide-vue-next';
import { ref } from 'vue';

interface Unit {
    id: number;
    name: string;
    code: string;
    plural_name: string | null;
    base_unit_id: number | null;
    base_unit: string | null;
    multiplier: string;
    is_active: boolean;
    items_count: number;
}

const props = defineProps<{ units: Unit[]; filters: { search?: string } }>();

const can = useCan();
const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Item', href: '/modules/item/items' },
    { title: 'Units', href: '/modules/item/units' },
];
const filters = useFilters({ search: props.filters.search ?? '' }, route('item.units.index'));

const open = ref(false);
const editing = ref<Unit | null>(null);
const form = useForm({
    name: '',
    code: '',
    plural_name: '',
    base_unit_id: '' as string | number,
    multiplier: '1' as string | number,
    is_active: true as boolean,
});

function openCreate() {
    editing.value = null;
    form.reset();
    form.clearErrors();
    open.value = true;
}

function openEdit(u: Unit) {
    editing.value = u;
    form.clearErrors();
    Object.assign(form, {
        name: u.name,
        code: u.code,
        plural_name: u.plural_name ?? '',
        base_unit_id: u.base_unit_id ?? '',
        multiplier: u.multiplier,
        is_active: u.is_active,
    });
    open.value = true;
}

function submit() {
    const opts = { preserveScroll: true, onSuccess: () => (open.value = false) };
    form.transform((d) => ({ ...d, base_unit_id: d.base_unit_id === '' ? null : d.base_unit_id }));
    if (editing.value) form.put(route('item.units.update', editing.value.id), opts);
    else form.post(route('item.units.store'), opts);
}

function remove(u: Unit) {
    if (confirm(`Delete unit "${u.name}"?`)) router.delete(route('item.units.destroy', u.id), { preserveScroll: true });
}
</script>

<template>
    <Head title="Units" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-5 p-4">
            <PageHeader title="Units" description="How items are counted or measured. A unit can be a multiple of a base unit (1 g = 0.001 kg).">
                <Button v-if="can('item.units.create')" @click="openCreate"><Plus /> Add unit</Button>
            </PageHeader>

            <Input v-model="filters.search" placeholder="Search units…" class="max-w-xs" />

            <DataTable :empty="!units.length" empty-text="No units yet.">
                <thead>
                    <tr>
                        <th>Unit</th>
                        <th>Code</th>
                        <th>Plural</th>
                        <th>Base unit</th>
                        <th class="text-right">Multiplier</th>
                        <th>Items</th>
                        <th>Status</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="u in units" :key="u.id">
                        <td class="font-medium">{{ u.name }}</td>
                        <td class="font-mono text-xs">{{ u.code }}</td>
                        <td>{{ u.plural_name ?? '—' }}</td>
                        <td>{{ u.base_unit ?? '—' }}</td>
                        <td class="text-right tabular-nums">{{ Number(u.multiplier) }}</td>
                        <td>{{ u.items_count }}</td>
                        <td><StatusBadge :value="u.is_active" /></td>
                        <td class="text-right">
                            <div class="flex justify-end gap-1">
                                <Button v-if="can('item.units.update')" variant="ghost" size="icon" @click="openEdit(u)"><Pencil /></Button>
                                <Button v-if="can('item.units.delete')" variant="ghost" size="icon" class="text-destructive" @click="remove(u)"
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
                    ><DialogTitle>{{ editing ? 'Edit unit' : 'Add unit' }}</DialogTitle></DialogHeader
                >
                <form class="grid gap-3" @submit.prevent="submit">
                    <div class="grid grid-cols-2 gap-3">
                        <FormField label="Name" :error="form.errors.name" required><Input v-model="form.name" /></FormField>
                        <FormField label="Code" :error="form.errors.code" required><Input v-model="form.code" placeholder="pcs" /></FormField>
                    </div>
                    <FormField label="Plural name" :error="form.errors.plural_name"><Input v-model="form.plural_name" /></FormField>
                    <div class="grid grid-cols-2 gap-3">
                        <FormField label="Base unit" :error="form.errors.base_unit_id">
                            <SelectInput v-model="form.base_unit_id">
                                <option value="">None</option>
                                <option v-for="b in units.filter((x) => x.id !== editing?.id)" :key="b.id" :value="b.id">{{ b.name }}</option>
                            </SelectInput>
                        </FormField>
                        <FormField label="Multiplier" :error="form.errors.multiplier" required
                            ><Input v-model="form.multiplier" type="number" step="0.0001" min="0"
                        /></FormField>
                    </div>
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
