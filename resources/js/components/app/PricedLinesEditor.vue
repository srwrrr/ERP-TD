<script setup lang="ts">
import SelectInput from '@/components/app/SelectInput.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatBDT } from '@/lib/format';
import { Plus, Trash2 } from 'lucide-vue-next';

interface Variant {
    id: number;
    name: string;
    sku: string;
    price: number;
}
interface ItemOption {
    id: number;
    name: string;
    sku: string;
    price: number;
    has_variants?: boolean;
    variants: Variant[];
}
type Line = { item_id: string | number; item_variant_id: string | number | null; quantity: number; [key: string]: unknown };

const props = defineProps<{
    modelValue: Line[];
    items: ItemOption[];
    priceKey: 'unit_price' | 'unit_cost';
    priceLabel: string;
    showDiscount?: boolean;
    /** "warehouse:item:variant" => quantity; with warehouseId it shows availability and caps nothing (the server decides). */
    stock?: Record<string, number>;
    warehouseId?: string | number;
    errors?: Record<string, string>;
}>();
const emit = defineEmits<{ 'update:modelValue': [lines: Line[]] }>();

const option = (id: string | number) => props.items.find((i) => i.id === Number(id));
const variantsOf = (id: string | number) => option(id)?.variants ?? [];

function available(line: Line): number | null {
    if (!props.stock || !props.warehouseId || !line.item_id) return null;

    return props.stock[`${props.warehouseId}:${line.item_id}:${line.item_variant_id || 0}`] ?? 0;
}

function lineTotal(line: Line): number {
    return Number(line.quantity || 0) * Number(line[props.priceKey] || 0) - Number(line.discount || 0);
}

function priceFor(line: Line): number {
    const o = option(line.item_id);
    const v = o?.variants.find((x) => x.id === Number(line.item_variant_id));

    return v?.price ?? o?.price ?? 0;
}

function pickItem(line: Line, value: string) {
    line.item_id = value;
    const o = option(value);
    line.item_variant_id = o && o.variants.length === 1 ? o.variants[0].id : null;
    line[props.priceKey] = priceFor(line);
}

function pickVariant(line: Line, value: string) {
    line.item_variant_id = value || null;
    line[props.priceKey] = priceFor(line);
}

function add() {
    emit('update:modelValue', [...props.modelValue, { item_id: '', item_variant_id: null, quantity: 1, [props.priceKey]: 0, discount: 0 }]);
}

function remove(idx: number) {
    emit(
        'update:modelValue',
        props.modelValue.filter((_, i) => i !== idx),
    );
}
</script>

<template>
    <div class="grid gap-3">
        <div
            v-for="(line, idx) in modelValue"
            :key="idx"
            class="grid items-start gap-2 rounded-lg border p-3 md:grid-cols-[2fr_1.2fr_0.6fr_0.8fr_0.7fr_auto]"
        >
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
                <SelectInput
                    :model-value="line.item_variant_id"
                    :disabled="!variantsOf(line.item_id).length"
                    @update:model-value="pickVariant(line, $event)"
                >
                    <option value="">{{ variantsOf(line.item_id).length ? 'Select variant…' : 'No variants' }}</option>
                    <option v-for="v in variantsOf(line.item_id)" :key="v.id" :value="v.id">{{ v.name }}</option>
                </SelectInput>
                <span v-if="errors?.[`items.${idx}.item_variant_id`]" class="text-destructive">{{ errors[`items.${idx}.item_variant_id`] }}</span>
            </label>
            <label class="grid gap-1 text-xs font-medium">
                Qty
                <Input v-model="line.quantity as number" type="number" min="1" step="1" />
                <span
                    v-if="available(line) !== null"
                    class="text-[11px] font-normal"
                    :class="Number(line.quantity) > (available(line) ?? 0) ? 'text-destructive' : 'text-muted-foreground'"
                >
                    {{ available(line) }} in stock
                </span>
                <span v-if="errors?.[`items.${idx}.quantity`]" class="text-destructive">{{ errors[`items.${idx}.quantity`] }}</span>
            </label>
            <label class="grid gap-1 text-xs font-medium">
                {{ priceLabel }}
                <Input v-model="line[priceKey] as number" type="number" min="0" step="0.01" />
            </label>
            <label v-if="showDiscount" class="grid gap-1 text-xs font-medium">
                Discount
                <Input v-model="line.discount as number" type="number" min="0" step="0.01" />
                <span v-if="errors?.[`items.${idx}.discount`]" class="text-destructive">{{ errors[`items.${idx}.discount`] }}</span>
            </label>
            <div v-else />
            <div class="flex items-end gap-1">
                <div class="mb-2 whitespace-nowrap text-sm font-semibold tabular-nums">{{ formatBDT(lineTotal(line)) }}</div>
                <Button type="button" variant="ghost" size="icon" class="text-destructive" @click="remove(idx)"><Trash2 /></Button>
            </div>
        </div>
        <div>
            <Button type="button" variant="outline" size="sm" @click="add"><Plus /> Add line</Button>
        </div>
        <p v-if="errors?.items" class="text-sm text-destructive">{{ errors.items }}</p>
    </div>
</template>
