<?php

namespace App\Actions\CashBox;

use App\Models\CashBoxClosing;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Reopen a closed day by deleting its closing. Administrators only (the route
 * says so); the closing's figures stay in the activity log.
 */
class ReopenCashDay
{
    public static function handle(CashBoxClosing $closing, User $actor): void
    {
        DB::transaction(function () use ($closing, $actor): void {
            activity('cash_box')
                ->causedBy($actor)
                ->performedOn($closing)
                ->event('reopened')
                ->withProperties(['attributes' => $closing->only(['closing_date', 'counted_cash', 'expected_cash', 'difference', 'whish_balance', 'note'])])
                ->log('reopened');

            $closing->delete();
        });
    }
}
