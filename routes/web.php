<?php

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Http\Controllers\LocaleController;
use App\Http\Middleware\EnsureLocalEnvironment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', fn (Request $request): RedirectResponse => to_route($request->user() ? 'dashboard' : 'login'))
    ->name('home');

Route::put('locale', [LocaleController::class, 'update'])
    ->middleware('throttle:20,1')
    ->name('locale.update');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');

    // Sales
    Route::inertia('preforms', 'preforms/index')
        ->permission(PermissionName::PreformsView)
        ->name('preforms.index');
    Route::inertia('production-orders', 'production-orders/index')
        ->permission(PermissionName::ProductionOrdersView)
        ->name('production-orders.index');

    // Operations
    Route::inertia('showroom-orders', 'showroom-orders/index')
        ->permission(PermissionName::ShowroomOrdersView)
        ->name('showroom-orders.index');
    Route::inertia('deliveries', 'deliveries/index')
        ->permission(PermissionName::DeliveriesView)
        ->name('deliveries.index');
    Route::inertia('warehouse', 'warehouse/index')
        ->permission(PermissionName::WarehouseView)
        ->name('warehouse.index');
    Route::inertia('supplier-orders', 'supplier-orders/index')
        ->permission(PermissionName::SupplierOrdersView)
        ->name('supplier-orders.index');
    Route::inertia('maintenance', 'maintenance/index')
        ->permission(PermissionName::MaintenanceView)
        ->name('maintenance.index');

    // Finance
    Route::inertia('customer-accounts', 'customer-accounts/index')
        ->permission(PermissionName::CustomerAccountsView)
        ->name('customer-accounts.index');

    // Catalog
    Route::inertia('models', 'models/index')
        ->permission(PermissionName::ModelsView)
        ->name('models.index');
    Route::inertia('customers', 'customers/index')
        ->permission(PermissionName::CustomersView)
        ->name('customers.index');
    Route::inertia('suppliers', 'suppliers/index')
        ->permission(PermissionName::SuppliersView)
        ->name('suppliers.index');

    // Administration
    Route::prefix('admin')->name('admin.')->group(function () {
        Route::inertia('users', 'admin/users/index')
            ->permission(PermissionName::UsersView)
            ->name('users.index');
        Route::inertia('settings', 'admin/settings/index')
            ->permission(PermissionName::SettingsManage)
            ->name('settings.index');
    });

    Route::inertia('styleguide', 'styleguide')
        ->middleware(EnsureLocalEnvironment::class)
        ->role(RoleName::Admin)
        ->name('styleguide');
});

require __DIR__.'/settings.php';

// Unknown URLs run through the web middleware (session, auth, locale) so the
// branded 404 page knows the visitor's language and whether they are signed in.
Route::any('{path}', fn () => abort(404))
    ->where('path', '.*')
    ->fallback();
