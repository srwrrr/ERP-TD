<script setup lang="ts">
import DataTable from '@/components/app/DataTable.vue';
import FormField from '@/components/app/FormField.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import SelectInput from '@/components/app/SelectInput.vue';
import StatusBadge from '@/components/app/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { useCan } from '@/composables/useCan';
import { useFilters } from '@/composables/useFilters';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Pencil, Play, Plus, Trash2 } from 'lucide-vue-next';
import { computed, ref } from 'vue';

interface Scope {
    field: string;
    in?: string[];
    not_in?: string[];
}
interface Params {
    min?: number;
    max?: number;
    other?: string;
    values?: string[];
    scope?: Scope;
}
interface QualityRule {
    id: number;
    name: string;
    field: string;
    type: string;
    params: Params | null;
    severity: string;
    category: string;
    is_active: boolean;
    live_issues: number;
    built_in: boolean;
}

const props = defineProps<{
    rules: QualityRule[];
    options: { types: string[]; fields: Record<string, string>; severities: string[]; categories: string[] };
    filters: { search?: string; category?: string };
}>();

const can = useCan();
const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Item', href: '/modules/item/items' },
    { title: 'Quality Rules', href: '/modules/item/quality-rules' },
];
const filters = useFilters({ search: props.filters.search ?? '', category: props.filters.category ?? '' }, route('item.quality-rules.index'));

const typeLabels: Record<string, string> = {
    required: 'Must be filled in',
    length: 'Character length',
    word_count: 'Word count',
    numeric_range: 'Number range',
    not_above_field: 'Not above another field',
    min_count: 'At least N entries',
    allowed_values: 'One of a list',
    valid_url: 'Valid web link',
    img_alt: 'Images have alt text',
    specs_filled: 'Specifications filled in',
};
const takesMinMax = ['length', 'word_count', 'numeric_range'];

const fieldName = (f: string) => props.options.fields[f] ?? f;

/** One-line, plain-language description of what the rule checks. */
function describe(r: QualityRule): string {
    const p = r.params ?? {};
    const f = fieldName(r.field);
    const range = (unit: string) =>
        p.min !== undefined && p.max !== undefined
            ? `${p.min}–${p.max} ${unit}`
            : p.min !== undefined
              ? `at least ${p.min} ${unit}`
              : `at most ${p.max} ${unit}`;
    const text: Record<string, string> = {
        required: `${f} is filled in`,
        length: `${f}: ${range('characters')}`,
        word_count: `${f}: ${range('words')}`,
        numeric_range: `${f}: ${range('')}`.trim(),
        not_above_field: `${f} ≤ ${fieldName(p.other ?? '')}`,
        min_count: `${f}: at least ${p.min}`,
        allowed_values: `${f} is one of ${(p.values ?? []).join(', ')}`,
        valid_url: `${f} is a valid http(s) link`,
        img_alt: 'Every image has alt text',
        specs_filled: 'Every specification row has a value',
        duplicate: 'No other item has the same or a nearly identical name (not counted in the score)',
    };
    return text[r.type] ?? r.type;
}

function describeScope(s?: Scope): string {
    if (!s) return 'All items';
    const values = s.in ?? s.not_in ?? [];
    const f = s.field === 'available_in_ecommerce' ? 'On website' : fieldName(s.field);
    return `${f} ${s.in ? 'is' : 'is not'} ${values.join(', ')}`;
}

// Dialog
const open = ref(false);
const editing = ref<QualityRule | null>(null);
const blank = {
    name: '',
    field: 'description',
    type: 'required',
    severity: 'warning',
    category: 'Content',
    is_active: true as boolean,
    min: '' as string | number,
    max: '' as string | number,
    other: '',
    values: '',
    scope_field: '',
    scope_mode: 'in',
    scope_values: '',
};
const form = useForm({ ...blank });

function openCreate() {
    editing.value = null;
    form.defaults({ ...blank });
    form.reset();
    form.clearErrors();
    open.value = true;
}

