<?php

namespace App\Models;

use App\Concerns\HasImages;
use App\Enums\LineSource;
use App\Enums\SaleUnit;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Spatie\MediaLibrary\HasMedia;

/**
 * One line of a preform: a catalog model (full set or pieces) or a custom item
 * (no model). Name, category and prices are snapshots of the moment of sale.
 * Photos (the `images` collection) show details and measurements; they are
 * copied onto the production orders made from the line, never printed for the customer.
 *
 * @property int $id
 * @property int $preform_id
 * @property int|null $furniture_model_id
 * @property string $item_name
 * @property string|null $category
 * @property SaleUnit|null $sale_unit
 * @property LineSource $source Who makes it: the factory, a supplier, or both
 * @property string|null $color
 * @property string|null $notes Details of the line (copied to production orders)
 * @property string|null $remarks Notes of the line (never copied)
 * @property int $quantity
 * @property string|null $unit_price
 * @property string $line_total
 * @property int $position
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Preform $preform
 * @property-read FurnitureModel|null $furnitureModel
 * @property-read Collection<int, PreformLinePiece> $pieces
 * @property-read Collection<int, ProductionOrder> $productionOrders
 * @property-read Collection<int, SupplierOrderLine> $supplierOrderLines
 */
#[Fillable(['furniture_model_id', 'item_name', 'category', 'sale_unit', 'source', 'color', 'notes', 'remarks', 'quantity', 'unit_price', 'line_total', 'position'])]
class PreformLine extends Model implements HasMedia
{
    use HasImages;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'source' => 'factory',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sale_unit' => SaleUnit::class,
            'source' => LineSource::class,
            'quantity' => 'integer',
            'unit_price' => 'decimal:2',
            'line_total' => 'decimal:2',
            'position' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Preform, $this>
     */
    public function preform(): BelongsTo
    {
        return $this->belongsTo(Preform::class)->withTrashed();
    }

    /**
     * @return BelongsTo<FurnitureModel, $this>
     */
    public function furnitureModel(): BelongsTo
    {
        return $this->belongsTo(FurnitureModel::class)->withTrashed();
    }

    /**
     * @return HasMany<PreformLinePiece, $this>
     */
    public function pieces(): HasMany
    {
        return $this->hasMany(PreformLinePiece::class)->orderBy('id');
    }

    /**
     * @return HasMany<ProductionOrder, $this>
     */
    public function productionOrders(): HasMany
    {
        return $this->hasMany(ProductionOrder::class);
    }

    /**
     * The supplier order lines bought for this line, whatever their order's state.
     *
     * @return HasMany<SupplierOrderLine, $this>
     */
    public function supplierOrderLines(): HasMany
    {
        return $this->hasMany(SupplierOrderLine::class)->orderBy('id');
    }

    public function isCustom(): bool
    {
        return $this->furniture_model_id === null;
    }
}
