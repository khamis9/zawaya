<?php

namespace App\Actions\ProductionOrders;

use App\Actions\Media\CopyLinePhotos;
use App\Enums\LineSource;
use App\Enums\ProductionOrderType;
use App\Enums\SaleUnit;
use App\Models\FurnitureModel;
use App\Models\FurnitureModelPiece;
use App\Models\LivingRoomSize;
use App\Models\Preform;
use App\Models\PreformLine;
use App\Models\PreformLinePiece;
use App\Support\CatalogLists;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Make one draft production order per preform line, prefilled from the line
 * (its photos copied onto the order), skipping lines that already have one and
 * lines only a supplier makes.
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
                ->whereIn('source', [LineSource::Factory, LineSource::Mixed])
                ->whereDoesntHave('productionOrders', fn ($orders) => $orders->whereNull('cancelled_at'))
                ->with(['pieces.piece', 'pieces.furnitureModel', 'furnitureModel.pieces', 'media'])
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
                        'remarks' => $line->remarks,
                    ],
                    self::itemsFor($line, $type),
                    [],
                    [],
                    $actorId,
                );

                CopyLinePhotos::handle($order, self::modelPhotosOf($line), source: CopyLinePhotos::MODEL_SOURCE);
                CopyLinePhotos::handle($order, $line->getMedia('images'));
            }

            return $lines->count();
        });
    }

    /**
     * The photo of the line's model and of every other model its pieces come
     * from, each once.
     *
     * @return array<int, Media>
     */
    private static function modelPhotosOf(PreformLine $line): array
    {
        return collect([$line->furnitureModel])
            ->concat($line->pieces->map(fn (PreformLinePiece $piece): ?FurnitureModel => $piece->furnitureModel))
            ->filter()
            ->unique('id')
            ->map(fn (FurnitureModel $model): ?Media => $model->getFirstMedia('photo'))
            ->filter()
            ->values()
            ->all();
    }

    public static function typeFor(?string $category): ProductionOrderType
    {
        return app(CatalogLists::class)->layoutFor($category);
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
            $rows = app(CatalogLists::class)->sizes()
                ->map(function (LivingRoomSize $size) use ($pieces): array {
                    $ofSize = $pieces->where('size_type', $size->key);
                    // The measurements come from the first piece of the size that has them.
                    $measured = $ofSize->first(fn (array $piece): bool => $piece['length_cm'] !== null || $piece['depth_cm'] !== null);

                    return [
                        'size_type' => $size->key,
                        'name' => null,
                        'length_cm' => $measured['length_cm'] ?? null,
                        'depth_cm' => $measured['depth_cm'] ?? null,
                        'quantity' => $ofSize->sum('quantity'),
                    ];
                })
                ->filter(fn (array $row): bool => $row['quantity'] > 0)
                ->values()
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
     * @return Collection<int, array{name: string, size_type: string|null, length_cm: int|null, depth_cm: int|null, quantity: int}>
     */
    private static function piecesOf(PreformLine $line): Collection
    {
        if ($line->sale_unit === SaleUnit::Pieces) {
            return $line->pieces->toBase()->map(fn (PreformLinePiece $piece): array => [
                'name' => $piece->piece_name,
                'size_type' => $piece->size_type,
                'length_cm' => $piece->piece?->length_cm,
                'depth_cm' => $piece->piece?->depth_cm,
                'quantity' => $piece->quantity,
            ]);
        }

        return ($line->furnitureModel->pieces ?? collect())->toBase()->map(fn (FurnitureModelPiece $piece): array => [
            'name' => $piece->name,
            'size_type' => $piece->size_type,
            'length_cm' => $piece->length_cm,
            'depth_cm' => $piece->depth_cm,
            'quantity' => $line->quantity,
        ]);
    }
}
