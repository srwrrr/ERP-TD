<script setup lang="ts">
import DataTable from '@/components/app/DataTable.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import Pagination from '@/components/app/Pagination.vue';
import SelectInput from '@/components/app/SelectInput.vue';
import { Input } from '@/components/ui/input';
import { useFilters } from '@/composables/useFilters';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDateTime } from '@/lib/format';
import type { BreadcrumbItem, Paginated } from '@/types';
import { Head } from '@inertiajs/vue3';
import { CircleAlert, ShieldCheck } from 'lucide-vue-next';

interface Entry {
    id: number;
    at: string;
    warehouse: string;
    item: string;
    sku: string | null;
    variant: string | null;
    delta: number;
    balance: number;
    type: string;
    reference: string | null;
    by: string | null;
}
interface Problem {
    problem: string;
    warehouse_id: number;
    item_id: number;
    on_hand: number;
    ledger_total: number;
}

const props = defineProps<{
    entries: Paginated<Entry>;
    integrity: { ok: boolean; count: number; problems: Problem[] };
    warehouses: { id: number; name: string }[];
    types: string[];
    filters: { search?: string; warehouse_id?: string; type?: string };
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Inventory', href: '/modules/inventory/stock-summary' },
    { title: 'Stock Ledger', href: '/modules/inventory/stock-ledger' },
];
const filters = useFilters(
    { search: props.filters.search ?? '', warehouse_id: props.filters.warehouse_id ?? '', type: props.filters.type ?? '' },
    route('inventory.ledger.index'),
);
const label = (t: string) => t.replace(/_/g, ' ');
</script>

<template>
    <Head title="Stock Ledger" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-5 p-4">
            <PageHeader title="Stock Ledger" description="Every stock movement, append-only. Entries can never be edited or deleted." />

            <div
                class="flex items-start gap-3 rounded-lg border p-4 text-sm"
                :class="integrity.ok ? 'border-emerald-500/40 bg-emerald-500/10' : 'border-destructive/40 bg-destructive/10'"
            >
                <ShieldCheck v-if="integrity.ok" class="mt-0.5 size-5 text-emerald-600" />
                <CircleAlert v-else class="mt-0.5 size-5 text-destructive" />
                <div>
                    <p class="font-medium">
                        {{
                            integrity.ok
                                ? 'Ledger and stock quantities agree.'
                                : `${integrity.count} discrepancies between the ledger and stock quantities.`
                        }}
                    </p>
                    <ul v-if="!integrity.ok" class="mt-1 list-disc pl-5 text-muted-foreground">
                        <li v-for="(p, i) in integrity.problems" :key="i">
                            {{ label(p.problem) }}: warehouse {{ p.warehouse_id }}, item {{ p.item_id }} — stock says {{ p.on_hand }}, ledger says
                            {{ p.ledger_total }}
                        </li>
                    </ul>
                </div>
            </div>

            <div class="flex flex-wrap gap-2">
                <Input v-model="filters.search" placeholder="Search item or SKU" class="w-60" />
                <SelectInput v-model="filters.warehouse_id" class="w-52">
                    <option value="">All warehouses</option>
                    <option v-for="w in warehouses" :key="w.id" :value="w.id">{{ w.name }}</option>
                </SelectInput>
                <SelectInput v-model="filters.type" class="w-48">
                    <option value="">All types</option>
                    <option v-for="t in types" :key="t" :value="t" class="capitalize">{{ label(t) }}</option>
                </SelectInput>
            </div>

            <DataTable :empty="!entries.data.length" empty-text="No stock movements yet.">
                <thead>
                    <tr>
                        <th>When</th>
                        <th>Item</th>
                        <th>Warehouse</th>
                        <th>Type</th>
                        <th>Change</th>
                        <th>Balance</th>
                        <th>Document</th>
                        <th>By</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="e in entries.data" :key="e.id">
                        <td class="whitespace-nowrap text-muted-foreground">{{ formatDateTime(e.at) }}</td>
                        <td>
                            <div class="font-medium">
                                {{ e.item }}<span v-if="e.variant" class="text-muted-foreground"> · {{ e.variant }}</span>
                            </div>
                            <div class="font-mono text-xs text-muted-foreground">{{ e.sku }}</div>
                        </td>
                        <td>{{ e.warehouse }}</td>
                        <td class="capitalize">{{ label(e.type) }}</td>
                        <td class="font-semibold tabular-nums" :class="e.delta < 0 ? 'text-destructive' : 'text-emerald-600'">
                            {{ e.delta > 0 ? '+' : '' }}{{ e.delta }}
                        </td>
                        <td class="tabular-nums">{{ e.balance }}</td>
                        <td class="font-mono text-xs">{{ e.reference ?? '—' }}</td>
                        <td>{{ e.by ?? '—' }}</td>
                    </tr>
                </tbody>
            </DataTable>
            <Pagination :paginator="entries" />
        </div>
    </AppLayout>
</template>
