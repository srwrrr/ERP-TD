<script setup lang="ts">
import FormField from '@/components/app/FormField.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import SelectInput from '@/components/app/SelectInput.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { MAX_VARIANTS, useVariantBuilder, type AttributeSetOption, type BuiltVariant } from '@/composables/useVariantBuilder';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Plus, Trash2, X } from 'lucide-vue-next';
import { computed } from 'vue';

type Variant = BuiltVariant;

const props = defineProps<{
    item: Record<string, any> | null;
    brands: { id: number; name: string }[];
    categories: { id: number; name: string }[];
    units: { code: string; name: string }[];
    templates: { id: number; name: string; rows: { group: string | null; label: string }[] }[];
    attributeSets: AttributeSetOption[];
    gate: boolean;
    priceApprovalPercent: number | null;
}>();

type SpecRow = { group: string | null; label: string; value: string | null };

const i = props.item;
const form = useForm({
    name: i?.name ?? '',
    sku: i?.sku ?? '',
    barcode: i?.barcode ?? '',
    type: i?.type ?? 'standard',
    status: i?.status ?? 'active',
    brand_id: (i?.brand_id ?? '') as string | number,
    unit: i?.unit ?? 'pcs',
    selling_price: i?.selling_price ?? 0,
    purchasing_price: i?.purchasing_price ?? 0,
    reorder_level: i?.reorder_level ?? 0,
    available_in_pos: i?.available_in_pos ?? true,
    available_in_ecommerce: i?.available_in_ecommerce ?? false,
    is_saleable: i?.is_saleable ?? true,
    is_purchaseable: i?.is_purchaseable ?? true,
    is_returnable: i?.is_returnable ?? true,
    is_serialized: i?.is_serialized ?? false,
    is_track_inventory: i?.is_track_inventory ?? true,
    featured: i?.featured ?? false,
    category_ids: (i?.category_ids ?? []) as number[],
    change_reason: '',
    variants: (i?.variants ?? []) as Variant[],
    regular_price: (i?.regular_price ?? '') as string | number,
    vat_rate: (i?.vat_rate ?? 0) as string | number,
    warranty_days: (i?.warranty_days ?? 0) as string | number,
    weight_kg: (i?.weight_kg ?? '') as string | number,
    length_cm: (i?.length_cm ?? '') as string | number,
    width_cm: (i?.width_cm ?? '') as string | number,
    height_cm: (i?.height_cm ?? '') as string | number,
    short_description: i?.short_description ?? '',
    description: i?.description ?? '',
    key_features: ((i?.key_features as string[] | null)?.length ? [...i!.key_features] : ['']) as string[],
    meta_title: i?.meta_title ?? '',
    meta_description: i?.meta_description ?? '',
    specification_template_id: (i?.specification_template_id ?? '') as string | number,
    specifications: (i?.specifications ?? []) as SpecRow[],
});

/** Fills the specification rows from the chosen template, keeping values already typed for the same label. */
function applyTemplate() {
    const t = props.templates.find((x) => x.id === Number(form.specification_template_id));
    if (!t) return;
    const typed = new Map(form.specifications.map((s) => [s.label, s.value]));
    form.specifications = t.rows.map((r) => ({ group: r.group, label: r.label, value: typed.get(r.label) ?? '' }));
}

/** Shown while editing, as in Sors. It is not stored or enforced anywhere (that comes with Item Quality). */
const completeness = computed(() => {
    const checks = [
        !!form.name,
        !!form.sku,
        form.brand_id !== '',
        form.category_ids.length > 0,
        Number(form.selling_price) > 0,
        !!form.short_description,
        !!form.description,
        form.key_features.some((f) => f.trim()),
        form.specifications.some((s) => s.value),
        Number(form.weight_kg) > 0,
        !!form.meta_title,
    ];
    return Math.round((checks.filter(Boolean).length / checks.length) * 100);
});

