<?php

namespace App\Actions;

use App\Models\SystemSetting;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Administration › Settings › Document numbering: raise the next number of a
 * series (to carry on from the paper books, say). It only ever goes up, and
 * never onto a number already used.
 *
 * The counter row is locked from the check to the write. TakeDocumentNumber
 * holds the same row while a document is saved, so the two run one after the
 * other and no number is handed out twice.
 */
class RaiseDocumentNumber
{
    public const int MAX = 999_999_999;

    /**
     * Each series (its counter key), and the table and column its numbers
     * live in.
     *
     * @var array<string, array{0: string, 1: string}>
     */
    public const array SERIES = [
        'preforms' => ['preforms', 'number'],
        'receipts' => ['payments', 'receipt_number'],
    ];

    /**
     * The number the next document of a series gets.
     */
    public static function next(string $series): int
    {
        return (int) DB::table('document_counters')->where('key', $series)->value('last_number') + 1;
    }

    public static function handle(string $series, int $next): void
    {
        [$table, $column] = self::SERIES[$series];

        DB::transaction(function () use ($series, $next, $table, $column): void {
            // A series nothing was numbered in yet has no row to lock.
            DB::table('document_counters')->insertOrIgnore(['key' => $series, 'last_number' => 0]);

            $current = (int) DB::table('document_counters')->where('key', $series)->lockForUpdate()->value('last_number') + 1;

            if ($next <= $current) {
                throw ValidationException::withMessages(['next' => __('system_settings.errors.number_not_higher', ['number' => $current])]);
            }

            $highest = (int) DB::table($table)->max($column);

            if ($next <= $highest) {
                throw ValidationException::withMessages(['next' => __('system_settings.errors.number_used', ['number' => $highest])]);
            }

            DB::table('document_counters')->where('key', $series)->update(['last_number' => $next - 1]);

            $field = $series === 'preforms' ? 'next_preform_number' : 'next_receipt_number';

            activity('settings')
                ->performedOn(SystemSetting::current())
                ->event('updated')
                ->withChanges(['attributes' => [$field => $next], 'old' => [$field => $current]])
                ->log('updated');
        });
    }
}
