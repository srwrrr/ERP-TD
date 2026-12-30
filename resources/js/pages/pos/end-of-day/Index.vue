<script setup lang="ts">
import DataTable from '@/components/app/DataTable.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import SelectInput from '@/components/app/SelectInput.vue';
import { Input } from '@/components/ui/input';
import { useFilters } from '@/composables/useFilters';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatBDT, formatDate } from '@/lib/format';
import type { BreadcrumbItem } from '@/types';
import { Head } from '@inertiajs/vue3';

interface Row {
    id: number;
    session_number: string;
    date: string;
    outlet: string;
    counter: string;
    user: string;
    opening_cash: string;
    cash: number;
    card: number;
    mobile: number;
    sales: number;
    expected_cash: string;
    closing_cash: string;
    variance: number;
}

const props = defineProps<{
    rows: Row[];
    totals: { sales: number; cash: number; card: number; mobile: number; variance: number };
    outlets: { id: number; name: string }[];
    filters: { from: string; to: string; outlet_id: string | null };
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'POS', href: '/modules/pos/outlets' },
    { title: 'End of Day', href: '/modules/pos/end-of-day' },
];
const filters = useFilters({ from: props.filters.from, to: props.filters.to, outlet_id: props.filters.outlet_id ?? '' }, route('pos.eod.index'));
</script>

<template>
    <Head title="End of Day" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-5 p-4">
            <PageHeader title="End of Day" description="Closed sessions with takings by payment method and cash variance." />

            <div class="flex flex-wrap gap-2">
                <Input v-model="filters.from" type="date" class="w-40" title="From" />
                <Input v-model="filters.to" type="date" class="w-40" title="To" />
                <SelectInput v-model="filters.outlet_id" class="w-48"
                    ><option value="">All outlets</option>
                    <option v-for="o in outlets" :key="o.id" :value="o.id">{{ o.name }}</option></SelectInput
                >
            </div>

            <div class="grid gap-3 sm:grid-cols-5">
                <div class="rounded-xl border bg-card p-3 shadow-sm">
                    <div class="text-xs text-muted-foreground">Total sales</div>
                    <div class="text-xl font-semibold">{{ formatBDT(totals.sales) }}</div>
                </div>
                <div class="rounded-xl border bg-card p-3 shadow-sm">
                    <div class="text-xs text-muted-foreground">Cash</div>
                    <div class="text-xl font-semibold">{{ formatBDT(totals.cash) }}</div>
                </div>
                <div class="rounded-xl border bg-card p-3 shadow-sm">
                    <div class="text-xs text-muted-foreground">Card</div>
                    <div class="text-xl font-semibold">{{ formatBDT(totals.card) }}</div>
                </div>
                <div class="rounded-xl border bg-card p-3 shadow-sm">
                    <div class="text-xs text-muted-foreground">Mobile</div>
                    <div class="text-xl font-semibold">{{ formatBDT(totals.mobile) }}</div>
                </div>
                <div class="rounded-xl border bg-card p-3 shadow-sm">
                    <div class="text-xs text-muted-foreground">Cash variance</div>
                    <div class="text-xl font-semibold" :class="totals.variance !== 0 ? 'text-destructive' : ''">{{ formatBDT(totals.variance) }}</div>
                </div>
            </div>

            <DataTable :empty="!rows.length" empty-text="No closed sessions in this period.">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Session</th>
                        <th>Counter</th>
                        <th>Cashier</th>
                        <th class="text-right">Cash</th>
                        <th class="text-right">Card</th>
                        <th class="text-right">Mobile</th>
                        <th class="text-right">Sales</th>
                        <th class="text-right">Expected cash</th>
                        <th class="text-right">Counted</th>
                        <th class="text-right">Variance</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="r in rows" :key="r.id">
                        <td class="whitespace-nowrap">{{ formatDate(r.date) }}</td>
                        <td class="font-mono text-xs">{{ r.session_number }}</td>
                        <td>{{ r.outlet }} · {{ r.counter }}</td>
                        <td>{{ r.user }}</td>
                        <td class="text-right tabular-nums">{{ formatBDT(r.cash) }}</td>
                        <td class="text-right tabular-nums">{{ formatBDT(r.card) }}</td>
                        <td class="text-right tabular-nums">{{ formatBDT(r.mobile) }}</td>
                        <td class="text-right font-semibold tabular-nums">{{ formatBDT(r.sales) }}</td>
                        <td class="text-right tabular-nums">{{ formatBDT(r.expected_cash) }}</td>
                        <td class="text-right tabular-nums">{{ formatBDT(r.closing_cash) }}</td>
                        <td class="text-right font-semibold tabular-nums" :class="r.variance !== 0 ? 'text-destructive' : ''">
                            {{ formatBDT(r.variance) }}
                        </td>
                    </tr>
                </tbody>
            </DataTable>
        </div>
    </AppLayout>
</template>
