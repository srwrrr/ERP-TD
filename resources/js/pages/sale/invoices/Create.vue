<script setup lang="ts">
import FormField from '@/components/app/FormField.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import PricedLinesEditor from '@/components/app/PricedLinesEditor.vue';
import SelectInput from '@/components/app/SelectInput.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatBDT } from '@/lib/format';
import type { BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Plus, Trash2 } from 'lucide-vue-next';
import { computed } from 'vue';

const props = defineProps<{
    warehouses: { id: number; name: string; code: string; branch_id: number | null }[];
    customers: {
        id: number;
        name: string;
        customer_code: string;
        phone: string | null;
        is_walk_in: boolean;
        credit_limit: string;
        current_balance: string;
    }[];
    items: any[];
    stock: Record<string, number>;
    methods: string[];
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Sale', href: '/modules/sale/direct-invoices' },
    { title: 'Invoices', href: route('sale.invoices.index') },
    { title: 'New invoice', href: '#' },
];

const walkIn = props.customers.find((c) => c.is_walk_in);
const form = useForm({
    customer_id: (walkIn?.id ?? '') as string | number,
    warehouse_id: (props.warehouses.length === 1 ? props.warehouses[0].id : '') as string | number,
    sale_date: new Date().toISOString().slice(0, 10),
    discount: 0,
    is_cod: false as boolean,
    notes: '',
    items: [{ item_id: '', item_variant_id: null, quantity: 1, unit_price: 0, discount: 0 }] as any[],
    payments: [{ method: 'cash', amount: 0, reference: '' }] as any[],
});

const customer = computed(() => props.customers.find((c) => c.id === Number(form.customer_id)));
const subtotal = computed(() => form.items.reduce((s, l) => s + Number(l.quantity || 0) * Number(l.unit_price || 0) - Number(l.discount || 0), 0));
const total = computed(() => Math.max(0, subtotal.value - Number(form.discount || 0)));
const paid = computed(() => form.payments.reduce((s, p) => s + Number(p.amount || 0), 0));
const due = computed(() => total.value - paid.value);
const available = computed(() => (customer.value ? Number(customer.value.credit_limit) - Number(customer.value.current_balance) : 0));

function payRest() {
    const others = form.payments.slice(1).reduce((s, p) => s + Number(p.amount || 0), 0);
    form.payments[0].amount = Math.max(0, +(total.value - others).toFixed(2));
}

const submit = () => form.post(route('sale.invoices.store'));
</script>

<template>
    <Head title="New invoice" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <form class="flex flex-1 flex-col gap-5 p-4" @submit.prevent="submit">
            <PageHeader title="New invoice" description="Saving takes the goods out of the chosen warehouse straight away.">
                <Button type="button" variant="outline" as-child><Link :href="route('sale.invoices.index')">Cancel</Link></Button>
                <Button type="submit" :disabled="form.processing">Create invoice</Button>
            </PageHeader>

            <section class="grid gap-4 rounded-xl border bg-card p-4 shadow-sm md:grid-cols-3">
                <FormField label="Customer" :error="form.errors.customer_id" required>
                    <SelectInput v-model="form.customer_id">
                        <option v-for="c in customers" :key="c.id" :value="c.id">{{ c.name }}{{ c.phone ? ` · ${c.phone}` : '' }}</option>
                    </SelectInput>
                    <span v-if="customer && !customer.is_walk_in" class="text-xs text-muted-foreground"
                        >Credit available: {{ formatBDT(available) }}</span
                    >
                </FormField>
                <FormField label="Warehouse" :error="form.errors.warehouse_id" required>
                    <SelectInput v-model="form.warehouse_id">
                        <option value="" disabled>Select warehouse…</option>
                        <option v-for="w in warehouses" :key="w.id" :value="w.id">{{ w.name }} ({{ w.code }})</option>
                    </SelectInput>
                </FormField>
                <FormField label="Date" :error="form.errors.sale_date" required><Input v-model="form.sale_date" type="date" /></FormField>
                <FormField label="Notes" :error="form.errors.notes" class="md:col-span-2"><Input v-model="form.notes" /></FormField>
                <label class="flex items-center gap-2 self-end text-sm"
                    ><input v-model="form.is_cod" type="checkbox" class="size-4 rounded border-input" /> Cash on delivery</label
                >
            </section>

            <section class="rounded-xl border bg-card p-4 shadow-sm">
                <h2 class="mb-3 font-medium">Items</h2>
                <PricedLinesEditor
                    v-model="form.items"
                    :items="items"
                    price-key="unit_price"
                    price-label="Unit price"
                    show-discount
                    :stock="stock"
                    :warehouse-id="form.warehouse_id"
                    :errors="form.errors"
                />
            </section>

            <div class="grid gap-5 lg:grid-cols-2">
                <section class="rounded-xl border bg-card p-4 shadow-sm">
                    <div class="mb-3 flex items-center justify-between">
                        <h2 class="font-medium">Payments</h2>
                        <div class="flex gap-2">
                            <Button type="button" variant="outline" size="sm" @click="payRest">Pay in full</Button>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                @click="form.payments.push({ method: 'cash', amount: 0, reference: '' })"
                                ><Plus /> Add</Button
                            >
                        </div>
                    </div>
                    <div v-for="(p, idx) in form.payments" :key="idx" class="mb-2 grid grid-cols-[1fr_1fr_1.2fr_auto] items-end gap-2">
                        <SelectInput v-model="p.method" class="capitalize"
                            ><option v-for="m in methods" :key="m" :value="m">{{ m }}</option></SelectInput
                        >
                        <Input v-model="p.amount" type="number" min="0" step="0.01" placeholder="Amount" />
                        <Input v-model="p.reference" placeholder="Reference (optional)" />
                        <Button
                            v-if="form.payments.length > 1"
                            type="button"
                            variant="ghost"
                            size="icon"
                            class="text-destructive"
                            @click="form.payments.splice(idx, 1)"
                            ><Trash2
                        /></Button>
                        <span v-else />
                    </div>
                    <p v-if="form.errors.payments" class="text-sm text-destructive">{{ form.errors.payments }}</p>
                    <p v-if="form.errors.customer_id" class="text-sm text-destructive">{{ form.errors.customer_id }}</p>
                </section>

                <section class="rounded-xl border bg-card p-4 shadow-sm">
                    <h2 class="mb-3 font-medium">Totals</h2>
                    <dl class="grid gap-2 text-sm">
                        <div class="flex justify-between">
                            <dt class="text-muted-foreground">Subtotal</dt>
                            <dd class="tabular-nums">{{ formatBDT(subtotal) }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-4">
                            <dt class="text-muted-foreground">Invoice discount</dt>
                            <dd class="w-32"><Input v-model="form.discount" type="number" min="0" step="0.01" class="h-8 text-right" /></dd>
                        </div>
                        <div class="flex justify-between border-t pt-2 text-base font-semibold">
                            <dt>Total</dt>
                            <dd class="tabular-nums">{{ formatBDT(total) }}</dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-muted-foreground">Paid</dt>
                            <dd class="tabular-nums">{{ formatBDT(paid) }}</dd>
                        </div>
                        <div class="flex justify-between font-medium" :class="due > 0 ? 'text-amber-600' : due < 0 ? 'text-destructive' : ''">
                            <dt>{{ due < 0 ? 'Overpaid' : 'Due' }}</dt>
                            <dd class="tabular-nums">{{ formatBDT(Math.abs(due)) }}</dd>
                        </div>
                    </dl>
                </section>
            </div>
        </form>
    </AppLayout>
</template>
