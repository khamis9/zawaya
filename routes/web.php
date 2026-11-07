<?php

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\AreaController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\FurnitureModelController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\ShowroomDisplayController;
use App\Http\Controllers\SupplierController;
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

    // Models & prices. Cost prices are filtered by models.view_cost in the resources.
    Route::controller(FurnitureModelController::class)->prefix('models')->name('models.')->group(function () {
        Route::get('/', 'index')->permission(PermissionName::ModelsView)->name('index');
        // The model picker is also used by people who put models on display.
        Route::get('search', 'search')->permission([PermissionName::ModelsView, PermissionName::ShowroomDisplayCreate, PermissionName::ShowroomDisplayUpdate])->name('search');
        Route::post('/', 'store')->permission(PermissionName::ModelsCreate)->name('store');
        Route::get('{model}', 'show')->withTrashed()->permission(PermissionName::ModelsView)->name('show');
        Route::put('{model}', 'update')->permission(PermissionName::ModelsUpdate)->name('update');
        Route::delete('{model}', 'destroy')->permission(PermissionName::ModelsDelete)->name('destroy');
        Route::put('{model}/restore', 'restore')->withTrashed()->permission(PermissionName::ModelsDelete)->name('restore');
        Route::delete('{model}/purge', 'forceDelete')->withTrashed()->role(RoleName::Admin)->name('force-delete');
    });

    // Showroom display: what is on the showroom floor right now.
    Route::controller(ShowroomDisplayController::class)->prefix('showroom-display')->name('showroom-display.')->group(function () {
        Route::get('/', 'index')->permission(PermissionName::ShowroomDisplayView)->name('index');
        Route::post('/', 'store')->permission(PermissionName::ShowroomDisplayCreate)->name('store');
        Route::get('{item}', 'show')->withTrashed()->permission(PermissionName::ShowroomDisplayView)->name('show');
        Route::put('{item}', 'update')->permission(PermissionName::ShowroomDisplayUpdate)->name('update');
        Route::put('{item}/status', 'status')->permission(PermissionName::ShowroomDisplayUpdate)->name('status');
        Route::delete('{item}', 'destroy')->permission(PermissionName::ShowroomDisplayDelete)->name('destroy');
        Route::put('{item}/restore', 'restore')->withTrashed()->permission(PermissionName::ShowroomDisplayDelete)->name('restore');
        Route::delete('{item}/purge', 'forceDelete')->withTrashed()->role(RoleName::Admin)->name('force-delete');
    });

    // Customers. "Delete" archives; archived customers can be restored by anyone
    // who may create customers (so a duplicate isn't created instead), and are
    // purged by an admin only.
    Route::controller(CustomerController::class)->prefix('customers')->name('customers.')->group(function () {
        Route::get('/', 'index')->permission(PermissionName::CustomersView)->name('index');
        Route::get('search', 'search')->permission(PermissionName::CustomersView)->name('search');
        Route::get('phone-check', 'phoneCheck')->permission(PermissionName::CustomersView)->name('phone-check');
        Route::post('/', 'store')->permission(PermissionName::CustomersCreate)->name('store');
        Route::get('{customer}', 'show')->withTrashed()->permission(PermissionName::CustomersView)->name('show');
        Route::put('{customer}', 'update')->permission(PermissionName::CustomersUpdate)->name('update');
        Route::delete('{customer}', 'destroy')->permission(PermissionName::CustomersDelete)->name('destroy');
        Route::put('{customer}/restore', 'restore')->withTrashed()->permission([PermissionName::CustomersCreate, PermissionName::CustomersDelete])->name('restore');
        Route::delete('{customer}/purge', 'forceDelete')->withTrashed()->role(RoleName::Admin)->name('force-delete');
    });

    // Suppliers
    Route::controller(SupplierController::class)->prefix('suppliers')->name('suppliers.')->group(function () {
        Route::get('/', 'index')->permission(PermissionName::SuppliersView)->name('index');
        Route::post('/', 'store')->permission(PermissionName::SuppliersCreate)->name('store');
        Route::get('{supplier}', 'show')->withTrashed()->permission(PermissionName::SuppliersView)->name('show');
        Route::put('{supplier}', 'update')->permission(PermissionName::SuppliersUpdate)->name('update');
        Route::delete('{supplier}', 'destroy')->permission(PermissionName::SuppliersDelete)->name('destroy');
        Route::put('{supplier}/restore', 'restore')->withTrashed()->permission(PermissionName::SuppliersDelete)->name('restore');
        Route::delete('{supplier}/purge', 'forceDelete')->withTrashed()->role(RoleName::Admin)->name('force-delete');
    });

    // Areas: anyone signed in can search them, adding one inline needs areas.create,
    // and renaming, merging and deleting happen in Administration › Settings.
    Route::controller(AreaController::class)->prefix('areas')->name('areas.')->group(function () {
        Route::get('search', 'search')->name('search');
        Route::post('/', 'store')->permission(PermissionName::AreasCreate)->name('store');
        Route::put('{area}', 'update')->permission(PermissionName::SettingsManage)->name('update');
        Route::post('{area}/merge', 'merge')->permission(PermissionName::SettingsManage)->name('merge');
        Route::delete('{area}', 'destroy')->permission(PermissionName::SettingsManage)->name('destroy');
    });

    // Administration
    Route::prefix('admin')->name('admin.')->group(function () {
        Route::controller(UserController::class)->prefix('users')->name('users.')->group(function () {
            Route::get('/', 'index')->permission(PermissionName::UsersView)->name('index');
            Route::post('/', 'store')->permission(PermissionName::UsersCreate)->name('store');
            Route::get('{user}', 'show')->withTrashed()->permission(PermissionName::UsersView)->name('show');
            Route::put('{user}', 'update')->permission(PermissionName::UsersUpdate)->name('update');
            Route::put('{user}/password', 'resetPassword')->permission(PermissionName::UsersUpdate)->name('password');
            Route::delete('{user}', 'destroy')->permission(PermissionName::UsersDelete)->name('destroy');
            Route::put('{user}/restore', 'restore')->withTrashed()->permission(PermissionName::UsersDelete)->name('restore');
            Route::delete('{user}/purge', 'forceDelete')->withTrashed()->role(RoleName::Admin)->name('force-delete');
        });

        Route::get('roles', [RoleController::class, 'index'])
            ->permission(PermissionName::UsersView)
            ->name('roles.index');
        Route::put('roles/{role}', [RoleController::class, 'update'])
            ->permission(PermissionName::UsersUpdate)
            ->name('roles.update');

        Route::get('settings', [SettingsController::class, 'index'])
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
