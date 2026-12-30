<script setup lang="ts">
import DataTable from '@/components/app/DataTable.vue';
import FormField from '@/components/app/FormField.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import Pagination from '@/components/app/Pagination.vue';
import SelectInput from '@/components/app/SelectInput.vue';
import StatusBadge from '@/components/app/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { useCan } from '@/composables/useCan';
import { useCrud } from '@/composables/useCrud';
import { useFilters } from '@/composables/useFilters';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatBDT } from '@/lib/format';
import type { BreadcrumbItem, Paginated } from '@/types';
import { Head, Link } from '@inertiajs/vue3';
import { Pencil, Plus, Trash2 } from 'lucide-vue-next';

interface Row {
    id: number;
    customer_code: string;
    name: string;
    email: string | null;
    phone: string | null;
    address: string | null;
    bin: string | null;
    status: string;
    customer_type_id: number | null;
    type: string | null;
    credit_limit: string;
    current_balance: string;
}

const props = defineProps<{
    customers: Paginated<Row>;
    types: { id: number; name: string }[];
    stats: { total: number; with_balance: number; outstanding: number };
    filters: { search?: string; customer_type_id?: string; status?: string };
}>();

const can = useCan();
const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Customer', href: '/modules/customer/customers' },
    { title: 'Customers', href: '/modules/customer/customers' },
];
const filters = useFilters(
    { search: props.filters.search ?? '', customer_type_id: props.filters.customer_type_id ?? '', status: props.filters.status ?? '' },
    route('customer.customers.index'),
);

const { open, editing, form, openCreate, openEdit, submit, remove } = useCrud<Row, Record<string, any>>(
    { store: 'customer.customers.store', update: 'customer.customers.update', destroy: 'customer.customers.destroy' },
    { name: '', customer_type_id: '', email: '', phone: '', address: '', bin: '', credit_limit: 0, status: 'active' },
    (r) => ({
        name: r.name,
        customer_type_id: r.customer_type_id ?? '',
        email: r.email ?? '',
        phone: r.phone ?? '',
        address: r.address ?? '',
        bin: r.bin ?? '',
        credit_limit: r.credit_limit,
        status: r.status,
    }),
    (d) => ({ ...d, customer_type_id: d.customer_type_id === '' ? null : d.customer_type_id }),
);
</script>

<template>
    <Head title="Customers" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-5 p-4">
            <PageHeader
                title="Customers"
                description="Registered customers, credit limits and what they owe. Phone numbers are matched in +880 format."
            >
                <Button v-if="can('customer.customers.create')" @click="openCreate"><Plus /> Add customer</Button>
            </PageHeader>

            <div class="grid gap-3 sm:grid-cols-3">
                <div class="rounded-xl border bg-card p-3 shadow-sm">
                    <div class="text-xs text-muted-foreground">Customers</div>
                    <div class="text-2xl font-semibold">{{ stats.total }}</div>
                </div>
                <div class="rounded-xl border bg-card p-3 shadow-sm">
                    <div class="text-xs text-muted-foreground">With a balance due</div>
                    <div class="text-2xl font-semibold">{{ stats.with_balance }}</div>
                </div>
                <div class="rounded-xl border bg-card p-3 shadow-sm">
                    <div class="text-xs text-muted-foreground">Total owed</div>
                    <div class="text-2xl font-semibold">{{ formatBDT(stats.outstanding) }}</div>
                </div>
            </div>

            <div class="flex flex-wrap gap-2">
                <Input v-model="filters.search" placeholder="Search name, code, email or phone…" class="max-w-xs" />
                <SelectInput v-model="filters.customer_type_id" class="w-44">
                    <option value="">All types</option>
                    <option v-for="t in types" :key="t.id" :value="t.id">{{ t.name }}</option>
                </SelectInput>
                <SelectInput v-model="filters.status" class="w-36">
                    <option value="">Any status</option>
                    <option value="active">Active</option>
                    <option value="inactive">Inactive</option>
                </SelectInput>
            </div>

            <DataTable :empty="!customers.data.length" empty-text="No customers found.">
                <thead>
                    <tr>
                        <th>Customer</th>
                        <th>Phone</th>
                        <th>Type</th>
                        <th class="text-right">Credit limit</th>
                        <th class="text-right">Balance due</th>
                        <th>Status</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="c in customers.data" :key="c.id">
                        <td>
                            <Link :href="route('customer.customers.show', c.id)" class="font-medium text-primary hover:underline">{{ c.name }}</Link>
                            <div class="text-xs text-muted-foreground">{{ c.customer_code }}</div>
                        </td>
                        <td>{{ c.phone ?? '—' }}</td>
                        <td>{{ c.type ?? '—' }}</td>
                        <td class="text-right tabular-nums">{{ formatBDT(c.credit_limit) }}</td>
                        <td class="text-right tabular-nums" :class="Number(c.current_balance) > 0 ? 'font-semibold text-amber-600' : ''">
                            {{ formatBDT(c.current_balance) }}
                        </td>
                        <td><StatusBadge :value="c.status" /></td>
                        <td class="text-right">
                            <div class="flex justify-end gap-1">
                                <Button v-if="can('customer.customers.update')" variant="ghost" size="icon" @click="openEdit(c)"><Pencil /></Button>
                                <Button
                                    v-if="can('customer.customers.delete')"
                                    variant="ghost"
                                    size="icon"
                                    class="text-destructive"
                                    @click="remove(c, c.name)"
                                    ><Trash2
                                /></Button>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </DataTable>
            <Pagination :paginator="customers" />
        </div>

        <Dialog v-model:open="open">
            <DialogContent class="max-w-lg">
                <DialogHeader
                    ><DialogTitle>{{ editing ? 'Edit customer' : 'Add customer' }}</DialogTitle></DialogHeader
                >
                <form class="grid gap-3 sm:grid-cols-2" @submit.prevent="submit">
                    <FormField label="Name" :error="form.errors.name" required class="sm:col-span-2"><Input v-model="form.name" /></FormField>
                    <FormField label="Type" :error="form.errors.customer_type_id">
                        <SelectInput v-model="form.customer_type_id">
                            <option value="">No type</option>
                            <option v-for="t in types" :key="t.id" :value="t.id">{{ t.name }}</option>
                        </SelectInput>
                    </FormField>
                    <FormField label="Status" :error="form.errors.status">
                        <SelectInput v-model="form.status"
                            ><option value="active">Active</option>
                            <option value="inactive">Inactive</option></SelectInput
                        >
                    </FormField>
                    <FormField label="Phone" :error="form.errors.phone" hint="e.g. 01712-345678"><Input v-model="form.phone" /></FormField>
                    <FormField label="Email" :error="form.errors.email"><Input v-model="form.email" type="email" /></FormField>
                    <FormField label="Address" :error="form.errors.address" class="sm:col-span-2"><Input v-model="form.address" /></FormField>
                    <FormField label="BIN (VAT no.)" :error="form.errors.bin"><Input v-model="form.bin" /></FormField>
                    <FormField label="Credit limit (৳)" :error="form.errors.credit_limit" required hint="0 = must pay in full"
                        ><Input v-model="form.credit_limit" type="number" min="0" step="0.01"
                    /></FormField>
                    <DialogFooter class="sm:col-span-2">
                        <Button type="button" variant="outline" @click="open = false">Cancel</Button>
                        <Button type="submit" :disabled="form.processing">Save</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </AppLayout>
</template>
