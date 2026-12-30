<script setup lang="ts">
import DataTable from '@/components/app/DataTable.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import QualityScore from '@/components/app/QualityScore.vue';
import StatusBadge from '@/components/app/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { useCan } from '@/composables/useCan';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/vue3';
import { Download } from 'lucide-vue-next';
import { computed, ref } from 'vue';

interface Summary {
    items: number;
    scored: number;
    average: number | null;
    perfect: number;
    live: number;
    blocked: number;
    open_errors: number;
    open_warnings: number;
}
interface RuleRow {
    id: number;
    rule: string;
    category: string;
    severity: string;
    active: boolean;
    open: number;
    dismissed: number;
}
interface Blocked {
    id: number;
    name: string;
    sku: string;
    score: string | null;
    errors: number;
    review_status: string;
    reason: string;
}

const props = defineProps<{
    summary: Summary;
    distribution: { band: string; items: number }[];
    byRule: RuleRow[];
    blocked: Blocked[];
    weekly: { week: string; opened: number; closed: number }[];
}>();

const can = useCan();
const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Item', href: '/modules/item/items' },
    { title: 'Quality Dashboard', href: '/modules/item/quality-dashboard' },
];

// Score distribution: one series, so one hue and no legend; the title names it.
const distMax = computed(() => Math.max(1, ...props.distribution.map((d) => d.items)));
const hoverBand = ref<number | null>(null);

// Opened vs closed per week: two series, legend + table view.
const weekMax = computed(() => Math.max(1, ...props.weekly.flatMap((w) => [w.opened, w.closed])));
const hoverWeek = ref<number | null>(null);
const showWeekTable = ref(false);
const weekLabel = (iso: string) => new Date(`${iso}T00:00:00`).toLocaleDateString(undefined, { day: 'numeric', month: 'short' });

const openRules = computed(() => props.byRule.filter((r) => r.open > 0 || r.dismissed > 0));
</script>

