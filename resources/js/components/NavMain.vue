<script setup lang="ts">
import { Collapsible, CollapsibleContent, CollapsibleTrigger } from '@/components/ui/collapsible';
import {
    SidebarGroup,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarMenuSub,
    SidebarMenuSubButton,
    SidebarMenuSubItem,
} from '@/components/ui/sidebar';
import type { SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/vue3';
import { ChevronRight, LayoutGrid, Monitor, Package, Receipt, Shield, ShoppingCart, Users, Warehouse } from 'lucide-vue-next';
import { computed, type Component } from 'vue';

const page = usePage<SharedData>();
const modules = computed(() => page.props.modules ?? []);
const path = computed(() => page.url.split('?')[0]);

const isActive = (url: string) => path.value === url || path.value.startsWith(url + '/');
const moduleActive = (m: { screens: { url: string }[] }) => m.screens.some((s) => isActive(s.url));

// Icon names come from App\Support\ModuleRegistry.
const icons: Record<string, Component> = {
    shield: Shield,
    package: Package,
    warehouse: Warehouse,
    users: Users,
    receipt: Receipt,
    'shopping-cart': ShoppingCart,
    monitor: Monitor,
};
</script>

<template>
    <SidebarGroup class="px-2 py-1">
        <SidebarMenu class="gap-0.5">
            <SidebarMenuItem>
                <SidebarMenuButton as-child :is-active="path === '/dashboard'" tooltip="Dashboard">
                    <Link href="/dashboard">
                        <LayoutGrid />
                        <span>Dashboard</span>
                    </Link>
                </SidebarMenuButton>
            </SidebarMenuItem>

            <!-- One collapsible group per module; the group holding the current page starts open. -->
            <Collapsible v-for="m in modules" :key="m.slug" as-child :default-open="moduleActive(m)" class="group/collapsible">
                <SidebarMenuItem>
                    <CollapsibleTrigger as-child>
                        <SidebarMenuButton :tooltip="m.name" :class="moduleActive(m) ? 'font-medium text-sidebar-accent-foreground' : ''">
                            <component :is="icons[m.icon] ?? LayoutGrid" />
                            <span>{{ m.name }}</span>
                            <ChevronRight class="ml-auto transition-transform duration-200 group-data-[state=open]/collapsible:rotate-90" />
                        </SidebarMenuButton>
                    </CollapsibleTrigger>
                    <CollapsibleContent>
                        <SidebarMenuSub>
                            <SidebarMenuSubItem v-for="s in m.screens" :key="s.url">
                                <SidebarMenuSubButton as-child :is-active="isActive(s.url)">
                                    <Link :href="s.url">
                                        <span>{{ s.name }}</span>
                                    </Link>
                                </SidebarMenuSubButton>
                            </SidebarMenuSubItem>
                        </SidebarMenuSub>
                    </CollapsibleContent>
                </SidebarMenuItem>
            </Collapsible>
        </SidebarMenu>
    </SidebarGroup>
</template>
