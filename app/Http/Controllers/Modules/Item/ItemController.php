<?php

namespace App\Http\Controllers\Modules\Item;

use App\Http\Controllers\Controller;
use App\Models\AttributeSet;
use App\Models\AuditLog;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Item;
use App\Models\ItemImage;
use App\Models\SpecificationTemplate;
use App\Models\QualityIssue;
use App\Models\Unit;
use App\Models\User;
use App\Quality\DuplicateFinder;
use App\Quality\IssueService;
use App\Quality\PriceChangeGate;
use App\Quality\QualityChecker;
use Illuminate\Validation\ValidationException;
use App\Quality\ReviewWorkflow;
use App\Services\VariantCombinations;
use App\Support\CatalogCounts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ItemController extends Controller
{
    public function __construct(
        private QualityChecker $checker,
        private DuplicateFinder $duplicates,
        private ReviewWorkflow $review,
        private PriceChangeGate $prices,
        private VariantCombinations $combinations,
    ) {}

    public function index(Request $request): Response
    {
        $items = Item::query()
            ->with(['brand:id,name', 'categories:id,name'])
            ->withSum('stocks as stock_quantity', 'quantity')
            ->withCount(['qualityIssues as live_issues_count' => fn ($q) => $q->live()])
            ->when($request->string('search')->toString(), fn ($q, $s) => $q->where(fn ($w) => $w
                ->where('name', 'ilike', "%{$s}%")->orWhere('sku', 'ilike', "%{$s}%")->orWhere('barcode', 'like', "{$s}%")))
            ->when($request->input('brand_id'), fn ($q, $b) => $q->where('brand_id', $b))
            ->when($request->input('category_id'), fn ($q, $c) => $q->whereHas('categories', fn ($w) => $w->where('categories.id', $c)))
            ->when($request->input('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->input('review'), fn ($q, $r) => $r === 'live' ? $q->whereNotNull('published_at') : $q->where('review_status', $r))
            ->latest('id')->paginate(15)->withQueryString();

        return Inertia::render('item/items/Index', [
            'items' => $items->through(fn (Item $i) => [
                'id' => $i->id, 'name' => $i->name, 'sku' => $i->sku, 'barcode' => $i->barcode, 'status' => $i->status,
                'brand' => $i->brand?->name, 'categories' => $i->categories->pluck('name'),
                'selling_price' => $i->selling_price, 'stock' => (int) $i->stock_quantity,
                'reorder_level' => $i->reorder_level, 'is_serialized' => $i->is_serialized, 'has_variants' => $i->has_variants,
                'quality_score' => $i->quality_score, 'open_issues' => (int) $i->live_issues_count,
                'review_status' => $i->review_status, 'live' => $i->published_at !== null,
            ]),
            // FR-Q10: the same counts as the Dashboard and Stock Summary (fixes Sors IC-1); FR-B7 stock cards.
            'summary' => [...CatalogCounts::items(), ...CatalogCounts::stock($request->user()->accessibleWarehouseIds())],
            'gate' => ReviewWorkflow::enabled(),
            'brands' => Brand::orderBy('name')->get(['id', 'name']),
            'categories' => Category::orderBy('name')->get(['id', 'name']),
            'filters' => $request->only('search', 'brand_id', 'category_id', 'status', 'review'),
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
            $this->syncSpecifications($item, $data['specifications'] ?? []);

            return $item;
        });

        AuditLog::record('item.created', $item, "Created item {$item->sku}");
        $this->checker->check($item, $request->user()->id);
        $this->duplicates->sync($request->user()->id);

        return to_route('item.items.index')->with('success', 'Item created.');
    }

    public function show(Request $request, Item $item): Response
    {
        $item->load(['brand:id,name', 'categories:id,name', 'variants', 'specificationTemplate:id,name', 'specifications', 'images',
            'history' => fn ($q) => $q->with('user:id,name')->limit(100)]);
        $stock = (int) $item->stocks()->sum('quantity');

        return Inertia::render('item/items/Show', [
            'item' => [
                ...$item->only('id', 'name', 'sku', 'barcode', 'slug', 'type', 'status', 'unit', 'selling_price', 'regular_price',
                    'vat_rate', 'purchasing_price', 'reorder_level', 'warranty_days', 'weight_kg', 'length_cm', 'width_cm', 'height_cm',
                    'short_description', 'description', 'key_features', 'meta_title', 'meta_description',
                    'available_in_pos', 'available_in_ecommerce', 'is_saleable', 'is_purchaseable', 'is_returnable',
                    'is_serialized', 'is_track_inventory', 'featured'),
                'brand' => $item->brand?->name,
                'unit_name' => Unit::where('code', $item->unit)->value('name'),
                'categories' => $item->categories->pluck('name'),
                'template' => $item->specificationTemplate?->name,
                'stock' => $stock,
                'variants' => $item->variants->map->only('id', 'name', 'sku', 'selling_price', 'is_active', 'is_default'),
                'specifications' => $item->specifications->map->only('group', 'label', 'value'),
                'images' => $item->images->map->only('id', 'url', 'alt_text'),
            ],
            'history' => $item->history->map(fn ($h) => [
                'id' => $h->id, 'field' => $h->field, 'old' => $h->old_value, 'new' => $h->new_value,
                'user' => $h->user?->name, 'at' => $h->created_at->toIso8601String(), 'reason' => $h->reason,
            ]),
            'quality' => $this->qualityPanel($item),
            'price_change' => ($pc = $this->prices->pending($item)) ? [
                'id' => $pc->id, 'old' => $pc->old_price, 'new' => $pc->new_price, 'reason' => $pc->reason,
                'requested_by' => $pc->requester?->name, 'at' => $pc->created_at->toIso8601String(),
                'block' => $this->prices->blockReason($pc, $request->user()),
            ] : null,
            'review' => [
                'gate' => ReviewWorkflow::enabled(),
                'status' => $item->review_status,
                'published_at' => $item->published_at?->toIso8601String(),
                'publish_block' => $this->review->publishBlockReason($item),
                'approve_block' => $item->review_status === 'in_review' ? $this->review->approveBlockReason($item, $request->user()) : null,
                'can_publish_direct' => $request->user()->canPublishDirectly(),
                'history' => $this->review->history($item),
            ],
            'assignees' => $request->user()->hasPermission('item.quality-issues.update')
                ? User::where('status', 'active')->orderBy('name')->get(['id', 'name']) : [],
        ]);
    }

    /** Score plus every issue that is not closed (errors first), each with its history. */
    private function qualityPanel(Item $item): array
    {
        $issues = $item->qualityIssues()->where('status', '<>', 'closed')
            ->with(['rule:id,name,category', 'assignee:id,name', 'events' => fn ($q) => $q->with('user:id,name')])
            ->orderByRaw("case severity when 'error' then 0 else 1 end")->orderBy('id')->get();

        return [
            'score' => $item->quality_score,
            'checked_at' => $item->quality_checked_at?->toIso8601String(),
            'closed_count' => $item->qualityIssues()->where('status', 'closed')->count(),
            'issues' => $issues->map(fn (QualityIssue $i) => [
                'id' => $i->id, 'rule' => $i->rule?->name, 'category' => $i->rule?->category, 'severity' => $i->severity,
                'message' => $i->message, 'status' => $i->status, 'assignee' => $i->assignee?->name,
                'events' => $i->events->map(fn ($e) => [
                    'id' => $e->id, 'from' => $e->from_status, 'to' => $e->to_status, 'comment' => $e->comment,
                    'user' => $e->user?->name ?? 'System', 'at' => $e->created_at?->toIso8601String(),
                ]),
            ]),
        ];
    }

    public function edit(Item $item): Response
    {
        $item->load(['categories:id', 'variants', 'specifications']);

        return Inertia::render('item/items/Form', [
            'item' => [
                ...$item->only('id', 'name', 'sku', 'barcode', 'type', 'status', 'brand_id', 'unit', 'selling_price',
                    'regular_price', 'vat_rate', 'purchasing_price', 'available_in_pos', 'available_in_ecommerce', 'is_saleable',
                    'is_purchaseable', 'is_returnable', 'is_serialized', 'is_track_inventory', 'featured', 'reorder_level',
                    'warranty_days', 'weight_kg', 'length_cm', 'width_cm', 'height_cm', 'short_description', 'description',
                    'key_features', 'meta_title', 'meta_description', 'specification_template_id'),
                'category_ids' => $item->categories->pluck('id'),
                'variants' => $item->variants->map->only('id', 'name', 'combination', 'sku', 'barcode', 'selling_price', 'is_active', 'is_default'),
                'specifications' => $item->specifications->map->only('group', 'label', 'value'),
            ],
            ...$this->lookups(),
        ]);
    }

    public function update(Request $request, Item $item): RedirectResponse
    {
        $data = $this->validated($request, $item);
        $specsBefore = $this->specRows($item);

        // Sensitive changes (FR-Q8): a reason for any price or status change; a large selling-price change waits (FR-Q7).
        $reason = trim((string) ($data['change_reason'] ?? ''));
        $sensitive = PriceChangeGate::enabled() ? $this->prices->changedSensitiveFields($item, $data) : [];
        if ($sensitive && $reason === '') {
            throw ValidationException::withMessages(['change_reason' => 'Say why you are changing: '.
                implode(', ', array_map(fn ($f) => str_replace('_', ' ', $f), $sensitive)).'.']);
        }
        $parkedPrice = null;
        if (in_array('selling_price', $sensitive, true) && $this->prices->needsApproval($item->selling_price, $data['selling_price'])) {
            $parkedPrice = (float) $data['selling_price'];
            $data['selling_price'] = $item->selling_price; // the current price stays until someone approves the new one
        }
        $item->changeReason = $reason !== '' ? $reason : null;

        $contentChanged = DB::transaction(function () use ($item, $data, $specsBefore) {
            $item->update([...$this->itemColumns($data), 'has_variants' => ! empty($data['variants'])]);
            $columnsChanged = $item->wasChanged(Item::CONTENT);
            $item->categories()->sync($data['category_ids'] ?? []);
            $this->syncVariants($item, $data['variants'] ?? []);
            $this->syncSpecifications($item, $data['specifications'] ?? []);

            $specsAfter = $this->specRows($item);
            if ($specsAfter !== $specsBefore) {
                $this->logContent($item, 'specifications', count($specsBefore).' rows', count($specsAfter).' rows');
            }

            return $columnsChanged || $specsAfter !== $specsBefore;
        });

        AuditLog::record('item.updated', $item, "Updated item {$item->sku}");
        if ($contentChanged) {
            $this->review->contentChanged($item);
        }
        $this->checker->check($item, $request->user()->id);
        $this->duplicates->sync($request->user()->id);

        if ($parkedPrice !== null) {
            $this->prices->request($item, $parkedPrice, $reason, $request->user());

            return to_route('item.items.show', $item)->with('success',
                'Item updated. The new selling price ('.number_format($parkedPrice, 2).') is a large change, so it waits for someone else to approve it.');
        }

        return to_route('item.items.index')->with('success', 'Item updated.');
    }

    public function destroy(Item $item): RedirectResponse
    {
        if ($item->stocks()->where('quantity', '>', 0)->exists()) {
            return back()->with('error', 'This item still has stock on hand.');
        }

        AuditLog::record('item.deleted', $item, "Deleted item {$item->sku}");
        $item->delete();
        // A deleted item's issues are closed, so issue counts never include items nobody can see (FR-Q10).
        foreach ($item->qualityIssues()->where('status', '<>', 'closed')->get() as $issue) {
            IssueService::move($issue, 'closed', auth()->id(), 'Item deleted');
        }
        $this->duplicates->sync(auth()->id()); // its twin is no longer a duplicate

        return back()->with('success', 'Item deleted.');
    }

    private function lookups(): array
    {
        return [
            'brands' => Brand::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'categories' => Category::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'units' => Unit::where('is_active', true)->orderBy('name')->get(['code', 'name']),
            'templates' => SpecificationTemplate::where('is_active', true)->with('rows:id,specification_template_id,group,label,position')
                ->orderBy('name')->get(['id', 'name'])
                ->map(fn ($t) => ['id' => $t->id, 'name' => $t->name, 'rows' => $t->rows->map->only('group', 'label')]),
            'attributeSets' => array_values($this->attributeSets()),
            'gate' => ReviewWorkflow::enabled(),
            'priceApprovalPercent' => ($p = config('quality.price_approval_percent')) === null || $p === '' ? null : (float) $p,
        ];
    }

    /** Add images on the item page. Several at once, each up to 4 MB. */
    public function storeImages(Request $request, Item $item): RedirectResponse
    {
        $request->validate(['images' => ['required', 'array', 'max:10'], 'images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:4096']]);

        $before = $item->images()->count();
        $position = (int) $item->images()->max('position');
        foreach ($request->file('images') as $file) {
            $item->images()->create(['path' => $file->store("items/{$item->id}", 'public'), 'position' => ++$position]);
        }
        AuditLog::record('item.images_added', $item, "Added images to item {$item->sku}", ['count' => count($request->file('images'))]);
        $this->imagesChanged($item, "{$before} images", $item->images()->count().' images');
        $this->checker->check($item, $request->user()->id);

        return back()->with('success', 'Images added.');
    }

    public function updateImage(Request $request, Item $item, ItemImage $image): RedirectResponse
    {
        abort_unless($image->item_id === $item->id, 404);
        $old = $image->alt_text;
        $image->update($request->validate(['alt_text' => ['nullable', 'string', 'max:160']]));
        if ($image->wasChanged('alt_text')) {
            $this->imagesChanged($item, 'alt text: '.($old ?? '—'), 'alt text: '.($image->alt_text ?? '—'));
        }
        $this->checker->check($item, $request->user()->id);

        return back()->with('success', 'Image updated.');
    }

    public function destroyImage(Request $request, Item $item, ItemImage $image): RedirectResponse
    {
        abort_unless($image->item_id === $item->id, 404);
        Storage::disk('public')->delete($image->path);
        $image->delete();
        AuditLog::record('item.image_removed', $item, "Removed an image from item {$item->sku}");
        $count = $item->images()->count();
        $this->imagesChanged($item, ($count + 1).' images', "{$count} images");
        $this->checker->check($item, $request->user()->id);

        return back()->with('success', 'Image removed.');
    }

    /** Specification rows as plain arrays, for before/after comparison. */
    private function specRows(Item $item): array
    {
        return $item->specifications()->get(['group', 'label', 'value'])->map->only('group', 'label', 'value')->all();
    }

    /** Images and specs live in their own tables, so their changes are written to item history here. */
    private function logContent(Item $item, string $field, string $old, string $new): void
    {
        $item->history()->create(['user_id' => auth()->id(), 'field' => $field, 'old_value' => $old, 'new_value' => $new]);
    }

    private function imagesChanged(Item $item, string $old, string $new): void
    {
        $this->logContent($item, 'images', $old, $new);
        $this->review->contentChanged($item);
    }

    private function validated(Request $request, ?Item $item = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:190'],
            'sku' => ['required', 'string', 'max:60', Rule::unique('items', 'sku')->ignore($item?->id)],
            'barcode' => ['nullable', 'string', 'max:60', Rule::unique('items', 'barcode')->ignore($item?->id)],
            'type' => ['required', Rule::in(['standard', 'service', 'package'])],
            'status' => ['required', Rule::in(['draft', 'active', 'inactive'])],
            'brand_id' => ['nullable', 'exists:brands,id'],
            'unit' => ['required', 'string', 'max:20', 'exists:units,code'],
            // Baseline, as in Sors: a price of 0 and a selling price above the regular price are both accepted.
            'selling_price' => ['required', 'numeric', 'min:0'],
            'regular_price' => ['nullable', 'numeric', 'min:0'],
            'vat_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'purchasing_price' => ['required', 'numeric', 'min:0'],
            'warranty_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'weight_kg' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'length_cm' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'width_cm' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'height_cm' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'short_description' => ['nullable', 'string', 'max:500'],
            'description' => ['nullable', 'string', 'max:20000'],
            'key_features' => ['nullable', 'array', 'max:20'],
            'key_features.*' => ['nullable', 'string', 'max:200'],
            'meta_title' => ['nullable', 'string', 'max:120'],
            'meta_description' => ['nullable', 'string', 'max:300'],
            'specification_template_id' => ['nullable', 'exists:specification_templates,id'],
            'specifications' => ['nullable', 'array', 'max:100'],
            'specifications.*.group' => ['nullable', 'string', 'max:60'],
            'specifications.*.label' => ['required', 'string', 'max:80'],
            'specifications.*.value' => ['nullable', 'string', 'max:255'],
            'reorder_level' => ['required', 'integer', 'min:0'],
            'change_reason' => ['nullable', 'string', 'max:255'],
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
            'variants.*.is_default' => ['boolean'],
            'variants.*.combination' => ['nullable', 'array', 'max:10'],
            'variants.*.combination.*.set' => ['required', 'string', 'max:60'],
            'variants.*.combination.*.value' => ['required', 'string', 'max:80'],
        ]);

        // Variants built from attribute sets: real values only, required sets present, no duplicates (FR-B3).
        if ($errors = $this->combinations->errors($data['variants'] ?? [], $this->attributeSets())) {
            throw ValidationException::withMessages($errors);
        }

        return $data;
    }

    /** @return array<string, array{code: string, name: string, required: bool, values: list<string>}> active sets by code */
    private function attributeSets(): array
    {
        return AttributeSet::where('is_active', true)->with('values:id,attribute_set_id,value,position')->orderBy('name')->get()
            ->mapWithKeys(fn (AttributeSet $s) => [$s->code => [
                'code' => $s->code, 'name' => $s->name, 'required' => $s->is_required, 'values' => $s->values->pluck('value')->all(),
            ]])->all();
    }

    private function syncVariants(Item $item, array $variants): void
    {
        // Exactly one default when there are variants: the one ticked, otherwise the first.
        $variants = array_values($variants);
        $default = collect($variants)->search(fn ($v) => ! empty($v['is_default']));
        $default = $default === false ? 0 : $default;

        $keep = [];
        foreach ($variants as $i => $v) {
            $row = $item->variants()->updateOrCreate(
                ['id' => $v['id'] ?? null],
                [
                    'name' => $v['name'], 'combination' => ($v['combination'] ?? null) ?: null,
                    'sku' => $v['sku'], 'barcode' => ($v['barcode'] ?? null) ?: null,
                    'selling_price' => $v['selling_price'] ?? null, 'is_active' => $v['is_active'] ?? true,
                    'is_default' => $i === $default,
                ],
            );
            $keep[] = $row->id;
        }
        $item->variants()->whereNotIn('id', $keep)->delete();
    }

    private function syncSpecifications(Item $item, array $rows): void
    {
        $item->specifications()->delete();
        foreach (array_values($rows) as $i => $row) {
            $item->specifications()->create([
                'group' => ($row['group'] ?? null) ?: null, 'label' => $row['label'],
                'value' => ($row['value'] ?? null) ?: null, 'position' => $i,
            ]);
        }
    }

    private function slug(string $name): string
    {
        return Str::slug($name).'-'.Str::lower(Str::random(5));
    }

    /** Columns of the items table that come straight from the validated request. */
    private function itemColumns(array $data): array
    {
        $columns = collect($data)->except('category_ids', 'variants', 'specifications', 'change_reason')
            ->map(fn ($v, $k) => $k === 'barcode' && $v === '' ? null : $v)->all();

        // Blank bullets are dropped; an empty list is stored as null. Missing numbers fall back to the column default.
        if (array_key_exists('key_features', $columns)) {
            $features = array_values(array_filter(array_map('trim', $columns['key_features'] ?? []), fn ($f) => $f !== ''));
            $columns['key_features'] = $features ?: null;
        }
        foreach (['vat_rate', 'warranty_days'] as $k) {
            if (array_key_exists($k, $columns) && $columns[$k] === null) {
                $columns[$k] = 0;
            }
        }

        return $columns;
    }
}
