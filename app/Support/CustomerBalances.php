<?php

namespace App\Support;

use App\Enums\PaymentKind;
use App\Enums\PreformStatus;
use App\Models\Customer;
use App\Models\Preform;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Customer account figures in SQL, for the accounts list, its summary cards
 * and the dashboard. The rules match Preform::paidCents()/owedCents() and the
 * ledger (CustomerLedger), so every screen shows the same remaining:
 *
 * - ordered: totals of the customer's preforms that aren't cancelled;
 * - paid: net of every counted payment (refunds and transfers out subtract,
 *   voided payments don't count), on all of the customer's preforms;
 * - next payment: the earliest `next_payment_on` among preforms that still owe;
 * - remaining: ordered − paid. Money still held on a cancelled preform is part
 *   of paid until it is refunded (remaining goes up) or moved (no change).
 *
 * Deleted preforms (hidden as entered by mistake) never count; they can't
 * have payments.
 */
class CustomerBalances
{
    /** The remaining as an SQL expression over the joined figures. */
    public const string REMAINING = '(account_preforms.ordered - COALESCE(account_payments.paid, 0))';

    /**
     * Customers with at least one preform, with `ordered_total`, `paid_total`,
     * `remaining_total`, `held_total` and `last_payment_on`. Archived
     * customers are included: what they owe is still owed.
     *
     * @return Builder<Customer>
     */
    public static function query(): Builder
    {
        return Customer::withTrashed()
            ->joinSub(self::preformTotals(), 'account_preforms', 'account_preforms.customer_id', '=', 'customers.id')
            ->leftJoinSub(self::paymentTotals(), 'account_payments', 'account_payments.customer_id', '=', 'customers.id')
            ->select('customers.*')
            ->selectRaw('account_preforms.ordered AS ordered_total')
            ->selectRaw('COALESCE(account_payments.paid, 0) AS paid_total')
            ->selectRaw(self::REMAINING.' AS remaining_total')
            ->selectRaw('COALESCE(account_payments.held, 0) AS held_total')
            ->selectRaw('account_payments.last_payment_on AS last_payment_on')
            ->selectRaw('account_preforms.next_payment_on AS next_payment_on');
    }

    /**
     * Everything customers still owe: the sum of remaining balances above 0.
     */
    public static function outstandingCents(): int
    {
        $sum = DB::query()->fromSub(self::query()->toBase(), 'balances')
            ->where('remaining_total', '>', 0)
            ->sum('remaining_total');

        return Money::toCents((string) $sum);
    }

    /**
     * Money received (first payments and instalments, not voided) with a
     * payment date in the range. Refunds and transfers aren't collections.
     */
    public static function collectedCents(CarbonInterface $from, CarbonInterface $to): int
    {
        $sum = DB::table('payments')
            ->join('preforms', 'preforms.id', '=', 'payments.preform_id')
            ->whereNull('preforms.deleted_at')
            ->whereNull('payments.voided_at')
            ->whereIn('payments.kind', PaymentKind::receivedValues())
            ->whereBetween('payments.paid_on', [$from->toDateString(), $to->toDateString()])
            ->sum('payments.amount');

        return Money::toCents((string) $sum);
    }

    /**
     * @return array{outstanding: string, collected_month: string, collected_today: string}
     */
    public static function summary(): array
    {
        return [
            'outstanding' => Money::fromCents(self::outstandingCents()),
            'collected_month' => Money::fromCents(self::collectedCents(today()->startOfMonth(), today()->endOfMonth())),
            'collected_today' => Money::fromCents(self::collectedCents(today(), today())),
        ];
    }

    private static function preformTotals(): QueryBuilder
    {
        return DB::table('preforms')
            ->whereNull('deleted_at')
            ->groupBy('customer_id')
            ->select('customer_id')
            ->selectRaw('SUM(CASE WHEN status = ? THEN 0 ELSE total END) AS ordered', [PreformStatus::Cancelled->value])
            // The earliest promised payment date among the preforms that still owe.
            ->selectRaw('MIN(CASE WHEN next_payment_on IS NOT NULL AND '.Preform::OWED_SQL.' > 0 THEN next_payment_on END) AS next_payment_on');
    }

    private static function paymentTotals(): QueryBuilder
    {
        return DB::table('payments')
            ->join('preforms', 'preforms.id', '=', 'payments.preform_id')
            ->whereNull('preforms.deleted_at')
            ->whereNull('payments.voided_at')
            ->groupBy('preforms.customer_id')
            ->select('preforms.customer_id')
            ->selectRaw('SUM('.PaymentKind::SIGNED_AMOUNT_SQL.') AS paid')
            ->selectRaw('SUM(CASE WHEN preforms.status = ? THEN '.PaymentKind::SIGNED_AMOUNT_SQL.' ELSE 0 END) AS held', [PreformStatus::Cancelled->value])
            ->selectRaw('MAX(CASE WHEN '.PaymentKind::RECEIVED_SQL.' THEN payments.paid_on END) AS last_payment_on');
    }
}
