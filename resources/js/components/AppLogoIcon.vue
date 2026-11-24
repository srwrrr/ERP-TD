<script setup lang="ts">
import type { HTMLAttributes } from 'vue';

defineOptions({
    inheritAttrs: false,
});

interface Props {
    className?: HTMLAttributes['class'];
}

defineProps<Props>();
</script>

<template>
    <!-- TD ERP mark: three stacked shelves (a simple stock/catalogue motif). Uses currentColor. -->
    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" :class="className" v-bind="$attrs" aria-hidden="true">
        <rect x="3" y="4" width="18" height="4" rx="1.5" fill="currentColor" />
        <rect x="3" y="10" width="12" height="4" rx="1.5" fill="currentColor" opacity="0.8" />
        <rect x="3" y="16" width="15" height="4" rx="1.5" fill="currentColor" opacity="0.6" />
    </svg>
</template>
