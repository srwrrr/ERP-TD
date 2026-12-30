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
    sources: { id: number; name: string; code: string }[];
    destinations: { id: number; name: string; code: string }[];
    items: { id: number; name: string; sku: string; variants: { id: number; name: string; sku: string }[] }[];
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Inventory', href: '/modules/inventory/stock-summary' },
    { title: 'Stock Operations', href: '/modules/inventory/stock-operations' },
    { title: 'New transfer', href: '#' },
];

const form = useForm({
    source_warehouse_id: '' as string | number,
    destination_warehouse_id: '' as string | number,
    notes: '',
    items: [{ item_id: '', item_variant_id: null, quantity: 1 }] as any[],
});

const submit = () => form.post(route('inventory.operations.store'));
</script>

<template>
    <Head title="New transfer" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <form class="flex flex-1 flex-col gap-5 p-4" @submit.prevent="submit">
            <PageHeader title="New transfer" description="Moves stock from one warehouse to another once approved and shipped.">
                <Button type="button" variant="outline" as-child><Link :href="route('inventory.operations.index')">Cancel</Link></Button>
                <Button type="submit" :disabled="form.processing">Request transfer</Button>
            </PageHeader>

            <section class="grid gap-4 rounded-xl border bg-card p-4 shadow-sm md:grid-cols-2">
                <FormField label="From warehouse" :error="form.errors.source_warehouse_id" required>
                    <SelectInput v-model="form.source_warehouse_id">
                        <option value="" disabled>Select source…</option>
                        <option v-for="w in sources" :key="w.id" :value="w.id">{{ w.name }} ({{ w.code }})</option>
                    </SelectInput>
                </FormField>
                <FormField label="To warehouse" :error="form.errors.destination_warehouse_id" required>
                    <SelectInput v-model="form.destination_warehouse_id">
                        <option value="" disabled>Select destination…</option>
                        <option v-for="w in destinations.filter((d) => d.id !== Number(form.source_warehouse_id))" :key="w.id" :value="w.id">
                            {{ w.name }} ({{ w.code }})
                        </option>
                    </SelectInput>
                </FormField>
                <FormField label="Notes" :error="form.errors.notes" class="md:col-span-2"
                    ><Input v-model="form.notes" placeholder="Optional"
                /></FormField>
            </section>

            <section class="rounded-xl border bg-card p-4 shadow-sm">
                <h2 class="mb-3 font-medium">Items to move</h2>
                <LineItemsEditor v-model="form.items" :items="items" qty-key="quantity" qty-label="Quantity" :errors="form.errors" />
            </section>
        </form>
    </AppLayout>
</template>
