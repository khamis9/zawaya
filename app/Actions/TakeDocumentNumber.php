<?php

namespace App\Actions;

use Illuminate\Support\Facades\DB;

/**
 * The next number of a document series (preforms, receipts…), from 1. Run it
 * inside the transaction that saves the document: the single statement holds
 * the counter row until commit, so concurrent saves queue up, and a rollback
 * gives the number back.
 */
class TakeDocumentNumber
{
    public static function handle(string $key): int
    {
        $row = DB::selectOne(
            'INSERT INTO document_counters (key, last_number) VALUES (?, 1)
             ON CONFLICT (key) DO UPDATE SET last_number = document_counters.last_number + 1
             RETURNING last_number',
            [$key],
        );

        return (int) $row->last_number;
    }
}
