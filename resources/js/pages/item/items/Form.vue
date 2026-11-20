<script setup lang="ts">
import FormField from '@/components/app/FormField.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import SelectInput from '@/components/app/SelectInput.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Plus, Trash2 } from 'lucide-vue-next';

type Variant = {
    id?: number | null;
    name: string;
    sku: string;
    barcode: string | null;
    selling_price: string | number | null;
    is_active: boolean;
};

const props = defineProps<{
    item: Record<string, any> | null;
    brands: { id: number; name: string }[];
    categories: { id: number; name: string }[];
    units: { code: string; name: string }[];
}>();

const i = props.item;
const form = useForm({
    name: i?.name ?? '',
    sku: i?.sku ?? '',
    barcode: i?.barcode ?? '',
    type: i?.type ?? 'standard',
    status: i?.status ?? 'active',
    brand_id: (i?.brand_id ?? '') as string | number,
    unit: i?.unit ?? 'pcs',
    selling_price: i?.selling_price ?? 0,
    purchasing_price: i?.purchasing_price ?? 0,
    reorder_level: i?.reorder_level ?? 0,
    available_in_pos: i?.available_in_pos ?? true,
    available_in_ecommerce: i?.available_in_ecommerce ?? false,
    is_saleable: i?.is_saleable ?? true,
    is_purchaseable: i?.is_purchaseable ?? true,
    is_returnable: i?.is_returnable ?? true,
    is_serialized: i?.is_serialized ?? false,
    is_track_inventory: i?.is_track_inventory ?? true,
    featured: i?.featured ?? false,
    category_ids: (i?.category_ids ?? []) as number[],
    variants: (i?.variants ?? []) as Variant[],
});

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Item', href: '/modules/item/items' },
    { title: 'Items', href: route('item.items.index') },
    { title: i ? `Edit ${i.sku}` : 'Add item', href: '#' },
];

const flags: [string, string][] = [
    ['available_in_pos', 'Available in POS'],
    ['available_in_ecommerce', 'Available online'],
    ['is_saleable', 'Can be sold'],
    ['is_purchaseable', 'Can be purchased'],
    ['is_returnable', 'Can be returned'],
    ['is_serialized', 'Track serial numbers'],
    ['is_track_inventory', 'Track inventory'],
    ['featured', 'Featured'],
];

function addVariant() {
    form.variants.push({ name: '', sku: form.sku ? `${form.sku}-V${form.variants.length + 1}` : '', barcode: '', selling_price: '', is_active: true });
}

function toggleCategory(id: number, on: boolean) {
    form.category_ids = on ? [...new Set([...form.category_ids, id])] : form.category_ids.filter((c) => c !== id);
}

function submit() {
    form.transform((d) => ({ ...d, brand_id: d.brand_id === '' ? null : d.brand_id }));
    if (i) form.put(route('item.items.update', i.id));
    else form.post(route('item.items.store'));
}
</script>

