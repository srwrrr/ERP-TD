<script setup lang="ts">
import DataTable from '@/components/app/DataTable.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import StatusBadge from '@/components/app/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useCan } from '@/composables/useCan';
import { formatBDT, formatDateTime } from '@/lib/format';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/vue3';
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
    variants: { id: number; name: string; sku: string; selling_price: string | null; is_active: boolean }[];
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
}

const props = defineProps<{ item: ItemView; history: Change[] }>();

const can = useCan();
const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Item', href: '/modules/item/items' },
    { title: 'Items', href: route('item.items.index') },
    { title: props.item.sku, href: '#' },
];

const tabs = ['Overview', 'Specifications', 'Images', 'Variants', 'History'] as const;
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
    created: 'created this item', selling_price: 'Selling price', regular_price: 'Regular price', purchasing_price: 'Purchase price',
    vat_rate: 'VAT rate', brand_id: 'Brand', specification_template_id: 'Specification template', key_features: 'Key features',
    short_description: 'Short description', meta_title: 'SEO title', meta_description: 'SEO description', weight_kg: 'Weight (kg)',
    available_in_ecommerce: 'Available online', available_in_pos: 'Available in POS', reorder_level: 'Reorder level',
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
    router.post(route('item.items.images.store', props.item.id), { images: [...files] }, {
        forceFormData: true,
        preserveScroll: true,
        onFinish: () => {
            uploading.value = false;
            if (fileInput.value) fileInput.value.value = '';
        },
        onSuccess: (page) => {
            for (const im of (page.props as any).item.images) altDrafts[im.id] ??= im.alt_text ?? '';
        },
    });
}
const saveAlt = (id: number) => router.put(route('item.items.images.update', [props.item.id, id]), { alt_text: altDrafts[id] || null }, { preserveScroll: true });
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
                <Button v-if="can('item.items.update')" as-child><Link :href="route('item.items.edit', item.id)"><Pencil /> Edit item</Link></Button>
            </PageHeader>

            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                <div class="rounded-lg border bg-card p-3">
                    <div class="text-xs text-muted-foreground">Stock</div>
                    <div class="text-lg font-semibold tabular-nums">{{ item.stock }}</div>
                    <div class="text-xs text-muted-foreground">Reorder at {{ item.reorder_level }}</div>
                </div>
                <div class="rounded-lg border bg-card p-3">
                    <div class="text-xs text-muted-foreground">Selling price</div>
                    <div class="text-lg font-semibold tabular-nums">{{ formatBDT(item.selling_price) }}</div>
                    <div class="text-xs text-muted-foreground">VAT {{ Number(item.vat_rate) }}%</div>
                </div>
                <div class="rounded-lg border bg-card p-3">
                    <div class="text-xs text-muted-foreground">Regular price</div>
                    <div class="text-lg font-semibold tabular-nums">{{ item.regular_price === null ? '—' : formatBDT(item.regular_price) }}</div>
                    <div class="text-xs text-muted-foreground">Purchase {{ formatBDT(item.purchasing_price) }}</div>
                </div>
                <div class="rounded-lg border bg-card p-3">
                    <div class="text-xs text-muted-foreground">Images</div>
                    <div class="text-lg font-semibold tabular-nums">{{ item.images.length }}</div>
                </div>
                <div class="rounded-lg border bg-card p-3">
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
                    {{ t }}<template v-if="t === 'History'"> ({{ history.length }})</template>
                </button>
            </div>

            <!-- Overview -->
            <div v-if="tab === 'Overview'" class="grid gap-4 lg:grid-cols-2">
                <section class="rounded-lg border bg-card p-4 text-sm">
                    <h2 class="mb-3 font-medium">Classification</h2>
                    <dl class="grid grid-cols-[9rem_1fr] gap-y-1.5">
                        <dt class="text-muted-foreground">Brand</dt><dd>{{ item.brand ?? '—' }}</dd>
                        <dt class="text-muted-foreground">Categories</dt><dd>{{ item.categories.join(', ') || '—' }}</dd>
                        <dt class="text-muted-foreground">Type</dt><dd class="capitalize">{{ item.type }}</dd>
                        <dt class="text-muted-foreground">Unit</dt><dd>{{ item.unit_name ?? item.unit }}</dd>
                        <dt class="text-muted-foreground">Barcode</dt><dd class="font-mono text-xs">{{ item.barcode ?? '—' }}</dd>
                        <dt class="text-muted-foreground">Warranty</dt><dd>{{ item.warranty_days ? `${item.warranty_days} days` : 'None' }}</dd>
                        <dt class="text-muted-foreground">Weight</dt><dd>{{ item.weight_kg === null ? '—' : `${Number(item.weight_kg)} kg` }}</dd>
                        <dt class="text-muted-foreground">Size (L × W × H)</dt><dd>{{ dims }}</dd>
                        <dt class="text-muted-foreground">Flags</dt><dd>{{ flags.join(' · ') || '—' }}</dd>
                    </dl>
                </section>
                <section class="rounded-lg border bg-card p-4 text-sm">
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

            <!-- Specifications -->
            <section v-else-if="tab === 'Specifications'" class="rounded-lg border bg-card p-4 text-sm">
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
            <section v-else-if="tab === 'Images'" class="grid gap-4 rounded-lg border bg-card p-4">
                <div v-if="can('item.items.update')">
                    <input ref="fileInput" type="file" accept="image/jpeg,image/png,image/webp" multiple class="hidden" @change="upload" />
                    <Button type="button" variant="outline" :disabled="uploading" @click="fileInput?.click()"><ImagePlus /> {{ uploading ? 'Uploading…' : 'Add images' }}</Button>
                    <p class="mt-1 text-xs text-muted-foreground">JPG, PNG or WebP, up to 4 MB each.</p>
                </div>
                <p v-if="!item.images.length" class="text-sm text-muted-foreground">No images.</p>
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <figure v-for="im in item.images" :key="im.id" class="grid gap-2 rounded-md border p-2">
                        <img :src="im.url" :alt="im.alt_text ?? ''" class="aspect-square w-full rounded object-contain" />
                        <template v-if="can('item.items.update')">
                            <Input v-model="altDrafts[im.id]" placeholder="Alt text" maxlength="160" @keydown.enter.prevent="saveAlt(im.id)" @blur="altDrafts[im.id] !== (im.alt_text ?? '') && saveAlt(im.id)" />
                            <Button type="button" variant="ghost" size="sm" class="text-destructive" @click="removeImage(im.id)"><Trash2 /> Remove</Button>
                        </template>
                        <figcaption v-else class="text-xs text-muted-foreground">{{ im.alt_text || 'No alt text' }}</figcaption>
                    </figure>
                </div>
            </section>

            <!-- Variants -->
            <DataTable v-else-if="tab === 'Variants'" :empty="!item.variants.length" empty-text="Sold as a single SKU.">
                <thead><tr><th>Variant</th><th>SKU</th><th class="text-right">Price</th><th>Status</th></tr></thead>
                <tbody>
                    <tr v-for="v in item.variants" :key="v.id">
                        <td>{{ v.name }}</td>
                        <td class="font-mono text-xs">{{ v.sku }}</td>
                        <td class="text-right tabular-nums">{{ v.selling_price === null ? 'Item price' : formatBDT(v.selling_price) }}</td>
                        <td><StatusBadge :value="v.is_active" /></td>
                    </tr>
                </tbody>
            </DataTable>

            <!-- History -->
            <section v-else class="rounded-lg border bg-card p-4 text-sm">
                <p v-if="!history.length" class="text-muted-foreground">No changes recorded.</p>
                <ol class="grid gap-2">
                    <li v-for="h in history" :key="h.id" class="flex flex-wrap items-baseline gap-x-2 border-b pb-2 last:border-0">
                        <span class="font-medium">{{ h.user ?? 'System' }}</span>
                        <template v-if="h.field === 'created'"><span>created this item</span></template>
                        <template v-else>
                            <span>changed {{ labelFor(h.field) }}</span>
                            <span class="text-muted-foreground line-through">{{ short(h.old) }}</span>
                            <span>→ {{ short(h.new) }}</span>
                        </template>
                        <span class="ml-auto text-xs text-muted-foreground">{{ formatDateTime(h.at) }}</span>
                    </li>
                </ol>
            </section>
        </div>
    </AppLayout>
</template>
