<?php

namespace App\Http\Controllers\Modules\Item;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Item;
use App\Models\Unit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ItemController extends Controller
{
    public function index(Request $request): Response
    {
        $items = Item::query()
            ->with(['brand:id,name', 'categories:id,name'])
            ->withSum('stocks as stock_quantity', 'quantity')
            ->when($request->string('search')->toString(), fn ($q, $s) => $q->where(fn ($w) => $w
                ->where('name', 'ilike', "%{$s}%")->orWhere('sku', 'ilike', "%{$s}%")->orWhere('barcode', 'like', "{$s}%")))
            ->when($request->input('brand_id'), fn ($q, $b) => $q->where('brand_id', $b))
            ->when($request->input('category_id'), fn ($q, $c) => $q->whereHas('categories', fn ($w) => $w->where('categories.id', $c)))
            ->when($request->input('status'), fn ($q, $s) => $q->where('status', $s))
            ->latest('id')->paginate(15)->withQueryString();

        return Inertia::render('item/items/Index', [
            'items' => $items->through(fn (Item $i) => [
                'id' => $i->id, 'name' => $i->name, 'sku' => $i->sku, 'barcode' => $i->barcode, 'status' => $i->status,
                'brand' => $i->brand?->name, 'categories' => $i->categories->pluck('name'),
                'selling_price' => $i->selling_price, 'stock' => (int) $i->stock_quantity,
                'reorder_level' => $i->reorder_level, 'is_serialized' => $i->is_serialized, 'has_variants' => $i->has_variants,
            ]),
            'summary' => [
                'total' => Item::count(), 'active' => Item::where('status', 'active')->count(),
                'serialized' => Item::where('is_serialized', true)->count(),
            ],
            'brands' => Brand::orderBy('name')->get(['id', 'name']),
            'categories' => Category::orderBy('name')->get(['id', 'name']),
            'filters' => $request->only('search', 'brand_id', 'category_id', 'status'),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('item/items/Form', ['item' => null, ...$this->lookups()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        $item = DB::transaction(function () use ($data, $request) {
            $item = Item::create([
                ...$this->itemColumns($data), 'slug' => $this->slug($data['name']), 'created_by' => $request->user()->id,
                'has_variants' => ! empty($data['variants']),
            ]);
            $item->categories()->sync($data['category_ids'] ?? []);
            $this->syncVariants($item, $data['variants'] ?? []);

            return $item;
        });

        AuditLog::record('item.created', $item, "Created item {$item->sku}");

        return to_route('item.items.index')->with('success', 'Item created.');
    }

    public function edit(Item $item): Response
    {
        $item->load(['categories:id', 'variants']);

        return Inertia::render('item/items/Form', [
            'item' => [
                ...$item->only('id', 'name', 'sku', 'barcode', 'type', 'status', 'brand_id', 'unit', 'selling_price',
                    'purchasing_price', 'available_in_pos', 'available_in_ecommerce', 'is_saleable', 'is_purchaseable',
                    'is_returnable', 'is_serialized', 'is_track_inventory', 'featured', 'reorder_level'),
                'category_ids' => $item->categories->pluck('id'),
                'variants' => $item->variants->map->only('id', 'name', 'sku', 'barcode', 'selling_price', 'is_active'),
            ],
            ...$this->lookups(),
        ]);
    }

    public function update(Request $request, Item $item): RedirectResponse
    {
        $data = $this->validated($request, $item);

        DB::transaction(function () use ($item, $data) {
            $item->update([...$this->itemColumns($data), 'has_variants' => ! empty($data['variants'])]);
            $item->categories()->sync($data['category_ids'] ?? []);
            $this->syncVariants($item, $data['variants'] ?? []);
        });

        AuditLog::record('item.updated', $item, "Updated item {$item->sku}");

        return to_route('item.items.index')->with('success', 'Item updated.');
    }

    public function destroy(Item $item): RedirectResponse
    {
        if ($item->stocks()->where('quantity', '>', 0)->exists()) {
            return back()->with('error', 'This item still has stock on hand.');
        }

        AuditLog::record('item.deleted', $item, "Deleted item {$item->sku}");
        $item->delete();

        return back()->with('success', 'Item deleted.');
    }

    private function lookups(): array
    {
        return [
            'brands' => Brand::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'categories' => Category::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'units' => Unit::where('is_active', true)->orderBy('name')->get(['code', 'name']),
        ];
    }

    private function validated(Request $request, ?Item $item = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:190'],
            'sku' => ['required', 'string', 'max:60', Rule::unique('items', 'sku')->ignore($item?->id)],
            'barcode' => ['nullable', 'string', 'max:60', Rule::unique('items', 'barcode')->ignore($item?->id)],
            'type' => ['required', Rule::in(['standard', 'service', 'package'])],
            'status' => ['required', Rule::in(['draft', 'active', 'inactive'])],
            'brand_id' => ['nullable', 'exists:brands,id'],
            'unit' => ['required', 'string', 'max:20', 'exists:units,code'],
            'selling_price' => ['required', 'numeric', 'min:0'],
            'purchasing_price' => ['required', 'numeric', 'min:0'],
            'reorder_level' => ['required', 'integer', 'min:0'],
            'available_in_pos' => ['boolean'], 'available_in_ecommerce' => ['boolean'],
            'is_saleable' => ['boolean'], 'is_purchaseable' => ['boolean'], 'is_returnable' => ['boolean'],
            'is_serialized' => ['boolean'], 'is_track_inventory' => ['boolean'], 'featured' => ['boolean'],
            'category_ids' => ['array'], 'category_ids.*' => ['exists:categories,id'],
            'variants' => ['array'],
            'variants.*.id' => ['nullable', 'integer'],
            'variants.*.name' => ['required', 'string', 'max:120'],
            'variants.*.sku' => ['required', 'string', 'max:60', 'distinct'],
            'variants.*.barcode' => ['nullable', 'string', 'max:60', 'distinct'],
            'variants.*.selling_price' => ['nullable', 'numeric', 'min:0'],
            'variants.*.is_active' => ['boolean'],
        ]);
    }

    private function syncVariants(Item $item, array $variants): void
    {
        $keep = [];
        foreach ($variants as $v) {
            $row = $item->variants()->updateOrCreate(
                ['id' => $v['id'] ?? null],
                [
                    'name' => $v['name'], 'sku' => $v['sku'], 'barcode' => ($v['barcode'] ?? null) ?: null,
                    'selling_price' => $v['selling_price'] ?? null, 'is_active' => $v['is_active'] ?? true,
                ],
            );
            $keep[] = $row->id;
        }
        $item->variants()->whereNotIn('id', $keep)->delete();
    }

    private function slug(string $name): string
    {
        return Str::slug($name).'-'.Str::lower(Str::random(5));
    }

    /** Columns of the items table that come straight from the validated request. */
    private function itemColumns(array $data): array
    {
        return collect($data)->except('category_ids', 'variants')
            ->map(fn ($v, $k) => $k === 'barcode' && $v === '' ? null : $v)->all();
    }
}
