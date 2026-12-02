<?php

namespace App\Http\Controllers;

use App\Http\Resources\AccountResource;
use App\Http\Resources\AreaResource;
use App\Http\Resources\CustomerAccountResource;
use App\Http\Resources\CustomerResource;
use App\Models\Area;
use App\Models\Customer;
use App\Support\CustomerAccountLog;
use App\Support\CustomerBalances;
use App\Support\CustomerLedger;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Customer accounts (حسابات الزبائن): what each customer ordered, paid and
 * still owes, and the ledger behind it. Admin and accounting only
 * (customer_accounts.view on every route).
 */
class CustomerAccountController extends Controller
{
    public function index(Request $request): Response
    {
        $table = CustomerAccountLog::table($request);

        return Inertia::render('customer-accounts/index', [
            'accounts' => CustomerAccountResource::collection($table->paginate()),
            'table' => $table->state(),
            'summary' => CustomerBalances::summary(),
            'areas' => fn () => AreaResource::collection(Area::query()->orderBy('search_name')->get()),
        ]);
    }

    public function show(Customer $customer): Response
    {
        return Inertia::render('customer-accounts/show', [
            'customer' => new CustomerResource($customer->load('area')),
            'account' => new AccountResource(CustomerLedger::for($customer)),
        ]);
    }
}
