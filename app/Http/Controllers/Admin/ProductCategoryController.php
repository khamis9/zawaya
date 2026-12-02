<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveProductCategoryRequest;
use App\Models\ProductCategory;
use App\Support\CatalogListKey;
use App\Support\CatalogLists;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Administration › Settings › Categories: the managed list of product
 * categories. A category in use is archived, never deleted.
 */
class ProductCategoryController extends Controller
{
    private const int KEY_LENGTH = 30;

    public function store(SaveProductCategoryRequest $request): RedirectResponse
    {
        $category = DB::transaction(fn (): ProductCategory => ProductCategory::query()->create([
            'key' => CatalogListKey::make(
                $request->nameEn(),
                'category',
                self::KEY_LENGTH,
                fn (string $key): bool => ProductCategory::query()->where('key', $key)->exists(),
            ),
            'name_ar' => $request->nameAr(),
            'name_en' => $request->nameEn(),
            'layout' => $request->layout(),
            'sort_order' => (int) ProductCategory::query()->max('sort_order') + 1,
        ]));

        Toast::success('lists.categories.toasts.added', ['name' => $category->name()]);

        return back();
    }

    public function update(SaveProductCategoryRequest $request, ProductCategory $category): RedirectResponse
    {
        $category->update([
            'name_ar' => $request->nameAr(),
            'name_en' => $request->nameEn(),
            'layout' => $request->layout(),
        ]);

        Toast::success('lists.categories.toasts.saved', ['name' => $category->name()]);

        return back();
    }

    public function archive(ProductCategory $category): RedirectResponse
    {
        $category->update(['archived_at' => now()]);

        Toast::success('lists.categories.toasts.archived', ['name' => $category->name()]);

        return back();
    }

    public function unarchive(ProductCategory $category): RedirectResponse
    {
        $category->update(['archived_at' => null]);

        Toast::success('lists.categories.toasts.unarchived', ['name' => $category->name()]);

        return back();
    }

    /**
     * Save a new order: the full list of ids, exactly as it now stands.
     */
    public function reorder(Request $request): RedirectResponse
    {
        $ids = array_map(intval(...), (array) $request->input('ids', []));
        $existing = ProductCategory::query()->pluck('id')->all();

        if (count($ids) !== count($existing) || array_diff($ids, $existing) !== [] || count(array_unique($ids)) !== count($ids)) {
            Toast::error('lists.errors.order_outdated');

            return back();
        }

        DB::transaction(function () use ($ids): void {
            foreach ($ids as $position => $id) {
                ProductCategory::query()->whereKey($id)->update(['sort_order' => $position]);
            }

            activity('catalog')->event('reordered')->withProperties(['list' => 'categories', 'order' => $ids])->log('reordered');
        });

        app(CatalogLists::class)->forget();

        return back();
    }

    /**
     * Delete a category nothing uses (otherwise archive it).
     */
    public function destroy(ProductCategory $category): RedirectResponse
    {
        if ($category->isInUse()) {
            Toast::error('lists.categories.errors.in_use', ['name' => $category->name()]);

            return back();
        }

        $category->delete();

        activity('catalog')
            ->performedOn($category)
            ->event('removed')
            ->withChanges(['old' => ['name_ar' => $category->name_ar, 'name_en' => $category->name_en]])
            ->log('removed');

        Toast::success('lists.categories.toasts.deleted', ['name' => $category->name()]);

        return back();
    }
}
