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
     * @return array{quantity: int, sale_unit: string|null, pieces: array<string, int>, photos: list<int>}
     */
    public static function of(PreformLine $line): array
    {
        $pieces = [];

        foreach ($line->pieces()->get() as $piece) {
            /** @var PreformLinePiece $piece */
            $pieces[$piece->piece_name] = ($pieces[$piece->piece_name] ?? 0) + $piece->quantity;
        }

        ksort($pieces);

        // Read fresh: photos may have been added or removed during this save.
        $photos = array_values(array_map(intval(...), $line->media()
            ->where('collection_name', 'images')
            ->orderBy('id')
            ->pluck('id')
            ->all()));

        return ['quantity' => $line->quantity, 'sale_unit' => $line->sale_unit?->value, 'pieces' => $pieces, 'photos' => $photos];
    }

    /**
     * Whether two scopes describe the same thing (stored scopes come back from
     * JSON; ones stored before photos counted have no `photos`). A draft order
     * gets the line's photos copied, so its check can leave them out.
     *
     * @param  array<string, mixed>  $a
     * @param  array<string, mixed>  $b
     */
    public static function same(array $a, array $b, bool $ignorePhotos = false): bool
    {
        return json_encode(self::normalized($a, $ignorePhotos)) === json_encode(self::normalized($b, $ignorePhotos));
    }

    /**
     * @param  array<string, mixed>  $scope
     * @return array<string, mixed>
     */
    private static function normalized(array $scope, bool $ignorePhotos): array
    {
        $photos = array_map('intval', (array) ($scope['photos'] ?? []));
        sort($photos);

        return [
            'quantity' => (int) ($scope['quantity'] ?? 0),
            'sale_unit' => $scope['sale_unit'] ?? null,
            'pieces' => (array) ($scope['pieces'] ?? []),
            'photos' => $ignorePhotos ? [] : $photos,
        ];
    }

    /**
     * What changed between two scopes, for the review banner. Kinds:
     * quantity, sale_unit, piece_added, piece_removed, piece_quantity,
     * photos_added and photos_removed (counts; left out for a draft order,
     * which gets the line's photos copied).
     *
     * @param  array<string, mixed>|null  $old
     * @param  array<string, mixed>  $new
     * @return list<array{kind: string, name?: string, old?: int|string|null, new?: int|string|null}>
     */
    public static function diff(?array $old, array $new, bool $ignorePhotos = false): array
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

        if ($ignorePhotos) {
            return $changes;
        }

        $photosBefore = array_map('intval', (array) ($old['photos'] ?? []));
        $photosAfter = array_map('intval', (array) ($new['photos'] ?? []));
        $added = count(array_diff($photosAfter, $photosBefore));
        $removed = count(array_diff($photosBefore, $photosAfter));

        if ($added > 0) {
            $changes[] = ['kind' => 'photos_added', 'new' => $added];
        }

        if ($removed > 0) {
            $changes[] = ['kind' => 'photos_removed', 'old' => $removed];
        }

        return $changes;
    }
}
