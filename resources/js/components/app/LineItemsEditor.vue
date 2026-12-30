<script setup lang="ts">
import SelectInput from '@/components/app/SelectInput.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Plus, Trash2 } from 'lucide-vue-next';

interface ItemOption {
    id: number;
    name: string;
    sku: string;
    variants: { id: number; name: string; sku: string }[];
}
type Line = { item_id: string | number; item_variant_id: string | number | null; [key: string]: unknown };

const props = defineProps<{
    modelValue: Line[];
    items: ItemOption[];
    /** Name of the quantity field on each line (quantity | quantity_change). */
    qtyKey: string;
    qtyLabel: string;
    allowNegative?: boolean;
    errors?: Record<string, string>;
}>();
const emit = defineEmits<{ 'update:modelValue': [lines: Line[]] }>();

const variantsOf = (id: string | number) => props.items.find((i) => i.id === Number(id))?.variants ?? [];

function add() {
    emit('update:modelValue', [...props.modelValue, { item_id: '', item_variant_id: null, [props.qtyKey]: props.allowNegative ? -1 : 1 }]);
}
function remove(idx: number) {
    emit(
        'update:modelValue',
        props.modelValue.filter((_, i) => i !== idx),
    );
}
function pickItem(line: Line, value: string) {
    line.item_id = value;
    line.item_variant_id = null;
}
</script>

<template>
    <div class="grid gap-3">
        <div v-for="(line, idx) in modelValue" :key="idx" class="grid items-start gap-2 rounded-lg border p-3 md:grid-cols-[2fr_1.2fr_0.7fr_auto]">
            <label class="grid gap-1 text-xs font-medium">
                Item
                <SelectInput :model-value="line.item_id" @update:model-value="pickItem(line, $event)">
                    <option value="" disabled>Select item…</option>
                    <option v-for="i in items" :key="i.id" :value="i.id">{{ i.name }} ({{ i.sku }})</option>
                </SelectInput>
                <span v-if="errors?.[`items.${idx}.item_id`]" class="text-destructive">{{ errors[`items.${idx}.item_id`] }}</span>
            </label>
            <label class="grid gap-1 text-xs font-medium">
                Variant
                <SelectInput v-model="line.item_variant_id" :disabled="!variantsOf(line.item_id).length">
                    <option value="">{{ variantsOf(line.item_id).length ? 'Select variant…' : 'No variants' }}</option>
                    <option v-for="v in variantsOf(line.item_id)" :key="v.id" :value="v.id">{{ v.name }}</option>
                </SelectInput>
                <span v-if="errors?.[`items.${idx}.item_variant_id`]" class="text-destructive">{{ errors[`items.${idx}.item_variant_id`] }}</span>
            </label>
            <label class="grid gap-1 text-xs font-medium">
                {{ qtyLabel }}
                <Input v-model="line[qtyKey] as number" type="number" :min="allowNegative ? undefined : 1" step="1" />
                <span v-if="errors?.[`items.${idx}.${qtyKey}`]" class="text-destructive">{{ errors[`items.${idx}.${qtyKey}`] }}</span>
            </label>
            <Button type="button" variant="ghost" size="icon" class="mt-5 text-destructive" @click="remove(idx)"><Trash2 /></Button>
        </div>
        <div>
            <Button type="button" variant="outline" size="sm" @click="add"><Plus /> Add line</Button>
        </div>
        <p v-if="errors?.items" class="text-sm text-destructive">{{ errors.items }}</p>
    </div>
</template>
