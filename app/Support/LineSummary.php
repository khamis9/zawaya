<?php

namespace App\Support;

use App\Enums\SaleUnit;
use App\Models\PreformLine;
use App\Models\PreformLinePiece;

/**
 * A preform line in a few words: what is being sold, as a full set or as
 * pieces, and in which colour. Shared by the showroom orders log, the delivery
 * schedule and their printed sheets, so they all describe a line the same way.
 */
class LineSummary
{
    /**
     * @return array{name: string, kind: 'set'|'pieces'|'custom', quantity: int, pieces: list<array{name: string, quantity: int}>, color: string|null}
     */
    public static function of(PreformLine $line): array
    {
        $kind = match (true) {
            $line->isCustom() => 'custom',
            $line->sale_unit === SaleUnit::Pieces => 'pieces',
            default => 'set',
        };

        return [
            'name' => $line->item_name,
            'kind' => $kind,
            'quantity' => $line->quantity,
            'pieces' => $kind === 'pieces'
                ? array_values($line->pieces->map(fn (PreformLinePiece $piece): array => [
                    'name' => $piece->piece_name,
                    'quantity' => $piece->quantity,
                ])->all())
                : [],
            'color' => filled($line->color) ? $line->color : null,
        ];
    }

    /**
     * Every line of a preform.
     *
     * @param  iterable<PreformLine>  $lines
     * @return list<array{name: string, kind: 'set'|'pieces'|'custom', quantity: int, pieces: list<array{name: string, quantity: int}>, color: string|null}>
     */
    public static function all(iterable $lines): array
    {
        $summaries = [];

        foreach ($lines as $line) {
            $summaries[] = self::of($line);
        }

        return $summaries;
    }
}
