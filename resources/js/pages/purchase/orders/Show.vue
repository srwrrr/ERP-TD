<script setup lang="ts">
import DataTable from '@/components/app/DataTable.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import StatusBadge from '@/components/app/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatBDT, formatDate, formatDateTime } from '@/lib/format';
import type { BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/vue3';

const props = defineProps<{
    order: {
        id: number;
        order_number: string;
        status: string;
        total: string;
        notes: string | null;
        order_date: string;
        expected_date: string | null;
        warehouse: string;
        created_by: string | null;
        supplier: { id: number; name: string; supplier_code: string; phone: string | null };
        items: {
            id: number;
            item: string;
            sku: string;
            variant: string | null;
            quantity: number;
            received: number;
            remaining: number;
            unit_cost: string;
        }[];
        receipts: { id: number; receipt_number: string; at: string }[];
    };
    can: { approve: boolean; receive: boolean; cancel: boolean };
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Purchase', href: '/modules/purchase/suppliers' },
    { title: 'Orders', href: route('purchase.orders.index') },
    { title: props.order.order_number, href: '#' },
];

const canReceive = ['approved', 'partial'].includes(props.order.status);
const form = useForm({
    supplier_challan: '',
    lines: props.order.items.map((l) => ({ purchase_order_item_id: l.id, quantity: l.remaining })),
});

function act(action: 'approve' | 'cancel') {
    if (action === 'cancel' && !confirm('Cancel this order?')) return;
    router.post(route(`purchase.orders.${action}`, props.order.id), {}, { preserveScroll: true });
}

const receive = () => form.post(route('purchase.orders.receive', props.order.id), { preserveScroll: true });
</script>

<template>
    <Head :title="order.order_number" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-5 p-4">
            <PageHeader
                :title="order.order_number"
                :description="`${order.supplier.name} · deliver to ${order.warehouse} · ordered ${formatDate(order.order_date)}`"
            >
                <StatusBadge :value="order.status" :labels="{ partial: 'partly received' }" />
                <Button v-if="can.approve && order.status === 'draft'" @click="act('approve')">Approve</Button>
                <Button
                    v-if="can.cancel && ['draft', 'approved'].includes(order.status)"
                    variant="outline"
                    class="text-destructive"
                    @click="act('cancel')"
                    >Cancel order</Button
                >
            </PageHeader>

            <div class="grid gap-3 text-sm sm:grid-cols-3">
                <div class="rounded-xl border bg-card p-3 shadow-sm">
                    <div class="text-xs text-muted-foreground">Supplier</div>
                    <div class="font-medium">{{ order.supplier.name }}</div>
                    <div class="text-xs text-muted-foreground">{{ order.supplier.phone }}</div>
                </div>
                <div class="rounded-xl border bg-card p-3 shadow-sm">
                    <div class="text-xs text-muted-foreground">Expected delivery</div>
                    <div class="font-medium">{{ order.expected_date ? formatDate(order.expected_date) : '—' }}</div>
                </div>
                <div class="rounded-xl border bg-card p-3 shadow-sm">
                    <div class="text-xs text-muted-foreground">Order total</div>
                    <div class="text-xl font-semibold">{{ formatBDT(order.total) }}</div>
                </div>
            </div>

            <form @submit.prevent="receive" class="grid gap-3">
                <DataTable>
                    <thead>
                        <tr>
                            <th>Item</th>
                            <th>Variant</th>
                            <th class="text-right">Ordered</th>
                            <th class="text-right">Received</th>
                            <th class="text-right">Unit cost</th>
                            <th v-if="can.receive && canReceive" class="w-36">Receive now</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(l, i) in order.items" :key="l.id">
                            <td>
                                <div class="font-medium">{{ l.item }}</div>
                                <div class="text-xs text-muted-foreground">{{ l.sku }}</div>
                            </td>
                            <td>{{ l.variant ?? '—' }}</td>
                            <td class="text-right tabular-nums">{{ l.quantity }}</td>
                            <td class="text-right tabular-nums">{{ l.received }}</td>
                            <td class="text-right tabular-nums">{{ formatBDT(l.unit_cost) }}</td>
                            <td v-if="can.receive && canReceive">
                                <Input v-model="form.lines[i].quantity" type="number" min="0" :max="l.remaining" :disabled="l.remaining === 0" />
                                <span v-if="(form.errors as any)[`lines.${i}.quantity`]" class="text-xs text-destructive">{{
                                    (form.errors as any)[`lines.${i}.quantity`]
                                }}</span>
                            </td>
                        </tr>
                    </tbody>
                </DataTable>
                <div v-if="can.receive && canReceive" class="flex flex-wrap items-end gap-3 rounded-xl border bg-card p-4 shadow-sm">
                    <label class="grid gap-1 text-sm"
                        ><span class="font-medium">Supplier challan no.</span><Input v-model="form.supplier_challan" class="w-56"
                    /></label>
                    <Button type="submit" :disabled="form.processing">Receive goods into stock</Button>
                    <p v-if="form.errors.lines || (form.errors as any).order" class="text-sm text-destructive">
                        {{ form.errors.lines || (form.errors as any).order }}
                    </p>
                </div>
            </form>

            <section v-if="order.receipts.length" class="rounded-xl border bg-card shadow-sm">
                <h2 class="border-b px-4 py-2.5 font-medium">Goods receipts</h2>
                <ul class="divide-y text-sm">
                    <li v-for="r in order.receipts" :key="r.id" class="flex justify-between px-4 py-2">
                        <span class="font-mono text-xs">{{ r.receipt_number }}</span
                        ><span class="text-muted-foreground">{{ formatDateTime(r.at) }}</span>
                    </li>
                </ul>
            </section>
        </div>
    </AppLayout>
</template>
