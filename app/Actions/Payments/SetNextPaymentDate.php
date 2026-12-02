<?php

namespace App\Actions\Payments;

use App\Models\Preform;
use Illuminate\Support\Facades\DB;

/**
 * Set or clear the date a customer promised the next payment on a preform.
 * The preform is locked and re-read, like every other write on it; the change
 * is logged by the model.
 */
class SetNextPaymentDate
{
    public static function handle(Preform $preform, ?string $date): Preform
    {
        return DB::transaction(function () use ($preform, $date): Preform {
            $locked = RecordPayment::lock($preform);
            $locked->update(['next_payment_on' => $date]);

            return $locked;
        });
    }
}
