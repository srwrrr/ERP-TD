<script setup lang="ts">
import PageHeader from '@/components/app/PageHeader.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDateTime, formatNumber } from '@/lib/format';
import type { BreadcrumbItem, SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { AlertTriangle, ArrowLeftRight, Boxes, Package } from 'lucide-vue-next';
import { computed } from 'vue';

defineProps<{
    cards: { items: number; units: number; low_stock: number; out_of_stock: number; open_transfers: number } | null;
    lowStock: { id: number; name: string; sku: string; on_hand: number; reorder_level: number }[];
    recent: { id: number; description: string; user: string | null; at: string }[];
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Dashboard', href: '/dashboard' }];
const user = computed(() => usePage<SharedData>().props.auth.user);
</script>

<template>
    <Head title="Dashboard" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-6 p-4">
            <PageHeader
                :title="`Welcome, ${user.name}`"
                :description="`${user.role ?? 'No role'} · ${user.branches.map((b) => b.name).join(', ') || 'No branch'}`"
            />

            <div v-if="cards" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div class="rounded-xl border bg-card p-4 shadow-sm">
                    <div class="flex items-center gap-2 text-sm text-muted-foreground"><Package class="size-4" /> Items</div>
                    <div class="mt-2 text-3xl font-semibold">{{ formatNumber(cards.items) }}</div>
                </div>
                <div class="rounded-xl border bg-card p-4 shadow-sm">
                    <div class="flex items-center gap-2 text-sm text-muted-foreground"><Boxes class="size-4" /> Units in stock</div>
                    <div class="mt-2 text-3xl font-semibold">{{ formatNumber(cards.units) }}</div>
                </div>
                <div class="rounded-xl border bg-card p-4 shadow-sm">
                    <div class="flex items-center gap-2 text-sm text-muted-foreground"><AlertTriangle class="size-4" /> Out of stock / low stock</div>
                    <div class="mt-2 text-3xl font-semibold">
                        {{ formatNumber(cards.out_of_stock)
                        }}<span class="text-lg text-muted-foreground"> / {{ formatNumber(cards.low_stock) }}</span>
                    </div>
                </div>
                <div class="rounded-xl border bg-card p-4 shadow-sm">
                    <div class="flex items-center gap-2 text-sm text-muted-foreground"><ArrowLeftRight class="size-4" /> Open transfers</div>
                    <div class="mt-2 text-3xl font-semibold">{{ formatNumber(cards.open_transfers) }}</div>
                </div>
            </div>
            <p v-else class="rounded-xl border bg-card p-6 text-sm text-muted-foreground shadow-sm">
                Your role has no dashboard widgets yet. Use the menu on the left.
            </p>

            <div class="grid gap-4 lg:grid-cols-2">
                <section v-if="lowStock.length" class="rounded-xl border bg-card shadow-sm">
                    <h2 class="border-b px-4 py-3 font-medium">Low stock</h2>
                    <ul class="divide-y text-sm">
                        <li v-for="i in lowStock" :key="i.id" class="flex items-center justify-between gap-3 px-4 py-2.5">
                            <div class="min-w-0">
                                <div class="truncate font-medium">{{ i.name }}</div>
                                <div class="text-xs text-muted-foreground">{{ i.sku }}</div>
                            </div>
                            <div class="shrink-0 text-right">
                                <span class="font-semibold" :class="i.on_hand === 0 ? 'text-destructive' : 'text-amber-600'">{{ i.on_hand }}</span>
                                <span class="text-xs text-muted-foreground"> / reorder at {{ i.reorder_level }}</span>
                            </div>
                        </li>
                    </ul>
                    <Link href="/modules/inventory/stock-summary" class="block border-t px-4 py-2.5 text-sm text-primary hover:underline"
                        >Open stock summary</Link
                    >
                </section>

                <section v-if="recent.length" class="rounded-xl border bg-card shadow-sm">
                    <h2 class="border-b px-4 py-3 font-medium">Recent activity</h2>
                    <ul class="divide-y text-sm">
                        <li v-for="r in recent" :key="r.id" class="flex items-center justify-between gap-3 px-4 py-2.5">
                            <span class="truncate">{{ r.description }}</span>
                            <span class="shrink-0 text-xs text-muted-foreground">{{ r.user ?? 'System' }} · {{ formatDateTime(r.at) }}</span>
                        </li>
                    </ul>
                    <Link href="/modules/acl/audit-logs" class="block border-t px-4 py-2.5 text-sm text-primary hover:underline">Open audit log</Link>
                </section>
            </div>
        </div>
    </AppLayout>
</template>
