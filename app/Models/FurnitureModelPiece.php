<?php

namespace App\Models;

use App\Enums\CustomerType;
use Database\Factories\FurnitureModelPieceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A piece of a furniture model that can be sold on its own (a sofa size, a
 * wardrobe, a chair…). Living-room pieces carry a size type.
 *
 * Changes are recorded in the parent model's activity (see SaveFurnitureModel).
 *
 * @property int $id
 * @property int $furniture_model_id
 * @property string $name
 * @property string|null $size_type
 * @property int|null $length_cm
 * @property int|null $depth_cm
 * @property string|null $retail_price
 * @property string|null $wholesale_price
 * @property string|null $cost_price
 * @property int $sort_order
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read FurnitureModel $furnitureModel
 */
#[Fillable(['name', 'size_type', 'length_cm', 'depth_cm', 'retail_price', 'wholesale_price', 'cost_price', 'sort_order'])]
class FurnitureModelPiece extends Model
{
    /** @use HasFactory<FurnitureModelPieceFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'length_cm' => 'integer',
            'depth_cm' => 'integer',
            'retail_price' => 'decimal:2',
            'wholesale_price' => 'decimal:2',
            'cost_price' => 'decimal:2',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<FurnitureModel, $this>
     */
    public function furnitureModel(): BelongsTo
    {
        return $this->belongsTo(FurnitureModel::class);
    }

    /**
     * The piece price for a customer type (wholesale falls back to retail).
     */
    public function priceFor(CustomerType $type): ?string
    {
        return $type === CustomerType::Wholesale
            ? ($this->wholesale_price ?? $this->retail_price)
            : $this->retail_price;
    }
}
