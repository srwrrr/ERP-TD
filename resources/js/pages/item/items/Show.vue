<script setup lang="ts">
import DataTable from '@/components/app/DataTable.vue';
import FormField from '@/components/app/FormField.vue';
import IssueActions from '@/components/app/IssueActions.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import QualityScore from '@/components/app/QualityScore.vue';
import StatusBadge from '@/components/app/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { useCan } from '@/composables/useCan';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatBDT, formatDateTime } from '@/lib/format';
import type { BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ImagePlus, Pencil, Trash2 } from 'lucide-vue-next';
import { computed, reactive, ref } from 'vue';

interface ItemView {
    id: number;
    name: string;
    sku: string;
    barcode: string | null;
    slug: string;
    type: string;
    status: string;
    unit: string;
    unit_name: string | null;
    brand: string | null;
    categories: string[];
    template: string | null;
    stock: number;
    reorder_level: number;
    selling_price: string;
    regular_price: string | null;
    purchasing_price: string;
    vat_rate: string;
    warranty_days: number;
    weight_kg: string | null;
    length_cm: string | null;
    width_cm: string | null;
    height_cm: string | null;
    short_description: string | null;
    description: string | null;
    key_features: string[] | null;
    meta_title: string | null;
    meta_description: string | null;
    available_in_pos: boolean;
    available_in_ecommerce: boolean;
    is_saleable: boolean;
    is_purchaseable: boolean;
    is_returnable: boolean;
    is_serialized: boolean;
    is_track_inventory: boolean;
    featured: boolean;
    variants: { id: number; name: string; sku: string; selling_price: string | null; is_active: boolean; is_default: boolean }[];
    specifications: { group: string | null; label: string; value: string | null }[];
    images: { id: number; url: string; alt_text: string | null }[];
}
interface Change {
    id: number;
    field: string;
    old: string | null;
    new: string | null;
    user: string | null;
    at: string;
    reason: string | null;
}

interface Issue {
    id: number;
    rule: string | null;
    category: string | null;
    severity: string;
    message: string;
    status: string;
    assignee: string | null;
    events: { id: number; from: string | null; to: string; comment: string | null; user: string; at: string | null }[];
}
interface Quality {
    score: string | null;
    checked_at: string | null;
    closed_count: number;
    issues: Issue[];
}

interface Review {
    gate: boolean;
    status: 'draft' | 'in_review' | 'needs_changes' | 'approved';
    published_at: string | null;
    publish_block: string | null;
    approve_block: string | null;
    can_publish_direct: boolean;
    history: {
        id: number;
        status: string;
        requested_by: string | null;
        requested_at: string;
        decided_by: string | null;
        decided_at: string | null;
        comment: string | null;
    }[];
}

interface PriceChange {
    id: number;
    old: string;
    new: string;
    reason: string;
    requested_by: string | null;
    at: string;
    block: string | null;
}

const props = defineProps<{
    item: ItemView;
    history: Change[];
    quality: Quality;
    review: Review;
    price_change: PriceChange | null;
    assignees: { id: number; name: string }[];
}>();

const priceForm = useForm({ comment: '' });
const rejectingPrice = ref(false);
const approvePrice = () =>
    router.post(route('item.items.price-changes.approve', [props.item.id, props.price_change!.id]), {}, { preserveScroll: true });
function rejectPrice() {
    priceForm.post(route('item.items.price-changes.reject', [props.item.id, props.price_change!.id]), {
        preserveScroll: true,
        onSuccess: () => (rejectingPrice.value = false),
    });
}
const pricePct = computed(() => {
    const pc = props.price_change;
    if (!pc || Number(pc.old) <= 0) return null;
    return Math.round(((Number(pc.new) - Number(pc.old)) / Number(pc.old)) * 100);
});

const reviewForm = useForm({ comment: '' });
const decision = ref<'approve' | 'request-changes' | null>(null);
function openDecision(kind: 'approve' | 'request-changes') {
    reviewForm.reset();
    reviewForm.clearErrors();
    decision.value = kind;
}
function decide() {
    reviewForm.post(route(`item.items.review.${decision.value}`, props.item.id), { preserveScroll: true, onSuccess: () => (decision.value = null) });
}
const act = (name: string) => router.post(route(name, props.item.id), {}, { preserveScroll: true });

const liveIssues = computed(() => props.quality.issues.filter((i) => i.status !== 'dismissed'));
const errorCount = computed(() => liveIssues.value.filter((i) => i.severity === 'error').length);
const expanded = ref<number | null>(null);

