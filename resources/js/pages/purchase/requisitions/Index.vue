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
import { formatDate, formatDateTime } from '@/lib/format';
import type { BreadcrumbItem, Paginated } from '@/types';
import { Head, Link, router } from '@inertiajs/vue3';
import { Plus } from 'lucide-vue-next';

interface Row {
    id: number;
    requisition_number: string;
    status: string;
    notes: string | null;
    requester: string;
    warehouse: string;
    required_date: string | null;
    lines: number;
    quantity: number;
    at: string;
}

const props = defineProps<{ requisitions: Paginated<Row>; can: { approve: boolean; reject: boolean }; filters: { status?: string } }>();

const canCreate = useCan();
const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Purchase', href: '/modules/purchase/suppliers' },
    { title: 'Requisitions', href: '/modules/purchase/requisitions' },
];
const filters = useFilters({ status: props.filters.status ?? '' }, route('purchase.requisitions.index'));

function act(r: Row, action: 'approve' | 'reject') {
    if (confirm(`${action === 'approve' ? 'Approve' : 'Reject'} ${r.requisition_number}?`))
        router.post(route(`purchase.requisitions.${action}`, r.id), {}, { preserveScroll: true });
}
</script>

<template>
    <Head title="Requisitions" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-5 p-4">
            <PageHeader title="Requisitions" description="Requests to buy stock. Once approved, turn one into a purchase order.">
                <Button v-if="canCreate('purchase.requisitions.create')" as-child
                    ><Link :href="route('purchase.requisitions.create')"><Plus /> New requisition</Link></Button
                >
            </PageHeader>

            <SelectInput v-model="filters.status" class="w-44">
                <option value="">All statuses</option>
                <option value="pending">Pending</option>
                <option value="approved">Approved</option>
                <option value="rejected">Rejected</option>
                <option value="ordered">Ordered</option>
            </SelectInput>

            <DataTable :empty="!requisitions.data.length" empty-text="No requisitions yet.">
                <thead>
                    <tr>
                        <th>Requisition</th>
                        <th>For warehouse</th>
                        <th>Requested by</th>
                        <th>Needed by</th>
                        <th>Lines</th>
                        <th>Units</th>
                        <th>Status</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="r in requisitions.data" :key="r.id">
                        <td>
                            <div class="font-mono text-xs font-medium">{{ r.requisition_number }}</div>
                            <div class="text-xs text-muted-foreground">{{ formatDateTime(r.at) }}</div>
                        </td>
                        <td>{{ r.warehouse }}</td>
                        <td>{{ r.requester }}</td>
                        <td>{{ r.required_date ? formatDate(r.required_date) : '—' }}</td>
                        <td>{{ r.lines }}</td>
                        <td class="tabular-nums">{{ r.quantity }}</td>
                        <td><StatusBadge :value="r.status" /></td>
                        <td class="text-right">
                            <div class="flex justify-end gap-1">
                                <template v-if="r.status === 'pending'">
                                    <Button v-if="can.approve" size="sm" @click="act(r, 'approve')">Approve</Button>
                                    <Button v-if="can.reject" size="sm" variant="outline" @click="act(r, 'reject')">Reject</Button>
                                </template>
                                <Button v-if="r.status === 'approved' && canCreate('purchase.orders.create')" size="sm" variant="outline" as-child>
                                    <Link :href="route('purchase.orders.create', { requisition_id: r.id })">Create order</Link>
                                </Button>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </DataTable>
            <Pagination :paginator="requisitions" />
        </div>
    </AppLayout>
</template>
