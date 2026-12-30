<script setup lang="ts">
import DataTable from '@/components/app/DataTable.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import Pagination from '@/components/app/Pagination.vue';
import SelectInput from '@/components/app/SelectInput.vue';
import StatusBadge from '@/components/app/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useCan } from '@/composables/useCan';
import { useFilters } from '@/composables/useFilters';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem, Paginated } from '@/types';
import { Head, Link, router } from '@inertiajs/vue3';
import { Pencil, Plus, Trash2 } from 'lucide-vue-next';

interface Role {
    id: number;
    name: string;
    slug: string;
    description: string | null;
    is_system: boolean;
    is_default: boolean;
    users_count: number;
    permissions_count: number;
}

const props = defineProps<{
    roles: Paginated<Role>;
    stats: { total: number; system: number; custom: number; default: number };
    filters: { search?: string; type?: string };
}>();

const can = useCan();
const breadcrumbs: BreadcrumbItem[] = [
    { title: 'ACL', href: '/modules/acl/role-management' },
    { title: 'Role Management', href: '/modules/acl/role-management' },
];

const filters = useFilters({ search: props.filters.search ?? '', type: props.filters.type ?? '' }, route('acl.roles.index'));

function remove(role: Role) {
    if (confirm(`Delete role "${role.name}"?`)) router.delete(route('acl.roles.destroy', role.id), { preserveScroll: true });
}
</script>

<template>
    <Head title="Role Management" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-5 p-4">
            <PageHeader title="Role Management" description="Roles decide which screens and actions a user can use.">
                <Button v-if="can('acl.role-management.create')" as-child>
                    <Link :href="route('acl.roles.create')"><Plus /> Add role</Link>
                </Button>
            </PageHeader>

            <div class="grid gap-3 sm:grid-cols-4">
                <div
                    v-for="(label, key) in { total: 'Total roles', system: 'System roles', custom: 'Custom roles', default: 'Default roles' }"
                    :key="key"
                    class="rounded-xl border bg-card p-3 shadow-sm"
                >
                    <div class="text-xs text-muted-foreground">{{ label }}</div>
                    <div class="text-2xl font-semibold">{{ stats[key] }}</div>
                </div>
            </div>

            <div class="flex flex-wrap gap-2">
                <Input v-model="filters.search" placeholder="Search roles…" class="max-w-xs" />
                <SelectInput v-model="filters.type" class="w-40">
                    <option value="">All types</option>
                    <option value="system">System</option>
                    <option value="custom">Custom</option>
                </SelectInput>
            </div>

            <DataTable :empty="!roles.data.length" empty-text="No roles found.">
                <thead>
                    <tr>
                        <th>Role</th>
                        <th>Type</th>
                        <th>Users</th>
                        <th>Permissions</th>
                        <th>Default</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="r in roles.data" :key="r.id">
                        <td>
                            <div class="font-medium">{{ r.name }}</div>
                            <div class="text-xs text-muted-foreground">{{ r.description ?? r.slug }}</div>
                        </td>
                        <td><StatusBadge :value="r.is_system ? 'system' : 'custom'" /></td>
                        <td>{{ r.users_count }}</td>
                        <td>{{ r.permissions_count }}</td>
                        <td>{{ r.is_default ? 'Yes' : 'No' }}</td>
                        <td class="text-right">
                            <div class="flex justify-end gap-1">
                                <Button v-if="can('acl.role-management.update')" as-child variant="ghost" size="icon">
                                    <Link :href="route('acl.roles.edit', r.id)"><Pencil /></Link>
                                </Button>
                                <Button
                                    v-if="can('acl.role-management.delete') && !r.is_system"
                                    variant="ghost"
                                    size="icon"
                                    class="text-destructive"
                                    @click="remove(r)"
                                >
                                    <Trash2 />
                                </Button>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </DataTable>

            <Pagination :paginator="roles" />
        </div>
    </AppLayout>
</template>
