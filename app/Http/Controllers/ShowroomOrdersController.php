<?php

namespace App\Http\Controllers;

use App\Http\Resources\AreaResource;
use App\Http\Resources\ShowroomOrderResource;
use App\Models\Area;
use App\Support\ShowroomOrderLog;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The showroom orders log: a read-only view of active and pending preforms,
 * grouped by delivery date. Changes are made on the preform.
 */
class ShowroomOrdersController extends Controller
{
    public function index(Request $request): Response
    {
        $table = ShowroomOrderLog::table($request);

        return Inertia::render('showroom-orders/index', [
            'orders' => ShowroomOrderResource::collection($table->paginate()),
            'table' => $table->state(),
            'date_counts' => ShowroomOrderLog::dateCounts($table),
            'areas' => fn () => AreaResource::collection(Area::query()->orderBy('search_name')->get()),
        ]);
    }
}
