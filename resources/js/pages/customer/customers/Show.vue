<script setup lang="ts">
import DataTable from '@/components/app/DataTable.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import StatusBadge from '@/components/app/StatusBadge.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatBDT, formatDate } from '@/lib/format';
import type { BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/vue3';

const props = defineProps<{
    customer: {
        id: number;
        customer_code: string;
        name: string;
        email: string | null;
        phone: string | null;
        address: string | null;
        bin: string | null;
        status: string;
        type: string | null;
        credit_limit: string;
        current_balance: string;
    };
    invoices: { id: number; invoice_number: string; date: string; status: string; payment_status: string; grand_total: string; due_amount: string }[];
    totals: { invoices: number; sales: number };
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Customer', href: '/modules/customer/customers' },
    { title: 'Customers', href: '/modules/customer/customers' },
    { title: props.customer.name, href: '#' },
];
</script>

<template>
    <Head :title="customer.name" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-5 p-4">
            <PageHeader :title="customer.name" :description="`${customer.customer_code} · ${customer.type ?? 'No type'}`"
                ><StatusBadge :value="customer.status"
            /></PageHeader>

            <div class="grid gap-3 sm:grid-cols-4">
                <div class="rounded-xl border bg-card p-3 shadow-sm">
                    <div class="text-xs text-muted-foreground">Invoices</div>
                    <div class="text-2xl font-semibold">{{ totals.invoices }}</div>
                </div>
                <div class="rounded-xl border bg-card p-3 shadow-sm">
                    <div class="text-xs text-muted-foreground">Total purchases</div>
                    <div class="text-2xl font-semibold">{{ formatBDT(totals.sales) }}</div>
                </div>
                <div class="rounded-xl border bg-card p-3 shadow-sm">
                    <div class="text-xs text-muted-foreground">Balance due</div>
                    <div class="text-2xl font-semibold">{{ formatBDT(customer.current_balance) }}</div>
                </div>
                <div class="rounded-xl border bg-card p-3 shadow-sm">
                    <div class="text-xs text-muted-foreground">Credit limit</div>
                    <div class="text-2xl font-semibold">{{ formatBDT(customer.credit_limit) }}</div>
                </div>
            </div>

            <dl class="grid gap-3 rounded-xl border bg-card p-4 text-sm shadow-sm sm:grid-cols-4">
                <div>
                    <dt class="text-xs text-muted-foreground">Phone</dt>
                    <dd>{{ customer.phone ?? '—' }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-muted-foreground">Email</dt>
                    <dd>{{ customer.email ?? '—' }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-muted-foreground">BIN</dt>
                    <dd>{{ customer.bin ?? '—' }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-muted-foreground">Address</dt>
                    <dd>{{ customer.address ?? '—' }}</dd>
                </div>
            </dl>

            <h2 class="font-medium">Purchase history</h2>
            <DataTable :empty="!invoices.length" empty-text="No invoices yet.">
                <thead>
                    <tr>
                        <th>Invoice</th>
                        <th>Date</th>
                        <th>Status</th>
                        <th>Payment</th>
                        <th class="text-right">Total</th>
                        <th class="text-right">Due</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="i in invoices" :key="i.id">
                        <td>
                            <Link :href="route('sale.invoices.show', i.id)" class="font-mono text-xs font-medium text-primary hover:underline">{{
                                i.invoice_number
                            }}</Link>
                        </td>
                        <td>{{ formatDate(i.date) }}</td>
                        <td><StatusBadge :value="i.status" /></td>
                        <td><StatusBadge :value="i.payment_status" :labels="{ paid: 'paid', partial: 'partial', unpaid: 'unpaid' }" /></td>
                        <td class="text-right tabular-nums">{{ formatBDT(i.grand_total) }}</td>
                        <td class="text-right tabular-nums">{{ formatBDT(i.due_amount) }}</td>
                    </tr>
                </tbody>
            </DataTable>
        </div>
    </AppLayout>
</template>
