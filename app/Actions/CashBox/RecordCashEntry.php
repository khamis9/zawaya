<?php

namespace App\Actions\CashBox;

use App\Enums\CashBoxEntryType;
use App\Enums\PaymentMethod;
use App\Models\CashBoxEntry;
use App\Models\User;
use App\Support\Money;
use App\Support\PrintFormat;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Add a manual line to the cash box. Rules that depend on other rows (one
 * opening balance, never returning more of an advance than is open) are
 * checked here under a lock, not in the form.
 */
class RecordCashEntry
{
    /**
     * @param  array{type: CashBoxEntryType, method: PaymentMethod, amount: string, date: string, direction?: string|null, category?: string|null, employee_id?: int|null, advance_id?: int|null, paid_to?: string|null, note?: string|null}  $data
     */
    public static function handle(array $data, User $actor): CashBoxEntry
    {
        return DB::transaction(function () use ($data, $actor): CashBoxEntry {
            $type = $data['type'];
            $cents = Money::toCents($data['amount']);

            if ($cents <= 0) {
                throw ValidationException::withMessages(['amount' => __('cash_box.errors.amount_required')]);
            }

            if ($data['date'] > now()->toDateString()) {
                throw ValidationException::withMessages(['date' => __('zod.date_future')]);
            }

            $direction = $type->direction() ?? ($data['direction'] ?? null);

            if (! in_array($direction, ['in', 'out'], true)) {
                throw ValidationException::withMessages(['direction' => __('cash_box.errors.direction_required')]);
            }

            if ($type === CashBoxEntryType::Adjustment && blank($data['note'] ?? null)) {
                throw ValidationException::withMessages(['note' => __('cash_box.errors.note_required')]);
            }

            if ($type === CashBoxEntryType::Expense && blank($data['category'] ?? null)) {
                throw ValidationException::withMessages(['category' => __('cash_box.errors.category_required')]);
            }

            if ($type->needsEmployee() && blank($data['employee_id'] ?? null)) {
                throw ValidationException::withMessages(['employee_id' => __('cash_box.errors.employee_required')]);
            }

            if ($type === CashBoxEntryType::OpeningBalance) {
                // One at a time: whoever holds the counter row decides.
                DB::selectOne("SELECT pg_advisory_xact_lock(hashtext('cash_box_opening'))");

                if (CashBoxEntry::query()->counted()->where('type', CashBoxEntryType::OpeningBalance->value)->exists()) {
                    throw ValidationException::withMessages(['type' => __('cash_box.errors.opening_exists')]);
                }
            }

            $advanceId = null;

            if ($type === CashBoxEntryType::AdvanceReturn) {
                $advanceId = self::checkReturn((int) ($data['advance_id'] ?? 0), (int) ($data['employee_id'] ?? 0), $cents);
            }

            return CashBoxEntry::query()->create([
                'type' => $type,
                'direction' => $direction,
                'method' => $data['method'],
                'amount' => Money::fromCents($cents),
                'entry_date' => $data['date'],
                'category' => $type === CashBoxEntryType::Expense ? $data['category'] : null,
                'employee_id' => $type->needsEmployee() ? ($data['employee_id'] ?? null) : null,
                'advance_id' => $advanceId,
                'paid_to' => $type === CashBoxEntryType::Expense ? ($data['paid_to'] ?? null) : null,
                'note' => $data['note'] ?? null,
                'created_by' => $actor->id,
            ]);
        });
    }

    /**
     * The advance must be that employee's, live, and have enough still open.
     */
    private static function checkReturn(int $advanceId, int $employeeId, int $cents): int
    {
        /** @var CashBoxEntry|null $advance */
        $advance = CashBoxEntry::query()->lockForUpdate()->find($advanceId);

        if ($advance === null || $advance->type !== CashBoxEntryType::Advance || $advance->isVoided() || $advance->employee_id !== $employeeId) {
            throw ValidationException::withMessages(['advance_id' => __('cash_box.errors.advance_invalid')]);
        }

        $open = $advance->openCents();

        if ($cents > $open) {
            throw ValidationException::withMessages(['amount' => __('cash_box.errors.more_than_open', ['amount' => PrintFormat::money(Money::fromCents(max($open, 0)))])]);
        }

        return $advance->id;
    }
}
