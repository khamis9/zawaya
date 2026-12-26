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
    public static function modelPhotosOf(PreformLine $line): array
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
     * The line's rows as SaveProductionOrder takes them.
     *
     * @return list<array{id: null, attributes: array<string, mixed>, images: array{}, remove_images: array{}}>
     */
    public static function itemsFor(PreformLine $line, ProductionOrderType $type): array
    {
        return array_map(function (array $row): array {
            unset($row['source']);

            return ['id' => null, 'attributes' => $row, 'images' => [], 'remove_images' => []];
        }, self::rowsFor($line, $type));
    }

    /**
     * The rows an order of this type gets from the line. `source` says where a
     * row comes from (a catalog piece, or the custom item itself), so the same
     * row can be found again after the line changed (SyncOrderWithLine).
     *
     * @return list<array{name: string|null, size_type: string|null, length_cm: int|null, depth_cm: int|null, quantity: int, source: string|null}>
     */
    public static function rowsFor(PreformLine $line, ProductionOrderType $type): array
    {
        $pieces = self::piecesOf($line);
        // A line without pieces is one named row.
        $named = collect([[
            'name' => $line->item_name,
            'size_type' => null,
            'length_cm' => null,
            'depth_cm' => null,
            'quantity' => $line->quantity,
            'source' => $line->isCustom() ? 'custom' : null,
        ]]);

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
                        'quantity' => (int) $ofSize->sum('quantity'),
                        'source' => null,
                    ];
                })
                ->filter(fn (array $row): bool => $row['quantity'] > 0)
                ->values()
                ->concat($pieces->whereNull('size_type'));

            // An "other" item in the living-room category has no pieces: one named row.
            if ($pieces->isEmpty()) {
                $rows = $named;
            }
        } else {
            $rows = $pieces->isEmpty()
                ? $named
                : $pieces->map(fn (array $piece): array => [...$piece, 'size_type' => null]);
        }

        return array_values($rows->all());
    }

    /**
     * What the line includes: its chosen pieces, or the model's pieces for a full set.
     *
     * @return Collection<int, array{name: string, size_type: string|null, length_cm: int|null, depth_cm: int|null, quantity: int, source: string|null}>
     */
    private static function piecesOf(PreformLine $line): Collection
    {
        if ($line->sale_unit === SaleUnit::Pieces) {
            return $line->pieces->toBase()->map(fn (PreformLinePiece $piece): array => self::pieceRow(
                $piece->piece_name,
                $piece->size_type,
                $piece->piece,
                $piece->quantity,
                $piece->furniture_model_piece_id,
            ));
        }

        return ($line->furnitureModel->pieces ?? collect())->toBase()->map(fn (FurnitureModelPiece $piece): array => self::pieceRow(
            $piece->name,
            $piece->size_type,
            $piece,
            $line->quantity,
            $piece->id,
        ));
    }

    /**
     * @param  FurnitureModelPiece|null  $catalog  gives the standard measurements
     * @return array{name: string, size_type: string|null, length_cm: int|null, depth_cm: int|null, quantity: int, source: string|null}
     */
    private static function pieceRow(string $name, ?string $sizeType, ?FurnitureModelPiece $catalog, int $quantity, ?int $pieceId): array
    {
        return [
            'name' => $name,
            'size_type' => $sizeType,
            'length_cm' => $catalog?->length_cm,
            'depth_cm' => $catalog?->depth_cm,
            'quantity' => $quantity,
            'source' => $pieceId === null ? null : 'piece-'.$pieceId,
        ];
    }
}
