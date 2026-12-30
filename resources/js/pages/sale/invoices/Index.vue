<script setup lang="ts">
import DataTable from '@/components/app/DataTable.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import Pagination from '@/components/app/Pagination.vue';
import SelectInput from '@/components/app/SelectInput.vue';
import StatusBadge from '@/components/app/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useCan } from '@/composables/useCan';
import { useFilters } from '@/composables/useFilters';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatBDT, formatDate, formatNumber } from '@/lib/format';
import type { BreadcrumbItem, Paginated } from '@/types';
import { Head, Link } from '@inertiajs/vue3';
import { Plus } from 'lucide-vue-next';

interface Row {
    id: number;
    invoice_number: string;
    date: string;
    customer: string;
    warehouse: string;
    source: string;
    status: string;
    payment_status: string;
    grand_total: string;
    paid_amount: string;
    due_amount: string;
}

const props = defineProps<{
    invoices: Paginated<Row>;
    summary: { count: number; sales: number; due: number };
    filters: { search?: string; status?: string; payment_status?: string; source?: string; from?: string; to?: string };
}>();

const can = useCan();
const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Sale', href: '/modules/sale/direct-invoices' },
    { title: 'Invoices', href: '/modules/sale/direct-invoices' },
];
const filters = useFilters(
    {
        search: props.filters.search ?? '',
        status: props.filters.status ?? '',
        payment_status: props.filters.payment_status ?? '',
        source: props.filters.source ?? '',
        from: props.filters.from ?? '',
        to: props.filters.to ?? '',
    },
    route('sale.invoices.index'),
);
</script>

<template>
    <Head title="Invoices" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-5 p-4">
            <PageHeader title="Invoices" description="Direct and POS sales. Creating an invoice takes the goods out of stock.">
                <Button v-if="can('sale.direct-invoices.create')" as-child
                    ><Link :href="route('sale.invoices.create')"><Plus /> New invoice</Link></Button
                >
            </PageHeader>

            <div class="grid gap-3 sm:grid-cols-3">
                <div class="rounded-xl border bg-card p-3 shadow-sm">
                    <div class="text-xs text-muted-foreground">Invoices</div>
                    <div class="text-2xl font-semibold">{{ formatNumber(summary.count) }}</div>
                </div>
                <div class="rounded-xl border bg-card p-3 shadow-sm">
                    <div class="text-xs text-muted-foreground">Sales</div>
                    <div class="text-2xl font-semibold">{{ formatBDT(summary.sales) }}</div>
                </div>
                <div class="rounded-xl border bg-card p-3 shadow-sm">
                    <div class="text-xs text-muted-foreground">Unpaid</div>
                    <div class="text-2xl font-semibold">{{ formatBDT(summary.due) }}</div>
                </div>
            </div>

            <div class="flex flex-wrap gap-2">
                <Input v-model="filters.search" placeholder="Invoice no. or customer…" class="max-w-xs" />
                <SelectInput v-model="filters.status" class="w-36"
                    ><option value="">Any status</option>
                    <option value="approved">Approved</option>
                    <option value="cancelled">Cancelled</option></SelectInput
                >
                <SelectInput v-model="filters.payment_status" class="w-36"
                    ><option value="">Any payment</option>
                    <option value="paid">Paid</option>
                    <option value="partial">Partial</option>
                    <option value="unpaid">Unpaid</option></SelectInput
                >
                <SelectInput v-model="filters.source" class="w-32"
                    ><option value="">All sources</option>
                    <option value="direct">Direct</option>
                    <option value="pos">POS</option></SelectInput
                >
                <Input v-model="filters.from" type="date" class="w-40" title="From" />
                <Input v-model="filters.to" type="date" class="w-40" title="To" />
            </div>

            <DataTable :empty="!invoices.data.length" empty-text="No invoices match your filters.">
                <thead>
                    <tr>
                        <th>Invoice</th>
                        <th>Date</th>
                        <th>Customer</th>
                        <th>Source</th>
                        <th>Status</th>
                        <th>Payment</th>
                        <th class="text-right">Total</th>
                        <th class="text-right">Due</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="i in invoices.data" :key="i.id">
                        <td>
                            <Link :href="route('sale.invoices.show', i.id)" class="font-mono text-xs font-medium text-primary hover:underline">{{
                                i.invoice_number
                            }}</Link>
                        </td>
                        <td class="whitespace-nowrap">{{ formatDate(i.date) }}</td>
                        <td>{{ i.customer }}</td>
                        <td class="text-xs uppercase text-muted-foreground">{{ i.source }}</td>
                        <td><StatusBadge :value="i.status" /></td>
                        <td><StatusBadge :value="i.payment_status" /></td>
                        <td class="text-right tabular-nums">{{ formatBDT(i.grand_total) }}</td>
                        <td class="text-right tabular-nums" :class="Number(i.due_amount) > 0 ? 'font-semibold text-amber-600' : ''">
                            {{ formatBDT(i.due_amount) }}
                        </td>
                    </tr>
                </tbody>
            </DataTable>
            <Pagination :paginator="invoices" />
        </div>
    </AppLayout>
</template>