function openEdit(r: QualityRule) {
    editing.value = r;
    form.clearErrors();
    const p = r.params ?? {};
    Object.assign(form, {
        name: r.name,
        field: r.field,
        type: r.type,
        severity: r.severity,
        category: r.category,
        is_active: r.is_active,
        min: p.min ?? '',
        max: p.max ?? '',
        other: p.other ?? '',
        values: (p.values ?? []).join(', '),
        scope_field: p.scope?.field ?? '',
        scope_mode: p.scope?.not_in ? 'not_in' : 'in',
        scope_values: (p.scope?.in ?? p.scope?.not_in ?? []).join(', '),
    });
    open.value = true;
}

const needs = computed(() => ({
    minMax: takesMinMax.includes(form.type),
    min: form.type === 'min_count',
    other: form.type === 'not_above_field',
    values: form.type === 'allowed_values',
}));

function submit() {
    const opts = { preserveScroll: true, onSuccess: () => (open.value = false) };
    form.transform((d) => ({ ...d, min: d.min === '' ? null : d.min, max: d.max === '' ? null : d.max, other: d.other || null }));
    if (editing.value) form.put(route('item.quality-rules.update', editing.value.id), opts);
    else form.post(route('item.quality-rules.store'), opts);
}

function remove(r: QualityRule) {
    if (confirm(`Delete rule "${r.name}"?`)) router.delete(route('item.quality-rules.destroy', r.id), { preserveScroll: true });
}

const running = ref(false);
function runAll() {
    running.value = true;
    router.post(route('item.quality-rules.run'), {}, { preserveScroll: true, onFinish: () => (running.value = false) });
}
</script>

