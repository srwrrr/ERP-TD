import { computed, reactive } from 'vue';

/** An attribute set as the item form receives it, e.g. Color with its values. */
export type AttributeSetOption = { code: string; name: string; required: boolean; values: string[] };

/** One part of a variant's combination: which value of which set, e.g. { set: 'color', value: 'Black' }. */
type CombinationPart = { set: string; value: string };

export type BuiltVariant = {
    id?: number | null;
    name: string;
    combination: CombinationPart[] | null;
    sku: string;
    barcode: string | null;
    selling_price: string | number | null;
    is_active: boolean;
    is_default: boolean;
};

/** More rows than this is almost always a mistake, so Generate refuses. */
export const MAX_VARIANTS = 100;

/** Every combination of the ticked values: [Black, White] x [Red, Blue] gives 4. */
function combinationsOf(lists: CombinationPart[][]): CombinationPart[][] {
    return lists.reduce<CombinationPart[][]>((acc, list) => acc.flatMap((combo) => list.map((part) => [...combo, part])), [[]]);
}

/** Same key whatever order the sets are in, so an edited item finds its existing rows. Matches the server check. */
function combinationKey(combination: CombinationPart[]): string {
    return combination
        .map((p) => `${p.set}=${p.value}`.toLowerCase())
        .sort()
        .join('|');
}

/** Suggested SKU: the item SKU plus the values, e.g. RK61 + Black + Red = RK61-BLACK-RED. */
function suggestSku(base: string, combination: CombinationPart[]): string {
    const parts = combination.map((p) =>
        p.value
            .toUpperCase()
            .replace(/[^A-Z0-9]+/g, '-')
            .replace(/^-|-$/g, ''),
    );
    return [base, ...parts].filter(Boolean).join('-').slice(0, 60);
}

/**
 * The "Build from attribute sets" panel on the item form:
 * pick sets, tick values, then generate one variant per combination (as in Sors).
 */
export function useVariantBuilder(sets: AttributeSetOption[], existing: BuiltVariant[]) {
    // set code -> ticked values; filled from the item's saved variants when editing
    const picked = reactive<Record<string, string[]>>({});
    for (const v of existing) {
        for (const p of v.combination ?? []) {
            picked[p.set] ??= [];
            if (!picked[p.set].includes(p.value)) picked[p.set].push(p.value);
        }
    }

    /** Sets with at least one ticked value, in the order the sets are listed. */
    const chosen = computed(() => sets.filter((s) => picked[s.code]?.length));
    const count = computed(() => (chosen.value.length ? chosen.value.reduce((n, s) => n * picked[s.code].length, 1) : 0));

    function toggleSet(code: string, on: boolean) {
        if (on) picked[code] ??= [];
        else delete picked[code];
    }

    function toggleValue(code: string, value: string, on: boolean) {
        const list = picked[code] ?? [];
        picked[code] = on ? [...list, value] : list.filter((x) => x !== value);
    }

    /**
     * The new variant list. A row whose combination already exists is kept as it is (id, SKU, price, barcode),
     * new combinations get a suggested name and SKU, and rows typed in by hand stay at the end.
     */
    function generate(current: BuiltVariant[], baseSku: string): BuiltVariant[] {
        const lists = chosen.value.map((s) => s.values.filter((v) => picked[s.code].includes(v)).map((value) => ({ set: s.code, value })));
        const byKey = new Map(current.filter((v) => v.combination?.length).map((v) => [combinationKey(v.combination!), v]));

        const rows = combinationsOf(lists).map(
            (combination) =>
                byKey.get(combinationKey(combination)) ?? {
                    name: combination.map((p) => p.value).join(' / '),
                    combination,
                    sku: suggestSku(baseSku, combination),
                    barcode: '',
                    selling_price: '',
                    is_active: true,
                    is_default: false,
                },
        );
        const result = [...rows, ...current.filter((v) => !v.combination?.length)];

        if (result.length && !result.some((v) => v.is_default)) result[0].is_default = true;
        return result;
    }

    return { picked, chosen, count, toggleSet, toggleValue, generate };
}
