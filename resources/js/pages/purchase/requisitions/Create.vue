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
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Purchase', href: '/modules/purchase/suppliers' },
    { title: 'Requisitions', href: route('purchase.requisitions.index') },
    { title: 'New requisition', href: '#' },
];

const form = useForm({
    warehouse_id: '' as string | number,
    required_date: '',
    notes: '',
    items: [{ item_id: '', item_variant_id: null, quantity: 10 }] as any[],
});

const submit = () => form.post(route('purchase.requisitions.store'));
</script>

<template>
    <Head title="New requisition" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <form class="flex flex-1 flex-col gap-5 p-4" @submit.prevent="submit">
            <PageHeader title="New requisition" description="Ask purchasing to buy stock for a warehouse.">
                <Button type="button" variant="outline" as-child><Link :href="route('purchase.requisitions.index')">Cancel</Link></Button>
                <Button type="submit" :disabled="form.processing">Submit requisition</Button>
            </PageHeader>

            <section class="grid gap-4 rounded-xl border bg-card shadow-sm p-4 md:grid-cols-3">
                <FormField label="For warehouse" :error="form.errors.warehouse_id" required>
                    <SelectInput v-model="form.warehouse_id">
                        <option value="" disabled>Select warehouse…</option>
                        <option v-for="w in warehouses" :key="w.id" :value="w.id">{{ w.name }} ({{ w.code }})</option>
                    </SelectInput>
                </FormField>
                <FormField label="Needed by" :error="form.errors.required_date"><Input v-model="form.required_date" type="date" /></FormField>
                <FormField label="Notes" :error="form.errors.notes"><Input v-model="form.notes" /></FormField>
            </section>

            <section class="rounded-xl border bg-card shadow-sm p-4">
                <h2 class="mb-3 font-medium">Items</h2>
                <LineItemsEditor v-model="form.items" :items="items" qty-key="quantity" qty-label="Quantity" :errors="form.errors" />
            </section>
        </form>
    </AppLayout>
</template>