<template>
    <Head title="Quality Dashboard" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="viz-root flex flex-1 flex-col gap-5 p-4">
            <PageHeader
                title="Quality Dashboard"
                description="How complete and correct the catalogue is, what blocks items from the website, and whether issues are being fixed."
            >
                <template v-if="can('item.quality-dashboard.export')">
                    <Button variant="outline" as="a" :href="route('item.quality-dashboard.export', 'items')"><Download /> Items CSV</Button>
                    <Button variant="outline" as="a" :href="route('item.quality-dashboard.export', 'issues')"><Download /> Issues CSV</Button>
                </template>
            </PageHeader>

            <!-- Headline numbers -->
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <div class="rounded-xl border bg-card p-3 shadow-sm">
                    <div class="text-xs text-muted-foreground">Average score</div>
                    <div class="text-2xl font-semibold tabular-nums">{{ summary.average ?? '—' }}</div>
                    <div class="text-xs text-muted-foreground">{{ summary.perfect }} of {{ summary.scored }} scored items at 100</div>
                </div>
                <Link
                    :href="route('item.quality-issues.index', { severity: 'error' })"
                    class="rounded-xl border bg-card p-3 shadow-sm hover:bg-accent"
                >
                    <div class="text-xs text-muted-foreground">Open errors</div>
                    <div class="text-2xl font-semibold tabular-nums">{{ summary.open_errors }}</div>
                    <div class="text-xs text-muted-foreground">keep items off the website</div>
                </Link>
                <Link
                    :href="route('item.quality-issues.index', { severity: 'warning' })"
                    class="rounded-xl border bg-card p-3 shadow-sm hover:bg-accent"
                >
                    <div class="text-xs text-muted-foreground">Open warnings</div>
                    <div class="text-2xl font-semibold tabular-nums">{{ summary.open_warnings }}</div>
                    <div class="text-xs text-muted-foreground">lower the score only</div>
                </Link>
                <div class="rounded-xl border bg-card p-3 shadow-sm">
                    <div class="text-xs text-muted-foreground">Live on website</div>
                    <div class="text-2xl font-semibold tabular-nums">{{ summary.live }}</div>
                    <div class="text-xs text-muted-foreground">{{ summary.blocked }} more marked online but blocked</div>
                </div>
            </div>

            <div class="grid gap-4 lg:grid-cols-2">
                <!-- Score distribution -->
                <section class="rounded-xl border bg-card p-4 shadow-sm">
                    <h2 class="font-medium">Items by quality score</h2>
                    <p class="mb-4 text-xs text-muted-foreground">{{ summary.items }} items in total</p>
                    <div class="flex h-44 items-end gap-3" role="img" :aria-label="distribution.map((d) => `${d.band}: ${d.items} items`).join(', ')">
                        <div
                            v-for="(d, i) in distribution"
                            :key="d.band"
                            class="relative flex h-full flex-1 flex-col items-center justify-end"
                            @mouseenter="hoverBand = i"
                            @mouseleave="hoverBand = null"
                        >
                            <span class="mb-1 text-xs tabular-nums text-muted-foreground">{{ d.items }}</span>
                            <div
                                class="w-full max-w-12 rounded-t-[4px] transition-opacity"
                                :class="[
                                    d.band === 'No rule applies' ? 'bg-muted-foreground/40' : 'bg-[#2a78d6] dark:bg-[#3987e5]',
                                    hoverBand !== null && hoverBand !== i ? 'opacity-60' : '',
                                ]"
                                :style="{ height: `${(d.items / distMax) * 100}%`, minHeight: d.items ? '2px' : '0' }"
                            />
                            <div
                                v-if="hoverBand === i"
                                class="pointer-events-none absolute bottom-full z-10 mb-1 whitespace-nowrap rounded-md border bg-popover px-2 py-1 text-xs shadow"
                            >
                                Score {{ d.band }}: <strong>{{ d.items }}</strong> item{{ d.items === 1 ? '' : 's' }}
                            </div>
                        </div>
                    </div>
                    <div class="mt-1 flex gap-3 border-t pt-1">
                        <span v-for="d in distribution" :key="d.band" class="flex-1 text-center text-xs text-muted-foreground">{{ d.band }}</span>
                    </div>
                </section>

                <!-- Opened vs closed per week -->
                <section class="rounded-xl border bg-card p-4 shadow-sm">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <h2 class="font-medium">Issues opened and closed per week</h2>
                            <div class="mt-1 flex gap-4 text-xs text-muted-foreground">
                                <span class="flex items-center gap-1.5"
                                    ><span class="size-2.5 rounded-sm bg-[#2a78d6] dark:bg-[#3987e5]" /> Opened</span
                                >
                                <span class="flex items-center gap-1.5"
                                    ><span class="size-2.5 rounded-sm bg-[#eb6834] dark:bg-[#d95926]" /> Closed</span
                                >
                            </div>
                        </div>
                        <Button variant="ghost" size="sm" @click="showWeekTable = !showWeekTable">{{ showWeekTable ? 'Chart' : 'Table' }}</Button>
                    </div>
                    <DataTable v-if="showWeekTable" class="mt-3" :empty="false">
                        <thead>
                            <tr>
                                <th>Week of</th>
                                <th class="text-right">Opened</th>
                                <th class="text-right">Closed</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="w in weekly" :key="w.week">
                                <td>{{ weekLabel(w.week) }}</td>
                                <td class="text-right tabular-nums">{{ w.opened }}</td>
                                <td class="text-right tabular-nums">{{ w.closed }}</td>
                            </tr>
                        </tbody>
                    </DataTable>
                    <template v-else>
                        <div
                            class="mt-4 flex h-40 items-end gap-2"
                            role="img"
                            :aria-label="weekly.map((w) => `Week of ${w.week}: ${w.opened} opened, ${w.closed} closed`).join('; ')"
                        >
                            <div
                                v-for="(w, i) in weekly"
                                :key="w.week"
                                class="relative flex h-full flex-1 items-end justify-center gap-[2px]"
                                @mouseenter="hoverWeek = i"
                                @mouseleave="hoverWeek = null"
                            >
                                <div
                                    class="w-1/3 max-w-5 rounded-t-[4px] bg-[#2a78d6] dark:bg-[#3987e5]"
                                    :style="{ height: `${(w.opened / weekMax) * 100}%`, minHeight: w.opened ? '2px' : '0' }"
                                />
                                <div
                                    class="w-1/3 max-w-5 rounded-t-[4px] bg-[#eb6834] dark:bg-[#d95926]"
                                    :style="{ height: `${(w.closed / weekMax) * 100}%`, minHeight: w.closed ? '2px' : '0' }"
                                />
                                <div
                                    v-if="hoverWeek === i"
                                    class="pointer-events-none absolute bottom-full z-10 mb-1 whitespace-nowrap rounded-md border bg-popover px-2 py-1 text-xs shadow"
                                >
                                    Week of {{ weekLabel(w.week) }}: <strong>{{ w.opened }}</strong> opened, <strong>{{ w.closed }}</strong> closed
                                </div>
                            </div>
                        </div>
                        <div class="mt-1 flex gap-2 border-t pt-1">
                            <span v-for="w in weekly" :key="w.week" class="flex-1 text-center text-[11px] text-muted-foreground">{{
                                weekLabel(w.week)
                            }}</span>
                        </div>
                    </template>
                </section>
            </div>

            <!-- Open issues by rule -->
            <section class="grid gap-2">
                <h2 class="font-medium">Open issues by rule</h2>
                <DataTable :empty="!openRules.length" empty-text="No open or dismissed issues.">
                    <thead>
                        <tr>
                            <th>Rule</th>
                            <th>Severity</th>
                            <th class="text-right">Open</th>
                            <th class="text-right">Dismissed</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="r in openRules" :key="r.id" :class="r.active ? '' : 'opacity-60'">
                            <td>
                                <Link :href="route('item.quality-issues.index', { rule_id: r.id })" class="font-medium hover:underline">{{
                                    r.rule
                                }}</Link>
                                <span class="text-xs text-muted-foreground"> · {{ r.category }}<template v-if="!r.active"> · off</template></span>
                            </td>
                            <td><StatusBadge :value="r.severity" /></td>
                            <td class="text-right tabular-nums">{{ r.open }}</td>
                            <td class="text-right tabular-nums">{{ r.dismissed }}</td>
                        </tr>
                    </tbody>
                </DataTable>
            </section>

            <!-- Blocked from the website -->
            <section class="grid gap-2">
                <h2 class="font-medium">Marked online but not live ({{ summary.blocked }})</h2>
                <DataTable :empty="!blocked.length" empty-text="Every item marked for the website is live.">
                    <thead>
                        <tr>
                            <th>Item</th>
                            <th>Score</th>
                            <th>Why it is not live</th>
                            <th>Review</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="b in blocked" :key="b.id">
                            <td>
                                <Link :href="route('item.items.show', b.id)" class="font-medium hover:underline">{{ b.name }}</Link>
                                <div class="text-xs text-muted-foreground">{{ b.sku }}</div>
                            </td>
                            <td><QualityScore :score="b.score" /></td>
                            <td :class="b.errors ? 'text-destructive' : ''">{{ b.reason }}</td>
                            <td><StatusBadge :value="b.review_status" :labels="{ in_review: 'In review', needs_changes: 'Needs changes' }" /></td>
                        </tr>
                    </tbody>
                </DataTable>
                <p v-if="summary.blocked > blocked.length" class="text-xs text-muted-foreground">
                    Showing the first {{ blocked.length }}. The Items CSV lists them all.
                </p>
            </section>
        </div>
    </AppLayout>
</template>
