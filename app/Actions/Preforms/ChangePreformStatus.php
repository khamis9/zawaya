<?php

namespace App\Actions\Preforms;

use App\Enums\PreformStatus;
use App\Models\Preform;

/**
 * Move a preform between active, pending and archived (delivered), logging
 * who, when and an optional note. Cancelling has its own action.
 */
class ChangePreformStatus
{
    public static function handle(Preform $preform, PreformStatus $target, ?string $note): void
    {
        $previous = $preform->status;

        $preform->status = $target;
        $preform->save();

        activity('preforms')
            ->performedOn($preform)
            ->event('status_changed')
            ->withChanges([
                'attributes' => ['preform_status' => $target->value],
                'old' => ['preform_status' => $previous->value],
            ])
            ->withProperties(['note' => $note])
            ->log('status_changed');
    }
}
