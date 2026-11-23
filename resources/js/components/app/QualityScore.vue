<script setup lang="ts">
import { computed } from 'vue';

const props = defineProps<{ score: string | number | null }>();

const n = computed(() => (props.score === null ? null : Number(props.score)));
const tone = computed(() => {
    if (n.value === null) return 'bg-muted text-muted-foreground';
    if (n.value >= 90) return 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-400';
    if (n.value >= 70) return 'bg-amber-500/15 text-amber-700 dark:text-amber-400';
    return 'bg-red-500/15 text-red-700 dark:text-red-400';
});
</script>

<template>
    <span
        class="inline-flex min-w-11 justify-center rounded-full px-2 py-0.5 text-xs font-semibold tabular-nums"
        :class="tone"
        :title="n === null ? 'No rule applies to this item' : `Quality score ${n} / 100`"
    >
        {{ n === null ? '—' : Math.round(n) }}
    </span>
</template>
