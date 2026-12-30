<script setup lang="ts">
import DataTable from '@/components/app/DataTable.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import Pagination from '@/components/app/Pagination.vue';
import SelectInput from '@/components/app/SelectInput.vue';
import StatusBadge from '@/components/app/StatusBadge.vue';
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
    status: string;
    source: string;
    destination: string;
    lines: number;
    quantity: number;
    requested_by: string | null;
    at: string;
}

const props = defineProps<{
    movements: Paginated<Row>;
    aggregates: { pending: number; approved: number; in_transit: number; completed: number };
    filters: { status?: string };
}>();

const can = useCan();
const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Inventory', href: '/modules/inventory/stock-summary' },
    { title: 'Stock Operations', href: '/modules/inventory/stock-operations' },
];
const filters = useFilters({ status: props.filters.status ?? '' }, route('inventory.operations.index'));
</script>

<template>
    <Head title="Stock Operations" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-5 p-4">
            <PageHeader title="Stock Operations" description="Transfers between warehouses: request, approve, ship, receive.">
                <Button v-if="can('inventory.stock-operations.create')" as-child>
                    <Link :href="route('inventory.operations.create')"><Plus /> New transfer</Link>
                </Button>
            </PageHeader>

            <div class="grid gap-3 sm:grid-cols-4">
                <div
                    v-for="(label, key) in { pending: 'Pending', approved: 'Approved', in_transit: 'In transit', completed: 'Completed' }"
                    :key="key"
                    class="rounded-xl border bg-card p-3 shadow-sm"
                >
                    <div class="text-xs text-muted-foreground">{{ label }}</div>
                    <div class="text-2xl font-semibold">{{ aggregates[key] }}</div>
                </div>
            </div>

            <SelectInput v-model="filters.status" class="w-48">
                <option value="">All statuses</option>
                <option value="pending">Pending</option>
                <option value="approved">Approved</option>
                <option value="in_transit">In transit</option>
                <option value="completed">Completed</option>
                <option value="cancelled">Cancelled</option>
            </SelectInput>

            <DataTable :empty="!movements.data.length" empty-text="No transfers yet.">
                <thead>
                    <tr>
                        <th>Reference</th>
                        <th>From</th>
                        <th>To</th>
                        <th>Lines</th>
                        <th>Units</th>
                        <th>Status</th>
                        <th>Requested by</th>
                        <th>When</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="m in movements.data" :key="m.id">
                        <td>
                            <Link
                                :href="route('inventory.operations.show', m.id)"
                                class="font-mono text-xs font-medium text-primary hover:underline"
                                >{{ m.reference }}</Link
                            >
                        </td>
                        <td>{{ m.source }}</td>
                        <td>{{ m.destination }}</td>
                        <td>{{ m.lines }}</td>
                        <td class="tabular-nums">{{ m.quantity }}</td>
                        <td><StatusBadge :value="m.status" /></td>
                        <td>{{ m.requested_by ?? '—' }}</td>
                        <td class="whitespace-nowrap text-muted-foreground">{{ formatDateTime(m.at) }}</td>
                    </tr>
                </tbody>
            </DataTable>
            <Pagination :paginator="movements" />
        </div>
    </AppLayout>
</template>
