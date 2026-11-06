<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\AreaResource;
use App\Models\Area;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Administration › Settings. Today it manages areas; other sections follow.
 */
class SettingsController extends Controller
{
    public function index(): Response
    {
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
        ]);
    }
}
