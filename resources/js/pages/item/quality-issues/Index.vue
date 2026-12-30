<script setup lang="ts">
import DataTable from '@/components/app/DataTable.vue';
import IssueActions from '@/components/app/IssueActions.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import Pagination from '@/components/app/Pagination.vue';
import SelectInput from '@/components/app/SelectInput.vue';
import StatusBadge from '@/components/app/StatusBadge.vue';
import { Input } from '@/components/ui/input';
import { useCan } from '@/composables/useCan';
import { useFilters } from '@/composables/useFilters';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDateTime } from '@/lib/format';
import type { BreadcrumbItem, Paginated } from '@/types';
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';

interface Issue {
    id: number;
    item_id: number;
    item: string | null;
    sku: string | null;
    rule: string | null;
    category: string | null;
    severity: string;
    message: string;
    status: string;
    assignee: string | null;
    updated_at: string;
}
type Status = 'open' | 'in_progress' | 'resolved' | 'closed' | 'dismissed';

const props = defineProps<{
    issues: Paginated<Issue>;
    counts: Record<Status, number>;
    rules: { id: number; name: string }[];
    assignees: { id: number; name: string }[];
    filters: { status: string; severity?: string; rule_id?: string; mine?: string; search?: string };
}>();

const can = useCan();
const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Item', href: '/modules/item/items' },
    { title: 'Quality Issues', href: '/modules/item/quality-issues' },
];

const filters = useFilters(
    {
        status: props.filters.status,
        severity: props.filters.severity ?? '',
        rule_id: props.filters.rule_id ?? '',
        mine: props.filters.mine ?? '',
        search: props.filters.search ?? '',
    },
    route('item.quality-issues.index'),
);

// Cards and the "needs attention" total come from the same grouped count, so they always add up.
const live = computed(() => props.counts.open + props.counts.in_progress + props.counts.resolved);
const cards: { key: Status; label: string }[] = [
    { key: 'open', label: 'Open' },
    { key: 'in_progress', label: 'In progress' },
    { key: 'resolved', label: 'Resolved, awaiting recheck' },
    { key: 'dismissed', label: 'Dismissed' },
    { key: 'closed', label: 'Closed' },
];
</script>

<template>
    <Head title="Quality Issues" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-5 p-4">
            <PageHeader
                title="Quality Issues"
                :description="`${live} need attention. Each one is a rule an item fails; fixing the item closes it automatically.`"
            />

            <div class="grid gap-3 sm:grid-cols-3 lg:grid-cols-5">
                <button
                    v-for="c in cards"
                    :key="c.key"
                    type="button"
                    class="rounded-xl border bg-card p-3 text-left shadow-sm transition-colors hover:bg-accent"
                    :class="filters.status === c.key ? 'border-primary' : ''"
                    @click="filters.status = filters.status === c.key ? 'live' : c.key"
                >
                    <div class="text-xs text-muted-foreground">{{ c.label }}</div>
                    <div class="text-2xl font-semibold tabular-nums">{{ counts[c.key] }}</div>
                </button>
            </div>

            <div class="flex flex-wrap gap-2">
                <Input v-model="filters.search" placeholder="Search item name or SKU…" class="max-w-xs" />
                <SelectInput v-model="filters.status" class="w-44">
                    <option value="live">Needs attention</option>
                    <option value="open">Open</option>
                    <option value="in_progress">In progress</option>
                    <option value="resolved">Resolved</option>
                    <option value="dismissed">Dismissed</option>
                    <option value="closed">Closed</option>
                    <option value="all">All</option>
                </SelectInput>
                <SelectInput v-model="filters.severity" class="w-36">
                    <option value="">Any severity</option>
                    <option value="error">Errors</option>
                    <option value="warning">Warnings</option>
                </SelectInput>
                <SelectInput v-model="filters.rule_id" class="w-60">
                    <option value="">All rules</option>
                    <option v-for="r in rules" :key="r.id" :value="r.id">{{ r.name }}</option>
                </SelectInput>
                <label class="flex items-center gap-2 text-sm">
                    <input
                        type="checkbox"
                        class="size-4 rounded border-input"
                        :checked="filters.mine === '1'"
                        @change="filters.mine = ($event.target as HTMLInputElement).checked ? '1' : ''"
                    />
                    Assigned to me
                </label>
            </div>

            <DataTable :empty="!issues.data.length" empty-text="No issues match these filters.">
                <thead>
                    <tr>
                        <th>Item</th>
                        <th>Rule</th>
                        <th>Problem</th>
                        <th>Severity</th>
                        <th>Status</th>
                        <th>Assignee</th>
                        <th>Updated</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="i in issues.data" :key="i.id">
                        <td class="max-w-56">
                            <Link :href="route('item.items.show', i.item_id)" class="block truncate font-medium hover:underline">{{
                                i.item ?? 'Deleted item'
                            }}</Link>
                            <div class="text-xs text-muted-foreground">{{ i.sku }}</div>
                        </td>
                        <td>
                            {{ i.rule }}
                            <div class="text-xs text-muted-foreground">{{ i.category }}</div>
                        </td>
                        <td class="max-w-sm text-sm">{{ i.message }}</td>
                        <td><StatusBadge :value="i.severity" /></td>
                        <td><StatusBadge :value="i.status" /></td>
                        <td>{{ i.assignee ?? '—' }}</td>
                        <td class="whitespace-nowrap text-xs text-muted-foreground">{{ formatDateTime(i.updated_at) }}</td>
                        <td class="text-right">
                            <IssueActions v-if="can('item.quality-issues.update')" :issue="i" :assignees="assignees" />
                        </td>
                    </tr>
                </tbody>
            </DataTable>
            <Pagination :paginator="issues" />
        </div>
    </AppLayout>
</template>
