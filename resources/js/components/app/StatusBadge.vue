<script setup lang="ts">
import { computed } from 'vue';

const props = defineProps<{ value: string | boolean; labels?: Record<string, string> }>();

const key = computed(() => (typeof props.value === 'boolean' ? (props.value ? 'active' : 'inactive') : props.value));
const label = computed(() => props.labels?.[key.value] ?? key.value.replace(/_/g, ' '));

const tone: Record<string, string> = {
    active: 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-400',
    completed: 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-400',
    in_stock: 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-400',
    approved: 'bg-sky-500/15 text-sky-700 dark:text-sky-400',
    in_transit: 'bg-violet-500/15 text-violet-700 dark:text-violet-400',
    pending: 'bg-amber-500/15 text-amber-700 dark:text-amber-400',
    draft: 'bg-amber-500/15 text-amber-700 dark:text-amber-400',
    sold: 'bg-sky-500/15 text-sky-700 dark:text-sky-400',
    in_rma: 'bg-amber-500/15 text-amber-700 dark:text-amber-400',
    inactive: 'bg-muted text-muted-foreground',
    cancelled: 'bg-red-500/15 text-red-700 dark:text-red-400',
    scrapped: 'bg-red-500/15 text-red-700 dark:text-red-400',
    system: 'bg-sky-500/15 text-sky-700 dark:text-sky-400',
    custom: 'bg-muted text-muted-foreground',
    // Item Quality issues
    open: 'bg-amber-500/15 text-amber-700 dark:text-amber-400',
    in_progress: 'bg-violet-500/15 text-violet-700 dark:text-violet-400',
    resolved: 'bg-sky-500/15 text-sky-700 dark:text-sky-400',
    closed: 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-400',
    dismissed: 'bg-muted text-muted-foreground',
    error: 'bg-red-500/15 text-red-700 dark:text-red-400',
    warning: 'bg-amber-500/15 text-amber-700 dark:text-amber-400',
    // Item review
    needs_changes: 'bg-red-500/15 text-red-700 dark:text-red-400',
};
</script>

<template>
    <span
        class="inline-flex items-center gap-1.5 whitespace-nowrap rounded-full px-2 py-0.5 text-xs font-medium capitalize"
        :class="tone[key] ?? 'bg-muted text-muted-foreground'"
    >
        <span class="size-1.5 rounded-full bg-current opacity-70" aria-hidden="true" />
        {{ label }}
    </span>
</template>
