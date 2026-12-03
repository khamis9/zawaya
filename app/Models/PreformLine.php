<?php

namespace App\Models;

use App\Concerns\HasImages;
use App\Enums\CostSource;
use App\Enums\LineSource;
use App\Enums\SaleUnit;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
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
 * @property string|null $cost_total The factory's own cost of the line (profits only)
 * @property CostSource|null $cost_source
 * @property bool $cost_incomplete Some pieces had no catalog cost
 * @property array<string, mixed>|null $cost_baseline The line when a cost was typed
 * @property Carbon|null $cost_entered_at
 * @property int|null $cost_entered_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Preform $preform
 * @property-read FurnitureModel|null $furnitureModel
 * @property-read Collection<int, PreformLinePiece> $pieces
 * @property-read Collection<int, ProductionOrder> $productionOrders
 * @property-read Collection<int, SupplierOrderLine> $supplierOrderLines
 */
#[Fillable(['furniture_model_id', 'item_name', 'category', 'sale_unit', 'source', 'color', 'notes', 'remarks', 'quantity', 'unit_price', 'line_total', 'position', 'cost_total', 'cost_source', 'cost_incomplete'])]
#[Hidden(['cost_total', 'cost_source', 'cost_incomplete', 'cost_baseline', 'cost_entered_at', 'cost_entered_by'])]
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
            'cost_total' => 'decimal:2',
            'cost_source' => CostSource::class,
            'cost_incomplete' => 'boolean',
            'cost_baseline' => 'array',
            'cost_entered_at' => 'datetime',
        ];
    }

    /**
     * What a typed cost was typed for: the model, who makes it, how it is
     * sold, how many and which pieces. Prices, colour and notes don't count.
     *
     * @return array{model: int|null, source: string, sale_unit: string|null, quantity: int, pieces: array<string, int>}
     */
    public function costScope(): array
    {
        $pieces = [];

        foreach ($this->pieces as $piece) {
            $pieces[$piece->piece_name] = ($pieces[$piece->piece_name] ?? 0) + $piece->quantity;
        }

        return [
            'model' => $this->furniture_model_id,
            'source' => $this->source->value,
            'sale_unit' => $this->sale_unit?->value,
            'quantity' => $this->quantity,
            'pieces' => $pieces,
        ];
    }

    /**
     * Whether the line changed since its cost was typed. The typed cost stays;
     * the profits page asks for it to be checked.
     */
    public function costIsStale(): bool
    {
        // Loose comparison: stored JSON doesn't keep the order of keys.
        return $this->cost_source === CostSource::Manual
            && $this->cost_baseline !== null
            && $this->cost_baseline != $this->costScope();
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
