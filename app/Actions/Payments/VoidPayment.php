<?php

namespace App\Actions\Payments;

use App\Models\Payment;
use App\Models\Preform;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Correct a mistake by voiding a payment: it stays on record (struck through,
 * with who, when and why) and no longer counts. Both halves of a transfer are
 * voided together. Refused when it would leave a preform paid less than
 * nothing, e.g. voiding money that was already refunded or moved on.
 */
class VoidPayment
{
    public static function handle(Payment $payment, string $reason, User $actor): void
    {
        DB::transaction(function () use ($payment, $reason, $actor): void {
            /** @var Payment $payment */
            $payment = Payment::query()->lockForUpdate()->findOrFail($payment->id);

            if ($payment->isVoided()) {
                throw ValidationException::withMessages(['reason' => __('payments.errors.already_voided')]);
            }

            $rows = collect([$payment]);

            if ($payment->related_payment_id !== null) {
                $rows->push(Payment::query()->lockForUpdate()->findOrFail($payment->related_payment_id));
            }

            $preforms = $rows->pluck('preform_id')->unique()->sort()->values()
                ->map(fn (int $id): Preform => Preform::withTrashed()->lockForUpdate()->findOrFail($id));

            foreach ($preforms as $preform) {
                $removed = $rows->where('preform_id', $preform->id)->sum(fn (Payment $row): int => $row->signedCents());

                if ($preform->paidCents() - $removed < 0) {
                    throw ValidationException::withMessages(['reason' => __('payments.errors.void_below_zero', ['number' => $preform->displayNumber()])]);
                }
            }

            foreach ($rows as $row) {
                $row->forceFill([
                    'voided_at' => now(),
                    'voided_by' => $actor->id,
                    'void_reason' => $reason,
                ])->saveQuietly();

                activity('payments')
                    ->performedOn($row)
                    ->event('voided')
                    ->withProperties(['note' => $reason])
                    ->log('voided');
            }
        });
    }
}
