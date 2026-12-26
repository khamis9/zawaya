<?php

namespace App\Support;

use App\Models\PreformLine;
use App\Models\PreformLinePiece;

/**
 * What a production order is made from on its preform line: the model, its
 * name and layout, colour, details and notes, how many, how it is sold, which
 * pieces and which photos. A change to any of these means the order no longer
 * matches the preform. Prices never count.
 */
class LineScope
{
    /** Kept since orders follow their line; missing from flags stored before that. */
    private const array NEWER_KEYS = ['model', 'name', 'layout', 'color', 'details', 'remarks', 'piece_ids'];

    /** What the review banner shows as "old → new". */
    private const array TEXT_KEYS = ['name', 'layout', 'color', 'details', 'remarks'];

    /**
     * @return array{quantity: int, sale_unit: string|null, pieces: array<string, int>, photos: list<int>, model: int|null, name: string, layout: string, color: string|null, details: string|null, remarks: string|null, piece_ids: list<string>}
     */
    public static function of(PreformLine $line): array
    {
        $pieces = [];
        // Two models can have pieces of the same name.
        $pieceIds = [];

        foreach ($line->pieces()->get() as $piece) {
            /** @var PreformLinePiece $piece */
            $pieces[$piece->piece_name] = ($pieces[$piece->piece_name] ?? 0) + $piece->quantity;
            $pieceIds[] = ($piece->furniture_model_piece_id ?? 0).':'.$piece->quantity;
        }

        ksort($pieces);
        sort($pieceIds);

        // Read fresh: photos may have been added or removed during this save.
        $photos = array_values(array_map(intval(...), $line->media()
            ->where('collection_name', 'images')
            ->orderBy('id')
            ->pluck('id')
            ->all()));

        return [
            'quantity' => $line->quantity,
            'sale_unit' => $line->sale_unit?->value,
            'pieces' => $pieces,
            'photos' => $photos,
            'model' => $line->furniture_model_id,
            'name' => $line->item_name,
            'layout' => app(CatalogLists::class)->layoutFor($line->category)->value,
            'color' => $line->color,
            'details' => $line->notes,
            'remarks' => $line->remarks,
            'piece_ids' => $pieceIds,
        ];
    }

    /**
     * Whether two scopes describe the same thing (stored scopes come back from
     * JSON; ones stored before photos counted have no `photos`, and what an
     * older one never recorded isn't compared).
     *
     * @param  array<string, mixed>  $a
     * @param  array<string, mixed>  $b
     */
    public static function same(array $a, array $b): bool
    {
        foreach (self::NEWER_KEYS as $key) {
            if (array_key_exists($key, $a) && array_key_exists($key, $b) && $a[$key] !== $b[$key]) {
                return false;
            }
        }

        return json_encode(self::normalized($a)) === json_encode(self::normalized($b));
    }

    /**
     * @param  array<string, mixed>  $scope
     * @return array<string, mixed>
     */
    private static function normalized(array $scope): array
    {
        $photos = array_map('intval', (array) ($scope['photos'] ?? []));
        sort($photos);

        return [
            'quantity' => (int) ($scope['quantity'] ?? 0),
            'sale_unit' => $scope['sale_unit'] ?? null,
            'pieces' => (array) ($scope['pieces'] ?? []),
            'photos' => $photos,
        ];
    }

    /**
     * What changed between two scopes, for the review banner. Kinds:
     * name, layout, color, details, remarks, quantity, sale_unit, piece_added,
     * piece_removed, piece_quantity, photos_added and photos_removed (counts).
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

        foreach (self::TEXT_KEYS as $key) {
            if (array_key_exists($key, $old) && array_key_exists($key, $new) && $old[$key] !== $new[$key]) {
                $changes[] = ['kind' => $key, 'old' => $old[$key], 'new' => $new[$key]];
            }
        }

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
