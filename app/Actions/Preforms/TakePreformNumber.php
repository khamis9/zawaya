<?php

namespace App\Actions\Preforms;

use Illuminate\Support\Facades\DB;

/**
 * The next preform number, from 1. Run it inside the transaction that saves
 * the preform: the single statement holds the counter row until commit, so
 * concurrent saves queue up, and a rollback gives the number back.
 */
class TakePreformNumber
{
    public static function handle(): int
    {
        $row = DB::selectOne(
            'INSERT INTO document_counters (key, last_number) VALUES (?, 1)
             ON CONFLICT (key) DO UPDATE SET last_number = document_counters.last_number + 1
             RETURNING last_number',
            ['preforms'],
        );

        return (int) $row->last_number;
    }
}
