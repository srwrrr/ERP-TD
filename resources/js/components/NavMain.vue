<script setup lang="ts">
import { SidebarGroup, SidebarGroupLabel, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import type { SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/vue3';
import { LayoutGrid } from 'lucide-vue-next';
import { computed } from 'vue';

const page = usePage<SharedData>();
const modules = computed(() => page.props.modules ?? []);
const path = computed(() => page.url.split('?')[0]);

const isActive = (url: string) => path.value === url || path.value.startsWith(url + '/');
</script>

<template>
    <SidebarGroup class="px-2 py-0">
        <SidebarMenu>
            <SidebarMenuItem>
                <SidebarMenuButton as-child :is-active="path === '/dashboard'">
                    <Link href="/dashboard">
                        <LayoutGrid />
                        <span>Dashboard</span>
                    </Link>
                </SidebarMenuButton>
            </SidebarMenuItem>
        </SidebarMenu>
    </SidebarGroup>

    <SidebarGroup v-for="m in modules" :key="m.slug" class="px-2 py-0">
        <SidebarGroupLabel>{{ m.name }}</SidebarGroupLabel>
        <SidebarMenu>
            <SidebarMenuItem v-for="s in m.screens" :key="s.url">
                <SidebarMenuButton as-child :is-active="isActive(s.url)" :tooltip="s.name">
                    <Link :href="s.url">
                        <span>{{ s.name }}</span>
                    </Link>
                </SidebarMenuButton>
            </SidebarMenuItem>
        </SidebarMenu>
    </SidebarGroup>
</template>
