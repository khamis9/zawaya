<?php

namespace App\Models;

use App\Concerns\HasImages;
use App\Enums\PieceSide;
use App\Support\CatalogLists;
use App\Support\PrintFormat;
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
 * @property string|null $size_type
 * @property int|null $length_cm
 * @property int|null $depth_cm
 * @property PieceSide|null $side
 * @property int $quantity
 * @property string|null $notes
 * @property int $position
 * @property-read ProductionOrder $productionOrder
 */
#[Fillable(['name', 'size_type', 'length_cm', 'depth_cm', 'side', 'quantity', 'notes', 'position'])]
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
            'length_cm' => 'integer',
            'depth_cm' => 'integer',
            'side' => PieceSide::class,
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
     * How the row reads in the activity log, e.g. "2 × Corner (280 × 95 cm, left)".
     * Measurements and side are part of it, so changing them counts as a change.
     */
    public function summary(): string
    {
        $name = $this->size_type !== null ? app(CatalogLists::class)->sizeName($this->size_type) : $this->name;

        $details = array_filter([
            PrintFormat::measurements($this->length_cm, $this->depth_cm, withUnit: true),
            $this->side !== null ? (string) __('production_orders.sides.'.$this->side->value) : null,
            $this->notes,
        ]);

        return $this->quantity.' × '.$name.($details !== [] ? ' ('.implode(', ', $details).')' : '');
    }
}