<template>
    <Head :title="item ? 'Edit item' : 'Add item'" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <form class="flex flex-1 flex-col gap-5 p-4" @submit.prevent="submit">
            <PageHeader :title="item ? `Edit item: ${item.name}` : 'Add item'">
                <Button type="button" variant="outline" as-child><Link :href="route('item.items.index')">Cancel</Link></Button>
                <Button type="submit" :disabled="form.processing">Save item</Button>
            </PageHeader>

            <section class="grid gap-4 rounded-lg border bg-card p-4 md:grid-cols-2">
                <h2 class="font-medium md:col-span-2">Basics</h2>
                <FormField label="Name" :error="form.errors.name" required class="md:col-span-2"><Input v-model="form.name" /></FormField>
                <FormField label="SKU" :error="form.errors.sku" required><Input v-model="form.sku" /></FormField>
                <FormField label="Barcode" :error="form.errors.barcode"><Input v-model="form.barcode" /></FormField>
                <FormField label="Brand" :error="form.errors.brand_id">
                    <SelectInput v-model="form.brand_id">
                        <option value="">No brand</option>
                        <option v-for="b in brands" :key="b.id" :value="b.id">{{ b.name }}</option>
                    </SelectInput>
                </FormField>
                <FormField label="Unit" :error="form.errors.unit">
                    <SelectInput v-model="form.unit">
                        <option v-for="u in units" :key="u.code" :value="u.code">{{ u.name }} ({{ u.code }})</option>
                    </SelectInput>
                </FormField>
                <FormField label="Type" :error="form.errors.type">
                    <SelectInput v-model="form.type">
                        <option value="standard">Standard</option>
                        <option value="service">Service</option>
                        <option value="package">Package</option>
                    </SelectInput>
                </FormField>
                <FormField label="Status" :error="form.errors.status">
                    <SelectInput v-model="form.status">
                        <option value="active">Active</option>
                        <option value="draft">Draft</option>
                        <option value="inactive">Inactive</option>
                    </SelectInput>
                </FormField>
            </section>

            <section class="grid gap-4 rounded-lg border bg-card p-4 md:grid-cols-3">
                <h2 class="font-medium md:col-span-3">Pricing and stock</h2>
                <FormField label="Selling price (৳)" :error="form.errors.selling_price" required><Input v-model="form.selling_price" type="number" step="0.01" min="0" /></FormField>
                <FormField label="Purchase price (৳)" :error="form.errors.purchasing_price" required><Input v-model="form.purchasing_price" type="number" step="0.01" min="0" /></FormField>
                <FormField label="Reorder level" :error="form.errors.reorder_level" hint="Low-stock alert at or below this."><Input v-model="form.reorder_level" type="number" min="0" /></FormField>
            </section>

            <section class="rounded-lg border bg-card p-4">
                <h2 class="mb-3 font-medium">Categories</h2>
                <div class="flex flex-wrap gap-x-5 gap-y-2 text-sm">
                    <label v-for="c in categories" :key="c.id" class="flex items-center gap-2">
                        <input type="checkbox" class="size-4 rounded border-input" :checked="form.category_ids.includes(c.id)" @change="toggleCategory(c.id, ($event.target as HTMLInputElement).checked)" />
                        {{ c.name }}
                    </label>
                </div>
            </section>

            <section class="rounded-lg border bg-card p-4">
                <h2 class="mb-3 font-medium">Options</h2>
                <div class="grid gap-2 text-sm sm:grid-cols-2 lg:grid-cols-4">
                    <label v-for="[key, label] in flags" :key="key" class="flex items-center gap-2">
                        <input v-model="(form as any)[key]" type="checkbox" class="size-4 rounded border-input" /> {{ label }}
                    </label>
                </div>
            </section>

            <section class="rounded-lg border bg-card p-4">
                <div class="mb-3 flex items-center justify-between">
                    <h2 class="font-medium">Variants</h2>
                    <Button type="button" variant="outline" size="sm" @click="addVariant"><Plus /> Add variant</Button>
                </div>
                <p v-if="!form.variants.length" class="text-sm text-muted-foreground">No variants: the item is sold as a single SKU.</p>
                <div v-for="(v, idx) in form.variants" :key="idx" class="mb-3 grid items-start gap-2 md:grid-cols-[1.4fr_1fr_1fr_0.8fr_auto]">
                    <FormField label="Name" :error="(form.errors as any)[`variants.${idx}.name`]"><Input v-model="v.name" placeholder="e.g. Black / Red switch" /></FormField>
                    <FormField label="SKU" :error="(form.errors as any)[`variants.${idx}.sku`]"><Input v-model="v.sku" /></FormField>
                    <FormField label="Barcode" :error="(form.errors as any)[`variants.${idx}.barcode`]"><Input v-model="(v.barcode as string)" /></FormField>
                    <FormField label="Price (optional)"><Input v-model="(v.selling_price as string)" type="number" step="0.01" min="0" /></FormField>
                    <Button type="button" variant="ghost" size="icon" class="mt-6 text-destructive" @click="form.variants.splice(idx, 1)"><Trash2 /></Button>
                </div>
            </section>
        </form>
    </AppLayout>
</template>
