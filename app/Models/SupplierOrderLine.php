<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One thing ordered from the supplier: description, quantity and price.
 *
 * @property int $id
 * @property int $supplier_order_id
 * @property int $position
 * @property string $description
 * @property int $quantity
 * @property string $unit_price
 * @property string $line_total
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read SupplierOrder $order
 */
#[Fillable(['position', 'description', 'quantity', 'unit_price', 'line_total'])]
class SupplierOrderLine extends Model
{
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
     * The line in a few words: "2 × Sofa frame".
     */
    public function summary(): string
    {
        return $this->quantity > 1 ? $this->quantity.' × '.$this->description : $this->description;
    }
}
