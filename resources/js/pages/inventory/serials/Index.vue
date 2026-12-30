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
import { formatBDT, formatDate } from '@/lib/format';
import type { BreadcrumbItem, Paginated } from '@/types';
import { Head, router, useForm } from '@inertiajs/vue3';
import { Plus, Trash2 } from 'lucide-vue-next';
import { ref } from 'vue';

interface Row {
    id: number;
    serial_number: string;
    status: string;
    item: string;
    sku: string;
    warehouse: string | null;
    warranty_expiry: string | null;
    cost: string | null;
}

const props = defineProps<{
    serials: Paginated<Row>;
    statuses: string[];
    warehouses: { id: number; name: string }[];
    serializedItems: { id: number; name: string; sku: string }[];
    filters: { search?: string; status?: string; warehouse_id?: string };
}>();

const can = useCan();
const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Inventory', href: '/modules/inventory/stock-summary' },
    { title: 'Serial Numbers', href: '/modules/inventory/serial-numbers' },
];
const filters = useFilters(
    { search: props.filters.search ?? '', status: props.filters.status ?? '', warehouse_id: props.filters.warehouse_id ?? '' },
    route('inventory.serials.index'),
);

const open = ref(false);
const form = useForm({ item_id: '' as string | number, serial_number: '', warehouse_id: '' as string | number, warranty_expiry: '', cost: '' });

function submit() {
    form.post(route('inventory.serials.store'), {
        preserveScroll: true,
        onSuccess: () => {
            open.value = false;
            form.reset();
        },
    });
}

function setStatus(s: Row, status: string) {
    router.put(route('inventory.serials.update', s.id), { status }, { preserveScroll: true });
}

function remove(s: Row) {
    if (confirm(`Delete serial ${s.serial_number}?`)) router.delete(route('inventory.serials.destroy', s.id), { preserveScroll: true });
}
</script>

<template>
    <Head title="Serial Numbers" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-5 p-4">
            <PageHeader title="Serial Numbers" description="Individual units of serial-tracked items, with warranty dates.">
                <Button v-if="can('inventory.serial-numbers.create')" @click="open = true"><Plus /> Register serial</Button>
            </PageHeader>

            <div class="flex flex-wrap gap-2">
                <Input v-model="filters.search" placeholder="Search serial number…" class="max-w-xs" />
                <SelectInput v-model="filters.status" class="w-40">
                    <option value="">Any status</option>
                    <option v-for="s in statuses" :key="s" :value="s">{{ s.replace('_', ' ') }}</option>
                </SelectInput>
                <SelectInput v-model="filters.warehouse_id" class="w-52">
                    <option value="">All warehouses</option>
                    <option v-for="w in warehouses" :key="w.id" :value="w.id">{{ w.name }}</option>
                </SelectInput>
            </div>

            <DataTable :empty="!serials.data.length" empty-text="No serial numbers found.">
                <thead>
                    <tr>
                        <th>Serial</th>
                        <th>Item</th>
                        <th>Warehouse</th>
                        <th>Cost</th>
                        <th>Warranty until</th>
                        <th>Status</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="s in serials.data" :key="s.id">
                        <td class="font-mono text-xs font-medium">{{ s.serial_number }}</td>
                        <td>
                            <div class="font-medium">{{ s.item }}</div>
                            <div class="text-xs text-muted-foreground">{{ s.sku }}</div>
                        </td>
                        <td>{{ s.warehouse ?? '—' }}</td>
                        <td class="whitespace-nowrap">{{ s.cost ? formatBDT(s.cost) : '—' }}</td>
                        <td class="whitespace-nowrap">{{ formatDate(s.warranty_expiry) }}</td>
                        <td>
                            <SelectInput
                                v-if="can('inventory.serial-numbers.update')"
                                :model-value="s.status"
                                class="h-8 w-32 text-xs"
                                @update:model-value="setStatus(s, $event)"
                            >
                                <option v-for="st in statuses" :key="st" :value="st">{{ st.replace('_', ' ') }}</option>
                            </SelectInput>
                            <StatusBadge v-else :value="s.status" />
                        </td>
                        <td class="text-right">
                            <Button
                                v-if="can('inventory.serial-numbers.delete')"
                                variant="ghost"
                                size="icon"
                                class="text-destructive"
                                @click="remove(s)"
                                ><Trash2
                            /></Button>
                        </td>
                    </tr>
                </tbody>
            </DataTable>
            <Pagination :paginator="serials" />
        </div>

        <Dialog v-model:open="open">
            <DialogContent class="max-w-md">
                <DialogHeader><DialogTitle>Register serial number</DialogTitle></DialogHeader>
                <form class="grid gap-3" @submit.prevent="submit">
                    <FormField label="Item" :error="form.errors.item_id" required>
                        <SelectInput v-model="form.item_id">
                            <option value="" disabled>Select serial-tracked item…</option>
                            <option v-for="i in serializedItems" :key="i.id" :value="i.id">{{ i.name }} ({{ i.sku }})</option>
                        </SelectInput>
                    </FormField>
                    <FormField label="Serial number" :error="form.errors.serial_number" required><Input v-model="form.serial_number" /></FormField>
                    <FormField label="Warehouse" :error="form.errors.warehouse_id" required>
                        <SelectInput v-model="form.warehouse_id">
                            <option value="" disabled>Select warehouse…</option>
                            <option v-for="w in warehouses" :key="w.id" :value="w.id">{{ w.name }}</option>
                        </SelectInput>
                    </FormField>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <FormField label="Warranty until" :error="form.errors.warranty_expiry"
                            ><Input v-model="form.warranty_expiry" type="date"
                        /></FormField>
                        <FormField label="Cost (৳)" :error="form.errors.cost"
                            ><Input v-model="form.cost" type="number" step="0.01" min="0"
                        /></FormField>
                    </div>
                    <DialogFooter>
                        <Button type="button" variant="outline" @click="open = false">Cancel</Button>
                        <Button type="submit" :disabled="form.processing">Register</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </AppLayout>
</template>
