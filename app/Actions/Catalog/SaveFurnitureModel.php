<?php

namespace App\Actions\Catalog;

use App\Actions\Media\SyncPhoto;
use App\Enums\ProductionOrderType;
use App\Models\FurnitureModel;
use App\Models\FurnitureModelPiece;
use App\Support\CatalogLists;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Create or update a catalog model with its pieces and photo.
 *
 * Users without `models.view_cost` never change cost prices: their input is
 * ignored and existing costs are kept. An update produces one activity entry
 * holding the model's changed fields, the changed pieces and the photo change.
 */
class SaveFurnitureModel
{
    /**
     * Piece fields recorded in the activity log.
     *
     * @var list<string>
     */
    private const array PIECE_FIELDS = ['name', 'size_type', 'length_cm', 'depth_cm', 'retail_price', 'wholesale_price', 'cost_price'];

    /**
     * @param  array<string, mixed>  $attributes  model fields
     * @param  list<array{id: int|null, name: string, size_type: string|null, length_cm: int|null, depth_cm: int|null, retail_price: string|null, wholesale_price: string|null, cost_price: string|null}>  $pieces
     */
    public static function handle(
        ?FurnitureModel $model,
        array $attributes,
        array $pieces,
        ?UploadedFile $photo,
        bool $removePhoto,
        bool $canManageCost,
        ?int $creatorId,
    ): FurnitureModel {
        return DB::transaction(function () use ($model, $attributes, $pieces, $photo, $removePhoto, $canManageCost, $creatorId): FurnitureModel {
            $isNew = $model === null;
            $model ??= new FurnitureModel;

            if (! $canManageCost) {
                unset($attributes['set_cost_price']);
            }

            $before = $isNew ? [] : FurnitureModel::extractChanges($model);

            // Updates are logged below as one entry; creation keeps the automatic "created" entry.
            if (! $isNew) {
                $model->disableLogging();
            }

            $model->fill($attributes);
            $model->created_by ??= $creatorId;
            $model->save();
            $model->enableLogging();

            $pieceChanges = self::syncPieces($model, $pieces, $canManageCost);
            $photoChange = SyncPhoto::handle($model, $photo, $removePhoto);

            if (! $isNew) {
                self::logUpdate($model, $before, $pieceChanges, $photoChange);
            }

            return $model->load('pieces');
        });
    }

    /**
     * Add, update, reorder and remove pieces to match the submitted list.
     *
     * @param  list<array{id: int|null, name: string, size_type: string|null, length_cm: int|null, depth_cm: int|null, retail_price: string|null, wholesale_price: string|null, cost_price: string|null}>  $pieces
     * @return array{old: array<int, array<string, mixed>|null>, new: array<int, array<string, mixed>|null>}
     */
    private static function syncPieces(FurnitureModel $model, array $pieces, bool $canManageCost): array
    {
        $existing = $model->pieces()->get()->keyBy('id');
        $keep = [];
        $changes = ['old' => [], 'new' => []];
        $isLivingRoom = app(CatalogLists::class)->layoutFor($model->category) === ProductionOrderType::LivingRoom;

        foreach ($pieces as $order => $input) {
            $values = [
                'name' => $input['name'],
                'size_type' => $isLivingRoom ? $input['size_type'] : null,
                'length_cm' => $input['length_cm'] ?? null,
                'depth_cm' => $input['depth_cm'] ?? null,
                'retail_price' => $input['retail_price'],
                'wholesale_price' => $input['wholesale_price'],
                'sort_order' => $order,
            ];

            if ($canManageCost) {
                $values['cost_price'] = $input['cost_price'];
            }

            $piece = $input['id'] !== null ? $existing->get($input['id']) : null;
            $before = $piece === null ? null : self::snapshot($piece);

            $piece ??= new FurnitureModelPiece;
            $piece->fill($values);
            $model->pieces()->save($piece);
            $keep[] = $piece->id;

            $after = self::snapshot($piece);

            if ($before !== $after) {
                $changes['old'][$piece->id] = $before;
                $changes['new'][$piece->id] = $after;
            }
        }

        foreach ($existing->except($keep) as $removed) {
            $changes['old'][$removed->id] = self::snapshot($removed);
            $changes['new'][$removed->id] = null;
            $removed->delete();
        }

        return $changes;
    }

    /**
     * @return array<string, mixed>
     */
    private static function snapshot(FurnitureModelPiece $piece): array
    {
        $piece->refresh();

        return [
            'name' => $piece->name,
            'size_type' => $piece->size_type,
            'length_cm' => $piece->length_cm,
            'depth_cm' => $piece->depth_cm,
            'retail_price' => $piece->retail_price,
            'wholesale_price' => $piece->wholesale_price,
            'cost_price' => $piece->cost_price,
        ];
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array{old: array<int, array<string, mixed>|null>, new: array<int, array<string, mixed>|null>}  $pieceChanges
     * @param  array{old: string|null, new: string|null}|null  $photoChange
     */
    private static function logUpdate(FurnitureModel $model, array $before, array $pieceChanges, ?array $photoChange): void
    {
        $after = FurnitureModel::extractChanges($model->refresh());
        $changes = ['attributes' => [], 'old' => []];

        foreach ($after as $field => $value) {
            if (($before[$field] ?? null) !== $value) {
                $changes['attributes'][$field] = $value;
                $changes['old'][$field] = $before[$field] ?? null;
            }
        }

        if ($pieceChanges['new'] !== []) {
            $changes['attributes']['pieces'] = $pieceChanges['new'];
            $changes['old']['pieces'] = $pieceChanges['old'];
        }

        if ($photoChange !== null) {
            $changes['attributes']['photo'] = $photoChange['new'];
            $changes['old']['photo'] = $photoChange['old'];
        }

        if ($changes['attributes'] === []) {
            return;
        }

        activity('models')
            ->performedOn($model)
            ->event('updated')
            ->withChanges($changes)
            ->log('updated');
    }

    /**
     * Fields of a piece snapshot, for readers of the activity log.
     *
     * @return list<string>
     */
    public static function pieceFields(): array
    {
        return self::PIECE_FIELDS;
    }
}
