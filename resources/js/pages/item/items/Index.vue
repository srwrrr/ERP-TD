<script setup lang="ts">
import DataTable from '@/components/app/DataTable.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import Pagination from '@/components/app/Pagination.vue';
import QualityScore from '@/components/app/QualityScore.vue';
import SelectInput from '@/components/app/SelectInput.vue';
import StatusBadge from '@/components/app/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useCan } from '@/composables/useCan';
import { useFilters } from '@/composables/useFilters';
import { formatBDT } from '@/lib/format';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem, Paginated } from '@/types';
import { Head, Link, router } from '@inertiajs/vue3';
import { Pencil, Plus, Trash2 } from 'lucide-vue-next';

interface Row {
    id: number;
    name: string;
    sku: string;
    barcode: string | null;
    status: string;
    brand: string | null;
    categories: string[];
    selling_price: string;
    stock: number;
    reorder_level: number;
    is_serialized: boolean;
    has_variants: boolean;
    quality_score: string | null;
    open_issues: number;
}

const props = defineProps<{
    items: Paginated<Row>;
    summary: { total: number; active: number; serialized: number };
    brands: { id: number; name: string }[];
    categories: { id: number; name: string }[];
    filters: { search?: string; brand_id?: string; category_id?: string; status?: string };
}>();

const can = useCan();
const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Item', href: '/modules/item/items' },
    { title: 'Items', href: '/modules/item/items' },
];

const filters = useFilters(
    { search: props.filters.search ?? '', brand_id: props.filters.brand_id ?? '', category_id: props.filters.category_id ?? '', status: props.filters.status ?? '' },
    route('item.items.index'),
);

function remove(i: Row) {
    if (confirm(`Delete item "${i.name}"?`)) router.delete(route('item.items.destroy', i.id), { preserveScroll: true });
}
</script>

<template>
    <Head title="Items" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-5 p-4">
            <PageHeader title="Items" description="Your product catalog: SKUs, prices and variants.">
                <Button v-if="can('item.items.create')" as-child>
                    <Link :href="route('item.items.create')"><Plus /> Add item</Link>
                </Button>
            </PageHeader>

            <div class="grid gap-3 sm:grid-cols-3">
                <div class="rounded-lg border bg-card p-3"><div class="text-xs text-muted-foreground">Total items</div><div class="text-2xl font-semibold">{{ summary.total }}</div></div>
                <div class="rounded-lg border bg-card p-3"><div class="text-xs text-muted-foreground">Active</div><div class="text-2xl font-semibold">{{ summary.active }}</div></div>
                <div class="rounded-lg border bg-card p-3"><div class="text-xs text-muted-foreground">Serial tracked</div><div class="text-2xl font-semibold">{{ summary.serialized }}</div></div>
            </div>

            <div class="flex flex-wrap gap-2">
                <Input v-model="filters.search" placeholder="Search name, SKU or barcode…" class="max-w-xs" />
                <SelectInput v-model="filters.brand_id" class="w-44">
                    <option value="">All brands</option>
                    <option v-for="b in brands" :key="b.id" :value="b.id">{{ b.name }}</option>
                </SelectInput>
                <SelectInput v-model="filters.category_id" class="w-48">
                    <option value="">All categories</option>
                    <option v-for="c in categories" :key="c.id" :value="c.id">{{ c.name }}</option>
                </SelectInput>
                <SelectInput v-model="filters.status" class="w-36">
                    <option value="">Any status</option>
                    <option value="active">Active</option>
                    <option value="draft">Draft</option>
                    <option value="inactive">Inactive</option>
                </SelectInput>
            </div>

            <DataTable :empty="!items.data.length" empty-text="No items match your filters.">
                <thead>
                    <tr><th>Item</th><th>Brand</th><th>Price</th><th>Stock</th><th>Quality</th><th>Status</th><th class="text-right">Actions</th></tr>
                </thead>
                <tbody>
                    <tr v-for="i in items.data" :key="i.id">
                        <td class="max-w-sm">
                            <Link :href="route('item.items.show', i.id)" class="block truncate font-medium hover:underline">{{ i.name }}</Link>
                            <div class="text-xs text-muted-foreground">
                                {{ i.sku }}<span v-if="i.categories.length"> · {{ i.categories.join(', ') }}</span>
                                <span v-if="i.has_variants"> · variants</span><span v-if="i.is_serialized"> · serial</span>
                            </div>
                        </td>
                        <td>{{ i.brand ?? '—' }}</td>
                        <td class="whitespace-nowrap">{{ formatBDT(i.selling_price) }}</td>
                        <td>
                            <span :class="i.stock <= i.reorder_level ? 'font-semibold text-destructive' : ''">{{ i.stock }}</span>
                        </td>
                        <td class="whitespace-nowrap">
                            <QualityScore :score="i.quality_score" />
                            <span v-if="i.open_issues" class="ml-1 text-xs text-muted-foreground">{{ i.open_issues }} issue{{ i.open_issues === 1 ? '' : 's' }}</span>
                        </td>
                        <td><StatusBadge :value="i.status" /></td>
                        <td class="text-right">
                            <div class="flex justify-end gap-1">
                                <Button v-if="can('item.items.update')" as-child variant="ghost" size="icon">
                                    <Link :href="route('item.items.edit', i.id)"><Pencil /></Link>
                                </Button>
                                <Button v-if="can('item.items.delete')" variant="ghost" size="icon" class="text-destructive" @click="remove(i)"><Trash2 /></Button>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </DataTable>
            <Pagination :paginator="items" />
        </div>
    </AppLayout>
</template>
