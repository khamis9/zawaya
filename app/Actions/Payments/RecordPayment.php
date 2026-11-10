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
 * collected on delivery). The preform row is locked while its remaining is
 * checked, so two payments entered at once can't together exceed it.
 */
class RecordPayment
{
    /**
     * @param  string  $field  the input field errors are reported on
     */
    public static function handle(
        Preform $preform,
        string $amount,
        PaymentMethod $method,
        string $paidOn,
        ?string $note,
        User $actor,
        string $field = 'amount',
    ): Payment {
        return DB::transaction(function () use ($preform, $amount, $method, $paidOn, $note, $actor, $field): Payment {
            $locked = self::lock($preform);
            $cents = Money::toCents($amount);

            if (! $locked->acceptsPayments()) {
                throw ValidationException::withMessages([$field => __('payments.errors.not_accepting')]);
            }

            if ($cents <= 0) {
                throw ValidationException::withMessages([$field => __('payments.errors.amount_required')]);
            }

            if ($cents > $locked->owedCents()) {
                throw ValidationException::withMessages([$field => __('payments.errors.more_than_remaining', [
                    'amount' => PrintFormat::money($locked->remainingAmount()),
                ])]);
            }

            return $locked->payments()->create([
                'customer_id' => $locked->customer_id,
                'kind' => PaymentKind::Installment,
                'amount' => Money::fromCents($cents),
                'method' => $method,
                'paid_on' => $paidOn,
                'received_by' => $actor->id,
                'note' => $note,
            ]);
        });
    }

    /**
     * The preform, locked for the rest of the transaction and read fresh.
     */
    public static function lock(Preform $preform): Preform
    {
        return Preform::withTrashed()->lockForUpdate()->findOrFail($preform->id);
    }
}
