<script setup lang="ts">
import FormField from '@/components/app/FormField.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import PricedLinesEditor from '@/components/app/PricedLinesEditor.vue';
import SelectInput from '@/components/app/SelectInput.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatBDT } from '@/lib/format';
import type { BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps<{
    suppliers: { id: number; name: string; supplier_code: string }[];
    warehouses: { id: number; name: string; code: string }[];
    items: any[];
    prefill: { requisition_id: number; warehouse_id: number; items: any[] } | null;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Purchase', href: '/modules/purchase/suppliers' },
    { title: 'Orders', href: route('purchase.orders.index') },
    { title: 'New order', href: '#' },
];

const form = useForm({
    supplier_id: '' as string | number,
    warehouse_id: (props.prefill?.warehouse_id ?? '') as string | number,
    requisition_id: (props.prefill?.requisition_id ?? null) as number | null,
    order_date: new Date().toISOString().slice(0, 10),
    expected_date: '',
    notes: '',
    items: (props.prefill?.items ?? [{ item_id: '', item_variant_id: null, quantity: 10, unit_cost: 0 }]) as any[],
});

const total = computed(() => form.items.reduce((s, l) => s + Number(l.quantity || 0) * Number(l.unit_cost || 0), 0));
const submit = () => form.post(route('purchase.orders.store'));
</script>

<template>
    <Head title="New purchase order" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <form class="flex flex-1 flex-col gap-5 p-4" @submit.prevent="submit">
            <PageHeader
                title="New purchase order"
                :description="
                    prefill ? 'Prefilled from an approved requisition. Adjust prices as needed.' : 'Saved as a draft until someone approves it.'
                "
            >
                <Button type="button" variant="outline" as-child><Link :href="route('purchase.orders.index')">Cancel</Link></Button>
                <Button type="submit" :disabled="form.processing">Create order</Button>
            </PageHeader>

            <section class="grid gap-4 rounded-xl border bg-card p-4 shadow-sm md:grid-cols-2">
                <FormField label="Supplier" :error="form.errors.supplier_id" required>
                    <SelectInput v-model="form.supplier_id"
                        ><option value="" disabled>Select supplier…</option>
                        <option v-for="s in suppliers" :key="s.id" :value="s.id">{{ s.name }} ({{ s.supplier_code }})</option></SelectInput
                    >
                </FormField>
                <FormField label="Deliver to warehouse" :error="form.errors.warehouse_id" required>
                    <SelectInput v-model="form.warehouse_id"
                        ><option value="" disabled>Select warehouse…</option>
                        <option v-for="w in warehouses" :key="w.id" :value="w.id">{{ w.name }} ({{ w.code }})</option></SelectInput
                    >
                </FormField>
                <FormField label="Order date" :error="form.errors.order_date" required><Input v-model="form.order_date" type="date" /></FormField>
                <FormField label="Expected delivery" :error="form.errors.expected_date"><Input v-model="form.expected_date" type="date" /></FormField>
                <FormField label="Notes" :error="form.errors.notes" class="md:col-span-2"><Input v-model="form.notes" /></FormField>
            </section>

            <section class="rounded-xl border bg-card p-4 shadow-sm">
                <h2 class="mb-3 font-medium">Items</h2>
                <PricedLinesEditor v-model="form.items" :items="items" price-key="unit_cost" price-label="Unit cost" :errors="form.errors" />
                <div class="mt-4 flex justify-end text-base font-semibold">
                    Order total: <span class="ml-2 tabular-nums">{{ formatBDT(total) }}</span>
                </div>
            </section>
        </form>
    </AppLayout>
</template>
