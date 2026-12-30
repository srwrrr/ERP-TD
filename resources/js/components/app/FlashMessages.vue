<script setup lang="ts">
import type { SharedData } from '@/types';
import { usePage } from '@inertiajs/vue3';
import { CheckCircle2, XCircle } from 'lucide-vue-next';
import { computed } from 'vue';

const page = usePage<SharedData>();
const flash = computed(() => page.props.flash);
</script>

<template>
    <div v-if="flash?.success || flash?.error" class="px-4 pt-4">
        <div
            v-if="flash.success"
            class="flex items-center gap-2 rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-4 py-2.5 text-sm text-emerald-700 dark:text-emerald-300"
        >
            <CheckCircle2 class="size-4 shrink-0" /> {{ flash.success }}
        </div>
        <div
            v-if="flash.error"
            class="flex items-center gap-2 rounded-lg border border-red-500/30 bg-red-500/10 px-4 py-2.5 text-sm text-red-700 dark:text-red-300"
        >
            <XCircle class="size-4 shrink-0" /> {{ flash.error }}
        </div>
    </div>
</template>
