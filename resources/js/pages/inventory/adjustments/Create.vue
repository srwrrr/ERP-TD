<script setup lang="ts">
import FormField from '@/components/app/FormField.vue';
import LineItemsEditor from '@/components/app/LineItemsEditor.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import SelectInput from '@/components/app/SelectInput.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/vue3';

defineProps<{
    warehouses: { id: number; name: string; code: string }[];
    items: { id: number; name: string; sku: string; variants: { id: number; name: string; sku: string }[] }[];
    reasons: string[];
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Inventory', href: '/modules/inventory/stock-summary' },
    { title: 'Stock Adjustments', href: '/modules/inventory/stock-adjustments' },
    { title: 'New adjustment', href: '#' },
];

const form = useForm({
    warehouse_id: '' as string | number,
    reason: 'correction',
    notes: '',
    items: [{ item_id: '', item_variant_id: null, quantity_change: -1 }] as any[],
});

const submit = () => form.post(route('inventory.adjustments.store'));
</script>

<template>
    <Head title="New stock adjustment" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <form class="flex flex-1 flex-col gap-5 p-4" @submit.prevent="submit">
            <PageHeader
                title="New stock adjustment"
                description="Positive numbers add stock, negative numbers remove it. It takes effect immediately."
            >
                <Button type="button" variant="outline" as-child><Link :href="route('inventory.adjustments.index')">Cancel</Link></Button>
                <Button type="submit" :disabled="form.processing">Apply adjustment</Button>
            </PageHeader>

            <section class="grid gap-4 rounded-xl border bg-card p-4 shadow-sm md:grid-cols-2">
                <FormField label="Warehouse" :error="form.errors.warehouse_id" required>
                    <SelectInput v-model="form.warehouse_id">
                        <option value="" disabled>Select warehouse…</option>
                        <option v-for="w in warehouses" :key="w.id" :value="w.id">{{ w.name }} ({{ w.code }})</option>
                    </SelectInput>
                </FormField>
                <FormField label="Reason" :error="form.errors.reason" required>
                    <SelectInput v-model="form.reason" class="capitalize">
                        <option v-for="r in reasons" :key="r" :value="r">{{ r }}</option>
                    </SelectInput>
                </FormField>
                <FormField label="Notes" :error="form.errors.notes" class="md:col-span-2"
                    ><Input v-model="form.notes" placeholder="Optional details"
                /></FormField>
            </section>

            <section class="rounded-xl border bg-card p-4 shadow-sm">
                <h2 class="mb-3 font-medium">Lines</h2>
                <LineItemsEditor
                    v-model="form.items"
                    :items="items"
                    qty-key="quantity_change"
                    qty-label="Quantity change"
                    allow-negative
                    :errors="form.errors"
                />
            </section>
        </form>
    </AppLayout>
</template>
