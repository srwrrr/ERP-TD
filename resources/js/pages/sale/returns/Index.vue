<script setup lang="ts">
import DataTable from '@/components/app/DataTable.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import Pagination from '@/components/app/Pagination.vue';
import SelectInput from '@/components/app/SelectInput.vue';
import StatusBadge from '@/components/app/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { useFilters } from '@/composables/useFilters';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatBDT, formatDateTime } from '@/lib/format';
import type { BreadcrumbItem, Paginated } from '@/types';
import { Head, Link, router } from '@inertiajs/vue3';

interface Row {
    id: number;
    return_number: string;
    status: string;
    reason: string;
    refund_amount: string;
    tier: 'standard' | 'high' | null;
    blocked: string | null;
    invoice: string;
    invoice_id: number;
    customer: string;
    requested_by: string | null;
    at: string;
}

const props = defineProps<{
    returns: Paginated<Row>;
    counts: { pending: number; approved: number; rejected: number };
    can: { approve: boolean; reject: boolean };
    filters: { status?: string };
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Sale', href: '/modules/sale/direct-invoices' },
    { title: 'Returns & Refunds', href: '/modules/sale/returns' },
];
const filters = useFilters({ status: props.filters.status ?? '' }, route('sale.returns.index'));

function act(r: Row, action: 'approve' | 'reject') {
    const msg = action === 'approve' ? 'Approve this return? The goods go back into stock.' : 'Reject this return?';
    if (confirm(msg)) router.post(route(`sale.returns.${action}`, r.id), {}, { preserveScroll: true });
}
</script>

<template>
    <Head title="Returns & Refunds" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-5 p-4">
            <PageHeader title="Returns & Refunds" description="Customer returns against invoices. Start one from an invoice page." />

            <div class="grid gap-3 sm:grid-cols-3">
                <div
                    v-for="(label, key) in { pending: 'Pending', approved: 'Approved', rejected: 'Rejected' }"
                    :key="key"
                    class="rounded-xl border bg-card p-3 shadow-sm"
                >
                    <div class="text-xs text-muted-foreground">{{ label }}</div>
                    <div class="text-2xl font-semibold">{{ counts[key] }}</div>
                </div>
            </div>

            <SelectInput v-model="filters.status" class="w-44">
                <option value="">All statuses</option>
                <option value="pending">Pending</option>
                <option value="approved">Approved</option>
                <option value="rejected">Rejected</option>
            </SelectInput>

            <DataTable :empty="!returns.data.length" empty-text="No returns yet.">
                <thead>
                    <tr>
                        <th>Return</th>
                        <th>Invoice</th>
                        <th>Customer</th>
                        <th>Reason</th>
                        <th class="text-right">Refund</th>
                        <th>Status</th>
                        <th>Requested</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="r in returns.data" :key="r.id">
                        <td class="font-mono text-xs font-medium">{{ r.return_number }}</td>
                        <td>
                            <Link :href="route('sale.invoices.show', r.invoice_id)" class="font-mono text-xs text-primary hover:underline">{{
                                r.invoice
                            }}</Link>
                        </td>
                        <td>{{ r.customer }}</td>
                        <td class="capitalize">{{ r.reason.replace(/_/g, ' ') }}</td>
                        <td class="text-right tabular-nums">{{ formatBDT(r.refund_amount) }}</td>
                        <td>
                            <StatusBadge :value="r.status" />
                            <div v-if="r.status === 'pending' && r.tier === 'high'" class="mt-1 text-xs text-amber-700 dark:text-amber-400">
                                Needs senior approval
                            </div>
                            <div v-if="r.status === 'pending' && r.blocked" class="mt-1 max-w-48 text-xs text-muted-foreground">{{ r.blocked }}</div>
                        </td>
                        <td class="whitespace-nowrap text-muted-foreground">{{ r.requested_by }} · {{ formatDateTime(r.at) }}</td>
                        <td class="text-right">
                            <div v-if="r.status === 'pending'" class="flex justify-end gap-1">
                                <Button v-if="can.approve" size="sm" :disabled="!!r.blocked" :title="r.blocked ?? ''" @click="act(r, 'approve')"
                                    >Approve</Button
                                >
                                <Button v-if="can.reject" size="sm" variant="outline" @click="act(r, 'reject')">Reject</Button>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </DataTable>
            <Pagination :paginator="returns" />
        </div>
    </AppLayout>
</template>
