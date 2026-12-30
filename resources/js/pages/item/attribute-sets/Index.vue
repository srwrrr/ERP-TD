<script setup lang="ts">
import DataTable from '@/components/app/DataTable.vue';
import FormField from '@/components/app/FormField.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import Pagination from '@/components/app/Pagination.vue';
import StatusBadge from '@/components/app/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { useCan } from '@/composables/useCan';
import { useFilters } from '@/composables/useFilters';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem, Paginated } from '@/types';
import { Head, router, useForm } from '@inertiajs/vue3';
import { Pencil, Plus, Trash2 } from 'lucide-vue-next';
import { computed, ref } from 'vue';

interface AttributeSet {
    id: number;
    name: string;
    code: string;
    is_required: boolean;
    is_active: boolean;
    values: { id: number; value: string }[];
}

const props = defineProps<{ sets: Paginated<AttributeSet>; stats: { total: number; required: number }; filters: { search?: string } }>();

const can = useCan();
const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Item', href: '/modules/item/items' },
    { title: 'Attribute Sets', href: '/modules/item/attribute-sets' },
];
const filters = useFilters({ search: props.filters.search ?? '' }, route('item.attribute-sets.index'));

const open = ref(false);
const editing = ref<AttributeSet | null>(null);
const valuesText = ref('');
const form = useForm({ name: '', code: '', is_required: false as boolean, is_active: true as boolean });
const valueErrors = computed(
    () =>
        Object.entries(form.errors as Record<string, string>)
            .filter(([k]) => k.startsWith('values'))
            .map(([, v]) => v)[0],
);

function openCreate() {
    editing.value = null;
    form.reset();
    form.clearErrors();
    valuesText.value = '';
    open.value = true;
}

function openEdit(s: AttributeSet) {
    editing.value = s;
    form.clearErrors();
    Object.assign(form, { name: s.name, code: s.code, is_required: s.is_required, is_active: s.is_active });
    valuesText.value = s.values.map((v) => v.value).join('\n');
    open.value = true;
}

function submit() {
    const opts = { preserveScroll: true, onSuccess: () => (open.value = false) };
    form.transform((d) => ({ ...d, values: valuesText.value.split('\n') }));
    if (editing.value) form.put(route('item.attribute-sets.update', editing.value.id), opts);
    else form.post(route('item.attribute-sets.store'), opts);
}

function remove(s: AttributeSet) {
    if (confirm(`Delete attribute set "${s.name}" and its values?`))
        router.delete(route('item.attribute-sets.destroy', s.id), { preserveScroll: true });
}
</script>

<template>
    <Head title="Attribute Sets" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-5 p-4">
            <PageHeader title="Attribute Sets" description="Named lists of values (Color, Switch type, DPI…) used for variants and specifications.">
                <Button v-if="can('item.attribute-sets.create')" @click="openCreate"><Plus /> Add attribute set</Button>
            </PageHeader>

            <div class="flex flex-wrap items-center gap-3">
                <Input v-model="filters.search" placeholder="Search attribute sets…" class="max-w-xs" />
                <span class="text-sm text-muted-foreground">{{ stats.total }} sets · {{ stats.required }} required</span>
            </div>

            <DataTable :empty="!sets.data.length" empty-text="No attribute sets yet.">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Code</th>
                        <th>Values</th>
                        <th>Required</th>
                        <th>Status</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="s in sets.data" :key="s.id">
                        <td class="font-medium">{{ s.name }}</td>
                        <td class="font-mono text-xs">{{ s.code }}</td>
                        <td class="max-w-sm truncate text-muted-foreground" :title="s.values.map((v) => v.value).join(', ')">
                            {{ s.values.length }} ·
                            {{
                                s.values
                                    .slice(0, 4)
                                    .map((v) => v.value)
                                    .join(', ')
                            }}{{ s.values.length > 4 ? '…' : '' }}
                        </td>
                        <td>{{ s.is_required ? 'Required' : '—' }}</td>
                        <td><StatusBadge :value="s.is_active" /></td>
                        <td class="text-right">
                            <div class="flex justify-end gap-1">
                                <Button v-if="can('item.attribute-sets.update')" variant="ghost" size="icon" @click="openEdit(s)"><Pencil /></Button>
                                <Button
                                    v-if="can('item.attribute-sets.delete')"
                                    variant="ghost"
                                    size="icon"
                                    class="text-destructive"
                                    @click="remove(s)"
                                    ><Trash2
                                /></Button>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </DataTable>
            <Pagination :paginator="sets" />
        </div>

        <Dialog v-model:open="open">
            <DialogContent class="max-w-md">
                <DialogHeader
                    ><DialogTitle>{{ editing ? 'Edit attribute set' : 'Add attribute set' }}</DialogTitle></DialogHeader
                >
                <form class="grid gap-3" @submit.prevent="submit">
                    <div class="grid grid-cols-2 gap-3">
                        <FormField label="Name" :error="form.errors.name" required><Input v-model="form.name" /></FormField>
                        <FormField label="Code" :error="form.errors.code" required><Input v-model="form.code" placeholder="switch_type" /></FormField>
                    </div>
                    <FormField label="Values, one per line" :error="valueErrors" required>
                        <textarea v-model="valuesText" rows="6" class="w-full rounded-md border border-input bg-background px-3 py-2 text-sm" />
                    </FormField>
                    <div class="flex gap-5">
                        <label class="flex items-center gap-2 text-sm"
                            ><input v-model="form.is_required" type="checkbox" class="size-4 rounded border-input" /> Required</label
                        >
                        <label class="flex items-center gap-2 text-sm"
                            ><input v-model="form.is_active" type="checkbox" class="size-4 rounded border-input" /> Active</label
                        >
                    </div>
                    <DialogFooter>
                        <Button type="button" variant="outline" @click="open = false">Cancel</Button>
                        <Button type="submit" :disabled="form.processing">Save</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </AppLayout>
</template>
