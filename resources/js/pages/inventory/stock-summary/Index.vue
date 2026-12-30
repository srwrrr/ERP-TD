<script setup lang="ts">
import DataTable from '@/components/app/DataTable.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import Pagination from '@/components/app/Pagination.vue';
import SelectInput from '@/components/app/SelectInput.vue';
import { Input } from '@/components/ui/input';
import { useFilters } from '@/composables/useFilters';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatNumber } from '@/lib/format';
import type { BreadcrumbItem, Paginated } from '@/types';
import { Head } from '@inertiajs/vue3';
import { ChevronDown, ChevronRight } from 'lucide-vue-next';
import { reactive } from 'vue';

interface Variant {
    id: number;
    name: string;
    sku: string;
    total: number;
    by_warehouse: Record<number, number>;
}
interface Row {
    id: number;
    name: string;
    sku: string;
    brand: string | null;
    reorder_level: number;
    total: number;
    low: boolean;
    by_warehouse: Record<number, number>;
    variants: Variant[];
}

const props = defineProps<{
    rows: Paginated<Row>;
    warehouses: { id: number; code: string; name: string }[];
    brands: { id: number; name: string }[];
    totals: { units: number; out_of_stock_lines: number; tracked: number; out_of_stock: number; low_stock: number; in_stock: number };
    filters: { search?: string; brand_id?: string };
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Inventory', href: '/modules/inventory/stock-summary' },
    { title: 'Stock Summary', href: '/modules/inventory/stock-summary' },
];
const filters = useFilters({ search: props.filters.search ?? '', brand_id: props.filters.brand_id ?? '' }, route('inventory.summary.index'));
const expanded = reactive<Record<number, boolean>>({});
</script>

<template>
    <Head title="Stock Summary" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-5 p-4">
            <PageHeader title="Stock Summary" description="On-hand quantity per item and warehouse." />

            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <div class="rounded-xl border bg-card p-3 shadow-sm">
                    <div class="text-xs text-muted-foreground">Units on hand</div>
                    <div class="text-2xl font-semibold">{{ formatNumber(totals.units) }}</div>
                </div>
                <div class="rounded-xl border bg-card p-3 shadow-sm">
                    <div class="text-xs text-muted-foreground">Out of stock (items)</div>
                    <div class="text-2xl font-semibold">{{ formatNumber(totals.out_of_stock) }}</div>
                </div>
                <div class="rounded-xl border bg-card p-3 shadow-sm">
                    <div class="text-xs text-muted-foreground">Low stock (items)</div>
                    <div class="text-2xl font-semibold">{{ formatNumber(totals.low_stock) }}</div>
                </div>
                <div
                    class="rounded-xl border bg-card p-3 shadow-sm"
                    title="Item–warehouse pairs with zero on hand. Not the same as out-of-stock items: an item can be empty in one warehouse and stocked in another."
                >
                    <div class="text-xs text-muted-foreground">Empty warehouse slots</div>
                    <div class="text-2xl font-semibold">{{ formatNumber(totals.out_of_stock_lines) }}</div>
                </div>
            </div>

            <div class="flex flex-wrap gap-2">
                <Input v-model="filters.search" placeholder="Search name or SKU…" class="max-w-xs" />
                <SelectInput v-model="filters.brand_id" class="w-44">
                    <option value="">All brands</option>
                    <option v-for="b in brands" :key="b.id" :value="b.id">{{ b.name }}</option>
                </SelectInput>
            </div>

            <DataTable :empty="!rows.data.length" empty-text="No inventory items.">
                <thead>
                    <tr>
                        <th>Item</th>
                        <th v-for="w in warehouses" :key="w.id" class="text-right" :title="w.name">{{ w.code }}</th>
                        <th class="text-right">Total</th>
                    </tr>
                </thead>
                <tbody>
                    <template v-for="r in rows.data" :key="r.id">
                        <tr>
                            <td>
                                <button
                                    v-if="r.variants.length"
                                    type="button"
                                    class="mr-1 inline-flex align-middle text-muted-foreground"
                                    @click="expanded[r.id] = !expanded[r.id]"
                                >
                                    <component :is="expanded[r.id] ? ChevronDown : ChevronRight" class="size-4" />
                                </button>
                                <span class="font-medium">{{ r.name }}</span>
                                <div class="text-xs text-muted-foreground" :class="r.variants.length ? 'pl-5' : ''">
                                    {{ r.sku }}<span v-if="r.brand"> · {{ r.brand }}</span>
                                </div>
                            </td>
                            <td v-for="w in warehouses" :key="w.id" class="text-right tabular-nums">{{ r.by_warehouse[w.id] ?? 0 }}</td>
                            <td class="text-right font-semibold tabular-nums" :class="r.low ? 'text-destructive' : ''">{{ r.total }}</td>
                        </tr>
                        <template v-if="expanded[r.id]">
                            <tr v-for="v in r.variants" :key="v.id" class="bg-muted/20 text-muted-foreground">
                                <td class="pl-10">
                                    {{ v.name }} <span class="text-xs">({{ v.sku }})</span>
                                </td>
                                <td v-for="w in warehouses" :key="w.id" class="text-right tabular-nums">{{ v.by_warehouse[w.id] ?? 0 }}</td>
                                <td class="text-right tabular-nums">{{ v.total }}</td>
                            </tr>
                        </template>
                    </template>
                </tbody>
            </DataTable>
            <Pagination :paginator="rows" />
        </div>
    </AppLayout>
</template>
