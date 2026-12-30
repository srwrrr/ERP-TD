<script setup lang="ts">
import type { Paginated } from '@/types';
import { Link } from '@inertiajs/vue3';

defineProps<{ paginator: Paginated<unknown> }>();
</script>

<template>
    <div v-if="paginator.last_page > 1" class="flex flex-wrap items-center justify-between gap-2 text-sm text-muted-foreground">
        <span>Showing {{ paginator.from }}–{{ paginator.to }} of {{ paginator.total }}</span>
        <nav class="flex flex-wrap gap-1">
            <template v-for="(l, i) in paginator.links" :key="i">
                <Link
                    v-if="l.url"
                    :href="l.url"
                    preserve-scroll
                    class="rounded-md border px-3 py-1.5 transition-colors hover:bg-accent"
                    :class="l.active ? 'border-primary bg-primary text-primary-foreground hover:bg-primary' : 'bg-card'"
                >
                    <span v-html="l.label" />
                </Link>
                <span v-else class="rounded-md border px-3 py-1.5 opacity-40" v-html="l.label" />
            </template>
        </nav>
    </div>
</template>
