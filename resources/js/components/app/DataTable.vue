<script setup lang="ts">
/** Styled table shell. Pass <thead>/<tbody> content through the default slot. */
defineProps<{ empty?: boolean; emptyText?: string }>();
</script>

<template>
    <div class="overflow-x-auto rounded-xl border bg-card shadow-sm">
        <table
            class="w-full text-left text-sm [&_td]:px-4 [&_td]:py-3 [&_td]:align-middle [&_th]:whitespace-nowrap [&_th]:border-b [&_th]:bg-muted/60 [&_th]:px-4 [&_th]:py-2.5 [&_th]:text-[11px] [&_th]:font-semibold [&_th]:uppercase [&_th]:tracking-wider [&_th]:text-muted-foreground [&_tbody_tr:not(:first-child)]:border-t [&_tbody_tr]:transition-colors [&_tbody_tr:hover]:bg-accent/40"
        >
            <slot />
        </table>
        <p v-if="empty" class="px-4 py-12 text-center text-sm text-muted-foreground">{{ emptyText ?? 'Nothing to show.' }}</p>
    </div>
</template>
