<script setup lang="ts">
import SelectInput from '@/components/app/SelectInput.vue';
import StatusBadge from '@/components/app/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatBDT } from '@/lib/format';
import type { BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Minus, Plus, Trash2 } from 'lucide-vue-next';
import { computed, onMounted, ref } from 'vue';

interface Variant {
    id: number;
    name: string;
    sku: string;
    barcode: string | null;
    price: number;
}
interface ItemOpt {
    id: number;
    name: string;
    sku: string;
    barcode: string | null;
    has_variants: boolean;
    price: number;
    variants: Variant[];
}
interface CartLine {
    key: string;
    item_id: number;
    item_variant_id: number | null;
    name: string;
    sku: string;
    unit_price: number;
    quantity: number;
    discount: number;
}

const props = defineProps<{
    session: { id: number; session_number: string; counter: string; outlet: string };
    items: ItemOpt[];
    stock: Record<string, number>;
    warehouseId: number;
    walkIn: { id: number; name: string };
    customers: { id: number; name: string; phone: string | null; customer_code: string }[];
    methods: string[];
    recent: { id: number; invoice_number: string; grand_total: string; status: string }[];
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'POS', href: '/modules/pos/outlets' },
    { title: 'POS Terminal', href: '/modules/pos/terminal' },
];

const search = ref('');
const searchBox = ref<InstanceType<typeof Input> | null>(null);
const cart = ref<CartLine[]>([]);
const customerId = ref<string | number>('');
const discount = ref(0);
const payments = ref<{ method: string; amount: number }[]>([{ method: 'cash', amount: 0 }]);
const tendered = ref<number | null>(null);
const message = ref<string | null>(null);

const qtyIn = (itemId: number, variantId: number | null) => props.stock[`${props.warehouseId}:${itemId}:${variantId ?? 0}`] ?? 0;

/** Flat list of sellable things: each variant (or the item itself) is one row. */
const sellables = computed(() =>
    props.items.flatMap((i) =>
        i.variants.length
            ? i.variants.map((v) => ({
                  item_id: i.id,
                  item_variant_id: v.id,
                  name: `${i.name} — ${v.name}`,
                  sku: v.sku,
                  barcode: v.barcode ?? i.barcode,
                  price: v.price,
              }))
            : [{ item_id: i.id, item_variant_id: null as number | null, name: i.name, sku: i.sku, barcode: i.barcode, price: i.price }],
    ),
);

const results = computed(() => {
    const q = search.value.trim().toLowerCase();
    if (!q) return sellables.value.slice(0, 12);

    return sellables.value
        .filter((s) => s.name.toLowerCase().includes(q) || s.sku.toLowerCase().includes(q) || (s.barcode ?? '').includes(q))
        .slice(0, 24);
});

function add(s: { item_id: number; item_variant_id: number | null; name: string; sku: string; price: number }) {
    message.value = null;
    const key = `${s.item_id}:${s.item_variant_id ?? 0}`;
    const existing = cart.value.find((l) => l.key === key);
    if (existing) existing.quantity++;
    else
        cart.value.push({
            key,
            item_id: s.item_id,
            item_variant_id: s.item_variant_id,
            name: s.name,
            sku: s.sku,
            unit_price: s.price,
            quantity: 1,
            discount: 0,
        });
}

/** Pressing Enter with an exact barcode/SKU match (what a scanner does) adds it straight away. */
function onEnter() {
    const q = search.value.trim();
    const exact = sellables.value.find((s) => s.barcode === q || s.sku.toLowerCase() === q.toLowerCase());
    const pick = exact ?? (results.value.length === 1 ? results.value[0] : null);
    if (pick) {
        add(pick);
        search.value = '';
    }
}

const subtotal = computed(() => cart.value.reduce((s, l) => s + l.quantity * l.unit_price - l.discount, 0));
const total = computed(() => Math.max(0, subtotal.value - Number(discount.value || 0)));
const paid = computed(() => payments.value.reduce((s, p) => s + Number(p.amount || 0), 0));
const due = computed(() => +(total.value - paid.value).toFixed(2));
const change = computed(() =>
    tendered.value !== null && payments.value.length === 1 && payments.value[0].method === 'cash'
        ? Math.max(0, Number(tendered.value) - total.value)
        : 0,
);
const overStock = computed(() => cart.value.some((l) => l.quantity > qtyIn(l.item_id, l.item_variant_id)));
const isWalkIn = computed(() => !customerId.value);

function exact() {
    payments.value = [{ method: payments.value[0]?.method ?? 'cash', amount: +total.value.toFixed(2) }];
}

