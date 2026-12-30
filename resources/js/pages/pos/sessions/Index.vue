<script setup lang="ts">
import DataTable from '@/components/app/DataTable.vue';
import FormField from '@/components/app/FormField.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import Pagination from '@/components/app/Pagination.vue';
import SelectInput from '@/components/app/SelectInput.vue';
import StatusBadge from '@/components/app/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { useCan } from '@/composables/useCan';
import { useFilters } from '@/composables/useFilters';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatBDT, formatDateTime } from '@/lib/format';
import type { BreadcrumbItem, Paginated } from '@/types';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

interface Row {
    id: number;
    session_number: string;
    status: string;
    counter: string;
    outlet: string;
    user: string;
    opening_cash: string;
    expected_cash: string | null;
    closing_cash: string | null;
    variance: string | null;
    opened_at: string | null;
    closed_at: string | null;
    cash_sales: number | null;
    mine: boolean;
}

const props = defineProps<{
    sessions: Paginated<Row>;
    counters: { id: number; name: string }[];
    myOpenSession: number | null;
    can: { close: boolean; terminal: boolean };
    filters: { status?: string };
}>();

const canCreate = useCan();
const breadcrumbs: BreadcrumbItem[] = [
    { title: 'POS', href: '/modules/pos/outlets' },
    { title: 'Counter Sessions', href: '/modules/pos/sessions' },
];
const filters = useFilters({ status: props.filters.status ?? '' }, route('pos.sessions.index'));

const openForm = useForm({ counter_id: '' as string | number, opening_cash: 0 });
const showOpen = ref(false);
const submitOpen = () => openForm.post(route('pos.sessions.store'), { onSuccess: () => (showOpen.value = false) });

const closing = ref<Row | null>(null);
const closeForm = useForm({ closing_cash: '' as string | number, close_notes: '' });
function startClose(s: Row) {
    closing.value = s;
    closeForm.reset();
    closeForm.clearErrors();
}
const submitClose = () =>
    closeForm.post(route('pos.sessions.close', closing.value!.id), { preserveScroll: true, onSuccess: () => (closing.value = null) });
</script>

<template>
    <Head title="Counter Sessions" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-5 p-4">
            <PageHeader
                title="Counter Sessions"
                description="A session is one cashier's shift on a counter: starting cash, sales, and a cash count at the end."
            >
                <Button v-if="myOpenSession && can.terminal" as-child><Link :href="route('pos.terminal')">Go to terminal</Link></Button>
                <Button v-else-if="canCreate('pos.sessions.create')" @click="showOpen = true">Open session</Button>
            </PageHeader>

            <SelectInput v-model="filters.status" class="w-40"
                ><option value="">All sessions</option>
                <option value="open">Open</option>
                <option value="closed">Closed</option></SelectInput
            >

            <DataTable :empty="!sessions.data.length" empty-text="No sessions yet.">
                <thead>
                    <tr>
                        <th>Session</th>
                        <th>Counter</th>
                        <th>Cashier</th>
                        <th>Opened</th>
                        <th class="text-right">Opening</th>
                        <th class="text-right">Expected</th>
                        <th class="text-right">Counted</th>
                        <th class="text-right">Variance</th>
                        <th>Status</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="s in sessions.data" :key="s.id">
                        <td class="font-mono text-xs font-medium">{{ s.session_number }}</td>
                        <td>{{ s.outlet }} · {{ s.counter }}</td>
                        <td>{{ s.user }}</td>
                        <td class="whitespace-nowrap text-muted-foreground">{{ formatDateTime(s.opened_at) }}</td>
                        <td class="text-right tabular-nums">{{ formatBDT(s.opening_cash) }}</td>
                        <td class="text-right tabular-nums">
                            {{
                                s.expected_cash
                                    ? formatBDT(s.expected_cash)
                                    : s.cash_sales !== null
                                      ? `${formatBDT(Number(s.opening_cash) + s.cash_sales)} so far`
                                      : '—'
                            }}
                        </td>
                        <td class="text-right tabular-nums">{{ s.closing_cash ? formatBDT(s.closing_cash) : '—' }}</td>
                        <td
                            class="text-right tabular-nums"
                            :class="Number(s.variance) !== 0 && s.variance !== null ? 'font-semibold text-destructive' : ''"
                        >
                            {{ s.variance !== null ? formatBDT(s.variance) : '—' }}
                        </td>
                        <td>
                            <StatusBadge :value="s.status === 'open' ? 'active' : 'completed'" :labels="{ active: 'open', completed: 'closed' }" />
                        </td>
                        <td class="text-right">
                            <Button v-if="s.status === 'open' && can.close" size="sm" variant="outline" @click="startClose(s)">Close</Button>
                        </td>
                    </tr>
                </tbody>
            </DataTable>
            <Pagination :paginator="sessions" />
        </div>

        <Dialog v-model:open="showOpen">
            <DialogContent class="max-w-md">
                <DialogHeader
                    ><DialogTitle>Open a session</DialogTitle
                    ><DialogDescription>Count the cash in the drawer and enter it as the starting float.</DialogDescription></DialogHeader
                >
                <form class="grid gap-3" @submit.prevent="submitOpen">
                    <FormField label="Counter" :error="openForm.errors.counter_id" required>
                        <SelectInput v-model="openForm.counter_id"
                            ><option value="" disabled>Select counter…</option>
                            <option v-for="c in counters" :key="c.id" :value="c.id">{{ c.name }}</option></SelectInput
                        >
                    </FormField>
                    <FormField label="Opening cash (৳)" :error="openForm.errors.opening_cash" required
                        ><Input v-model="openForm.opening_cash" type="number" min="0" step="0.01"
                    /></FormField>
                    <DialogFooter
                        ><Button type="button" variant="outline" @click="showOpen = false">Cancel</Button
                        ><Button type="submit" :disabled="openForm.processing">Open session</Button></DialogFooter
                    >
                </form>
            </DialogContent>
        </Dialog>

        <Dialog :open="!!closing" @update:open="(v) => !v && (closing = null)">
            <DialogContent class="max-w-md">
                <DialogHeader
                    ><DialogTitle>Close {{ closing?.session_number }}</DialogTitle
                    ><DialogDescription
                        >Count all the cash in the drawer. The system compares it with what it expects.</DialogDescription
                    ></DialogHeader
                >
                <form class="grid gap-3" @submit.prevent="submitClose">
                    <FormField label="Counted cash (৳)" :error="closeForm.errors.closing_cash" required
                        ><Input v-model="closeForm.closing_cash" type="number" min="0" step="0.01"
                    /></FormField>
                    <FormField label="Notes" :error="closeForm.errors.close_notes"
                        ><Input v-model="closeForm.close_notes" placeholder="Explain any difference"
                    /></FormField>
                    <DialogFooter
                        ><Button type="button" variant="outline" @click="closing = null">Cancel</Button
                        ><Button type="submit" :disabled="closeForm.processing">Close session</Button></DialogFooter
                    >
                </form>
            </DialogContent>
        </Dialog>
    </AppLayout>
</template>
