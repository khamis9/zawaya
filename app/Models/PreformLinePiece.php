<?php

namespace App\Models;

use App\Enums\LivingRoomSize;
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
 * @property string $piece_name
 * @property LivingRoomSize|null $size_type
 * @property int $quantity
 * @property string $unit_price
 * @property string $line_total
 * @property-read FurnitureModelPiece|null $piece
 */
#[Fillable(['furniture_model_piece_id', 'piece_name', 'size_type', 'quantity', 'unit_price', 'line_total'])]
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
            'size_type' => LivingRoomSize::class,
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
}
