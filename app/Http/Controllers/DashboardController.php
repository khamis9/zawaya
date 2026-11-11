<?php

namespace App\Http\Controllers;

use App\Enums\PermissionName;
use App\Enums\PreformStatus;
use App\Models\Preform;
use App\Support\CustomerBalances;
use App\Support\DeliverySchedule;
use App\Support\Money;
use App\Support\SupplierBalances;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        $stats = [];

        if ($user?->can(PermissionName::PreformsView->value)) {
            $stats['open_preforms'] = Preform::query()->where('status', PreformStatus::Active)->count();
            $stats['pending_preforms'] = Preform::query()->where('status', PreformStatus::Pending)->count();
        }

        if ($user?->can(PermissionName::DeliveriesView->value)) {
            $stats['deliveries_this_week'] = DeliverySchedule::between(
                DeliverySchedule::weekStart(today()->toDateString()),
                today()->startOfWeek(CarbonInterface::MONDAY)->addDays(6)->toDateString(),
            )->count();
        }

        // Money figures are strings like everywhere else ("1250.00").
        if ($user?->can(PermissionName::CustomerAccountsView->value)) {
            $stats['outstanding_balance'] = Money::fromCents(CustomerBalances::outstandingCents());
            $stats['collected_this_month'] = Money::fromCents(CustomerBalances::collectedCents(today()->startOfMonth(), today()->endOfMonth()));
        }

        if ($user?->can(PermissionName::SupplierOrdersView->value)) {
            $stats['owed_to_suppliers'] = Money::fromCents(SupplierBalances::outstandingCents());
            $stats['supplier_orders_awaiting'] = SupplierBalances::awaitingReceiptCount();
        }

        return Inertia::render('dashboard', ['stats' => (object) $stats]);
    }
}
