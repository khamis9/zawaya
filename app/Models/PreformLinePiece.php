<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One piece sold on a preform line. Name, size and price are snapshots, so the
 * line still reads correctly if the catalog piece changes or is removed.
 *
 * @property int $id
 * @property int $preform_line_id
 * @property int|null $furniture_model_piece_id
 * @property int|null $furniture_model_id The model the piece belongs to (a line can hold several models' pieces).
 * @property string $piece_name
 * @property string|null $size_type
 * @property int $quantity
 * @property string $unit_price
 * @property string $line_total
 * @property-read FurnitureModelPiece|null $piece
 * @property-read FurnitureModel|null $furnitureModel
 */
#[Fillable(['furniture_model_piece_id', 'furniture_model_id', 'piece_name', 'size_type', 'quantity', 'unit_price', 'line_total'])]
class PreformLinePiece extends Model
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
            'unit_price' => 'decimal:2',
            'line_total' => 'decimal:2',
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
     * @return BelongsTo<FurnitureModel, $this>
     */
    public function furnitureModel(): BelongsTo
    {
        return $this->belongsTo(FurnitureModel::class, 'furniture_model_id');
    }
}
