<?php

use App\Actions\RaiseDocumentNumber;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Http\Controllers\Admin\ImpersonationController;
use App\Http\Controllers\Admin\LivingRoomSizeController;
use App\Http\Controllers\Admin\ProductCategoryController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\AreaController;
use App\Http\Controllers\CashBoxController;
use App\Http\Controllers\CustomerAccountController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DeliveryController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\FurnitureModelController;
use App\Http\Controllers\GlobalSearchController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\MaintenanceController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PreformCancellationController;
use App\Http\Controllers\PreformController;
use App\Http\Controllers\PrintController;
use App\Http\Controllers\ProductionOrderController;
use App\Http\Controllers\ProfitController;
use App\Http\Controllers\ShowroomDisplayController;
use App\Http\Controllers\ShowroomOrdersController;
use App\Http\Controllers\StockItemController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\SupplierItemController;
use App\Http\Controllers\SupplierOrderController;
use App\Http\Controllers\SupplierPaymentController;
use App\Http\Controllers\WarehouseController;
use App\Http\Controllers\WeeklyPlanController;
use App\Http\Middleware\ConfirmPasswordForRoleChange;
use App\Http\Middleware\EnsureLocalEnvironment;
use App\Http\Middleware\UsePrintLanguage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', fn (Request $request): RedirectResponse => to_route($request->user() ? 'dashboard' : 'login'))
    ->name('home');

