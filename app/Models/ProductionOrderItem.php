<?php

namespace App\Models;

use App\Concerns\HasImages;
use App\Enums\LivingRoomSize;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\MediaLibrary\HasMedia;

/**
 * A row of a production order: quantity per size (living room), a box per
 * piece with notes and photos (bedroom), or a piece with a quantity (generic).
 *
 * @property int $id
 * @property int $production_order_id
 * @property string|null $name
 * @property LivingRoomSize|null $size_type
 * @property int $quantity
 * @property string|null $notes
 * @property int $position
 * @property-read ProductionOrder $productionOrder
 */
#[Fillable(['name', 'size_type', 'quantity', 'notes', 'position'])]
class ProductionOrderItem extends Model implements HasMedia
{
    use HasImages;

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
            'position' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<ProductionOrder, $this>
     */
    public function productionOrder(): BelongsTo
    {
        return $this->belongsTo(ProductionOrder::class);
    }

    /**
     * How the row reads in the activity log, e.g. "2 × Large".
     */
    public function summary(): string
    {
        $name = $this->size_type !== null ? (string) __('sizes.'.$this->size_type->value) : $this->name;

        return $this->quantity.' × '.$name.($this->notes ? ' ('.$this->notes.')' : '');
    }
}
