<?php

namespace App\Actions\SupplierPayments;

use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Correct a mistake by voiding a payment: it stays on record (struck through,
 * with who, when and why) and no longer counts, so the balance goes back up.
 * One activity entry is written by hand.
 */
class VoidSupplierPayment
{
    public static function handle(SupplierPayment $payment, string $reason, User $actor): void
    {
        DB::transaction(function () use ($payment, $reason, $actor): void {
            Supplier::withTrashed()->lockForUpdate()->findOrFail($payment->supplier_id);

            /** @var SupplierPayment $payment */
            $payment = SupplierPayment::query()->lockForUpdate()->findOrFail($payment->id);

            if ($payment->isVoided()) {
                throw ValidationException::withMessages(['reason' => __('supplier_orders.errors.already_voided')]);
            }

            $payment->forceFill([
                'voided_at' => now(),
                'voided_by' => $actor->id,
                'void_reason' => $reason,
            ])->saveQuietly();

            activity('supplier_payments')
                ->performedOn($payment)
                ->event('voided')
                ->withProperties(['note' => $reason])
                ->log('voided');
        });
    }
}
