<?php

namespace App\Models;

use App\Enums\PieceSide;
use App\Support\CatalogLists;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One piece of a stock item (a sofa, a table, a chair): its name, size from the
 * living-room sizes, how many, and its measurements. Like a production order
 * row, but with no notes or photos of its own: the item carries the photos.
 * Changes are logged in the item's activity (see SaveStockItem).
 *
 * @property int $id
 * @property int $stock_item_id
 * @property int|null $furniture_model_piece_id
 * @property string $name
 * @property string|null $size_type
 * @property PieceSide|null $side
 * @property int $quantity
 * @property int|null $length_cm
 * @property int|null $depth_cm
 * @property int $position
 * @property-read StockItem $stockItem
 */
#[Fillable(['furniture_model_piece_id', 'name', 'size_type', 'side', 'quantity', 'length_cm', 'depth_cm', 'position'])]
class StockItemPiece extends Model
{
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'side' => PieceSide::class,
            'quantity' => 'integer',
            'length_cm' => 'integer',
            'depth_cm' => 'integer',
            'position' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<StockItem, $this>
     */
    public function stockItem(): BelongsTo
    {
        return $this->belongsTo(StockItem::class);
    }

    /**
     * The piece in a few words for lists and the activity log: "2 × 3-seater
     * (Large, 220 × 95 cm)".
     */
    public function summary(): string
    {
        $size = $this->size_type !== null ? app(CatalogLists::class)->sizeName($this->size_type) : null;
        $measure = $this->length_cm !== null && $this->depth_cm !== null ? $this->length_cm.' × '.$this->depth_cm.' cm' : null;
        $details = collect([$size, $this->side !== null ? (string) __('production_orders.sides.'.$this->side->value) : null, $measure])->filter()->implode(', ');

        return $this->quantity.' × '.$this->name.($details !== '' ? ' ('.$details.')' : '');
    }
}
