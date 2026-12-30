<script setup lang="ts">
import DataTable from '@/components/app/DataTable.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import StatusBadge from '@/components/app/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatBDT, formatDate, formatDateTime } from '@/lib/format';
import type { BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/vue3';
import { Printer } from 'lucide-vue-next';

const props = defineProps<{
    invoice: {
        id: number;
        invoice_number: string;
        status: string;
        payment_status: string;
        source: string;
        date: string;
        warehouse: string;
        created_by: string | null;
        subtotal: string;
        discount: string;
        grand_total: string;
        paid_amount: string;
        due_amount: string;
        is_cod: boolean;
        notes: string | null;
        customer: { id: number; name: string; phone: string | null; code: string };
        items: {
            id: number;
            item: string;
            sku: string;
            variant: string | null;
            quantity: number;
            unit_price: string;
            discount: string;
            line_total: string;
            returned: number;
        }[];
        payments: { id: number; method: string; amount: string; reference: string | null; at: string | null }[];
        returns: { id: number; return_number: string; status: string; refund_amount: string }[];
    };
    can: { cancel: boolean; return: boolean };
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Sale', href: '/modules/sale/direct-invoices' },
    { title: 'Invoices', href: route('sale.invoices.index') },
    { title: props.invoice.invoice_number, href: '#' },
];

const print = () => window.print();

function cancel() {
    if (confirm('Cancel this invoice? The goods go back into stock.'))
        router.post(route('sale.invoices.cancel', props.invoice.id), {}, { preserveScroll: true });
}
</script>

<template>
    <Head :title="invoice.invoice_number" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-5 p-4">
            <PageHeader
                :title="invoice.invoice_number"
                :description="`${formatDate(invoice.date)} · ${invoice.warehouse} · ${invoice.source.toUpperCase()}${invoice.created_by ? ' · by ' + invoice.created_by : ''}`"
            >
                <StatusBadge :value="invoice.status" />
                <StatusBadge :value="invoice.payment_status" />
                <Button variant="outline" @click="print"><Printer /> Print</Button>
                <Button v-if="can.return && invoice.status === 'approved'" variant="outline" as-child
                    ><Link :href="route('sale.returns.create', { invoice_id: invoice.id })">Return items</Link></Button
                >
                <Button v-if="can.cancel && invoice.status === 'approved'" variant="outline" class="text-destructive" @click="cancel"
                    >Cancel invoice</Button
                >
            </PageHeader>

            <div class="grid gap-4 md:grid-cols-2">
                <section class="rounded-xl border bg-card p-4 text-sm shadow-sm">
                    <h2 class="mb-2 font-medium">Customer</h2>
                    <Link :href="route('customer.customers.show', invoice.customer.id)" class="font-medium text-primary hover:underline">{{
                        invoice.customer.name
                    }}</Link>
                    <div class="text-muted-foreground">{{ invoice.customer.code }} · {{ invoice.customer.phone ?? 'no phone' }}</div>
                    <p v-if="invoice.is_cod" class="mt-2 text-xs font-medium text-amber-600">Cash on delivery</p>
                    <p v-if="invoice.notes" class="mt-2 text-muted-foreground">{{ invoice.notes }}</p>
                </section>
                <section class="rounded-xl border bg-card p-4 text-sm shadow-sm">
                    <dl class="grid gap-1.5">
                        <div class="flex justify-between">
                            <dt class="text-muted-foreground">Subtotal</dt>
                            <dd class="tabular-nums">{{ formatBDT(invoice.subtotal) }}</dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-muted-foreground">Discount</dt>
                            <dd class="tabular-nums">−{{ formatBDT(invoice.discount) }}</dd>
                        </div>
                        <div class="flex justify-between border-t pt-1.5 text-base font-semibold">
                            <dt>Total</dt>
                            <dd class="tabular-nums">{{ formatBDT(invoice.grand_total) }}</dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-muted-foreground">Paid</dt>
                            <dd class="tabular-nums">{{ formatBDT(invoice.paid_amount) }}</dd>
                        </div>
                        <div class="flex justify-between font-medium">
                            <dt>Due</dt>
                            <dd class="tabular-nums" :class="Number(invoice.due_amount) > 0 ? 'text-amber-600' : ''">
                                {{ formatBDT(invoice.due_amount) }}
                            </dd>
                        </div>
                    </dl>
                </section>
            </div>

            <DataTable>
                <thead>
                    <tr>
                        <th>Item</th>
                        <th>Variant</th>
                        <th class="text-right">Qty</th>
                        <th class="text-right">Unit price</th>
                        <th class="text-right">Discount</th>
                        <th class="text-right">Total</th>
                        <th class="text-right">Returned</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="l in invoice.items" :key="l.id">
                        <td>
                            <div class="font-medium">{{ l.item }}</div>
                            <div class="text-xs text-muted-foreground">{{ l.sku }}</div>
                        </td>
                        <td>{{ l.variant ?? '—' }}</td>
                        <td class="text-right tabular-nums">{{ l.quantity }}</td>
                        <td class="text-right tabular-nums">{{ formatBDT(l.unit_price) }}</td>
                        <td class="text-right tabular-nums">{{ formatBDT(l.discount) }}</td>
                        <td class="text-right tabular-nums">{{ formatBDT(l.line_total) }}</td>
                        <td class="text-right tabular-nums">{{ l.returned || '—' }}</td>
                    </tr>
                </tbody>
            </DataTable>

            <div class="grid gap-4 md:grid-cols-2">
                <section v-if="invoice.payments.length" class="rounded-xl border bg-card shadow-sm">
                    <h2 class="border-b px-4 py-2.5 font-medium">Payments</h2>
                    <ul class="divide-y text-sm">
                        <li v-for="p in invoice.payments" :key="p.id" class="flex items-center justify-between px-4 py-2">
                            <span class="capitalize"
                                >{{ p.method }}<span v-if="p.reference" class="text-muted-foreground"> · {{ p.reference }}</span></span
                            >
                            <span class="tabular-nums"
                                >{{ formatBDT(p.amount) }} <span class="text-xs text-muted-foreground">{{ formatDateTime(p.at) }}</span></span
                            >
                        </li>
                    </ul>
                </section>
                <section v-if="invoice.returns.length" class="rounded-xl border bg-card shadow-sm">
                    <h2 class="border-b px-4 py-2.5 font-medium">Returns</h2>
                    <ul class="divide-y text-sm">
                        <li v-for="r in invoice.returns" :key="r.id" class="flex items-center justify-between px-4 py-2">
                            <span class="font-mono text-xs">{{ r.return_number }}</span
                            ><StatusBadge :value="r.status" /><span class="tabular-nums">{{ formatBDT(r.refund_amount) }}</span>
                        </li>
                    </ul>
                </section>
            </div>
        </div>
    </AppLayout>
</template>