const form = useForm({});
function checkout() {
    if (isWalkIn.value && due.value !== 0) return;
    form.transform(() => ({
        customer_id: customerId.value || null,
        discount: discount.value || 0,
        items: cart.value.map((l) => ({
            item_id: l.item_id,
            item_variant_id: l.item_variant_id,
            quantity: l.quantity,
            unit_price: l.unit_price,
            discount: l.discount,
        })),
        payments: payments.value.filter((p) => Number(p.amount) > 0),
    })).post(route('pos.terminal.checkout'), {
        preserveScroll: true,
        onSuccess: () => {
            cart.value = [];
            discount.value = 0;
            customerId.value = '';
            payments.value = [{ method: 'cash', amount: 0 }];
            tendered.value = null;
            search.value = '';
        },
    });
}

onMounted(() => (document.getElementById('pos-search') as HTMLInputElement | null)?.focus());
</script>

<template>
    <Head title="POS Terminal" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="grid flex-1 gap-4 p-4 lg:grid-cols-[1.4fr_1fr]">
            <section class="flex min-h-0 flex-col gap-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h1 class="text-xl font-semibold">POS Terminal</h1>
                        <p class="text-sm text-muted-foreground">{{ session.outlet }} · {{ session.counter }} · {{ session.session_number }}</p>
                    </div>
                    <Button variant="outline" size="sm" as-child><Link :href="route('pos.sessions.index')">Sessions / close</Link></Button>
                </div>

                <Input
                    id="pos-search"
                    ref="searchBox"
                    v-model="search"
                    placeholder="Scan a barcode or search by name / SKU, then press Enter…"
                    class="h-11"
                    @keydown.enter.prevent="onEnter"
                />

                <div class="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                    <button
                        v-for="s in results"
                        :key="`${s.item_id}:${s.item_variant_id}`"
                        type="button"
                        class="rounded-xl border bg-card p-3 text-left shadow-sm transition-colors hover:border-primary disabled:opacity-40"
                        :disabled="qtyIn(s.item_id, s.item_variant_id) === 0"
                        @click="add(s)"
                    >
                        <div class="line-clamp-2 text-sm font-medium">{{ s.name }}</div>
                        <div class="mt-1 flex items-center justify-between text-xs text-muted-foreground">
                            <span>{{ s.sku }}</span>
                            <span :class="qtyIn(s.item_id, s.item_variant_id) === 0 ? 'text-destructive' : ''"
                                >{{ qtyIn(s.item_id, s.item_variant_id) }} in stock</span
                            >
                        </div>
                        <div class="mt-1 font-semibold tabular-nums">{{ formatBDT(s.price) }}</div>
                    </button>
                    <p v-if="!results.length" class="col-span-full rounded-lg border p-6 text-center text-sm text-muted-foreground">
                        No matching items.
                    </p>
                </div>
            </section>

            <section class="flex flex-col gap-3 rounded-xl border bg-card p-4 shadow-sm">
                <h2 class="font-medium">Cart</h2>
                <p v-if="message" class="text-sm text-emerald-600">{{ message }}</p>
                <div v-if="!cart.length" class="rounded-lg border border-dashed p-6 text-center text-sm text-muted-foreground">
                    Add items from the left.
                </div>
                <ul class="divide-y">
                    <li v-for="l in cart" :key="l.key" class="grid grid-cols-[1fr_auto] gap-x-3 gap-y-1 py-2 text-sm">
                        <div class="min-w-0">
                            <div class="truncate font-medium">{{ l.name }}</div>
                            <div class="text-xs text-muted-foreground">{{ formatBDT(l.unit_price) }} each</div>
                        </div>
                        <div class="text-right font-semibold tabular-nums">{{ formatBDT(l.quantity * l.unit_price - l.discount) }}</div>
                        <div class="flex items-center gap-1">
                            <Button type="button" variant="outline" size="icon" class="size-7" @click="l.quantity > 1 ? l.quantity-- : null"
                                ><Minus class="size-3"
                            /></Button>
                            <Input v-model="l.quantity" type="number" min="1" class="h-7 w-14 px-1 text-center" />
                            <Button type="button" variant="outline" size="icon" class="size-7" @click="l.quantity++"><Plus class="size-3" /></Button>
                            <Input
                                v-model="l.discount"
                                type="number"
                                min="0"
                                step="0.01"
                                placeholder="Disc."
                                class="ml-2 h-7 w-20 px-2"
                                title="Line discount (৳)"
                            />
                        </div>
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            class="size-7 justify-self-end text-destructive"
                            @click="cart.splice(cart.indexOf(l), 1)"
                            ><Trash2 class="size-4"
                        /></Button>
                        <p v-if="l.quantity > qtyIn(l.item_id, l.item_variant_id)" class="col-span-2 text-xs text-destructive">
                            Only {{ qtyIn(l.item_id, l.item_variant_id) }} in stock.
                        </p>
                    </li>
                </ul>

                <label class="grid gap-1 text-xs font-medium"
                    >Customer
                    <SelectInput v-model="customerId"
                        ><option value="">{{ walkIn.name }} (pays in full)</option>
                        <option v-for="c in customers" :key="c.id" :value="c.id">
                            {{ c.name }}{{ c.phone ? ` · ${c.phone}` : '' }}
                        </option></SelectInput
                    >
                </label>

                <dl class="grid gap-1.5 border-t pt-3 text-sm">
                    <div class="flex justify-between">
                        <dt class="text-muted-foreground">Subtotal</dt>
                        <dd class="tabular-nums">{{ formatBDT(subtotal) }}</dd>
                    </div>
                    <div class="flex items-center justify-between gap-4">
                        <dt class="text-muted-foreground">Discount</dt>
                        <dd class="w-28"><Input v-model="discount" type="number" min="0" step="0.01" class="h-7 text-right" /></dd>
                    </div>
                    <div class="flex justify-between text-lg font-semibold">
                        <dt>Total</dt>
                        <dd class="tabular-nums">{{ formatBDT(total) }}</dd>
                    </div>
                </dl>

                <div class="grid gap-2 border-t pt-3">
                    <div class="flex items-center justify-between">
                        <span class="text-sm font-medium">Payment</span
                        ><Button type="button" variant="link" size="sm" class="h-auto p-0" @click="exact">Exact amount</Button>
                    </div>
                    <div v-for="(p, idx) in payments" :key="idx" class="grid grid-cols-[1fr_1fr_auto] gap-2">
                        <SelectInput v-model="p.method" class="capitalize"
                            ><option v-for="m in methods" :key="m" :value="m">{{ m }}</option></SelectInput
                        >
                        <Input v-model="p.amount" type="number" min="0" step="0.01" />
                        <Button
                            v-if="payments.length > 1"
                            type="button"
                            variant="ghost"
                            size="icon"
                            class="text-destructive"
                            @click="payments.splice(idx, 1)"
                            ><Trash2
                        /></Button>
                    </div>
                    <Button type="button" variant="outline" size="sm" class="justify-self-start" @click="payments.push({ method: 'card', amount: 0 })"
                        ><Plus /> Split payment</Button
                    >
                    <label v-if="payments.length === 1 && payments[0].method === 'cash'" class="grid gap-1 text-xs font-medium"
                        >Cash received
                        <Input v-model="tendered as number" type="number" min="0" step="0.01" placeholder="For change calculation" />
                        <span v-if="change > 0" class="text-sm font-semibold text-emerald-600">Change: {{ formatBDT(change) }}</span>
                    </label>
                    <div class="flex justify-between text-sm" :class="due !== 0 ? 'text-amber-600' : 'text-emerald-600'">
                        <span>{{ due > 0 ? 'Still due' : due < 0 ? 'Overpaid' : 'Fully paid' }}</span
                        ><span class="tabular-nums">{{ formatBDT(Math.abs(due)) }}</span>
                    </div>
                </div>

                <p v-for="(e, k) in form.errors" :key="k" class="text-sm text-destructive">{{ e }}</p>
                <Button
                    size="lg"
                    class="h-12 text-base"
                    :disabled="!cart.length || form.processing || overStock || (isWalkIn && due !== 0) || due < 0"
                    @click="checkout"
                >
                    Complete sale · {{ formatBDT(total) }}
                </Button>

                <div v-if="recent.length" class="border-t pt-3">
                    <h3 class="mb-1 text-xs font-medium uppercase tracking-wide text-muted-foreground">This session</h3>
                    <ul class="grid gap-1 text-xs">
                        <li v-for="r in recent" :key="r.id" class="flex items-center justify-between">
                            <Link :href="route('sale.invoices.show', r.id)" class="font-mono text-primary hover:underline">{{
                                r.invoice_number
                            }}</Link>
                            <StatusBadge :value="r.status" /><span class="tabular-nums">{{ formatBDT(r.grand_total) }}</span>
                        </li>
                    </ul>
                </div>
            </section>
        </div>
    </AppLayout>
</template>
