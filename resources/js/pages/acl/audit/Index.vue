<script setup lang="ts">
import DataTable from '@/components/app/DataTable.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import Pagination from '@/components/app/Pagination.vue';
import SelectInput from '@/components/app/SelectInput.vue';
import { Input } from '@/components/ui/input';
import { useFilters } from '@/composables/useFilters';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDateTime } from '@/lib/format';
import type { BreadcrumbItem, Paginated } from '@/types';
import { Head } from '@inertiajs/vue3';

interface Log {
    id: number;
    event: string;
    description: string | null;
    subject: string | null;
    properties: Record<string, unknown> | null;
    ip: string | null;
    user: string | null;
    at: string;
}

const props = defineProps<{ logs: Paginated<Log>; events: string[]; filters: { search?: string; event?: string } }>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'ACL', href: '/modules/acl/role-management' },
    { title: 'Audit Logs', href: '/modules/acl/audit-logs' },
];

const filters = useFilters({ search: props.filters.search ?? '', event: props.filters.event ?? '' }, route('acl.audit.index'));
</script>

<template>
    <Head title="Audit Logs" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-5 p-4">
            <PageHeader title="Audit Logs" description="Who did what, and when. Logins, role changes, catalog and stock actions." />

            <div class="flex flex-wrap gap-2">
                <Input v-model="filters.search" placeholder="Search description or event…" class="max-w-xs" />
                <SelectInput v-model="filters.event" class="w-44">
                    <option value="">All events</option>
                    <option v-for="e in events" :key="e" :value="e">{{ e }}</option>
                </SelectInput>
            </div>

            <DataTable :empty="!logs.data.length" empty-text="No log entries.">
                <thead>
                    <tr>
                        <th>When</th>
                        <th>User</th>
                        <th>Event</th>
                        <th>Description</th>
                        <th>Subject</th>
                        <th>IP</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="l in logs.data" :key="l.id">
                        <td class="whitespace-nowrap text-muted-foreground">{{ formatDateTime(l.at) }}</td>
                        <td>{{ l.user ?? 'System' }}</td>
                        <td>
                            <code class="rounded bg-muted px-1.5 py-0.5 text-xs">{{ l.event }}</code>
                        </td>
                        <td class="max-w-md">
                            <div>{{ l.description }}</div>
                            <div v-if="l.properties" class="truncate text-xs text-muted-foreground" :title="JSON.stringify(l.properties)">
                                {{ JSON.stringify(l.properties) }}
                            </div>
                        </td>
                        <td class="whitespace-nowrap">{{ l.subject ?? '—' }}</td>
                        <td class="text-muted-foreground">{{ l.ip }}</td>
                    </tr>
                </tbody>
            </DataTable>

            <Pagination :paginator="logs" />
        </div>
    </AppLayout>
</template>
