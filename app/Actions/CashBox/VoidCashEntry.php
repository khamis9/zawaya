<?php

namespace App\Actions\CashBox;

use App\Enums\CashBoxEntryType;
use App\Models\CashBoxEntry;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Correct a mistake by voiding an entry: it stays on record, struck through,
 * and stops counting. An advance with live returns can't be voided until they
 * are (otherwise the returns would point at nothing).
 */
class VoidCashEntry
{
    public static function handle(CashBoxEntry $entry, string $reason, User $actor): void
    {
        DB::transaction(function () use ($entry, $reason, $actor): void {
            /** @var CashBoxEntry $locked */
            $locked = CashBoxEntry::query()->lockForUpdate()->findOrFail($entry->id);

            if ($locked->isVoided()) {
                throw ValidationException::withMessages(['reason' => __('cash_box.errors.already_voided')]);
            }

            if ($locked->type === CashBoxEntryType::Advance && $locked->returns()->whereNull('voided_at')->exists()) {
                throw ValidationException::withMessages(['reason' => __('cash_box.errors.advance_has_returns')]);
            }

            $locked->forceFill([
                'voided_at' => now(),
                'voided_by' => $actor->id,
                'void_reason' => $reason,
            ])->saveQuietly();

            activity('cash_box')
                ->performedOn($locked)
                ->event('voided')
                ->withProperties(['note' => $reason])
                ->log('voided');
        });
    }
}