const can = useCan();
const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Item', href: '/modules/item/items' },
    { title: 'Items', href: route('item.items.index') },
    { title: props.item.sku, href: '#' },
];

const tabs = ['Overview', 'Quality', 'Specifications', 'Images', 'Variants', 'History'] as const;
const tab = ref<(typeof tabs)[number]>('Overview');

const flags = computed(() =>
    (
        [
            ['available_in_pos', 'POS'],
            ['available_in_ecommerce', 'Online'],
            ['is_saleable', 'Saleable'],
            ['is_purchaseable', 'Purchasable'],
            ['is_returnable', 'Returnable'],
            ['is_serialized', 'Serialized'],
            ['is_track_inventory', 'Tracks stock'],
            ['featured', 'Featured'],
        ] as const
    )
        .filter(([k]) => props.item[k])
        .map(([, label]) => label),
);

const specGroups = computed(() => {
    const groups = new Map<string, { label: string; value: string | null }[]>();
    for (const s of props.item.specifications) {
        const g = s.group || 'General';
        groups.set(g, [...(groups.get(g) ?? []), { label: s.label, value: s.value }]);
    }
    return [...groups.entries()];
});

const dims = computed(() => {
    const d = [props.item.length_cm, props.item.width_cm, props.item.height_cm];
    return d.every((x) => x === null) ? '—' : d.map((x) => (x === null ? '?' : Number(x))).join(' × ') + ' cm';
});

const fieldLabels: Record<string, string> = {
    created: 'created this item',
    selling_price: 'Selling price',
    regular_price: 'Regular price',
    purchasing_price: 'Purchase price',
    vat_rate: 'VAT rate',
    brand_id: 'Brand',
    specification_template_id: 'Specification template',
    key_features: 'Key features',
    short_description: 'Short description',
    meta_title: 'SEO title',
    meta_description: 'SEO description',
    weight_kg: 'Weight (kg)',
    available_in_ecommerce: 'Available online',
    available_in_pos: 'Available in POS',
    reorder_level: 'Reorder level',
    review_status: 'Review status',
    published_at: 'Published',
    specifications: 'Specifications',
    images: 'Images',
};
const labelFor = (f: string) => fieldLabels[f] ?? f.replace(/_/g, ' ').replace(/^\w/, (c) => c.toUpperCase());
const short = (v: string | null) => (v === null || v === '' ? '—' : v.length > 80 ? `${v.slice(0, 80)}…` : v);

// Images
const fileInput = ref<HTMLInputElement | null>(null);
const uploading = ref(false);
const altDrafts = reactive<Record<number, string>>(Object.fromEntries(props.item.images.map((im) => [im.id, im.alt_text ?? ''])));

function upload(e: Event) {
    const files = (e.target as HTMLInputElement).files;
    if (!files?.length) return;
    uploading.value = true;
    router.post(
        route('item.items.images.store', props.item.id),
        { images: [...files] },
        {
            forceFormData: true,
            preserveScroll: true,
            onFinish: () => {
                uploading.value = false;
                if (fileInput.value) fileInput.value.value = '';
            },
            onSuccess: (page) => {
                for (const im of (page.props as any).item.images) altDrafts[im.id] ??= im.alt_text ?? '';
            },
        },
    );
}
const saveAlt = (id: number) =>
    router.put(route('item.items.images.update', [props.item.id, id]), { alt_text: altDrafts[id] || null }, { preserveScroll: true });
function removeImage(id: number) {
    if (confirm('Remove this image?')) router.delete(route('item.items.images.destroy', [props.item.id, id]), { preserveScroll: true });
}
</script>

