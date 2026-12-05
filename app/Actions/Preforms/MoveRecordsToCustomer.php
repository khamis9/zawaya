<?php

namespace App\Actions\Preforms;

use App\Models\Customer;
use App\Models\Preform;
use App\Models\ShowroomDisplayItem;
use App\Models\StockItem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * When a preform changes customer, everything recorded for it follows: its
 * payments, the supplier orders and maintenance requests that name it, and the
 * showroom items sold on it (voided, deleted and archived ones too). Each
 * record logs its own change, and the move is logged on the preform and on
 * both customers.
 *
 * Runs inside SavePreform's transaction with the preform row locked. A preform
 * with a transfer can't change customer (Preform::hasTransfers()): the other
 * half belongs to a preform that stays. Nor can one that shared a pay on
 * account with others (Preform::sharesAccountPayment()).
 */
class MoveRecordsToCustomer
{
    public static function handle(Preform $preform, Customer $from, Customer $to): void
    {
        self::reassign($preform->payments()->lockForUpdate()->get(), 'customer_id', $to);
        // Locked as they are read: one moved to another preform meanwhile is
        // read again and left alone.
        self::reassign($preform->supplierOrders()->withTrashed()->lockForUpdate()->get(), 'customer_id', $to);
        self::reassign($preform->maintenanceRequests()->withTrashed()->lockForUpdate()->get(), 'customer_id', $to);
        self::reassign(StockItem::withTrashed()->where('preform_id', $preform->id)->lockForUpdate()->get(), 'customer_id', $to);
        self::reassign(
            ShowroomDisplayItem::withTrashed()->where('sold_preform_id', $preform->id)->lockForUpdate()->get(),
            'sold_customer_id',
            $to,
        );

        activity('preforms')
            ->performedOn($preform)
            ->event('customer_changed')
            ->withProperties(['from' => $from->name, 'to' => $to->name])
            ->log('customer_changed');

        activity('customers')
            ->performedOn($from)
            ->event('preform_moved_out')
            ->withProperties(['preform' => $preform->displayNumber(), 'to' => $to->name])
            ->log('preform_moved_out');

        activity('customers')
            ->performedOn($to)
            ->event('preform_moved_in')
            ->withProperties(['preform' => $preform->displayNumber(), 'from' => $from->name])
            ->log('preform_moved_in');
    }

    /**
     * @param  Collection<int, covariant Model>  $records
     */
    private static function reassign(Collection $records, string $column, Customer $to): void
    {
        foreach ($records as $record) {
            $record->forceFill([$column => $to->id])->save();
        }
    }
}