// Sensitive changes (Item Quality): a reason for price/status changes, approval for large selling-price changes.
const money = (v: unknown) => (v === null || v === '' || v === undefined ? null : Number(v).toFixed(2));
const sensitiveChanged = computed(() => {
    if (!i) return [];
    const changed: string[] = [];
    if (money(form.selling_price) !== money(i.selling_price)) changed.push('selling price');
    if (money(form.regular_price) !== money(i.regular_price)) changed.push('regular price');
    if (money(form.purchasing_price) !== money(i.purchasing_price)) changed.push('purchase price');
    if (form.status !== i.status) changed.push('status');
    return changed;
});
const bigPriceChange = computed(() => {
    const old = Number(i?.selling_price ?? 0);
    if (!i || props.priceApprovalPercent === null || old <= 0) return null;
    const pct = (Math.abs(Number(form.selling_price) - old) / old) * 100;
    return pct > props.priceApprovalPercent ? Math.round(pct) : null;
});

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Item', href: '/modules/item/items' },
    { title: 'Items', href: route('item.items.index') },
    { title: i ? `Edit ${i.sku}` : 'Add item', href: '#' },
];

const flags: [string, string][] = [
    ['available_in_pos', 'Available in POS'],
    ['available_in_ecommerce', 'Available online'],
    ['is_saleable', 'Can be sold'],
    ['is_purchaseable', 'Can be purchased'],
    ['is_returnable', 'Can be returned'],
    ['is_serialized', 'Track serial numbers'],
    ['is_track_inventory', 'Track inventory'],
    ['featured', 'Featured'],
];

function addVariant() {
    form.variants.push({
        name: '',
        combination: null,
        sku: form.sku ? `${form.sku}-V${form.variants.length + 1}` : '',
        barcode: '',
        selling_price: '',
        is_active: true,
        is_default: !form.variants.length,
    });
}

// Variants from attribute sets: pick sets, tick values, Generate (see composables/useVariantBuilder.ts).
const builder = useVariantBuilder(props.attributeSets, form.variants);
const setName = (code: string) => props.attributeSets.find((s) => s.code === code)?.name ?? code;

function generateVariants() {
    form.variants = builder.generate(form.variants, form.sku);
}

function makeDefault(idx: number) {
    form.variants.forEach((v, n) => (v.is_default = n === idx));
}

function toggleCategory(id: number, on: boolean) {
    form.category_ids = on ? [...new Set([...form.category_ids, id])] : form.category_ids.filter((c) => c !== id);
}

function submit() {
    const blankToNull = (v: string | number) => (v === '' ? null : v);
    form.transform((d) => ({
        ...d,
        brand_id: blankToNull(d.brand_id),
        specification_template_id: blankToNull(d.specification_template_id),
        regular_price: blankToNull(d.regular_price),
        weight_kg: blankToNull(d.weight_kg),
        length_cm: blankToNull(d.length_cm),
        width_cm: blankToNull(d.width_cm),
        height_cm: blankToNull(d.height_cm),
        // A row left completely empty is dropped rather than reported as an error.
        specifications: d.specifications.filter((s) => s.label.trim() || (s.value ?? '').trim()),
    }));
    if (i) form.put(route('item.items.update', i.id));
    else form.post(route('item.items.store'));
}
</script>

