<?php

namespace App\Http\Controllers\Modules\Item;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Category;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class CategoryController extends Controller
{
    public function index(Request $request): Response
    {
        $categories = Category::query()->with('parent:id,name')->withCount('items')
            ->when($request->string('search')->toString(), fn ($q, $s) => $q->where('name', 'ilike', "%{$s}%"))
            ->orderBy('parent_id')->orderBy('name')->paginate(20)->withQueryString();

        return Inertia::render('item/categories/Index', [
            'categories' => $categories,
            'parents' => Category::whereNull('parent_id')->orderBy('name')->get(['id', 'name']),
            'filters' => $request->only('search'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $category = Category::create([...$data, 'slug' => $this->slug($data['name'])]);
        AuditLog::record('category.created', $category, "Created category {$category->name}");

        return back()->with('success', 'Category created.');
    }

    public function update(Request $request, Category $category): RedirectResponse
    {
        $data = $this->validated($request);

        if (($data['parent_id'] ?? null) === $category->id) {
            return back()->with('error', 'A category cannot be its own parent.');
        }

        $category->update($data);
        AuditLog::record('category.updated', $category, "Updated category {$category->name}");

        return back()->with('success', 'Category updated.');
    }

    public function destroy(Category $category): RedirectResponse
    {
        if ($category->items()->exists() || $category->children()->exists()) {
            return back()->with('error', 'This category still has items or sub-categories.');
        }

        AuditLog::record('category.deleted', $category, "Deleted category {$category->name}");
        $category->delete();

        return back()->with('success', 'Category deleted.');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'parent_id' => ['nullable', 'exists:categories,id'],
            'is_active' => ['boolean'],
        ]);
    }

    private function slug(string $name): string
    {
        $slug = Str::slug($name);
        $base = $slug;
        for ($i = 2; Category::where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }
}
