<?php

namespace App\Http\Controllers;

use App\Actions\SupplierPayments\RecordSupplierPayment;
use App\Actions\SupplierPayments\VoidSupplierPayment;
use App\Http\Requests\RecordSupplierPaymentRequest;
use App\Http\Requests\VoidPaymentRequest;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Support\PrintFormat;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;

/**
 * Payments to suppliers, entered from the supplier's Balance tab. Every limit
 * is checked by the actions, on the server, under a lock.
 */
class SupplierPaymentController extends Controller
{
    public function store(RecordSupplierPaymentRequest $request, Supplier $supplier): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $payment = RecordSupplierPayment::handle(
            $supplier,
            (string) $request->validated('amount'),
            $request->paymentMethod(),
            $request->methodNote(),
            (string) $request->validated('paid_on'),
            $request->note(),
            $request->isAdvance(),
            $user,
        );

        Toast::success('supplier_orders.toasts.payment_recorded', ['amount' => PrintFormat::money($payment->amount), 'name' => $supplier->name]);

        return back();
    }

    public function void(VoidPaymentRequest $request, SupplierPayment $payment): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        VoidSupplierPayment::handle($payment, $request->reason(), $user);

        Toast::success('supplier_orders.toasts.payment_voided', ['amount' => PrintFormat::money($payment->amount)]);

        return back();
    }
}
