<?php

namespace App\Actions\CashBox;

use App\Actions\TakeDocumentNumber;
use App\Enums\CashBoxEntryType;
use App\Models\CashBoxEntry;
use App\Models\Payment;
use App\Models\SupplierPayment;
use Illuminate\Support\Facades\DB;

/**
 * The number printed on a payment voucher (سند صرف), taken the first time the
 * document is printed and kept after that. A returned advance prints a
 * receipt, which takes the receipts series like a customer's.
 */
class TakeVoucherNumber
{
    public static function handle(CashBoxEntry|Payment|SupplierPayment $record): int
    {
        return DB::transaction(function () use ($record): int {
            $locked = $record::query()->lockForUpdate()->findOrFail((int) $record->getKey());

            if ($locked->voucher_number === null) {
                $series = $locked instanceof CashBoxEntry && $locked->type === CashBoxEntryType::AdvanceReturn ? 'receipts' : 'voucher';
                $locked->forceFill(['voucher_number' => TakeDocumentNumber::handle($series)])->saveQuietly();
            }

            return (int) $locked->voucher_number;
        });
    }
}
