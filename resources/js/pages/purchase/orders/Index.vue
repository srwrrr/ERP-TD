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
import { formatBDT, formatDate } from '@/lib/format';
import type { BreadcrumbItem, Paginated } from '@/types';
import { Head, Link } from '@inertiajs/vue3';
import { Plus } from 'lucide-vue-next';

interface Row {
    id: number;
    order_number: string;
    status: string;
    total: string;
    supplier: string;
    warehouse: string;
    order_date: string;
    expected_date: string | null;
    lines: number;
}

const props = defineProps<{ orders: Paginated<Row>; filters: { search?: string; status?: string } }>();

const can = useCan();
const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Purchase', href: '/modules/purchase/suppliers' },
    { title: 'Orders', href: '/modules/purchase/orders' },
];
const filters = useFilters({ search: props.filters.search ?? '', status: props.filters.status ?? '' }, route('purchase.orders.index'));
</script>

<template>
    <Head title="Purchase Orders" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-5 p-4">
            <PageHeader title="Purchase Orders" description="Orders placed with suppliers. Receiving goods against an approved order adds stock.">
                <Button v-if="can('purchase.orders.create')" as-child
                    ><Link :href="route('purchase.orders.create')"><Plus /> New order</Link></Button
                >
            </PageHeader>

            <div class="flex flex-wrap gap-2">
                <Input v-model="filters.search" placeholder="Order no. or supplier…" class="max-w-xs" />
                <SelectInput v-model="filters.status" class="w-44">
                    <option value="">All statuses</option>
                    <option value="draft">Draft</option>
                    <option value="approved">Approved</option>
                    <option value="partial">Partly received</option>
                    <option value="received">Received</option>
                    <option value="cancelled">Cancelled</option>
                </SelectInput>
            </div>

            <DataTable :empty="!orders.data.length" empty-text="No purchase orders yet.">
                <thead>
                    <tr>
                        <th>Order</th>
                        <th>Supplier</th>
                        <th>Deliver to</th>
                        <th>Ordered</th>
                        <th>Expected</th>
                        <th>Lines</th>
                        <th class="text-right">Total</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="o in orders.data" :key="o.id">
                        <td>
                            <Link :href="route('purchase.orders.show', o.id)" class="font-mono text-xs font-medium text-primary hover:underline">{{
                                o.order_number
                            }}</Link>
                        </td>
                        <td>{{ o.supplier }}</td>
                        <td>{{ o.warehouse }}</td>
                        <td class="whitespace-nowrap">{{ formatDate(o.order_date) }}</td>
                        <td class="whitespace-nowrap">{{ o.expected_date ? formatDate(o.expected_date) : '—' }}</td>
                        <td>{{ o.lines }}</td>
                        <td class="text-right tabular-nums">{{ formatBDT(o.total) }}</td>
                        <td><StatusBadge :value="o.status" :labels="{ partial: 'partly received' }" /></td>
                    </tr>
                </tbody>
            </DataTable>
            <Pagination :paginator="orders" />
        </div>
    </AppLayout>
</template>