<template>
    <Head :title="item.name" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-5 p-4">
            <PageHeader :title="item.name" :description="`${item.sku} · /${item.slug}`">
                <StatusBadge :value="item.status" />
                <Button v-if="can('item.items.update')" as-child
                    ><Link :href="route('item.items.edit', item.id)"><Pencil /> Edit item</Link></Button
                >
            </PageHeader>

            <!-- Review and publishing (Item Quality publish gate) -->
            <section v-if="review.gate" class="flex flex-wrap items-center gap-3 rounded-xl border bg-card p-3 text-sm shadow-sm">
                <div class="flex items-center gap-2">
                    <span class="text-muted-foreground">Review</span>
                    <StatusBadge
                        :value="review.status === 'in_review' ? 'pending' : review.status"
                        :labels="{ pending: 'In review', needs_changes: 'Needs changes' }"
                    />
                </div>
                <div class="flex items-center gap-2">
                    <span class="text-muted-foreground">Website</span>
                    <StatusBadge :value="review.published_at ? 'active' : 'inactive'" :labels="{ active: 'Live', inactive: 'Not live' }" />
                </div>
                <p class="min-w-0 flex-1 text-xs text-muted-foreground">
                    <template v-if="review.status === 'needs_changes' && review.history[0]?.comment">
                        Sent back by {{ review.history[0].decided_by }}: “{{ review.history[0].comment }}”
                    </template>
                    <template v-else-if="review.status === 'in_review' && review.approve_block">{{ review.approve_block }}</template>
                    <template v-else-if="!review.published_at && review.publish_block">Not live: {{ review.publish_block }}</template>
                </p>
                <div class="flex flex-wrap gap-1">
                    <Button
                        v-if="review.can_publish_direct && ['draft', 'needs_changes', 'in_review'].includes(review.status)"
                        size="sm"
                        @click="act('item.items.review.publish-direct')"
                    >
                        Publish
                    </Button>
                    <Button
                        v-else-if="can('item.items.update') && ['draft', 'needs_changes'].includes(review.status)"
                        size="sm"
                        @click="act('item.items.review.submit')"
                    >
                        Submit for review
                    </Button>
                    <template v-if="review.status === 'in_review' && can('item.items.approve')">
                        <Button size="sm" :disabled="!!review.approve_block" @click="openDecision('approve')">Approve</Button>
                        <Button size="sm" variant="outline" @click="openDecision('request-changes')">Request changes</Button>
                    </template>
                    <Button
                        v-if="can('item.items.update') && review.status === 'approved' && !review.published_at && !review.publish_block"
                        size="sm"
                        variant="outline"
                        @click="act('item.items.publish')"
                    >
                        Publish
                    </Button>
                    <Button v-if="can('item.items.update') && review.published_at" size="sm" variant="ghost" @click="act('item.items.unpublish')"
                        >Unpublish</Button
                    >
                </div>
            </section>

            <!-- Large selling-price change waiting for a second person (FR-Q7) -->
            <section v-if="price_change" class="grid gap-2 rounded-lg border border-amber-500/40 bg-amber-500/5 p-3 text-sm">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="font-medium">Price change waiting for approval:</span>
                    <span class="tabular-nums">{{ formatBDT(price_change.old) }} → {{ formatBDT(price_change.new) }}</span>
                    <span v-if="pricePct !== null" class="text-xs text-muted-foreground">({{ pricePct > 0 ? '+' : '' }}{{ pricePct }}%)</span>
                    <span class="text-xs text-muted-foreground"
                        >· requested by {{ price_change.requested_by }}, {{ formatDateTime(price_change.at) }}</span
                    >
                    <div v-if="can('item.items.approve')" class="ml-auto flex gap-1">
                        <Button size="sm" :disabled="!!price_change.block" @click="approvePrice">Approve</Button>
                        <Button size="sm" variant="outline" :disabled="!!price_change.block" @click="rejectingPrice = !rejectingPrice">Reject</Button>
                    </div>
                </div>
                <p class="text-muted-foreground">Reason: “{{ price_change.reason }}”</p>
                <p v-if="price_change.block && can('item.items.approve')" class="text-xs text-muted-foreground">{{ price_change.block }}</p>
                <form v-if="rejectingPrice" class="flex flex-wrap items-start gap-2" @submit.prevent="rejectPrice">
                    <FormField label="Why reject?" :error="priceForm.errors.comment" class="min-w-64 flex-1">
                        <Input v-model="priceForm.comment" maxlength="255" />
                    </FormField>
                    <Button type="submit" size="sm" variant="outline" class="mt-6" :disabled="priceForm.processing">Reject change</Button>
                </form>
            </section>

            <Dialog :open="decision !== null" @update:open="(v) => !v && (decision = null)">
                <DialogContent class="max-w-md">
                    <DialogHeader>
                        <DialogTitle>{{ decision === 'approve' ? 'Approve for the website' : 'Request changes' }}</DialogTitle>
                        <DialogDescription>
                            {{
                                decision === 'approve'
                                    ? item.available_in_ecommerce
                                        ? 'The item goes live straight away.'
                                        : 'The item is approved; it goes live once marked “Available online”.'
                                    : 'The editor sees your note on the item page.'
                            }}
                        </DialogDescription>
                    </DialogHeader>
                    <form class="grid gap-3" @submit.prevent="decide">
                        <FormField
                            :label="decision === 'approve' ? 'Comment (optional)' : 'What needs to change?'"
                            :error="reviewForm.errors.comment"
                            :required="decision !== 'approve'"
                        >
                            <Input v-model="reviewForm.comment" maxlength="255" />
                        </FormField>
                        <DialogFooter>
                            <Button type="button" variant="outline" @click="decision = null">Cancel</Button>
                            <Button type="submit" :disabled="reviewForm.processing">{{ decision === 'approve' ? 'Approve' : 'Send back' }}</Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <div class="grid gap-3 sm:grid-cols-3 lg:grid-cols-6">
                <button
                    type="button"
                    class="rounded-xl border bg-card p-3 text-left shadow-sm transition-colors hover:bg-accent"
                    @click="tab = 'Quality'"
                >
                    <div class="text-xs text-muted-foreground">Quality score</div>
                    <div class="mt-0.5 text-lg font-semibold"><QualityScore :score="quality.score" /></div>
                    <div class="text-xs" :class="errorCount ? 'text-destructive' : 'text-muted-foreground'">
                        {{
                            liveIssues.length
                                ? `${liveIssues.length} open issue${liveIssues.length === 1 ? '' : 's'}${errorCount ? `, ${errorCount} error${errorCount === 1 ? '' : 's'}` : ''}`
                                : 'No open issues'
                        }}
                    </div>
                </button>
                <div class="rounded-xl border bg-card p-3 shadow-sm">
                    <div class="text-xs text-muted-foreground">Stock</div>
                    <div class="text-lg font-semibold tabular-nums">{{ item.stock }}</div>
                    <div class="text-xs text-muted-foreground">Reorder at {{ item.reorder_level }}</div>
                </div>
                <div class="rounded-xl border bg-card p-3 shadow-sm">
                    <div class="text-xs text-muted-foreground">Selling price</div>
                    <div class="text-lg font-semibold tabular-nums">{{ formatBDT(item.selling_price) }}</div>
                    <div class="text-xs text-muted-foreground">VAT {{ Number(item.vat_rate) }}%</div>
                </div>
                <div class="rounded-xl border bg-card p-3 shadow-sm">
                    <div class="text-xs text-muted-foreground">Regular price</div>
                    <div class="text-lg font-semibold tabular-nums">{{ item.regular_price === null ? '—' : formatBDT(item.regular_price) }}</div>
                    <div class="text-xs text-muted-foreground">Purchase {{ formatBDT(item.purchasing_price) }}</div>
                </div>
                <div class="rounded-xl border bg-card p-3 shadow-sm">
                    <div class="text-xs text-muted-foreground">Images</div>
                    <div class="text-lg font-semibold tabular-nums">{{ item.images.length }}</div>
                </div>
                <div class="rounded-xl border bg-card p-3 shadow-sm">
                    <div class="text-xs text-muted-foreground">Variants</div>
                    <div class="text-lg font-semibold tabular-nums">{{ item.variants.length }}</div>
                    <div class="text-xs text-muted-foreground">{{ item.variants.length ? 'With variants' : 'Single' }}</div>
                </div>
            </div>

            <div class="flex flex-wrap gap-1 border-b" role="tablist">
                <button
                    v-for="t in tabs"
                    :key="t"
                    role="tab"
                    :aria-selected="tab === t"
                    class="-mb-px border-b-2 px-3 py-2 text-sm"
                    :class="tab === t ? 'border-primary font-medium' : 'border-transparent text-muted-foreground hover:text-foreground'"
                    @click="tab = t"
                >
                    {{ t }}<template v-if="t === 'History'"> ({{ history.length }})</template
                    ><template v-if="t === 'Quality' && liveIssues.length"> ({{ liveIssues.length }})</template>
                </button>
            </div>

            <!-- Overview -->
            <div v-if="tab === 'Overview'" class="grid gap-4 lg:grid-cols-2">
                <section class="rounded-xl border bg-card p-4 text-sm shadow-sm">
                    <h2 class="mb-3 font-medium">Classification</h2>
                    <dl class="grid grid-cols-[9rem_1fr] gap-y-1.5">
                        <dt class="text-muted-foreground">Brand</dt>
                        <dd>{{ item.brand ?? '—' }}</dd>
                        <dt class="text-muted-foreground">Categories</dt>
                        <dd>{{ item.categories.join(', ') || '—' }}</dd>
                        <dt class="text-muted-foreground">Type</dt>
                        <dd class="capitalize">{{ item.type }}</dd>
                        <dt class="text-muted-foreground">Unit</dt>
                        <dd>{{ item.unit_name ?? item.unit }}</dd>
                        <dt class="text-muted-foreground">Barcode</dt>
                        <dd class="font-mono text-xs">{{ item.barcode ?? '—' }}</dd>
                        <dt class="text-muted-foreground">Warranty</dt>
                        <dd>{{ item.warranty_days ? `${item.warranty_days} days` : 'None' }}</dd>
                        <dt class="text-muted-foreground">Weight</dt>
                        <dd>{{ item.weight_kg === null ? '—' : `${Number(item.weight_kg)} kg` }}</dd>
                        <dt class="text-muted-foreground">Size (L × W × H)</dt>
                        <dd>{{ dims }}</dd>
                        <dt class="text-muted-foreground">Flags</dt>
                        <dd>{{ flags.join(' · ') || '—' }}</dd>
                    </dl>
                </section>
                <section class="rounded-xl border bg-card p-4 text-sm shadow-sm">
                    <h2 class="mb-3 font-medium">Website content</h2>
                    <p class="mb-2">{{ item.short_description || 'No short description.' }}</p>
                    <p class="mb-3 whitespace-pre-line text-muted-foreground">{{ item.description || 'No description.' }}</p>
                    <h3 class="mb-1 font-medium">Key features</h3>
                    <ul v-if="item.key_features?.length" class="mb-3 list-disc pl-5">
                        <li v-for="(f, k) in item.key_features" :key="k">{{ f }}</li>
                    </ul>
                    <p v-else class="mb-3 text-muted-foreground">None.</p>
                    <h3 class="mb-1 font-medium">SEO</h3>
                    <p>{{ item.meta_title || '—' }}</p>
                    <p class="text-muted-foreground">{{ item.meta_description || '—' }}</p>
                </section>
            </div>

            <!-- Quality -->
            <section v-else-if="tab === 'Quality'" class="grid gap-3">
                <p class="text-sm text-muted-foreground">
                    Score {{ quality.score === null ? '—' : Math.round(Number(quality.score)) }} / 100: the share of quality rules this item passes.
                    <template v-if="quality.checked_at">Checked {{ formatDateTime(quality.checked_at) }}.</template>
                    <template v-if="quality.closed_count">
                        {{ quality.closed_count }} earlier issue{{ quality.closed_count === 1 ? '' : 's' }} fixed.</template
                    >
                </p>
                <p v-if="!quality.issues.length" class="rounded-xl border bg-card p-4 text-sm text-muted-foreground shadow-sm">
                    This item passes every rule that applies to it.
                </p>
                <article v-for="i in quality.issues" :key="i.id" class="rounded-xl border bg-card p-3 text-sm shadow-sm">
                    <div class="flex flex-wrap items-start gap-2">
                        <StatusBadge :value="i.severity" />
                        <div class="min-w-0 flex-1">
                            <div class="font-medium">
                                {{ i.rule }} <span class="font-normal text-muted-foreground">· {{ i.category }}</span>
                            </div>
                            <div>{{ i.message }}</div>
                            <button
                                type="button"
                                class="mt-1 text-xs text-muted-foreground hover:underline"
                                @click="expanded = expanded === i.id ? null : i.id"
                            >
                                <StatusBadge :value="i.status" />
                                <span v-if="i.assignee"> · {{ i.assignee }}</span> · {{ expanded === i.id ? 'hide' : 'show' }} history
                            </button>
                        </div>
                        <IssueActions v-if="can('item.quality-issues.update')" :issue="i" :assignees="assignees" />
                    </div>
                    <ol v-if="expanded === i.id" class="mt-2 grid gap-1 border-t pt-2 text-xs">
                        <li v-for="e in i.events" :key="e.id" class="flex flex-wrap gap-x-2">
                            <span class="font-medium">{{ e.user }}</span>
                            <span>{{ e.from ? `${e.from.replace('_', ' ')} → ` : '' }}{{ e.to.replace('_', ' ') }}</span>
                            <span v-if="e.comment" class="text-muted-foreground">“{{ e.comment }}”</span>
                            <span class="ml-auto text-muted-foreground">{{ e.at ? formatDateTime(e.at) : '' }}</span>
                        </li>
                    </ol>
                </article>
            </section>

            <!-- Specifications -->
            <section v-else-if="tab === 'Specifications'" class="rounded-xl border bg-card p-4 text-sm shadow-sm">
                <p class="mb-3 text-muted-foreground">Template: {{ item.template ?? 'none' }}</p>
                <p v-if="!item.specifications.length" class="text-muted-foreground">No specifications added yet.</p>
                <div v-for="[group, rows] in specGroups" :key="group" class="mb-4">
                    <h3 class="mb-1 font-medium">{{ group }}</h3>
                    <dl class="grid grid-cols-[12rem_1fr] gap-y-1">
                        <template v-for="r in rows" :key="r.label">
                            <dt class="text-muted-foreground">{{ r.label }}</dt>
                            <dd>{{ r.value || '—' }}</dd>
                        </template>
                    </dl>
                </div>
            </section>

            <!-- Images -->
            <section v-else-if="tab === 'Images'" class="grid gap-4 rounded-xl border bg-card p-4 shadow-sm">
                <div v-if="can('item.items.update')">
                    <input ref="fileInput" type="file" accept="image/jpeg,image/png,image/webp" multiple class="hidden" @change="upload" />
                    <Button type="button" variant="outline" :disabled="uploading" @click="fileInput?.click()"
                        ><ImagePlus /> {{ uploading ? 'Uploading…' : 'Add images' }}</Button
                    >
                    <p class="mt-1 text-xs text-muted-foreground">JPG, PNG or WebP, up to 4 MB each.</p>
                </div>
                <p v-if="!item.images.length" class="text-sm text-muted-foreground">No images.</p>
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <figure v-for="im in item.images" :key="im.id" class="grid gap-2 rounded-md border p-2">
                        <img :src="im.url" :alt="im.alt_text ?? ''" class="aspect-square w-full rounded object-contain" />
                        <template v-if="can('item.items.update')">
                            <Input
                                v-model="altDrafts[im.id]"
                                placeholder="Alt text"
                                maxlength="160"
                                @keydown.enter.prevent="saveAlt(im.id)"
                                @blur="altDrafts[im.id] !== (im.alt_text ?? '') && saveAlt(im.id)"
                            />
                            <Button type="button" variant="ghost" size="sm" class="text-destructive" @click="removeImage(im.id)"
                                ><Trash2 /> Remove</Button
                            >
                        </template>
                        <figcaption v-else class="text-xs text-muted-foreground">{{ im.alt_text || 'No alt text' }}</figcaption>
                    </figure>
                </div>
            </section>

            <!-- Variants -->
            <DataTable v-else-if="tab === 'Variants'" :empty="!item.variants.length" empty-text="Sold as a single SKU.">
                <thead>
                    <tr>
                        <th>Variant</th>
                        <th>SKU</th>
                        <th class="text-right">Price</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="v in item.variants" :key="v.id">
                        <td>{{ v.name }}<span v-if="v.is_default" class="ml-2 text-xs text-muted-foreground">(default)</span></td>
                        <td class="font-mono text-xs">{{ v.sku }}</td>
                        <td class="text-right tabular-nums">{{ v.selling_price === null ? 'Item price' : formatBDT(v.selling_price) }}</td>
                        <td><StatusBadge :value="v.is_active" /></td>
                    </tr>
                </tbody>
            </DataTable>

            <!-- History -->
            <section v-else class="rounded-xl border bg-card p-4 text-sm shadow-sm">
                <p v-if="!history.length" class="text-muted-foreground">No changes recorded.</p>
                <ol class="grid gap-2">
                    <li v-for="h in history" :key="h.id" class="flex flex-wrap items-baseline gap-x-2 border-b pb-2 last:border-0">
                        <span class="font-medium">{{ h.user ?? 'System' }}</span>
                        <template v-if="h.field === 'created'"><span>created this item</span></template>
                        <template v-else>
                            <span>changed {{ labelFor(h.field) }}</span>
                            <span class="text-muted-foreground line-through">{{ short(h.old) }}</span>
                            <span>→ {{ short(h.new) }}</span>
                            <span v-if="h.reason" class="basis-full text-xs text-muted-foreground">Reason: “{{ h.reason }}”</span>
                        </template>
                        <span class="ml-auto text-xs text-muted-foreground">{{ formatDateTime(h.at) }}</span>
                    </li>
                </ol>
            </section>
        </div>
    </AppLayout>
</template>
