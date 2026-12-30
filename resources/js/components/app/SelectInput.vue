<script setup lang="ts">
import { cn } from '@/lib/utils';
import type { HTMLAttributes } from 'vue';

defineProps<{ modelValue?: string | number | null; class?: HTMLAttributes['class'] }>();
defineEmits<{ 'update:modelValue': [value: string] }>();
</script>

<template>
    <select
        :value="modelValue ?? ''"
        :class="
            cn(
                'flex h-10 w-full rounded-md border border-input bg-background px-3 py-2 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:opacity-50',
                $props.class,
            )
        "
        @change="$emit('update:modelValue', ($event.target as HTMLSelectElement).value)"
    >
        <slot />
    </select>
</template>