Route::put('locale', [LocaleController::class, 'update'])
    ->middleware('throttle:20,1,locale')
    ->name('locale.update');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    // The weekly plan: each section needs its module's permission, so the page
    // opens for anyone with at least one section (`view-weekly-plan`).
    Route::controller(WeeklyPlanController::class)->prefix('weekly-plan')->name('weekly-plan.')->group(function () {
        Route::get('/', 'index')->can('view-weekly-plan')->name('index');
        Route::post('{week}/regenerate', 'regenerate')->permission(PermissionName::WeeklyPlanRegenerate)->name('regenerate');
    });

    // Notifications: everyone has their own (the bell and the full list).
    Route::controller(NotificationController::class)->prefix('notifications')->name('notifications.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('latest', 'latest')->middleware('throttle:120,1,notifications-latest')->name('latest');
        Route::post('read-all', 'readAll')->name('read-all');
        Route::post('{notification}/read', 'read')->whereUuid('notification')->name('read');
    });

    // The top bar's search. Every module's group is gated by its own view permission.
    Route::get('search', GlobalSearchController::class)->middleware('throttle:120,1,global-search')->name('search');

    // Preforms. "Delete" hides a preform entered by mistake; there is no
    // permanent delete, because a preform number must never leave a gap.
    Route::controller(PreformController::class)->prefix('preforms')->name('preforms.')->group(function () {
        Route::get('/', 'index')->permission(PermissionName::PreformsView)->name('index');
        // The preform picker (supplier orders, stock sales, sold display items and maintenance requests point at a preform).
        Route::get('search', 'search')->permission([PermissionName::PreformsView, PermissionName::WarehouseUpdate, PermissionName::MaintenanceCreate, PermissionName::MaintenanceUpdate, PermissionName::ShowroomDisplayUpdate])->name('search');
        Route::get('create', 'create')->permission(PermissionName::PreformsCreate)->name('create');
        Route::post('/', 'store')->permission(PermissionName::PreformsCreate)->name('store');
        Route::get('{preform}', 'show')->withTrashed()->permission(PermissionName::PreformsView)->name('show');
        Route::get('{preform}/edit', 'edit')->permission(PermissionName::PreformsUpdate)->name('edit');
        Route::put('{preform}', 'update')->permission(PermissionName::PreformsUpdate)->name('update');
        Route::put('{preform}/status', 'status')->permission(PermissionName::PreformsUpdate)->name('status');
        Route::delete('{preform}', 'destroy')->permission(PermissionName::PreformsDelete)->name('destroy');
        Route::put('{preform}/restore', 'restore')->withTrashed()->permission(PermissionName::PreformsDelete)->name('restore');
    });

    // Cancelling a preform, and (admin only) bringing it back.
    Route::post('preforms/{preform}/cancellation', [PreformCancellationController::class, 'store'])
        ->permission(PermissionName::PreformsCancel)
        ->name('preforms.cancellation.store');
    Route::delete('preforms/{preform}/cancellation', [PreformCancellationController::class, 'destroy'])
        ->role(RoleName::Admin)
        ->name('preforms.cancellation.destroy');

    // Production orders. The factory only reaches the ones that were sent
    // (ProductionOrderController checks this for every order).
    Route::controller(ProductionOrderController::class)->group(function () {
        Route::post('preforms/{preform}/production-orders', 'store')->permission(PermissionName::ProductionOrdersCreate)->name('production-orders.store');
        Route::post('preforms/{preform}/production-orders/generate', 'generate')->permission(PermissionName::ProductionOrdersCreate)->name('production-orders.generate');
        Route::post('preforms/{preform}/production-orders/send', 'sendAll')->permission(PermissionName::ProductionOrdersSend)->name('production-orders.send-all');

        Route::prefix('production-orders')->name('production-orders.')->group(function () {
            Route::get('/', 'index')->permission(PermissionName::ProductionOrdersView)->name('index');
            Route::get('{order}', 'show')->withTrashed()->permission(PermissionName::ProductionOrdersView)->name('show');
            Route::put('{order}', 'update')->permission(PermissionName::ProductionOrdersUpdate)->name('update');
            Route::post('{order}/send', 'send')->permission(PermissionName::ProductionOrdersSend)->name('send');
            Route::post('{order}/cancel', 'cancel')->permission(PermissionName::ProductionOrdersUpdate)->name('cancel');
            Route::delete('{order}', 'destroy')->permission(PermissionName::ProductionOrdersDelete)->name('destroy');
            Route::put('{order}/restore', 'restore')->withTrashed()->permission(PermissionName::ProductionOrdersDelete)->name('restore');
            Route::delete('{order}/purge', 'forceDelete')->withTrashed()->role(RoleName::Admin)->name('force-delete');
        });
    });

    // Print-only pages (no app shell). Whoever can view a document can print it.
    Route::controller(PrintController::class)->middleware(UsePrintLanguage::class)->prefix('print')->name('print.')->group(function () {
        Route::get('preforms/{preform}', 'preform')->permission(PermissionName::PreformsView)->name('preform');
        Route::get('preforms/{preform}/production-orders', 'preformOrders')->permission(PermissionName::PreformsView)->permission(PermissionName::ProductionOrdersView)->name('preform-orders');
        Route::get('preforms/{preform}/all', 'preformWithOrders')->permission(PermissionName::PreformsView)->permission(PermissionName::ProductionOrdersView)->name('preform-with-orders');
        Route::get('production-orders', 'productionOrders')->permission(PermissionName::ProductionOrdersView)->name('production-orders');
        Route::get('production-orders/{order}', 'productionOrder')->permission(PermissionName::ProductionOrdersView)->name('production-order');
        Route::get('showroom-orders', 'showroomOrdersLog')->permission(PermissionName::ShowroomOrdersView)->name('showroom-orders-log');
        Route::get('deliveries', 'deliverySheet')->permission(PermissionName::DeliveriesView)->name('delivery-sheet');
        Route::get('showroom-price-list', 'showroomPriceList')->permission(PermissionName::ShowroomDisplayView)->name('showroom-price-list');
        Route::get('customer-accounts/{customer}', 'customerStatement')->withTrashed()->permission(PermissionName::CustomerAccountsView)->name('customer-statement');
        Route::get('customer-accounts', 'customerAccountsList')->permission(PermissionName::CustomerAccountsView)->name('customer-accounts');
        Route::get('cash-report/{date}', 'cashReport')->where('date', '\d{4}-\d{2}-\d{2}')->permission(PermissionName::CashBoxView)->name('cash-report');
        Route::get('cash-vouchers/{kind}/{record}', 'cashVoucher')->whereIn('kind', ['entry', 'supplier-payment', 'refund'])->permission(PermissionName::CashBoxView)->name('cash-voucher');
        Route::get('payments/{payment}/receipt', 'paymentReceipt')->permission(PermissionName::CustomerAccountsView)->name('payment-receipt');
        Route::get('supplier-orders', 'supplierOrdersLog')->permission(PermissionName::SupplierOrdersView)->name('supplier-orders-log');
        Route::get('warehouse', 'warehouseOrders')->permission(PermissionName::WarehouseView)->name('warehouse-orders');
        Route::get('warehouse/stock', 'stockList')->permission(PermissionName::WarehouseView)->name('stock-list');
        Route::get('maintenance', 'maintenanceList')->permission(PermissionName::MaintenanceView)->name('maintenance-list');
        Route::get('profits', 'profitsList')->permission(PermissionName::ProfitsView)->name('profits');
        Route::get('weekly-plan/{week}', 'weeklyPlan')->can('view-weekly-plan')->name('weekly-plan');
        Route::get('supplier-orders/{order}', 'supplierOrder')->permission(PermissionName::SupplierOrdersView)->name('supplier-order');
        Route::get('suppliers/{supplier}/statement', 'supplierStatement')->withTrashed()->permission(PermissionName::SupplierOrdersView)->name('supplier-statement');
    });

    // Operations
    Route::get('showroom-orders', [ShowroomOrdersController::class, 'index'])
        ->permission(PermissionName::ShowroomOrdersView)
        ->name('showroom-orders.index');

    // Delivery schedule: viewing, and the team's edits (reschedule, order, note,
    // delivered, postponed). None of these needs permission to edit the preform.
    Route::controller(DeliveryController::class)->prefix('deliveries')->name('deliveries.')->group(function () {
        Route::get('/', 'index')->permission(PermissionName::DeliveriesView)->name('index');
        Route::put('order', 'reorder')->permission(PermissionName::DeliveriesUpdate)->name('reorder');
        Route::put('{preform}/reschedule', 'reschedule')->permission(PermissionName::DeliveriesUpdate)->name('reschedule');
        Route::put('{preform}/note', 'note')->permission(PermissionName::DeliveriesUpdate)->name('note');
        Route::post('{preform}/delivered', 'delivered')->permission(PermissionName::DeliveriesUpdate)->name('delivered');
        Route::post('{preform}/postpone', 'postpone')->permission(PermissionName::DeliveriesUpdate)->name('postpone');
    });

    // Warehouse: customer orders whose goods arrived (form 07) and ready stock.
    // The state is kept on each order, so it needs no permission on preforms.
    Route::controller(WarehouseController::class)->prefix('warehouse')->name('warehouse.')->group(function () {
        Route::get('/', 'index')->permission(PermissionName::WarehouseView)->name('index');
        // Per order: arrive, deliver and deliver-directly (POST), undo (DELETE).
        // Supplier orders also open to whoever may receive them.
        Route::post('production-orders/{order}/{action}', 'productionOrder')->whereIn('action', WarehouseController::ACTIONS)->permission(PermissionName::WarehouseUpdate)->name('production-orders.change');
        Route::delete('production-orders/{order}', 'undoProductionOrder')->permission(PermissionName::WarehouseUpdate)->name('production-orders.undo');
        Route::post('supplier-orders/{order}/{action}', 'supplierOrder')->whereIn('action', WarehouseController::ACTIONS)->middleware('permission:warehouse.update|supplier_orders.update')->name('supplier-orders.change');
        Route::delete('supplier-orders/{order}', 'undoSupplierOrder')->middleware('permission:warehouse.update|supplier_orders.update')->name('supplier-orders.undo');
    });
    Route::controller(StockItemController::class)->prefix('warehouse/stock')->name('warehouse.stock.')->group(function () {
        Route::get('/', 'index')->permission(PermissionName::WarehouseView)->name('index');
        Route::post('/', 'store')->permission(PermissionName::WarehouseCreate)->name('store');
        Route::get('{item}', 'show')->withTrashed()->permission(PermissionName::WarehouseView)->name('show');
        Route::put('{item}', 'update')->permission(PermissionName::WarehouseUpdate)->name('update');
        Route::put('{item}/status', 'status')->permission(PermissionName::WarehouseUpdate)->name('status');
        Route::put('{item}/return-to-showroom', 'returnToShowroom')->permission(PermissionName::WarehouseUpdate)->name('return-to-showroom');
        Route::put('{item}/put-in-showroom', 'putInShowroom')->permission(PermissionName::WarehouseUpdate)->name('put-in-showroom');
        Route::delete('{item}', 'destroy')->permission(PermissionName::WarehouseDelete)->name('destroy');
        Route::put('{item}/restore', 'restore')->withTrashed()->permission(PermissionName::WarehouseDelete)->name('restore');
        Route::delete('{item}/purge', 'forceDelete')->withTrashed()->role(RoleName::Admin)->name('force-delete');
    });

    // Profit per preform: its own place, so costs never show where a customer
    // could see them. Changing a cost also needs models.view_cost (the request).
    Route::controller(ProfitController::class)->prefix('profits')->name('profits.')->group(function () {
        Route::get('/', 'index')->permission(PermissionName::ProfitsView)->name('index');
        Route::get('{preform}', 'show')->permission(PermissionName::ProfitsView)->name('show');
        Route::put('{preform}/lines/{line}/cost', 'updateLineCost')->scopeBindings()->permission(PermissionName::ProfitsView)->name('lines.cost');
    });

    // Supplier orders. Cancelling keeps an order on record; "Delete" hides one
    // entered by mistake. There is no permanent delete, because orders are money.
    Route::controller(SupplierOrderController::class)->prefix('supplier-orders')->name('supplier-orders.')->group(function () {
        Route::get('/', 'index')->permission(PermissionName::SupplierOrdersView)->name('index');
        Route::post('/', 'store')->permission(PermissionName::SupplierOrdersCreate)->name('store');
        Route::get('preforms/{preform}/lines', 'preformLines')->middleware('permission:supplier_orders.create|supplier_orders.update')->name('preform-lines');
        Route::get('{order}', 'show')->withTrashed()->permission(PermissionName::SupplierOrdersView)->name('show');
        Route::post('{order}/sent', 'sent')->permission(PermissionName::SupplierOrdersUpdate)->name('sent');
        Route::delete('{order}/sent', 'undoSent')->permission(PermissionName::SupplierOrdersUpdate)->name('sent.undo');
        Route::put('{order}', 'update')->permission(PermissionName::SupplierOrdersUpdate)->name('update');
        Route::post('{order}/received', 'received')->permission(PermissionName::SupplierOrdersUpdate)->name('received');
        Route::post('{order}/reopen', 'reopen')->permission(PermissionName::SupplierOrdersUpdate)->name('reopen');
        Route::post('{order}/cancel', 'cancel')->permission(PermissionName::SupplierOrdersUpdate)->name('cancel');
        Route::delete('{order}', 'destroy')->permission(PermissionName::SupplierOrdersDelete)->name('destroy');
        Route::put('{order}/restore', 'restore')->withTrashed()->permission(PermissionName::SupplierOrdersDelete)->name('restore');
    });

    // Payments to suppliers are never deleted: a mistake is voided.
    Route::controller(SupplierPaymentController::class)->group(function () {
        Route::post('suppliers/{supplier}/payments', 'store')->withTrashed()->permission(PermissionName::SupplierOrdersUpdate)->name('supplier-payments.store');
        Route::post('supplier-payments/{payment}/void', 'void')->permission(PermissionName::SupplierOrdersUpdate)->name('supplier-payments.void');
    });

    // Maintenance: after-sales requests, no cost. "Delete" archives a request
    // entered by mistake; only an admin deletes one for good.
    Route::controller(MaintenanceController::class)->prefix('maintenance')->name('maintenance.')->group(function () {
        Route::get('/', 'index')->permission(PermissionName::MaintenanceView)->name('index');
        Route::post('/', 'store')->permission(PermissionName::MaintenanceCreate)->name('store');
        Route::get('{maintenance}', 'show')->withTrashed()->permission(PermissionName::MaintenanceView)->name('show');
        Route::put('{maintenance}', 'update')->permission(PermissionName::MaintenanceUpdate)->name('update');
        Route::put('{maintenance}/status', 'status')->permission(PermissionName::MaintenanceUpdate)->name('status');
        Route::delete('{maintenance}', 'destroy')->permission(PermissionName::MaintenanceDelete)->name('destroy');
        Route::put('{maintenance}/restore', 'restore')->withTrashed()->permission(PermissionName::MaintenanceDelete)->name('restore');
        Route::delete('{maintenance}/purge', 'forceDelete')->withTrashed()->role(RoleName::Admin)->name('force-delete');
    });

    // Finance: customer accounts and payments. Payments are never deleted: a
    // mistake is voided, money held on a cancelled preform is refunded or moved.
    Route::controller(CustomerAccountController::class)->prefix('customer-accounts')->name('customer-accounts.')->group(function () {
        Route::get('/', 'index')->permission(PermissionName::CustomerAccountsView)->name('index');
        Route::get('{customer}', 'show')->withTrashed()->permission(PermissionName::CustomerAccountsView)->name('show');
    });
    Route::controller(PaymentController::class)->group(function () {
        Route::post('payments', 'store')->permission(PermissionName::CustomerAccountsCreate)->name('payments.store');
        Route::post('customer-accounts/{customer}/payments', 'storeOnAccount')->withTrashed()->permission(PermissionName::CustomerAccountsCreate)->name('payments.on-account');
        Route::post('payments/{payment}/void', 'void')->permission(PermissionName::CustomerAccountsUpdate)->name('payments.void');
        Route::put('preforms/{preform}/next-payment', 'nextPayment')->permission(PermissionName::CustomerAccountsUpdate)->name('payments.next-payment');
        Route::post('preforms/{preform}/refunds', 'refund')->permission(PermissionName::CustomerAccountsUpdate)->name('payments.refund');
        Route::post('preforms/{preform}/transfers', 'transfer')->permission(PermissionName::CustomerAccountsUpdate)->name('payments.transfer');
    });

    // Models & prices. Cost prices are filtered by models.view_cost in the resources.
    Route::controller(FurnitureModelController::class)->prefix('models')->name('models.')->group(function () {
        Route::get('/', 'index')->permission(PermissionName::ModelsView)->name('index');
        // The model picker is also used by people who put models on display or write preforms.
        Route::get('search', 'search')->permission([PermissionName::ModelsView, PermissionName::ShowroomDisplayCreate, PermissionName::ShowroomDisplayUpdate, PermissionName::PreformsCreate, PermissionName::PreformsUpdate, PermissionName::WarehouseCreate, PermissionName::WarehouseUpdate])->name('search');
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
        Route::get('search', 'search')->permission([PermissionName::CustomersView, PermissionName::PreformsCreate, PermissionName::PreformsUpdate, PermissionName::MaintenanceCreate, PermissionName::MaintenanceUpdate, PermissionName::ShowroomDisplayUpdate])->name('search');
        Route::get('phone-check', 'phoneCheck')->permission(PermissionName::CustomersView)->name('phone-check');
        Route::post('/', 'store')->permission(PermissionName::CustomersCreate)->name('store');
        Route::get('{customer}', 'show')->withTrashed()->permission(PermissionName::CustomersView)->name('show');
        Route::put('{customer}', 'update')->permission(PermissionName::CustomersUpdate)->name('update');
        Route::delete('{customer}', 'destroy')->permission(PermissionName::CustomersDelete)->name('destroy');
        Route::put('{customer}/restore', 'restore')->withTrashed()->permission([PermissionName::CustomersCreate, PermissionName::CustomersDelete])->name('restore');
        Route::delete('{customer}/purge', 'forceDelete')->withTrashed()->role(RoleName::Admin)->name('force-delete');
    });

    // Suppliers' catalogs. The picker also serves whoever writes supplier orders.
    Route::controller(SupplierItemController::class)->prefix('supplier-items')->name('supplier-items.')->group(function () {
        Route::get('/', 'index')->permission(PermissionName::SupplierItemsView)->name('index');
        Route::get('search', 'search')->middleware('permission:supplier_items.view|supplier_orders.create|supplier_orders.update')->name('search');
        Route::post('/', 'store')->permission(PermissionName::SupplierItemsCreate)->name('store');
        Route::put('{supplier_item}', 'update')->permission(PermissionName::SupplierItemsUpdate)->name('update');
        Route::delete('{supplier_item}', 'archive')->permission(PermissionName::SupplierItemsDelete)->name('archive');
        Route::put('{supplier_item}/restore', 'restore')->permission(PermissionName::SupplierItemsDelete)->name('restore');
        Route::post('{supplier_item}/showroom', 'addToShowroom')->permission(PermissionName::ShowroomDisplayCreate)->name('add-to-showroom');
        Route::delete('{supplier_item}/purge', 'forceDelete')->role(RoleName::Admin)->name('force-delete');
    });

    // Suppliers
    Route::controller(SupplierController::class)->prefix('suppliers')->name('suppliers.')->group(function () {
        Route::get('/', 'index')->permission(PermissionName::SuppliersView)->name('index');
        // The supplier picker (supplier orders go to active suppliers).
        Route::get('search', 'search')->permission([PermissionName::SuppliersView, PermissionName::SupplierOrdersCreate, PermissionName::SupplierOrdersUpdate])->name('search');
        Route::post('/', 'store')->permission(PermissionName::SuppliersCreate)->name('store');
        Route::get('{supplier}', 'show')->withTrashed()->permission(PermissionName::SuppliersView)->name('show');
        Route::put('{supplier}', 'update')->permission(PermissionName::SuppliersUpdate)->name('update');
        Route::delete('{supplier}', 'destroy')->permission(PermissionName::SuppliersDelete)->name('destroy');
        Route::put('{supplier}/restore', 'restore')->withTrashed()->permission(PermissionName::SuppliersDelete)->name('restore');
        Route::delete('{supplier}/purge', 'forceDelete')->withTrashed()->role(RoleName::Admin)->name('force-delete');
    });

    // Cash box (الصندوق): one box, cash and Whish. Entries are voided, never deleted.
    Route::controller(CashBoxController::class)->prefix('cash-box')->name('cash-box.')->group(function () {
        Route::get('/', 'index')->permission(PermissionName::CashBoxView)->name('index');
        Route::post('entries', 'store')->permission(PermissionName::CashBoxManage)->name('entries.store');
        Route::post('entries/{entry}/void', 'void')->permission(PermissionName::CashBoxManage)->name('entries.void');
        Route::get('closing-preview', 'closingPreview')->permission(PermissionName::CashBoxManage)->name('closings.preview');
        Route::post('closings', 'close')->permission(PermissionName::CashBoxManage)->name('closings.store');
        Route::delete('closings/{closing}', 'reopen')->role(RoleName::Admin)->name('closings.destroy');
    });

    // Employees: view to read, manage to add, edit, archive and restore.
    Route::controller(EmployeeController::class)->prefix('employees')->name('employees.')->group(function () {
        Route::get('/', 'index')->permission(PermissionName::EmployeesView)->name('index');
        Route::post('/', 'store')->permission(PermissionName::EmployeesManage)->name('store');
        Route::get('{employee}', 'show')->withTrashed()->permission(PermissionName::EmployeesView)->name('show');
        Route::put('{employee}', 'update')->permission(PermissionName::EmployeesManage)->name('update');
        Route::delete('{employee}', 'destroy')->permission(PermissionName::EmployeesManage)->name('destroy');
        Route::put('{employee}/restore', 'restore')->withTrashed()->permission(PermissionName::EmployeesManage)->name('restore');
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

    // "Return to my account": reachable by whoever is signed in, because the
    // session then has the employee's permissions.
    Route::delete('impersonation', [ImpersonationController::class, 'destroy'])->name('impersonation.destroy');

    // Administration
    Route::prefix('admin')->name('admin.')->group(function () {
        // "Log in as" an employee: administrators only, with their password.
        Route::post('users/{user}/impersonate', [ImpersonationController::class, 'store'])
            ->role(RoleName::Admin)
            ->middleware('throttle:6,1,impersonate')
            ->name('users.impersonate');

        Route::controller(UserController::class)->prefix('users')->name('users.')->group(function () {
            Route::get('/', 'index')->permission(PermissionName::UsersView)->name('index');
            Route::post('/', 'store')->permission(PermissionName::UsersCreate)->name('store');
            Route::get('{user}', 'show')->withTrashed()->permission(PermissionName::UsersView)->name('show');
            // Changing a role or resetting a password asks for the password
            // first (after the permission check, so a refusal stays a 403).
            Route::put('{user}', 'update')->permission(PermissionName::UsersUpdate)->middleware(ConfirmPasswordForRoleChange::class)->name('update');
            Route::put('{user}/password', 'resetPassword')->permission(PermissionName::UsersUpdate)->middleware('password.confirm')->name('password');
            Route::delete('{user}', 'destroy')->permission(PermissionName::UsersDelete)->name('destroy');
            Route::put('{user}/restore', 'restore')->withTrashed()->permission(PermissionName::UsersDelete)->name('restore');
            Route::delete('{user}/purge', 'forceDelete')->withTrashed()->role(RoleName::Admin)->name('force-delete');
        });

        Route::get('roles', [RoleController::class, 'index'])
            ->permission(PermissionName::UsersView)
            ->name('roles.index');
        // Only an administrator edits the matrix: anyone else holding
        // users.update could otherwise grant themselves costs or money.
        Route::put('roles/{role}', [RoleController::class, 'update'])
            ->role(RoleName::Admin)
            ->name('roles.update');

        Route::controller(SettingsController::class)->prefix('settings')->name('settings.')->group(function () {
            Route::get('/', 'index')->permission(PermissionName::SettingsManage)->name('index');
            // Business details, numbering and defaults: administrators only.
            // (Areas, the other tab, have their own routes above.)
            Route::put('business', 'updateBusiness')->role(RoleName::Admin)->name('business');
            Route::put('numbering/{series}', 'updateNumbering')->whereIn('series', array_keys(RaiseDocumentNumber::SERIES))->role(RoleName::Admin)->name('numbering');
            Route::put('defaults', 'updateDefaults')->role(RoleName::Admin)->name('defaults');
        });

        // The managed lists of product categories and living-room sizes
        // (tabs of Settings, like areas: settings.manage).
        Route::controller(ProductCategoryController::class)->prefix('settings/categories')->name('settings.categories.')->group(function () {
            Route::post('/', 'store')->permission(PermissionName::SettingsManage)->name('store');
            Route::put('order', 'reorder')->permission(PermissionName::SettingsManage)->name('reorder');
            Route::put('{category}', 'update')->permission(PermissionName::SettingsManage)->name('update');
            Route::put('{category}/archive', 'archive')->permission(PermissionName::SettingsManage)->name('archive');
            Route::put('{category}/unarchive', 'unarchive')->permission(PermissionName::SettingsManage)->name('unarchive');
            Route::delete('{category}', 'destroy')->permission(PermissionName::SettingsManage)->name('destroy');
        });

        Route::controller(LivingRoomSizeController::class)->prefix('settings/sizes')->name('settings.sizes.')->group(function () {
            Route::post('/', 'store')->permission(PermissionName::SettingsManage)->name('store');
            Route::put('order', 'reorder')->permission(PermissionName::SettingsManage)->name('reorder');
            Route::put('{size}', 'update')->permission(PermissionName::SettingsManage)->name('update');
            Route::put('{size}/archive', 'archive')->permission(PermissionName::SettingsManage)->name('archive');
            Route::put('{size}/unarchive', 'unarchive')->permission(PermissionName::SettingsManage)->name('unarchive');
            Route::delete('{size}', 'destroy')->permission(PermissionName::SettingsManage)->name('destroy');
        });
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
