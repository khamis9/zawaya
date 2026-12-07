<?php

namespace App\Actions\CashBox;

use App\Enums\CashBoxEntryType;
use App\Enums\PaymentMethod;
use App\Models\CashBoxClosing;
use App\Models\User;
use App\Support\CashBox;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Close a day: the counted cash is compared with what the derived ledger says
 * should be there at the end of that day. A difference is only recorded as an
 * adjustment when the person asks, dated that day.
 */
class CloseCashDay
{
    public static function handle(string $date, string $countedCash, ?string $note, bool $recordDifference, User $actor): CashBoxClosing
    {
        return DB::transaction(function () use ($date, $countedCash, $note, $recordDifference, $actor): CashBoxClosing {
            DB::selectOne("SELECT pg_advisory_xact_lock(hashtext('cash_box_closing'))");

            if ($date > now()->toDateString()) {
                throw ValidationException::withMessages(['date' => __('zod.date_future')]);
            }

            if (CashBoxClosing::query()->whereDate('closing_date', $date)->exists()) {
                throw ValidationException::withMessages(['date' => __('cash_box.closing.errors.already_closed')]);
            }

            $balances = CashBox::balances($date);
            $counted = Money::toCents($countedCash);
            $expected = Money::toCents($balances['cash']);
            $difference = $counted - $expected;

            $closing = CashBoxClosing::query()->create([
                'closing_date' => $date,
                'counted_cash' => Money::fromCents($counted),
                'expected_cash' => Money::fromCents($expected),
                'difference' => Money::fromCents($difference),
                'whish_balance' => $balances['whish'],
                'note' => $note,
                'closed_by' => $actor->id,
            ]);

            if ($recordDifference && $difference !== 0) {
                RecordCashEntry::handle([
                    'type' => CashBoxEntryType::Adjustment,
                    'method' => PaymentMethod::Cash,
                    'amount' => Money::fromCents(abs($difference)),
                    'date' => $date,
                    'direction' => $difference > 0 ? 'in' : 'out',
                    'note' => filled($note) ? $note : __('cash_box.closing.adjustment_note', ['date' => $date]),
                ], $actor);
            }

            return $closing;
        });
    }
}
