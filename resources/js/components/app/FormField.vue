<script setup lang="ts">
defineProps<{ label: string; error?: string; hint?: string; required?: boolean }>();
</script>

<template>
    <label class="grid gap-1.5 text-sm">
        <span class="font-medium">
            {{ label }}<span v-if="required" class="text-destructive"> *</span>
        </span>
        <slot />
        <span v-if="hint && !error" class="text-xs text-muted-foreground">{{ hint }}</span>
        <span v-if="error" class="text-xs text-destructive">{{ error }}</span>
    </label>
</template>