<template>
    <Head :title="item ? 'Edit item' : 'Add item'" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <form class="flex flex-1 flex-col gap-5 p-4" @submit.prevent="submit">
            <PageHeader :title="item ? `Edit item: ${item.name}` : 'Add item'">
                <Button type="button" variant="outline" as-child><Link :href="route('item.items.index')">Cancel</Link></Button>
                <Button type="submit" :disabled="form.processing">Save item</Button>
            </PageHeader>

            <section class="grid gap-4 rounded-xl border bg-card p-4 shadow-sm md:grid-cols-2">
                <h2 class="font-medium md:col-span-2">Basics</h2>
                <FormField label="Name" :error="form.errors.name" required class="md:col-span-2"><Input v-model="form.name" /></FormField>
                <FormField label="SKU" :error="form.errors.sku" required><Input v-model="form.sku" /></FormField>
                <FormField label="Barcode" :error="form.errors.barcode"><Input v-model="form.barcode" /></FormField>
                <FormField label="Brand" :error="form.errors.brand_id">
                    <SelectInput v-model="form.brand_id">
                        <option value="">No brand</option>
                        <option v-for="b in brands" :key="b.id" :value="b.id">{{ b.name }}</option>
                    </SelectInput>
                </FormField>
                <FormField label="Unit" :error="form.errors.unit">
                    <SelectInput v-model="form.unit">
                        <option v-for="u in units" :key="u.code" :value="u.code">{{ u.name }} ({{ u.code }})</option>
                    </SelectInput>
                </FormField>
                <FormField label="Type" :error="form.errors.type">
                    <SelectInput v-model="form.type">
                        <option value="standard">Standard</option>
                        <option value="service">Service</option>
                        <option value="package">Package</option>
                    </SelectInput>
                </FormField>
                <FormField label="Status" :error="form.errors.status">
                    <SelectInput v-model="form.status">
                        <option value="active">Active</option>
                        <option value="draft">Draft</option>
                        <option value="inactive">Inactive</option>
                    </SelectInput>
                </FormField>
            </section>

            <div class="rounded-xl border bg-card p-3 shadow-sm">
                <div class="mb-1 flex justify-between text-xs text-muted-foreground">
                    <span>Completeness</span><span>{{ completeness }}%</span>
                </div>
                <div class="h-2 overflow-hidden rounded bg-muted">
                    <div class="h-full bg-primary transition-all" :style="{ width: `${completeness}%` }" />
                </div>
            </div>

            <section class="grid gap-4 rounded-xl border bg-card p-4 shadow-sm md:grid-cols-3">
                <h2 class="font-medium md:col-span-3">Pricing and stock</h2>
                <FormField label="Selling price (৳)" :error="form.errors.selling_price" required
                    ><Input v-model="form.selling_price" type="number" step="0.01" min="0"
                /></FormField>
                <FormField label="Regular / MSRP price (৳)" :error="form.errors.regular_price"
                    ><Input v-model="form.regular_price" type="number" step="0.01" min="0"
                /></FormField>
                <FormField label="Purchase price (৳)" :error="form.errors.purchasing_price" required
                    ><Input v-model="form.purchasing_price" type="number" step="0.01" min="0"
                /></FormField>
                <FormField label="Selling VAT (%)" :error="form.errors.vat_rate"
                    ><Input v-model="form.vat_rate" type="number" step="0.01" min="0" max="100"
                /></FormField>
                <FormField label="Reorder level" :error="form.errors.reorder_level" hint="Low-stock alert at or below this."
                    ><Input v-model="form.reorder_level" type="number" min="0"
                /></FormField>
                <FormField label="Warranty (days)" :error="form.errors.warranty_days" hint="0 for none, 365 for one year."
                    ><Input v-model="form.warranty_days" type="number" min="0"
                /></FormField>
                <div
                    v-if="gate && i && (sensitiveChanged.length || form.errors.change_reason)"
                    class="grid gap-2 rounded-md border border-amber-500/40 bg-amber-500/5 p-3 md:col-span-3"
                >
                    <FormField
                        :label="`Why are you changing the ${sensitiveChanged.join(', ') || 'price or status'}?`"
                        :error="form.errors.change_reason"
                        required
                        hint="Kept in the item history next to the change."
                    >
                        <Input v-model="form.change_reason" maxlength="255" placeholder="e.g. Supplier raised cost by 8%" />
                    </FormField>
                    <p v-if="bigPriceChange" class="text-xs text-amber-700 dark:text-amber-400">
                        This changes the selling price by {{ bigPriceChange }}%, above the {{ priceApprovalPercent }}% limit. The current price stays
                        until someone else approves the new one.
                    </p>
                </div>
            </section>

            <section class="grid gap-4 rounded-xl border bg-card p-4 shadow-sm sm:grid-cols-2 md:grid-cols-4">
                <h2 class="font-medium sm:col-span-2 md:col-span-4">Weight and size</h2>
                <FormField label="Weight (kg)" :error="form.errors.weight_kg"
                    ><Input v-model="form.weight_kg" type="number" step="0.001" min="0"
                /></FormField>
                <FormField label="Length (cm)" :error="form.errors.length_cm"
                    ><Input v-model="form.length_cm" type="number" step="0.01" min="0"
                /></FormField>
                <FormField label="Width (cm)" :error="form.errors.width_cm"
                    ><Input v-model="form.width_cm" type="number" step="0.01" min="0"
                /></FormField>
                <FormField label="Height (cm)" :error="form.errors.height_cm"
                    ><Input v-model="form.height_cm" type="number" step="0.01" min="0"
                /></FormField>
            </section>

            <section class="grid gap-4 rounded-xl border bg-card p-4 shadow-sm">
                <h2 class="font-medium">Website content</h2>
                <FormField label="Short description" :error="form.errors.short_description" hint="One line, shown on product cards.">
                    <Input v-model="form.short_description" maxlength="500" />
                </FormField>
                <FormField label="Description" :error="form.errors.description">
                    <textarea v-model="form.description" rows="6" class="w-full rounded-md border border-input bg-background px-3 py-2 text-sm" />
                </FormField>
                <FormField label="Key features" :error="(form.errors as any)['key_features']">
                    <div class="grid gap-2">
                        <div v-for="(_, k) in form.key_features" :key="k" class="flex gap-2">
                            <Input v-model="form.key_features[k]" :placeholder="`Feature ${k + 1}`" maxlength="200" />
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                :aria-label="`Remove feature ${k + 1}`"
                                @click="form.key_features.splice(k, 1)"
                                ><X
                            /></Button>
                        </div>
                        <Button type="button" variant="outline" size="sm" class="justify-self-start" @click="form.key_features.push('')"
                            ><Plus /> Add feature</Button
                        >
                    </div>
                </FormField>
                <div class="grid gap-4 md:grid-cols-2">
                    <FormField label="SEO title" :error="form.errors.meta_title"><Input v-model="form.meta_title" maxlength="120" /></FormField>
                    <FormField label="SEO description" :error="form.errors.meta_description"
                        ><Input v-model="form.meta_description" maxlength="300"
                    /></FormField>
                </div>
            </section>

            <section class="grid gap-3 rounded-xl border bg-card p-4 shadow-sm">
                <h2 class="font-medium">Specifications</h2>
                <div class="flex flex-wrap items-end gap-2">
                    <FormField label="Template" :error="form.errors.specification_template_id" class="min-w-60">
                        <SelectInput v-model="form.specification_template_id">
                            <option value="">No template</option>
                            <option v-for="t in templates" :key="t.id" :value="t.id">{{ t.name }}</option>
                        </SelectInput>
                    </FormField>
                    <Button type="button" variant="outline" :disabled="form.specification_template_id === ''" @click="applyTemplate"
                        >Use template rows</Button
                    >
                </div>
                <p v-if="!form.specifications.length" class="text-sm text-muted-foreground">
                    No specifications. Pick a template and use its rows, or add rows by hand.
                </p>
                <div v-for="(s, k) in form.specifications" :key="k" class="grid items-start gap-2 md:grid-cols-[1fr_1.2fr_1.6fr_auto]">
                    <Input v-model="s.group as string" placeholder="Group" />
                    <Input v-model="s.label" placeholder="Label" :aria-invalid="!!(form.errors as any)[`specifications.${k}.label`]" />
                    <Input v-model="s.value as string" placeholder="Value" />
                    <Button type="button" variant="ghost" size="icon" :aria-label="`Remove row ${k + 1}`" @click="form.specifications.splice(k, 1)"
                        ><X
                    /></Button>
                </div>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    class="justify-self-start"
                    @click="form.specifications.push({ group: form.specifications.at(-1)?.group ?? '', label: '', value: '' })"
                >
                    <Plus /> Add row
                </Button>
            </section>

            <section class="rounded-xl border bg-card p-4 shadow-sm">
                <h2 class="mb-3 font-medium">Categories</h2>
                <div class="flex flex-wrap gap-x-5 gap-y-2 text-sm">
                    <label v-for="c in categories" :key="c.id" class="flex items-center gap-2">
                        <input
                            type="checkbox"
                            class="size-4 rounded border-input"
                            :checked="form.category_ids.includes(c.id)"
                            @change="toggleCategory(c.id, ($event.target as HTMLInputElement).checked)"
                        />
                        {{ c.name }}
                    </label>
                </div>
            </section>

            <section class="rounded-xl border bg-card p-4 shadow-sm">
                <h2 class="mb-3 font-medium">Options</h2>
                <div class="grid gap-2 text-sm sm:grid-cols-2 lg:grid-cols-4">
                    <label v-for="[key, label] in flags" :key="key" class="flex items-center gap-2">
                        <input v-model="(form as any)[key]" type="checkbox" class="size-4 rounded border-input" /> {{ label }}
                    </label>
                </div>
                <p v-if="gate" class="mt-2 text-xs text-muted-foreground">
                    “Available online” marks the item for the website. It goes live once someone who did not edit it approves it (website moderators
                    publish their own items directly). Changing its website content later takes it off the website until it is approved or published
                    again.
                </p>
            </section>

            <section class="rounded-xl border bg-card p-4 shadow-sm">
                <div class="mb-3 flex items-center justify-between">
                    <h2 class="font-medium">Variants</h2>
                    <Button type="button" variant="outline" size="sm" @click="addVariant"><Plus /> Add variant</Button>
                </div>

                <div v-if="attributeSets.length" class="mb-4 rounded-md border p-3">
                    <p class="mb-2 text-sm font-medium">Build from attribute sets</p>
                    <div class="mb-2 flex flex-wrap gap-x-4 gap-y-1">
                        <label v-for="s in attributeSets" :key="s.code" class="flex items-center gap-2 text-sm">
                            <input
                                type="checkbox"
                                :checked="s.code in builder.picked"
                                @change="builder.toggleSet(s.code, ($event.target as HTMLInputElement).checked)"
                            />
                            {{ s.name }}<span v-if="s.required" class="text-muted-foreground">(required)</span>
                        </label>
                    </div>
                    <div v-for="s in attributeSets.filter((x) => x.code in builder.picked)" :key="s.code" class="mb-2">
                        <p class="text-xs text-muted-foreground">{{ s.name }}</p>
                        <div class="flex flex-wrap gap-x-4 gap-y-1">
                            <label v-for="value in s.values" :key="value" class="flex items-center gap-2 text-sm">
                                <input
                                    type="checkbox"
                                    :checked="builder.picked[s.code]?.includes(value)"
                                    @change="builder.toggleValue(s.code, value, ($event.target as HTMLInputElement).checked)"
                                />
                                {{ value }}
                            </label>
                        </div>
                    </div>
                    <div class="flex items-center gap-3">
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            :disabled="!builder.count.value || builder.count.value > MAX_VARIANTS"
                            @click="generateVariants"
                        >
                            Generate variants
                        </Button>
                        <span class="text-sm text-muted-foreground">
                            {{ builder.count.value }} combination(s)<template v-if="builder.count.value > MAX_VARIANTS"
                                >: too many, the limit is {{ MAX_VARIANTS }}</template
                            >. Rows already in the list are kept; delete the ones you don't sell.
                        </span>
                    </div>
                </div>

                <p v-if="(form.errors as any).variants" class="mb-2 text-sm text-destructive">{{ (form.errors as any).variants }}</p>
                <p v-if="!form.variants.length" class="text-sm text-muted-foreground">No variants: the item is sold as a single SKU.</p>
                <div v-for="(v, idx) in form.variants" :key="v.id ?? `new-${idx}`" class="mb-3 border-b pb-3 last:border-0">
                    <p v-if="v.combination?.length" class="mb-1 text-xs text-muted-foreground">
                        {{ v.combination.map((p) => `${setName(p.set)}: ${p.value}`).join(' · ') }}
                    </p>
                    <p v-if="(form.errors as any)[`variants.${idx}.combination`]" class="mb-1 text-sm text-destructive">
                        {{ (form.errors as any)[`variants.${idx}.combination`] }}
                    </p>
                    <div class="grid items-start gap-2 md:grid-cols-[1.4fr_1fr_1fr_0.8fr_auto_auto]">
                        <FormField label="Name" :error="(form.errors as any)[`variants.${idx}.name`]"
                            ><Input v-model="v.name" placeholder="e.g. Black / Red switch"
                        /></FormField>
                        <FormField label="SKU" :error="(form.errors as any)[`variants.${idx}.sku`]"><Input v-model="v.sku" /></FormField>
                        <FormField label="Barcode" :error="(form.errors as any)[`variants.${idx}.barcode`]"
                            ><Input v-model="v.barcode as string"
                        /></FormField>
                        <FormField label="Price (optional)"
                            ><Input v-model="v.selling_price as string" type="number" step="0.01" min="0"
                        /></FormField>
                        <label class="mt-8 flex items-center gap-1 text-sm"
                            ><input type="radio" name="default-variant" :checked="v.is_default" @change="makeDefault(idx)" /> Default</label
                        >
                        <Button type="button" variant="ghost" size="icon" class="mt-6 text-destructive" @click="form.variants.splice(idx, 1)"
                            ><Trash2
                        /></Button>
                    </div>
                </div>
            </section>
        </form>
    </AppLayout>
</template>
