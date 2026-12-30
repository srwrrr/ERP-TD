<script setup lang="ts">
import DataTable from '@/components/app/DataTable.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import Pagination from '@/components/app/Pagination.vue';
import SelectInput from '@/components/app/SelectInput.vue';
import { Button } from '@/components/ui/button';
import { useCan } from '@/composables/useCan';
import { useFilters } from '@/composables/useFilters';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDateTime } from '@/lib/format';
import type { BreadcrumbItem, Paginated } from '@/types';
import { Head, Link } from '@inertiajs/vue3';
import { Plus } from 'lucide-vue-next';

interface Row {
    id: number;
    reference: string;
    warehouse: string;
    reason: string;
    lines: number;
    net_change: number;
    by: string | null;
    at: string;
    notes: string | null;
}

const props = defineProps<{
    adjustments: Paginated<Row>;
    warehouses: { id: number; name: string }[];
    reasons: string[];
    filters: { warehouse_id?: string; reason?: string };
}>();

const can = useCan();
const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Inventory', href: '/modules/inventory/stock-summary' },
    { title: 'Stock Adjustments', href: '/modules/inventory/stock-adjustments' },
];
const filters = useFilters(
    { warehouse_id: props.filters.warehouse_id ?? '', reason: props.filters.reason ?? '' },
    route('inventory.adjustments.index'),
);
</script>

<template>
    <Head title="Stock Adjustments" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-5 p-4">
            <PageHeader title="Stock Adjustments" description="Correct stock for damage, loss, found items or counting errors.">
                <Button v-if="can('inventory.stock-adjustments.create')" as-child>
                    <Link :href="route('inventory.adjustments.create')"><Plus /> New adjustment</Link>
                </Button>
            </PageHeader>

            <div class="flex flex-wrap gap-2">
                <SelectInput v-model="filters.warehouse_id" class="w-52">
                    <option value="">All warehouses</option>
                    <option v-for="w in warehouses" :key="w.id" :value="w.id">{{ w.name }}</option>
                </SelectInput>
                <SelectInput v-model="filters.reason" class="w-44">
                    <option value="">All reasons</option>
                    <option v-for="r in reasons" :key="r" :value="r" class="capitalize">{{ r }}</option>
                </SelectInput>
            </div>

            <DataTable :empty="!adjustments.data.length" empty-text="No adjustments yet.">
                <thead>
                    <tr>
                        <th>Reference</th>
                        <th>Warehouse</th>
                        <th>Reason</th>
                        <th>Lines</th>
                        <th>Net change</th>
                        <th>By</th>
                        <th>When</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="a in adjustments.data" :key="a.id">
                        <td class="font-mono text-xs font-medium">{{ a.reference }}</td>
                        <td>{{ a.warehouse }}</td>
                        <td class="capitalize">{{ a.reason }}</td>
                        <td>{{ a.lines }}</td>
                        <td class="font-semibold tabular-nums" :class="a.net_change < 0 ? 'text-destructive' : 'text-emerald-600'">
                            {{ a.net_change > 0 ? '+' : '' }}{{ a.net_change }}
                        </td>
                        <td>{{ a.by ?? '—' }}</td>
                        <td class="whitespace-nowrap text-muted-foreground">{{ formatDateTime(a.at) }}</td>
                    </tr>
                </tbody>
            </DataTable>
            <Pagination :paginator="adjustments" />
        </div>
    </AppLayout>
</template>
