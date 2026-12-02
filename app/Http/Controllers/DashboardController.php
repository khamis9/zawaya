<?php

namespace App\Http\Controllers;

use App\Enums\PermissionName;
use App\Enums\PreformStatus;
use App\Enums\SupplierOrderStatus;
use App\Models\Preform;
use App\Models\User;
use App\Support\CustomerBalances;
use App\Support\DeliverySchedule;
use App\Support\MaintenanceLog;
use App\Support\Money;
use App\Support\SupplierBalances;
use App\Support\WarehouseOrderLog;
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

        if ($user?->can(PermissionName::WarehouseView->value)) {
            $stats['orders_in_warehouse'] = WarehouseOrderLog::inWarehouseCount((bool) $user->seesFactoryViewOnly());
        }

        // The same scope as the maintenance list's default view (open and scheduled).
        if ($user?->can(PermissionName::MaintenanceView->value)) {
            $stats['open_maintenance'] = MaintenanceLog::unfinishedCount();
        }

        return Inertia::render('dashboard', [
            'stats' => (object) $stats,
            'links' => (object) $this->links($user),
        ]);
    }

    /**
     * Where each card opens: its list with the matching filter already applied
     * (the URL carries it). A card is left out when the viewer can't open that
     * list, so it shows its figure without a link.
     *
     * @return array<string, string>
     */
    private function links(?User $user): array
    {
        $open = fn (PermissionName $permission): bool => (bool) $user?->can($permission->value);
        $links = [];

        if ($open(PermissionName::PreformsView)) {
            $links['open_preforms'] = route('preforms.index', ['filter' => ['status' => PreformStatus::Active->value]], absolute: false);
            $links['pending_preforms'] = route('preforms.index', ['filter' => ['status' => PreformStatus::Pending->value]], absolute: false);
        }

        if ($open(PermissionName::DeliveriesView)) {
            // The strip starts on this week's Monday and shows the week.
            $links['deliveries_this_week'] = route('deliveries.index', ['view' => 'week', 'date' => DeliverySchedule::weekStart(today()->toDateString())], absolute: false);
        }

        if ($open(PermissionName::WarehouseView)) {
            $links['orders_in_warehouse'] = route('warehouse.index', ['filter' => ['stage' => WarehouseOrderLog::IN_WAREHOUSE]], absolute: false);
        }

        if ($open(PermissionName::CustomerAccountsView)) {
            $links['outstanding_balance'] = route('customer-accounts.index', ['filter' => ['balance' => 'owing']], absolute: false);
            // Collected money has no list of its own: every account, each with its payments.
            $links['collected_this_month'] = route('customer-accounts.index', ['filter' => ['balance' => 'all']], absolute: false);
        }

        if ($open(PermissionName::SupplierOrdersView)) {
            $links['supplier_orders_awaiting'] = route('supplier-orders.index', ['filter' => ['status' => SupplierOrderStatus::Ordered->value]], absolute: false);

            // The suppliers list is another module: it needs its own permission.
            if ($open(PermissionName::SuppliersView)) {
                $links['owed_to_suppliers'] = route('suppliers.index', ['filter' => ['balance' => 'owing'], 'sort' => 'balance', 'direction' => 'desc'], absolute: false);
            }
        }

        if ($open(PermissionName::MaintenanceView)) {
            $links['open_maintenance'] = route('maintenance.index', ['filter' => ['status' => MaintenanceLog::UNFINISHED]], absolute: false);
        }

        return $links;
    }
}
