<?php

namespace App\Http\Controllers\Admin;

use App\Actions\RaiseDocumentNumber;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RaiseDocumentNumberRequest;
use App\Http\Requests\Admin\UpdateBusinessDetailsRequest;
use App\Http\Requests\Admin\UpdateSystemDefaultsRequest;
use App\Http\Resources\AreaResource;
use App\Http\Resources\LivingRoomSizeResource;
use App\Http\Resources\ProductCategoryResource;
use App\Http\Resources\SystemSettingResource;
use App\Models\Area;
use App\Models\LivingRoomSize;
use App\Models\ProductCategory;
use App\Models\SystemSetting;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Administration › Settings: areas, the product categories and living-room
 * sizes, and for administrators the business
 * details, document numbering and system defaults.
 */
class SettingsController extends Controller
{
    public function index(Request $request): Response
    {
        // The other tabs are the administrator's, even if someone else was
        // given settings.manage for the areas.
        $isAdmin = (bool) $request->user()?->isAdmin();

        return Inertia::render('admin/settings/index', [
            'areas' => AreaResource::collection(
                Area::query()
                    ->withCount([
                        'customers' => fn ($query) => $query->withTrashed(),
                        'suppliers' => fn ($query) => $query->withTrashed(),
                    ])
                    ->orderBy('search_name')
                    ->get(),
            ),
            'categories' => ProductCategoryResource::collection(ProductCategory::query()->orderBy('sort_order')->orderBy('id')->get()),
            'sizes' => LivingRoomSizeResource::collection(LivingRoomSize::query()->orderBy('sort_order')->orderBy('id')->get()),
            'settings' => $isAdmin ? new SystemSettingResource(SystemSetting::current()) : null,
            'numbering' => $isAdmin ? [
                'preforms' => RaiseDocumentNumber::next('preforms'),
                'receipts' => RaiseDocumentNumber::next('receipts'),
            ] : null,
        ]);
    }

    public function updateBusiness(UpdateBusinessDetailsRequest $request): RedirectResponse
    {
        SystemSetting::current()->fill($request->details())->save();

        Toast::success('system_settings.toasts.business_saved');

        return back();
    }

    public function updateNumbering(RaiseDocumentNumberRequest $request, string $series): RedirectResponse
    {
        $next = (int) $request->validated('next');

        RaiseDocumentNumber::handle($series, $next);

        Toast::success('system_settings.toasts.'.$series.'_number_raised', ['number' => $next]);

        return back();
    }

    public function updateDefaults(UpdateSystemDefaultsRequest $request): RedirectResponse
    {
        SystemSetting::current()->fill($request->validated())->save();

        Toast::success('system_settings.toasts.defaults_saved');

        return back();
    }
}
