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
 * Give back money paid on a cancelled preform, up to what it still holds.
 */
class RefundPayment
{
    public static function handle(Preform $preform, string $amount, PaymentMethod $method, string $paidOn, ?string $note, User $actor): Payment
    {
        return DB::transaction(function () use ($preform, $amount, $method, $paidOn, $note, $actor): Payment {
            $locked = RecordPayment::lock($preform);
            $cents = Money::toCents($amount);

            self::checkHeld($locked, $cents);
            RecordPayment::ensureNotBeforeOrder($locked, $paidOn);

            return $locked->payments()->create([
                'customer_id' => $locked->customer_id,
                'kind' => PaymentKind::Refund,
                'amount' => Money::fromCents($cents),
                'method' => $method,
                'paid_on' => $paidOn,
                'received_by' => $actor->id,
                'note' => $note,
            ]);
        });
    }

    /**
     * Only money held on a cancelled preform can be refunded or moved.
     */
    public static function checkHeld(Preform $preform, int $cents): void
    {
        if ($preform->trashed() || ! $preform->isCancelled() || $preform->heldCents() <= 0) {
            throw ValidationException::withMessages(['amount' => __('payments.errors.nothing_held')]);
        }

        if ($cents <= 0) {
            throw ValidationException::withMessages(['amount' => __('payments.errors.amount_required')]);
        }

        if ($cents > $preform->heldCents()) {
            throw ValidationException::withMessages(['amount' => __('payments.errors.more_than_held', [
                'amount' => PrintFormat::money($preform->heldAmount()),
            ])]);
        }
    }
}
