<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Services\CategoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CategoryController extends Controller
{
    public function __construct(
        private readonly CategoryService $categoryService
    ) {}

    public function index(Request $request): Response
    {
        $query = Category::query();

        if ($request->search) {
            $query->search($request->search);
        }

        if ($request->filled('active')) {
            $query->where('active', $request->boolean('active'));
        }

        return Inertia::render('Categories/Index', [
            'categories' => $query->orderBy('name')->paginate(15)->withQueryString(),
            'filters' => $request->only(['search', 'active']),
        ]);
    }

    public function store(Request $request): RedirectResponse|\Illuminate\Http\JsonResponse
    {
        $validated = $request->validate($this->rules());
        $category = $this->categoryService->create($validated);

        if ($request->wantsJson()) {
            return response()->json(['id' => $category->id, 'name' => $category->name]);
        }

        return back()->with('success', 'Categoría creada correctamente.');
    }

    public function update(Request $request, Category $category): RedirectResponse
    {
        $validated = $request->validate($this->rules());

        $this->categoryService->update($category, $validated);

        return back()->with('success', 'Categoría actualizada correctamente.');
    }

    public function destroy(Category $category): RedirectResponse
    {
        $productsCount = $category->products()->count();

        if ($productsCount > 0) {
            return back()->with('error', "No se puede eliminar \"{$category->name}\" porque tiene {$productsCount} artículo(s). Desactivala o cambiá esos artículos de categoría.");
        }

        $category->delete();

        return back()->with('success', 'Categoría eliminada correctamente.');
    }

    public function toggleActive(Category $category): RedirectResponse
    {
        $this->categoryService->toggleActive($category);

        return back()->with('success', $category->active ? 'Categoría activada.' : 'Categoría desactivada.');
    }

    private function rules(): array
    {
        return [
            'name' => 'required|string|max:255',
            'active' => 'boolean',
        ];
    }
}
