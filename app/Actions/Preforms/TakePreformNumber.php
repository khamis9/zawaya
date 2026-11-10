<?php

namespace App\Actions\Preforms;

use App\Actions\TakeDocumentNumber;

/**
 * The next preform number, from 1. Run it inside the transaction that saves
 * the preform: the single statement holds the counter row until commit, so
 * concurrent saves queue up, and a rollback gives the number back.
 */
class TakePreformNumber
{
    public static function handle(): int
    {
        return TakeDocumentNumber::handle('preforms');
    }
}
