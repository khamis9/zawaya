<?php

namespace App\Models;

use App\Concerns\HasImages;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Spatie\MediaLibrary\HasMedia;

/**
 * One thing ordered from the supplier: description, details, quantity and buy
 * price (unknown until it is entered, and then counted $0). It may be bought
 * for a preform line, and from the supplier's catalog (`supplier_item_id`).
 * Photos (the `images` collection) are what the supplier is sent.
 *
 * @property int $id
 * @property int $supplier_order_id
 * @property int $position
 * @property int|null $preform_line_id
 * @property int|null $supplier_item_id
 * @property string $description
 * @property string|null $details
 * @property int $quantity
 * @property string|null $unit_price
 * @property string $line_total
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read SupplierOrder|null $order  null once the order is deleted
 * @property-read PreformLine|null $preformLine
 * @property-read SupplierItem|null $supplierItem
 */
#[Fillable(['position', 'preform_line_id', 'supplier_item_id', 'description', 'details', 'quantity', 'unit_price', 'line_total'])]
class SupplierOrderLine extends Model implements HasMedia
{
    use HasImages;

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
     * @return BelongsTo<SupplierOrder, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(SupplierOrder::class, 'supplier_order_id');
    }

    /**
     * @return BelongsTo<PreformLine, $this>
     */
    public function preformLine(): BelongsTo
    {
        return $this->belongsTo(PreformLine::class);
    }

    /**
     * @return BelongsTo<SupplierItem, $this>
     */
    public function supplierItem(): BelongsTo
    {
        return $this->belongsTo(SupplierItem::class);
    }

    /**
     * The line in a few words: "2 × Sofa frame".
     */
    public function summary(): string
    {
        return $this->quantity > 1 ? $this->quantity.' × '.$this->description : $this->description;
    }
}
