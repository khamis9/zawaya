<?php

namespace App\Actions\Payments;

use App\Enums\PaymentKind;
use App\Models\Payment;
use App\Models\Preform;
use App\Models\User;
use App\Support\Money;
use App\Support\PrintFormat;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Move money held on a cancelled preform to another preform of the same
 * customer. Two linked rows: out of the cancelled preform, into the other,
 * each created (and logged) on its own preform. The customer's balance doesn't
 * change; the target's remaining goes down.
 */
class TransferPayment
{
    /**
     * @return array{0: Payment, 1: Payment} the outgoing and the incoming row
     */
    public static function handle(Preform $from, Preform $to, string $amount, string $paidOn, ?string $note, User $actor): array
    {
        return DB::transaction(function () use ($from, $to, $amount, $paidOn, $note, $actor): array {
            // Lock in id order, so two transfers between the same preforms can't deadlock.
            $locked = collect([$from, $to])->sortBy('id')->mapWithKeys(fn (Preform $preform): array => [$preform->id => RecordPayment::lock($preform)]);
            /** @var Preform $source */
            $source = $locked[$from->id];
            /** @var Preform $target */
            $target = $locked[$to->id];
            $cents = Money::toCents($amount);

            if ($target->id === $source->id || $target->customer_id !== $source->customer_id || ! $target->acceptsPayments()) {
                throw ValidationException::withMessages(['target_preform_id' => __('payments.errors.invalid_target')]);
            }

            RefundPayment::checkHeld($source, $cents);
            // The move is dated on both preforms.
            RecordPayment::ensureNotBeforeOrder($source, $paidOn);
            RecordPayment::ensureNotBeforeOrder($target, $paidOn);

            if ($cents > $target->owedCents()) {
                throw ValidationException::withMessages(['amount' => __('payments.errors.more_than_target', [
                    'amount' => PrintFormat::money($target->remainingAmount()),
                    'number' => $target->displayNumber(),
                ])]);
            }

            $shared = [
                'customer_id' => $source->customer_id,
                'amount' => Money::fromCents($cents),
                'method' => null,
                'paid_on' => $paidOn,
                'received_by' => $actor->id,
                'note' => $note,
            ];

            $out = $source->payments()->create($shared + ['kind' => PaymentKind::TransferOut]);
            $in = $target->payments()->create($shared + ['kind' => PaymentKind::TransferIn]);

            $out->forceFill(['related_payment_id' => $in->id])->saveQuietly();
            $in->forceFill(['related_payment_id' => $out->id])->saveQuietly();

            return [$out, $in];
        });
    }
}
