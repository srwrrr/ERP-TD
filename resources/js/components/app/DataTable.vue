<script setup lang="ts">
/** Styled table shell. Pass <thead>/<tbody> content through the default slot. */
defineProps<{ empty?: boolean; emptyText?: string }>();
</script>

<template>
    <div class="overflow-x-auto rounded-lg border bg-card">
        <table
            class="w-full text-left text-sm [&_td]:px-4 [&_td]:py-3 [&_td]:align-middle [&_th]:whitespace-nowrap [&_th]:bg-muted/50 [&_th]:px-4 [&_th]:py-2.5 [&_th]:text-xs [&_th]:font-medium [&_th]:uppercase [&_th]:tracking-wide [&_th]:text-muted-foreground [&_tbody_tr]:border-t [&_tbody_tr:hover]:bg-muted/30"
        >
            <slot />
        </table>
        <p v-if="empty" class="px-4 py-10 text-center text-sm text-muted-foreground">{{ emptyText ?? 'Nothing to show.' }}</p>
    </div>
</template>
