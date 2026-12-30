<script setup lang="ts">
import DataTable from '@/components/app/DataTable.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import StatusBadge from '@/components/app/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDateTime } from '@/lib/format';
import type { BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/vue3';

const props = defineProps<{
    movement: {
        id: number;
        reference: string;
        status: string;
        notes: string | null;
        source: string;
        destination: string;
        requested_by: string | null;
        approved_at: string | null;
        shipped_at: string | null;
        received_at: string | null;
        items: { item: string; sku: string; variant: string | null; quantity: number }[];
    };
    can: { approve: boolean; ship: boolean; receive: boolean; cancel: boolean };
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Inventory', href: '/modules/inventory/stock-summary' },
    { title: 'Stock Operations', href: '/modules/inventory/stock-operations' },
    { title: props.movement.reference, href: '#' },
];

function act(action: 'approve' | 'ship' | 'receive' | 'cancel') {
    if (action === 'cancel' && !confirm('Cancel this transfer?')) return;
    router.post(route(`inventory.operations.${action}`, props.movement.id), {}, { preserveScroll: true });
}

const steps = [
    ['Requested', () => true],
    ['Approved', () => !!props.movement.approved_at],
    ['Shipped', () => !!props.movement.shipped_at],
    ['Received', () => !!props.movement.received_at],
] as const;
</script>

<template>
    <Head :title="movement.reference" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-5 p-4">
            <PageHeader :title="movement.reference" :description="`${movement.source} → ${movement.destination}`">
                <StatusBadge :value="movement.status" />
                <Button v-if="can.approve && movement.status === 'pending'" @click="act('approve')">Approve</Button>
                <Button v-if="can.ship && movement.status === 'approved'" @click="act('ship')">Ship</Button>
                <Button v-if="can.receive && movement.status === 'in_transit'" @click="act('receive')">Receive</Button>
                <Button
                    v-if="can.cancel && ['pending', 'approved', 'in_transit'].includes(movement.status)"
                    variant="outline"
                    class="text-destructive"
                    @click="act('cancel')"
                    >Cancel</Button
                >
            </PageHeader>

            <ol class="grid gap-3 sm:grid-cols-4">
                <li
                    v-for="[label, done] in steps"
                    :key="label"
                    class="rounded-lg border p-3 text-sm"
                    :class="done() ? 'border-emerald-500/40 bg-emerald-500/10' : 'bg-card text-muted-foreground'"
                >
                    <div class="font-medium">{{ label }}</div>
                    <div class="text-xs">
                        {{
                            label === 'Requested'
                                ? `by ${movement.requested_by ?? '—'}`
                                : formatDateTime(
                                      label === 'Approved' ? movement.approved_at : label === 'Shipped' ? movement.shipped_at : movement.received_at,
                                  )
                        }}
                    </div>
                </li>
            </ol>

            <p v-if="movement.notes" class="rounded-xl border bg-card p-3 text-sm shadow-sm">{{ movement.notes }}</p>

            <DataTable>
                <thead>
                    <tr>
                        <th>Item</th>
                        <th>SKU</th>
                        <th>Variant</th>
                        <th class="text-right">Quantity</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="(l, i) in movement.items" :key="i">
                        <td class="font-medium">{{ l.item }}</td>
                        <td class="text-muted-foreground">{{ l.sku }}</td>
                        <td>{{ l.variant ?? '—' }}</td>
                        <td class="text-right tabular-nums">{{ l.quantity }}</td>
                    </tr>
                </tbody>
            </DataTable>
        </div>
    </AppLayout>
</template>
