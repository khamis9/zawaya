<?php

namespace App\Http\Controllers;

use App\Enums\PermissionName;
use App\Enums\PreformStatus;
use App\Models\Preform;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        return Inertia::render('dashboard', [
            'stats' => $request->user()?->can(PermissionName::PreformsView->value)
                ? [
                    'open_preforms' => Preform::query()->where('status', PreformStatus::Active)->count(),
                    'pending_preforms' => Preform::query()->where('status', PreformStatus::Pending)->count(),
                ]
                : (object) [],
        ]);
    }
}
