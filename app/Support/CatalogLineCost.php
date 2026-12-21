<?php

namespace App\Support;

use App\Enums\CostSource;
use App\Enums\LineSource;
use App\Enums\SaleUnit;
use App\Models\FurnitureModel;
use App\Models\FurnitureModelPiece;
use App\Models\PreformLine;
use App\Models\PreformLinePiece;

/**
 * What the factory's own cost of a catalog preform line is, from the catalog
 * as it stands now. The result is stored on the line, so later catalog
 * changes never rewrite an old preform.
 *
 * Only factory lines get one: a catalog cost is for the whole item, so on a
 * line partly bought from a supplier it would count that part twice.
 */
class CatalogLineCost
{
    /**
     * A full set costs the set cost, or without one the sum of the model's
     * pieces; a line sold by pieces costs its pieces. A piece without a cost
     * leaves the sum of the known ones, marked incomplete.
     *
     * @param  iterable<array{piece_id: int|null, quantity: int}>  $pieces  the line's pieces
     * @return array{cents: int|null, incomplete: bool}
     */
    public static function for(FurnitureModel $model, SaleUnit $unit, int $quantity, iterable $pieces = []): array
    {
        if ($unit === SaleUnit::Set && $model->set_cost_price !== null) {
            return ['cents' => Money::toCents($model->set_cost_price) * $quantity, 'incomplete' => false];
        }

        $rows = $unit === SaleUnit::Set
            ? $model->pieces->map(fn (FurnitureModelPiece $piece): array => ['piece_id' => $piece->id, 'quantity' => 1])->all()
            : $pieces;

        $cents = null;
        $incomplete = false;

        foreach ($rows as $row) {
            // A piece of another model (the line can hold several) is looked up in the catalog.
            $cost = $row['piece_id'] === null
                ? null
                : ($model->pieces->firstWhere('id', $row['piece_id']) ?? FurnitureModelPiece::query()->find($row['piece_id']))?->cost_price;

            if ($cost === null) {
                $incomplete = true;

                continue;
            }

            $cents = ($cents ?? 0) + Money::toCents($cost) * $row['quantity'];
        }

        if ($cents === null) {
            return ['cents' => null, 'incomplete' => false];
        }

        // A set's pieces are counted once each, then times the sets sold.
        return ['cents' => $unit === SaleUnit::Set ? $cents * $quantity : $cents, 'incomplete' => $incomplete];
    }

    /**
     * The catalog cost of a saved line, or nothing when it has no catalog cost
     * to take (a custom item, or not made by the factory alone).
     *
     * @return array{cost_total: string|null, cost_source: CostSource|null, cost_incomplete: bool}
     */
    public static function attributesFor(PreformLine $line, CostSource $source = CostSource::Catalog): array
    {
        $model = $line->furnitureModel;

        if ($model === null || $line->sale_unit === null || $line->source !== LineSource::Factory) {
            return self::none();
        }

        $cost = self::for($model, $line->sale_unit, $line->quantity, $line->pieces->map(fn (PreformLinePiece $piece): array => [
            'piece_id' => $piece->furniture_model_piece_id,
            'quantity' => $piece->quantity,
        ])->all());

        return self::attributes($cost, $source);
    }

    /**
     * @param  array{cents: int|null, incomplete: bool}  $cost
     * @return array{cost_total: string|null, cost_source: CostSource, cost_incomplete: bool}
     */
    public static function attributes(array $cost, CostSource $source = CostSource::Catalog): array
    {
        return [
            'cost_total' => $cost['cents'] === null ? null : Money::fromCents($cost['cents']),
            'cost_source' => $source,
            'cost_incomplete' => $cost['incomplete'],
        ];
    }

    /**
     * @return array{cost_total: null, cost_source: null, cost_incomplete: false}
     */
    public static function none(): array
    {
        return ['cost_total' => null, 'cost_source' => null, 'cost_incomplete' => false];
    }

    /**
     * Give factory-made catalog lines that predate costs today's catalog cost,
     * marked as estimated. Lines that already have a cost source are left alone.
     */
    public static function backfill(): void
    {
        PreformLine::query()
            ->whereNotNull('furniture_model_id')
            ->where('source', LineSource::Factory)
            ->whereNull('cost_source')
            ->with(['pieces', 'furnitureModel.pieces'])
            ->chunkById(200, function ($lines): void {
                foreach ($lines as $line) {
                    $line->timestamps = false;
                    $line->forceFill(self::attributesFor($line, CostSource::Estimated))->saveQuietly();
                }
            });
    }
}
