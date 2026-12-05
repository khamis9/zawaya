<?php

namespace App\Http\Controllers;

use App\Actions\Payments\RecordAccountPayment;
use App\Actions\Payments\RecordPayment;
use App\Actions\Payments\RefundPayment;
use App\Actions\Payments\SetNextPaymentDate;
use App\Actions\Payments\TransferPayment;
use App\Actions\Payments\VoidPayment;
use App\Http\Requests\NextPaymentRequest;
use App\Http\Requests\RecordPaymentRequest;
use App\Http\Requests\StoreAccountPaymentRequest;
use App\Http\Requests\TransferPaymentRequest;
use App\Http\Requests\VoidPaymentRequest;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\Preform;
use App\Support\PrintFormat;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;

/**
 * Payments on a preform, entered from the preform's Payments tab or the
 * customer's account: record money received, void a mistake, and refund or
 * move money held on a cancelled preform. Every limit is checked by the
 * actions, on the server, under a lock.
 */
class PaymentController extends Controller
{
    public function store(RecordPaymentRequest $request): RedirectResponse
    {
        $preform = Preform::query()->findOrFail((int) $request->validated('preform_id'));

        $payment = RecordPayment::handle(
            $preform,
            (string) $request->validated('amount'),
            $request->paymentMethod(),
            (string) $request->validated('paid_on'),
            $request->note(),
            $request->user(),
            nextPaymentOn: $request->nextPaymentOn(),
        );

        Toast::success('payments.toasts.recorded', ['amount' => PrintFormat::money($payment->amount), 'number' => $preform->displayNumber()]);

        return back();
    }

    public function storeOnAccount(StoreAccountPaymentRequest $request, Customer $customer): RedirectResponse
    {
        $payments = RecordAccountPayment::handle(
            $customer,
            (string) $request->validated('amount'),
            $request->paymentMethod(),
            (string) $request->validated('paid_on'),
            $request->note(),
            $request->user(),
            $request->allocations(),
            $request->nextPaymentOn(),
        );

        Toast::success('payments.toasts.recorded_on_account', [
            'amount' => PrintFormat::money((string) $request->validated('amount')),
            'number' => $payments->firstOrFail()->displayReceiptNumber(),
        ]);

        return back();
    }

    public function nextPayment(NextPaymentRequest $request, Preform $preform): RedirectResponse
    {
        SetNextPaymentDate::handle($preform, $request->nextPaymentOn());

        Toast::success($request->nextPaymentOn() === null ? 'payments.toasts.next_payment_cleared' : 'payments.toasts.next_payment_set', ['number' => $preform->displayNumber()]);

        return back();
    }

    public function void(VoidPaymentRequest $request, Payment $payment): RedirectResponse
    {
        $wholeGroup = $payment->account_payment_id !== null && $request->wholeGroup();

        VoidPayment::handle($payment, $request->reason(), $request->user(), $wholeGroup);

        $amount = $wholeGroup ? $payment->account_receipt['amount'] ?? $payment->amount : $payment->amount;

        Toast::success('payments.toasts.voided', ['amount' => PrintFormat::money($amount)]);

        return back();
    }

    public function refund(RecordPaymentRequest $request, Preform $preform): RedirectResponse
    {
        $payment = RefundPayment::handle(
            $preform,
            (string) $request->validated('amount'),
            $request->paymentMethod(),
            (string) $request->validated('paid_on'),
            $request->note(),
            $request->user(),
        );

        Toast::success('payments.toasts.refunded', ['amount' => PrintFormat::money($payment->amount), 'number' => $preform->displayNumber()]);

        return back();
    }

    public function transfer(TransferPaymentRequest $request, Preform $preform): RedirectResponse
    {
        $target = Preform::query()->findOrFail((int) $request->validated('target_preform_id'));

        [$out] = TransferPayment::handle(
            $preform,
            $target,
            (string) $request->validated('amount'),
            (string) $request->validated('paid_on'),
            $request->note(),
            $request->user(),
        );

        Toast::success('payments.toasts.moved', [
            'amount' => PrintFormat::money($out->amount),
            'from' => $preform->displayNumber(),
            'to' => $target->displayNumber(),
        ]);

        return back();
    }
}
