<script setup lang="ts">
import FormField from '@/components/app/FormField.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import SelectInput from '@/components/app/SelectInput.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatBDT } from '@/lib/format';
import type { BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps<{
    invoice: {
        id: number;
        invoice_number: string;
        customer: string;
        date: string;
        items: { id: number; item: string; sku: string; variant: string | null; sold: number; returned: number; available: number; unit: number }[];
    };
    reasons: string[];
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Sale', href: '/modules/sale/direct-invoices' },
    { title: 'Returns & Refunds', href: route('sale.returns.index') },
    { title: `Return for ${props.invoice.invoice_number}`, href: '#' },
];

const form = useForm({
    invoice_id: props.invoice.id,
    reason: 'defective',
    notes: '',
    qty: Object.fromEntries(props.invoice.items.map((l) => [l.id, 0])) as Record<number, number>,
});

const itemsError = computed(() => (form.errors as Record<string, string>).items);
const refund = computed(() => props.invoice.items.reduce((s, l) => s + Number(form.qty[l.id] || 0) * l.unit, 0));

function submit() {
    form.transform((d) => ({
        invoice_id: d.invoice_id,
        reason: d.reason,
        notes: d.notes,
        items: Object.entries(d.qty)
            .filter(([, q]) => Number(q) > 0)
            .map(([id, q]) => ({ invoice_item_id: Number(id), quantity: Number(q) })),
    })).post(route('sale.returns.store'));
}
</script>

<template>
    <Head title="New return" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <form class="flex flex-1 flex-col gap-5 p-4" @submit.prevent="submit">
            <PageHeader
                :title="`Return for ${invoice.invoice_number}`"
                :description="`${invoice.customer} · ${invoice.date}. Enter how many of each item come back.`"
            >
                <Button type="button" variant="outline" as-child><Link :href="route('sale.invoices.show', invoice.id)">Cancel</Link></Button>
                <Button type="submit" :disabled="form.processing || refund <= 0">Request return</Button>
            </PageHeader>

            <section class="grid gap-4 rounded-xl border bg-card p-4 shadow-sm md:grid-cols-2">
                <FormField label="Reason" :error="form.errors.reason" required>
                    <SelectInput v-model="form.reason" class="capitalize"
                        ><option v-for="r in reasons" :key="r" :value="r">{{ r.replace(/_/g, ' ') }}</option></SelectInput
                    >
                </FormField>
                <FormField label="Notes" :error="form.errors.notes"><Input v-model="form.notes" /></FormField>
            </section>

            <section class="rounded-xl border bg-card shadow-sm">
                <div v-if="!invoice.items.length" class="p-6 text-sm text-muted-foreground">
                    Everything on this invoice has already been returned.
                </div>
                <div v-for="l in invoice.items" :key="l.id" class="grid items-center gap-2 border-b p-3 last:border-0 md:grid-cols-[2fr_1fr_1fr_1fr]">
                    <div>
                        <div class="font-medium">
                            {{ l.item }}<span v-if="l.variant" class="text-muted-foreground"> · {{ l.variant }}</span>
                        </div>
                        <div class="text-xs text-muted-foreground">{{ l.sku }}</div>
                    </div>
                    <div class="text-sm text-muted-foreground">
                        Sold {{ l.sold }}<span v-if="l.returned"> · returned {{ l.returned }}</span>
                    </div>
                    <div class="text-sm tabular-nums">{{ formatBDT(l.unit) }} each</div>
                    <div><Input v-model="form.qty[l.id]" type="number" min="0" :max="l.available" step="1" /></div>
                </div>
                <p v-if="itemsError" class="px-4 pb-3 text-sm text-destructive">{{ itemsError }}</p>
                <div class="flex justify-between border-t bg-muted/30 px-4 py-3 font-semibold">
                    <span>Refund value</span><span class="tabular-nums">{{ formatBDT(refund) }}</span>
                </div>
            </section>
        </form>
    </AppLayout>
</template>
