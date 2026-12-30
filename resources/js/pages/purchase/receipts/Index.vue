<script setup lang="ts">
import DataTable from '@/components/app/DataTable.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import Pagination from '@/components/app/Pagination.vue';
import { Input } from '@/components/ui/input';
import { useFilters } from '@/composables/useFilters';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDateTime } from '@/lib/format';
import type { BreadcrumbItem, Paginated } from '@/types';
import { Head, Link } from '@inertiajs/vue3';

interface Row {
    id: number;
    receipt_number: string;
    supplier_challan: string | null;
    supplier: string;
    warehouse: string;
    order: string;
    order_id: number;
    units: number;
    received_by: string | null;
    at: string;
}

const props = defineProps<{ receipts: Paginated<Row>; filters: { search?: string } }>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Purchase', href: '/modules/purchase/suppliers' },
    { title: 'Receipts', href: '/modules/purchase/receipts' },
];
const filters = useFilters({ search: props.filters.search ?? '' }, route('purchase.receipts.index'));
</script>

<template>
    <Head title="Goods Receipts" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-5 p-4">
            <PageHeader title="Goods Receipts" description="Every delivery received into a warehouse. Receipts are created from a purchase order." />
            <Input v-model="filters.search" placeholder="Receipt no. or challan…" class="max-w-xs" />
            <DataTable :empty="!receipts.data.length" empty-text="No goods received yet.">
                <thead>
                    <tr>
                        <th>Receipt</th>
                        <th>Purchase order</th>
                        <th>Supplier</th>
                        <th>Warehouse</th>
                        <th>Challan</th>
                        <th>Units</th>
                        <th>Received by</th>
                        <th>When</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="r in receipts.data" :key="r.id">
                        <td class="font-mono text-xs font-medium">{{ r.receipt_number }}</td>
                        <td>
                            <Link :href="route('purchase.orders.show', r.order_id)" class="font-mono text-xs text-primary hover:underline">{{
                                r.order
                            }}</Link>
                        </td>
                        <td>{{ r.supplier }}</td>
                        <td>{{ r.warehouse }}</td>
                        <td>{{ r.supplier_challan ?? '—' }}</td>
                        <td class="tabular-nums">{{ r.units }}</td>
                        <td>{{ r.received_by ?? '—' }}</td>
                        <td class="whitespace-nowrap text-muted-foreground">{{ formatDateTime(r.at) }}</td>
                    </tr>
                </tbody>
            </DataTable>
            <Pagination :paginator="receipts" />
        </div>
    </AppLayout>
</template>
