<?php

namespace App\Actions\Deliveries;

use App\Models\Preform;

/**
 * The note the delivery team sees on a delivery ("call before arriving",
 * "no lift"). It is logged with the preform's other changes.
 */
class SaveDeliveryNote
{
    public static function handle(Preform $preform, ?string $note): void
    {
        $preform->delivery_note = filled($note) ? trim((string) $note) : null;
        $preform->save();
    }
}
