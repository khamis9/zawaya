<?php

namespace App\Actions\Payments;

use App\Enums\PaymentKind;
use App\Enums\PaymentMethod;
use App\Models\Payment;
use App\Models\Preform;
use App\Models\User;
use App\Support\Money;
use App\Support\PrintFormat;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Record money received on a live preform (an instalment, or what was
 * collected on delivery), dated no earlier than the preform. The preform row
 * is locked while its remaining is checked, so two payments entered at once
 * can't together exceed it.
 */
class RecordPayment
{
    /**
     * @param  string  $field  the input field errors are reported on
     * @param  string|null  $accountPaymentId  the group of a pay on account this is a share of
     */
    public static function handle(
        Preform $preform,
        string $amount,
        PaymentMethod $method,
        string $paidOn,
        ?string $note,
        User $actor,
        string $field = 'amount',
        ?string $nextPaymentOn = null,
        ?string $accountPaymentId = null,
    ): Payment {
        return DB::transaction(function () use ($preform, $amount, $method, $paidOn, $note, $actor, $field, $nextPaymentOn, $accountPaymentId): Payment {
            $locked = self::lock($preform);
            $cents = Money::toCents($amount);

            if (! $locked->acceptsPayments()) {
                throw ValidationException::withMessages([$field => __('payments.errors.not_accepting')]);
            }

            if ($cents <= 0) {
                throw ValidationException::withMessages([$field => __('payments.errors.amount_required')]);
            }

            // A form with its own date field reports it there.
            self::ensureNotBeforeOrder($locked, $paidOn, $field === 'amount' ? 'paid_on' : $field);

            if ($cents > $locked->owedCents()) {
                throw ValidationException::withMessages([$field => __('payments.errors.more_than_remaining', [
                    'amount' => PrintFormat::money($locked->remainingAmount()),
                ])]);
            }

            if ($nextPaymentOn !== null) {
                $locked->update(['next_payment_on' => $nextPaymentOn]);
            }

            $payment = $locked->payments()->make([
                'customer_id' => $locked->customer_id,
                'kind' => PaymentKind::Installment,
                'amount' => Money::fromCents($cents),
                'method' => $method,
                'paid_on' => $paidOn,
                'received_by' => $actor->id,
                'note' => $note,
            ]);
            // Set before saving: a group takes one receipt number.
            $payment->account_payment_id = $accountPaymentId;
            $payment->save();

            return $payment;
        });
    }

    /**
     * No payment, refund or move is dated before its preform's order date.
     */
    public static function ensureNotBeforeOrder(Preform $preform, string $paidOn, string $field = 'paid_on'): void
    {
        if ($paidOn < $preform->order_date->toDateString()) {
            throw ValidationException::withMessages([$field => __('payments.errors.before_order_date', [
                'date' => PrintFormat::date($preform->order_date),
                'number' => $preform->displayNumber(),
            ])]);
        }
    }

    /**
     * The preform, locked for the rest of the transaction and read fresh.
     */
    public static function lock(Preform $preform): Preform
    {
        return Preform::withTrashed()->lockForUpdate()->findOrFail($preform->id);
    }
}
