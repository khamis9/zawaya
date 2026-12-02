<?php

namespace App\Actions\Payments;

use App\Actions\Preforms\ChangePreformStatus;
use App\Actions\Warehouse\ChangeWarehouseState;
use App\Enums\PaymentMethod;
use App\Enums\PermissionName;
use App\Enums\PreformStatus;
use App\Models\Preform;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Mark a preform delivered (archived), recording in the same step what was
 * collected at the door. Either both happen or neither does.
 */
class DeliverPreform
{
    public static function handle(Preform $preform, ?string $note, ?string $collected, ?PaymentMethod $method, User $actor): void
    {
        if ($collected !== null) {
            abort_unless($actor->can(PermissionName::CustomerAccountsCreate->value), 403);

            if ($method === null) {
                throw ValidationException::withMessages(['collected_method' => __('preforms.errors.payment_method_required')]);
            }
        }

        DB::transaction(function () use ($preform, $note, $collected, $method, $actor): void {
            if ($collected !== null) {
                RecordPayment::handle($preform, $collected, $method, today()->toDateString(), __('payments.collected_on_delivery'), $actor, field: 'collected_amount');
            }

            // Everything in the warehouse goes to the customer today, the same
            // day the collected payment above is dated.
            ChangeWarehouseState::deliverArrived($preform, today()->toDateString(), $actor);

            ChangePreformStatus::handle($preform, PreformStatus::Archived, $note);
        });
    }
}
