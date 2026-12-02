<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveLivingRoomSizeRequest;
use App\Models\LivingRoomSize;
use App\Support\CatalogListKey;
use App\Support\CatalogLists;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Administration › Settings › Living-room sizes: the managed list of sizes
 * production orders count. A size in use is archived, never deleted.
 */
class LivingRoomSizeController extends Controller
{
    private const int KEY_LENGTH = 20;

    public function store(SaveLivingRoomSizeRequest $request): RedirectResponse
    {
        $size = DB::transaction(fn (): LivingRoomSize => LivingRoomSize::query()->create([
            'key' => CatalogListKey::make(
                $request->nameEn(),
                'size',
                self::KEY_LENGTH,
                fn (string $key): bool => LivingRoomSize::query()->where('key', $key)->exists(),
            ),
            'name_ar' => $request->nameAr(),
            'name_en' => $request->nameEn(),
            'has_side' => $request->hasSide(),
            'sort_order' => (int) LivingRoomSize::query()->max('sort_order') + 1,
        ]));

        Toast::success('lists.sizes.toasts.added', ['name' => $size->name()]);

        return back();
    }

    public function update(SaveLivingRoomSizeRequest $request, LivingRoomSize $size): RedirectResponse
    {
        $size->update([
            'name_ar' => $request->nameAr(),
            'name_en' => $request->nameEn(),
            'has_side' => $request->hasSide(),
        ]);

        Toast::success('lists.sizes.toasts.saved', ['name' => $size->name()]);

        return back();
    }

    public function archive(LivingRoomSize $size): RedirectResponse
    {
        $size->update(['archived_at' => now()]);

        Toast::success('lists.sizes.toasts.archived', ['name' => $size->name()]);

        return back();
    }

    public function unarchive(LivingRoomSize $size): RedirectResponse
    {
        $size->update(['archived_at' => null]);

        Toast::success('lists.sizes.toasts.unarchived', ['name' => $size->name()]);

        return back();
    }

    /**
     * Save a new order: the full list of ids, exactly as it now stands.
     */
    public function reorder(Request $request): RedirectResponse
    {
        $ids = array_map(intval(...), (array) $request->input('ids', []));
        $existing = LivingRoomSize::query()->pluck('id')->all();

        if (count($ids) !== count($existing) || array_diff($ids, $existing) !== [] || count(array_unique($ids)) !== count($ids)) {
            Toast::error('lists.errors.order_outdated');

            return back();
        }

        DB::transaction(function () use ($ids): void {
            foreach ($ids as $position => $id) {
                LivingRoomSize::query()->whereKey($id)->update(['sort_order' => $position]);
            }

            activity('catalog')->event('reordered')->withProperties(['list' => 'sizes', 'order' => $ids])->log('reordered');
        });

        app(CatalogLists::class)->forget();

        return back();
    }

    /**
     * Delete a size nothing uses (otherwise archive it).
     */
    public function destroy(LivingRoomSize $size): RedirectResponse
    {
        if ($size->isInUse()) {
            Toast::error('lists.sizes.errors.in_use', ['name' => $size->name()]);

            return back();
        }

        $size->delete();

        activity('catalog')
            ->performedOn($size)
            ->event('removed')
            ->withChanges(['old' => ['name_ar' => $size->name_ar, 'name_en' => $size->name_en]])
            ->log('removed');

        Toast::success('lists.sizes.toasts.deleted', ['name' => $size->name()]);

        return back();
    }
}
