<?php

namespace App\Support;

use App\Models\PreformLine;
use App\Models\PreformLinePiece;

/**
 * What a production order is made from on its preform line: how many, how it
 * is sold and which pieces. A change to any of these means the order may no
 * longer match the preform.
 */
class LineScope
{
    /**
     * @return array{quantity: int, sale_unit: string|null, pieces: array<string, int>}
     */
    public static function of(PreformLine $line): array
    {
        $pieces = [];

        foreach ($line->pieces()->get() as $piece) {
            /** @var PreformLinePiece $piece */
            $pieces[$piece->piece_name] = ($pieces[$piece->piece_name] ?? 0) + $piece->quantity;
        }

        ksort($pieces);

        return ['quantity' => $line->quantity, 'sale_unit' => $line->sale_unit?->value, 'pieces' => $pieces];
    }

    /**
     * Whether two scopes describe the same thing (stored scopes come back from JSON).
     *
     * @param  array<string, mixed>  $a
     * @param  array<string, mixed>  $b
     */
    public static function same(array $a, array $b): bool
    {
        return json_encode($a) === json_encode($b);
    }

    /**
     * What changed between two scopes, for the review banner. Kinds:
     * quantity, sale_unit, piece_added, piece_removed, piece_quantity.
     *
     * @param  array<string, mixed>|null  $old
     * @param  array<string, mixed>  $new
     * @return list<array{kind: string, name?: string, old?: int|string|null, new?: int|string|null}>
     */
    public static function diff(?array $old, array $new): array
    {
        if ($old === null) {
            return [];
        }

        $changes = [];

        if ((int) $old['quantity'] !== (int) $new['quantity']) {
            $changes[] = ['kind' => 'quantity', 'old' => (int) $old['quantity'], 'new' => (int) $new['quantity']];
        }

        if (($old['sale_unit'] ?? null) !== ($new['sale_unit'] ?? null)) {
            $changes[] = ['kind' => 'sale_unit', 'old' => $old['sale_unit'] ?? null, 'new' => $new['sale_unit'] ?? null];
        }

        $before = array_map('intval', (array) ($old['pieces'] ?? []));
        $after = array_map('intval', (array) ($new['pieces'] ?? []));

        foreach ($after as $name => $quantity) {
            if (! array_key_exists($name, $before)) {
                $changes[] = ['kind' => 'piece_added', 'name' => (string) $name, 'new' => $quantity];
            } elseif ($before[$name] !== $quantity) {
                $changes[] = ['kind' => 'piece_quantity', 'name' => (string) $name, 'old' => $before[$name], 'new' => $quantity];
            }
        }

        foreach ($before as $name => $quantity) {
            if (! array_key_exists($name, $after)) {
                $changes[] = ['kind' => 'piece_removed', 'name' => (string) $name, 'old' => $quantity];
            }
        }

        return $changes;
    }
}