<template>
    <Head title="Quality Rules" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-5 p-4">
            <PageHeader
                title="Quality Rules"
                description="Checks every item is held to. Errors keep an item off the website; warnings only lower its score. Saving a rule re-checks all items."
            >
                <Button v-if="can('item.quality-rules.run')" variant="outline" :disabled="running" @click="runAll">
                    <Play /> {{ running ? 'Checking…' : 'Run all checks' }}
                </Button>
                <Button v-if="can('item.quality-rules.create')" @click="openCreate"><Plus /> Add rule</Button>
            </PageHeader>

            <div class="flex flex-wrap gap-2">
                <Input v-model="filters.search" placeholder="Search rules…" class="max-w-xs" />
                <SelectInput v-model="filters.category" class="w-44">
                    <option value="">All categories</option>
                    <option v-for="c in options.categories" :key="c" :value="c">{{ c }}</option>
                </SelectInput>
            </div>

            <DataTable :empty="!rules.length" empty-text="No rules yet.">
                <thead>
                    <tr>
                        <th>Rule</th>
                        <th>Checks</th>
                        <th>Applies to</th>
                        <th>Severity</th>
                        <th>Open issues</th>
                        <th>Status</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="r in rules" :key="r.id" :class="r.is_active ? '' : 'opacity-60'">
                        <td>
                            <div class="font-medium">{{ r.name }}</div>
                            <div class="text-xs text-muted-foreground">{{ r.category }}</div>
                        </td>
                        <td class="text-sm">{{ describe(r) }}</td>
                        <td class="text-sm text-muted-foreground">{{ describeScope(r.params?.scope) }}</td>
                        <td><StatusBadge :value="r.severity" /></td>
                        <td class="tabular-nums">
                            <Link
                                v-if="r.live_issues"
                                :href="route('item.quality-issues.index', { rule_id: r.id })"
                                class="font-medium hover:underline"
                                >{{ r.live_issues }}</Link
                            >
                            <span v-else class="text-muted-foreground">0</span>
                        </td>
                        <td><StatusBadge :value="r.is_active" :labels="{ active: 'On', inactive: 'Off' }" /></td>
                        <td class="text-right">
                            <div class="flex justify-end gap-1">
                                <Button v-if="can('item.quality-rules.update')" variant="ghost" size="icon" @click="openEdit(r)"><Pencil /></Button>
                                <Button
                                    v-if="can('item.quality-rules.delete')"
                                    variant="ghost"
                                    size="icon"
                                    class="text-destructive"
                                    @click="remove(r)"
                                    ><Trash2
                                /></Button>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </DataTable>
        </div>

        <Dialog v-model:open="open">
            <DialogContent class="max-w-lg">
                <DialogHeader>
                    <DialogTitle>{{ editing ? 'Edit rule' : 'Add rule' }}</DialogTitle>
                    <DialogDescription>Applies to every item in scope the next time it is checked (straight away when you save).</DialogDescription>
                </DialogHeader>
                <form class="grid gap-3" @submit.prevent="submit">
                    <FormField label="Name" :error="form.errors.name" required><Input v-model="form.name" maxlength="150" /></FormField>
                    <p v-if="editing?.built_in" class="rounded-md bg-muted p-2 text-xs text-muted-foreground">
                        Built-in check, run across the whole catalogue. You can rename it, change its severity or turn it off.
                    </p>
                    <template v-else>
                        <div class="grid grid-cols-2 gap-3">
                            <FormField label="Field" :error="form.errors.field" required>
                                <SelectInput v-model="form.field">
                                    <option v-for="(label, key) in options.fields" :key="key" :value="key">{{ label }}</option>
                                </SelectInput>
                            </FormField>
                            <FormField label="Check" :error="form.errors.type" required>
                                <SelectInput v-model="form.type">
                                    <option v-for="t in options.types" :key="t" :value="t">{{ typeLabels[t] ?? t }}</option>
                                </SelectInput>
                            </FormField>
                        </div>

                        <div v-if="needs.minMax" class="grid grid-cols-2 gap-3">
                            <FormField label="Minimum" :error="form.errors.min"
                                ><Input v-model="form.min" type="number" min="0" step="any"
                            /></FormField>
                            <FormField label="Maximum" :error="form.errors.max"
                                ><Input v-model="form.max" type="number" min="0" step="any"
                            /></FormField>
                        </div>
                        <FormField v-if="needs.min" label="At least" :error="form.errors.min" required
                            ><Input v-model="form.min" type="number" min="1"
                        /></FormField>
                        <FormField v-if="needs.other" label="Must not be above" :error="form.errors.other" required>
                            <SelectInput v-model="form.other">
                                <option value="" disabled>Choose a field</option>
                                <option v-for="(label, key) in options.fields" :key="key" :value="key" :disabled="key === form.field">
                                    {{ label }}
                                </option>
                            </SelectInput>
                        </FormField>
                        <FormField v-if="needs.values" label="Allowed values (comma separated)" :error="form.errors.values" required>
                            <Input v-model="form.values" placeholder="pcs, box, set" />
                        </FormField>
                    </template>

                    <div class="grid grid-cols-2 gap-3">
                        <FormField label="Severity" :error="form.errors.severity" required>
                            <SelectInput v-model="form.severity">
                                <option v-for="s in options.severities" :key="s" :value="s" class="capitalize">{{ s }}</option>
                            </SelectInput>
                        </FormField>
                        <FormField label="Category" :error="form.errors.category" required>
                            <SelectInput v-model="form.category">
                                <option v-for="c in options.categories" :key="c" :value="c">{{ c }}</option>
                            </SelectInput>
                        </FormField>
                    </div>

                    <fieldset v-if="!editing?.built_in" class="grid gap-2 rounded-md border p-3">
                        <legend class="px-1 text-sm font-medium">Only check items where (optional)</legend>
                        <div class="grid grid-cols-[1fr_6rem] gap-2">
                            <SelectInput v-model="form.scope_field">
                                <option value="">All items</option>
                                <option v-for="(label, key) in options.fields" :key="key" :value="key">{{ label }}</option>
                            </SelectInput>
                            <SelectInput v-model="form.scope_mode" :disabled="!form.scope_field">
                                <option value="in">is</option>
                                <option value="not_in">is not</option>
                            </SelectInput>
                        </div>
                        <FormField label="Values" :error="form.errors.scope_values">
                            <Input
                                v-model="form.scope_values"
                                :disabled="!form.scope_field"
                                placeholder="Values, comma separated (e.g. yes, or Keyboards, Mice)"
                            />
                        </FormField>
                    </fieldset>

                    <label class="flex items-center gap-2 text-sm"
                        ><input v-model="form.is_active" type="checkbox" class="size-4 rounded border-input" /> Rule is on</label
                    >
                    <DialogFooter>
                        <Button type="button" variant="outline" @click="open = false">Cancel</Button>
                        <Button type="submit" :disabled="form.processing">{{ form.processing ? 'Saving and re-checking…' : 'Save' }}</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </AppLayout>
</template>
