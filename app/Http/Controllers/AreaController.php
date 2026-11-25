<?php

namespace App\Http\Controllers;

use App\Http\Requests\MergeAreaRequest;
use App\Http\Requests\StoreAreaRequest;
use App\Http\Requests\UpdateAreaRequest;
use App\Http\Resources\AreaResource;
use App\Models\Area;
use App\Models\Customer;
use App\Models\Supplier;
use App\Support\Toast;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class AreaController extends Controller
{
    /**
     * Areas matching a search term, for the area combobox (JSON).
     */
    public function search(Request $request): AnonymousResourceCollection
    {
        return AreaResource::collection(
            Area::query()
                ->search((string) $request->query('q', ''))
                ->orderBy('search_name')
                ->limit(30)
                ->get(),
        );
    }

    /**
     * Add an area inline (JSON). An existing area with the same name (ignoring
     * case and Arabic letter variants) is returned instead of a duplicate.
     */
    public function store(StoreAreaRequest $request): JsonResponse
    {
        $name = $request->areaName();
        $area = Area::findByName($name);
        $created = $area === null;

        $area ??= Area::query()->create(['name' => $name]);

        return (new AreaResource($area))->response()->setStatusCode($created ? 201 : 200);
    }

    public function update(UpdateAreaRequest $request, Area $area): RedirectResponse
    {
        $area->update(['name' => $request->areaName()]);

        Toast::success('areas.toasts.renamed', ['name' => $area->name]);

        return back();
    }

    /**
     * Move every customer and supplier to the target area, then delete this one.
     */
    public function merge(MergeAreaRequest $request, Area $area): RedirectResponse
    {
        $target = $request->target();

        DB::transaction(function () use ($area, $target): void {
            $customers = Customer::withTrashed()->where('area_id', $area->id)->update(['area_id' => $target->id]);
            $suppliers = Supplier::withTrashed()->where('area_id', $area->id)->update(['area_id' => $target->id]);
            $area->delete();

            // One entry for the whole move (records are updated in bulk).
            activity('areas')
                ->performedOn($target)
                ->event('merged')
                ->withProperties(['from' => $area->name, 'customers' => $customers, 'suppliers' => $suppliers])
                ->log('merged');
        });

        Toast::success('areas.toasts.merged', ['from' => $area->name, 'to' => $target->name]);

        return back();
    }

    /**
     * Delete an area that nothing uses (otherwise merge it instead).
     */
    public function destroy(Area $area): RedirectResponse
    {
        if ($area->isInUse()) {
            Toast::error('areas.errors.in_use', ['name' => $area->name]);

            return back();
        }

        $area->delete();

        activity('areas')
            ->performedOn($area)
            ->event('removed')
            ->withChanges(['old' => ['name' => $area->name]])
            ->log('removed');

        Toast::success('areas.toasts.deleted', ['name' => $area->name]);

        return back();
    }
}
