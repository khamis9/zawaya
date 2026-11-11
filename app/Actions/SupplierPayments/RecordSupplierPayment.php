<?php

namespace App\Actions\SupplierPayments;

use App\Enums\SupplierPaymentMethod;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Support\Money;
use App\Support\PrintFormat;
use App\Support\SupplierBalances;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Record money paid to a supplier. The supplier row is locked while the balance
 * is read, so two payments entered at once can't together go over it. Paying
 * more than we owe is refused unless it is ticked as an advance payment.
 */
class RecordSupplierPayment
{
    public static function handle(
        Supplier $supplier,
        string $amount,
        SupplierPaymentMethod $method,
        ?string $methodNote,
        string $paidOn,
        ?string $note,
        bool $isAdvance,
        User $actor,
    ): SupplierPayment {
        return DB::transaction(function () use ($supplier, $amount, $method, $methodNote, $paidOn, $note, $isAdvance, $actor): SupplierPayment {
            /** @var Supplier $locked */
            $locked = Supplier::withTrashed()->lockForUpdate()->findOrFail($supplier->id);
            $cents = Money::toCents($amount);
            $balance = SupplierBalances::balanceCents($locked);

            if ($cents <= 0) {
                throw ValidationException::withMessages(['amount' => __('supplier_orders.errors.amount_required')]);
            }

            if ($method === SupplierPaymentMethod::Other && blank($methodNote)) {
                throw ValidationException::withMessages(['method_note' => __('supplier_orders.errors.method_note_required')]);
            }

            if (! $isAdvance && $cents > $balance) {
                throw ValidationException::withMessages(['amount' => $balance > 0
                    ? __('supplier_orders.errors.more_than_balance', ['amount' => PrintFormat::money(Money::fromCents($balance))])
                    : __('supplier_orders.errors.nothing_owed')]);
            }

            return $locked->supplierPayments()->create([
                'amount' => Money::fromCents($cents),
                'method' => $method,
                'method_note' => $method === SupplierPaymentMethod::Other ? $methodNote : null,
                'paid_on' => $paidOn,
                'note' => $note,
                'is_advance' => $isAdvance,
                'paid_by' => $actor->id,
            ]);
        });
    }
}
