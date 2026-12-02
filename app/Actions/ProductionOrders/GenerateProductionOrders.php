<?php

namespace App\Actions\ProductionOrders;

use App\Enums\LivingRoomSize;
use App\Enums\ProductCategory;
use App\Enums\ProductionOrderType;
use App\Enums\SaleUnit;
use App\Models\FurnitureModelPiece;
use App\Models\Preform;
use App\Models\PreformLine;
use App\Models\PreformLinePiece;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Make one draft production order per preform line, prefilled from the line
 * (its photos copied onto the order), skipping lines that already have one.
 */
class GenerateProductionOrders
{
    /**
     * @return int how many orders were created
     */
    public static function handle(Preform $preform, ?int $actorId): int
    {
        return DB::transaction(function () use ($preform, $actorId): int {
            // A double tap must not create the orders twice.
            Preform::query()->whereKey($preform->id)->lockForUpdate()->first();

            $lines = $preform->lines()
                ->whereDoesntHave('productionOrders', fn ($orders) => $orders->whereNull('cancelled_at'))
                ->with(['pieces', 'furnitureModel.pieces', 'media'])
                ->get();

            foreach ($lines as $line) {
                $type = self::typeFor($line->category);

                $order = SaveProductionOrder::handle(
                    null,
                    $preform,
                    [
                        'preform_line_id' => $line->id,
                        'type' => $type,
                        'model_name' => $line->item_name,
                        'color' => $line->color,
                        'details' => $line->notes,
                    ],
                    self::itemsFor($line, $type),
                    [],
                    [],
                    $actorId,
                );

                CopyLinePhotos::handle($order, $line->getMedia('images'));
            }

            return $lines->count();
        });
    }

    public static function typeFor(?ProductCategory $category): ProductionOrderType
    {
        return match ($category) {
            ProductCategory::LivingRooms => ProductionOrderType::LivingRoom,
            ProductCategory::Bedrooms => ProductionOrderType::Bedroom,
            default => ProductionOrderType::Generic,
        };
    }

    /**
     * @return list<array{id: null, attributes: array<string, mixed>, images: array{}, remove_images: array{}}>
     */
    private static function itemsFor(PreformLine $line, ProductionOrderType $type): array
    {
        $pieces = self::piecesOf($line);

        if ($type === ProductionOrderType::LivingRoom) {
            // A row per size, then the pieces without a size (chairs and the
            // like) as lines of their own.
            $rows = collect(LivingRoomSize::cases())
                ->map(fn (LivingRoomSize $size): array => [
                    'size_type' => $size,
                    'name' => null,
                    'quantity' => $pieces->where('size_type', $size)->sum('quantity'),
                ])
                ->filter(fn (array $row): bool => $row['quantity'] > 0)
                ->concat($pieces->whereNull('size_type'));

            // An "other" item in the living-room category has no pieces: one named row.
            if ($pieces->isEmpty()) {
                $rows = collect([['name' => $line->item_name, 'size_type' => null, 'quantity' => $line->quantity]]);
            }
        } else {
            $rows = $pieces->isEmpty()
                ? collect([['name' => $line->item_name, 'size_type' => null, 'quantity' => $line->quantity]])
                : $pieces->map(fn (array $piece): array => [...$piece, 'size_type' => null]);
        }

        return array_values($rows
            ->map(fn (array $row): array => ['id' => null, 'attributes' => $row, 'images' => [], 'remove_images' => []])
            ->all());
    }

    /**
     * What the line includes: its chosen pieces, or the model's pieces for a full set.
     *
     * @return Collection<int, array{name: string, size_type: LivingRoomSize|null, quantity: int}>
     */
    private static function piecesOf(PreformLine $line): Collection
    {
        if ($line->sale_unit === SaleUnit::Pieces) {
            return $line->pieces->toBase()->map(fn (PreformLinePiece $piece): array => [
                'name' => $piece->piece_name,
                'size_type' => $piece->size_type,
                'quantity' => $piece->quantity,
            ]);
        }

        return ($line->furnitureModel->pieces ?? collect())->toBase()->map(fn (FurnitureModelPiece $piece): array => [
            'name' => $piece->name,
            'size_type' => $piece->size_type,
            'quantity' => $line->quantity,
        ]);
    }
}
