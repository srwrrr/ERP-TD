<?php

namespace App\Http\Controllers\Modules\Item;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Brand;
use App\Support\CatalogCounts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class BrandController extends Controller
{
    public function index(Request $request): Response
    {
        $brands = Brand::query()->withCount('items')
            ->when($request->string('search')->toString(), fn ($q, $s) => $q->where('name', 'ilike', "%{$s}%"))
            ->orderBy('name')->paginate(15)->withQueryString();

        // FR-Q10 (fixes Sors IC-2): active + inactive always equals total.
        return Inertia::render('item/brands/Index', ['brands' => $brands, 'stats' => CatalogCounts::brands(), 'filters' => $request->only('search')]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', 'unique:brands,name'],
            'is_active' => ['boolean'],
        ]);

        $brand = Brand::create([...$data, 'slug' => Str::slug($data['name'])]);
        AuditLog::record('brand.created', $brand, "Created brand {$brand->name}");

        return back()->with('success', 'Brand created.');
    }

    public function update(Request $request, Brand $brand): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('brands', 'name')->ignore($brand->id)],
            'is_active' => ['boolean'],
        ]);

        $brand->update([...$data, 'slug' => Str::slug($data['name'])]);
        AuditLog::record('brand.updated', $brand, "Updated brand {$brand->name}");

        return back()->with('success', 'Brand updated.');
    }

    public function destroy(Brand $brand): RedirectResponse
    {
        if ($brand->items()->exists()) {
            return back()->with('error', 'This brand has items. Move or delete them first.');
        }

        AuditLog::record('brand.deleted', $brand, "Deleted brand {$brand->name}");
        $brand->delete();

        return back()->with('success', 'Brand deleted.');
    }
}
