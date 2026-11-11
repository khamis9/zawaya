<?php

namespace App\Support;

use App\Enums\SupplierOrderStatus;
use App\Models\Supplier;
use App\Models\SupplierOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * What we owe each supplier, in SQL, for the suppliers list, the dashboard and
 * the payment limit. The rules match SupplierLedger (PHP) so every screen shows
 * the same figure (the "one calculation" of customer accounts, for suppliers):
 *
 * - owed: totals of the supplier's orders that aren't cancelled or deleted,
 *   counted from the order date (receiving the goods changes nothing);
 * - paid: payments that aren't voided;
 * - balance: owed − paid. Below 0 means we paid ahead (an advance).
 */
class SupplierBalances
{
    /** The balance as an SQL expression over the joined figures. */
    public const string BALANCE = '(COALESCE(supplier_owed.owed, 0) - COALESCE(supplier_paid.paid, 0))';

    /**
     * Join the figures onto a suppliers query: adds `owed_total`, `paid_total`,
     * `balance_total` and `last_payment_on`. Suppliers without orders count 0.
     *
     * @param  Builder<Supplier>  $query
     * @return Builder<Supplier>
     */
    public static function apply(Builder $query): Builder
    {
        return $query
            ->leftJoinSub(self::orderTotals(), 'supplier_owed', 'supplier_owed.supplier_id', '=', 'suppliers.id')
            ->leftJoinSub(self::paymentTotals(), 'supplier_paid', 'supplier_paid.supplier_id', '=', 'suppliers.id')
            ->select('suppliers.*')
            ->selectRaw('COALESCE(supplier_owed.owed, 0) AS owed_total')
            ->selectRaw('COALESCE(supplier_paid.paid, 0) AS paid_total')
            ->selectRaw(self::BALANCE.' AS balance_total')
            ->selectRaw('supplier_paid.last_payment_on AS last_payment_on');
    }

    /**
     * One supplier's balance in cents, read fresh (used under a lock for the
     * payment limit).
     */
    public static function balanceCents(Supplier $supplier): int
    {
        $owed = SupplierOrder::query()
            ->where('supplier_id', $supplier->id)
            ->counted()
            ->sum('total');

        $paid = DB::table('supplier_payments')
            ->where('supplier_id', $supplier->id)
            ->whereNull('voided_at')
            ->sum('amount');

        return Money::toCents((string) $owed) - Money::toCents((string) $paid);
    }

    /**
     * Everything we owe suppliers: the sum of balances above 0.
     */
    public static function outstandingCents(): int
    {
        $sum = DB::query()->fromSub(self::apply(Supplier::withTrashed())->toBase(), 'balances')
            ->where('balance_total', '>', 0)
            ->sum('balance_total');

        return Money::toCents((string) $sum);
    }

    /**
     * Orders placed and not yet received (cancelled and deleted ones left out).
     */
    public static function awaitingReceiptCount(): int
    {
        return SupplierOrder::query()->where('status', SupplierOrderStatus::Ordered)->count();
    }

    private static function orderTotals(): QueryBuilder
    {
        return DB::table('supplier_orders')
            ->whereNull('deleted_at')
            ->where('status', '!=', SupplierOrderStatus::Cancelled->value)
            ->groupBy('supplier_id')
            ->select('supplier_id')
            ->selectRaw('SUM(total) AS owed');
    }

    private static function paymentTotals(): QueryBuilder
    {
        return DB::table('supplier_payments')
            ->whereNull('voided_at')
            ->groupBy('supplier_id')
            ->select('supplier_id')
            ->selectRaw('SUM(amount) AS paid')
            ->selectRaw('MAX(paid_on) AS last_payment_on');
    }
}
