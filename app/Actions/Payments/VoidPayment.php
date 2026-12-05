<?php

namespace App\Actions\Payments;

use App\Models\Payment;
use App\Models\Preform;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Correct a mistake by voiding a payment: it stays on record (struck through,
 * with who, when and why) and no longer counts. Both halves of a transfer are
 * voided together. Refused when it would leave a preform paid less than
 * nothing (voiding money that was already refunded or moved on), or a live
 * preform paid more than its total (voiding a refund after it was paid again).
 *
 * A share of a pay on account can be voided alone, or the whole payment with
 * it; the same rules hold for every preform, and all of it is voided or none.
 */
class VoidPayment
{
    public static function handle(Payment $payment, string $reason, User $actor, bool $wholeGroup = false): void
    {
        DB::transaction(function () use ($payment, $reason, $actor, $wholeGroup): void {
            // Preforms are locked before payments, in id order, as every other
            // money write does (RecordPayment, SavePreform): opposite orders
            // could deadlock. A payment's preform never changes.
            $ids = array_values(array_filter([$payment->id, $payment->related_payment_id]));

            // A group never gains rows, so reading them before locking is safe.
            if ($wholeGroup && $payment->account_payment_id !== null) {
                $ids = Payment::query()->where('account_payment_id', $payment->account_payment_id)->orderBy('id')->pluck('id')->all();
            }

            $preforms = Payment::query()->whereKey($ids)->pluck('preform_id')->unique()->sort()->values()
                ->map(fn (int $id): Preform => Preform::withTrashed()->lockForUpdate()->findOrFail($id));

            /** @var Payment $payment */
            $payment = Payment::query()->lockForUpdate()->findOrFail($payment->id);

            if ($payment->isVoided()) {
                throw ValidationException::withMessages(['reason' => __('payments.errors.already_voided')]);
            }

            // Shares of a group voided one by one stay as they are.
            $others = Payment::query()
                ->whereKey(array_values(array_diff($ids, [$payment->id])))
                ->whereNull('voided_at')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            $rows = collect([$payment, ...$others]);

            foreach ($preforms as $preform) {
                $removed = $rows->where('preform_id', $preform->id)->sum(fn (Payment $row): int => $row->signedCents());
                $paidAfter = $preform->paidCents() - $removed;

                if ($paidAfter < 0) {
                    throw ValidationException::withMessages(['reason' => __('payments.errors.void_below_zero', ['number' => $preform->displayNumber()])]);
                }

                // Voiding a refund or a move puts the money back on the
                // preform: refused when it was paid again meanwhile and would
                // end up paid more than its total.
                if (! $preform->isCancelled() && $paidAfter > Money::toCents($preform->total)) {
                    throw ValidationException::withMessages(['reason' => __('payments.errors.void_overpays', ['number' => $preform->displayNumber()])]);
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
