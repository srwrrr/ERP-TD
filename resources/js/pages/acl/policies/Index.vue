<script setup lang="ts">
import DataTable from '@/components/app/DataTable.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import StatusBadge from '@/components/app/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useCan } from '@/composables/useCan';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatBDT, formatDateTime } from '@/lib/format';
import type { BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/vue3';
import { reactive } from 'vue';

interface Policy {
    id: number;
    action: string;
    label: string;
    threshold: string | null;
    standard_permission: string;
    high_permission: string | null;
}
interface Entry {
    id: number;
    action: string;
    subject: string;
    amount: string;
    tier: string;
    status: string;
    requested_by: string | null;
    decided_by: string | null;
    at: string;
}

const props = defineProps<{ policies: Policy[]; history: Entry[] }>();

const can = useCan();
const breadcrumbs: BreadcrumbItem[] = [
    { title: 'ACL', href: '/modules/acl/role-management' },
    { title: 'Approval Policies', href: '/modules/acl/approval-policies' },
];
const draft = reactive<Record<number, string>>(Object.fromEntries(props.policies.map((p) => [p.id, p.threshold ?? ''])));

const save = (p: Policy) =>
    router.put(route('acl.policies.update', p.id), { threshold: draft[p.id] === '' ? null : draft[p.id] }, { preserveScroll: true });
</script>

<template>
    <Head title="Approval Policies" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-5 p-4">
            <PageHeader
                title="Approval Policies"
                description="Who may approve what. Nobody can approve their own request. Amounts above the limit need the senior permission."
            />

            <div class="grid gap-4">
                <div v-for="p in policies" :key="p.id" class="grid gap-3 rounded-xl border bg-card p-4 shadow-sm md:grid-cols-[1fr_auto]">
                    <div>
                        <h2 class="font-medium">{{ p.label }}</h2>
                        <p class="mt-1 text-sm text-muted-foreground">
                            Up to the limit: <code class="text-xs">{{ p.standard_permission }}</code
                            ><br />
                            Above the limit: <code class="text-xs">{{ p.high_permission ?? 'same as above (single tier)' }}</code>
                        </p>
                    </div>
                    <form class="flex items-end gap-2" @submit.prevent="save(p)">
                        <label class="text-xs text-muted-foreground">
                            Limit (৳), empty = single tier
                            <Input
                                v-model="draft[p.id]"
                                type="number"
                                min="0"
                                step="1"
                                class="mt-1 w-44"
                                :disabled="!can('acl.approval-policies.update')"
                            />
                        </label>
                        <Button v-if="can('acl.approval-policies.update')" type="submit">Save</Button>
                    </form>
                </div>
            </div>

            <h2 class="text-sm font-medium">Recent decisions</h2>
            <DataTable :empty="!history.length" empty-text="No approvals yet.">
                <thead>
                    <tr>
                        <th>Request</th>
                        <th class="text-right">Amount</th>
                        <th>Tier</th>
                        <th>Status</th>
                        <th>Requested by</th>
                        <th>Decided by</th>
                        <th>When</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="h in history" :key="h.id">
                        <td class="font-mono text-xs">{{ h.subject }}</td>
                        <td class="text-right tabular-nums">{{ formatBDT(h.amount) }}</td>
                        <td class="capitalize">{{ h.tier }}</td>
                        <td><StatusBadge :value="h.status" /></td>
                        <td>{{ h.requested_by ?? '—' }}</td>
                        <td>{{ h.decided_by ?? '—' }}</td>
                        <td class="whitespace-nowrap text-muted-foreground">{{ formatDateTime(h.at) }}</td>
                    </tr>
                </tbody>
            </DataTable>
        </div>
    </AppLayout>
</template>
