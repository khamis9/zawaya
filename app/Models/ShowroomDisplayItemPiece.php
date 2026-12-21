<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One displayed piece with its quantity. The name is a snapshot, so the item
 * still reads correctly if the model's piece is later renamed or removed.
 *
 * @property int $id
 * @property int $showroom_display_item_id
 * @property int|null $furniture_model_piece_id
 * @property int|null $furniture_model_id
 * @property string $piece_name
 * @property int $quantity
 * @property-read FurnitureModelPiece|null $piece
 * @property-read FurnitureModel|null $furnitureModel
 */
#[Fillable(['furniture_model_piece_id', 'furniture_model_id', 'piece_name', 'quantity'])]
class ShowroomDisplayItemPiece extends Model
{
    public $timestamps = false;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<FurnitureModelPiece, $this>
     */
    public function piece(): BelongsTo
    {
        return $this->belongsTo(FurnitureModelPiece::class, 'furniture_model_piece_id');
    }

    /**
     * The model this piece belongs to (it may differ from the item's model).
     *
     * @return BelongsTo<FurnitureModel, $this>
     */
    public function furnitureModel(): BelongsTo
    {
        return $this->belongsTo(FurnitureModel::class);
    }
}
