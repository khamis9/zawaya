<?php

namespace App\Models;

use App\Concerns\HasPhoto;
use App\Enums\DisplayStatus;
use App\Enums\SaleUnit;
use Database\Factories\ShowroomDisplayItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\MediaLibrary\HasMedia;

/**
 * Something physically on the showroom floor: a model (as a full set or some
 * pieces), in a colour, at a display price. It can have its own photo; the
 * model's photo is shown otherwise.
 *
 * @property int $id
 * @property int|null $furniture_model_id
 * @property int|null $supplier_item_id
 * @property string|null $item_name a free name, for an item with no model and no supplier item
 * @property SaleUnit $sale_unit
 * @property int $quantity how many stand on the floor (the price and the pieces are per unit)
 * @property string|null $color
 * @property string $price
 * @property Carbon $displayed_on
 * @property DisplayStatus $status
 * @property Carbon|null $status_changed_on
 * @property int|null $sold_customer_id
 * @property int|null $sold_preform_id
 * @property string|null $sale_channel retail or wholesale, once sold
 * @property int|null $stock_item_id
 * @property string|null $notes
 * @property int|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read FurnitureModel|null $furnitureModel
 * @property-read SupplierItem|null $supplierItem
 * @property-read Collection<int, ShowroomDisplayItemPiece> $pieces
 * @property-read User|null $creator
 * @property-read Customer|null $soldCustomer
 * @property-read Preform|null $soldPreform
 * @property-read StockItem|null $stockItem
 */
#[Fillable(['furniture_model_id', 'supplier_item_id', 'item_name', 'sale_unit', 'quantity', 'color', 'price', 'displayed_on', 'status', 'status_changed_on', 'sold_customer_id', 'sold_preform_id', 'sale_channel', 'notes'])]
class ShowroomDisplayItem extends Model implements HasMedia
{
    /** @use HasFactory<ShowroomDisplayItemFactory> */
    use HasFactory, HasPhoto, LogsActivity, SoftDeletes;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'on_display',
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
            'quantity' => 'integer',
            'status' => DisplayStatus::class,
            'price' => 'decimal:2',
            'displayed_on' => 'date:Y-m-d',
            'status_changed_on' => 'date:Y-m-d',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('showroom_display')
            ->logOnly(['furniture_model_id', 'supplier_item_id', 'item_name', 'sale_unit', 'quantity', 'color', 'price', 'displayed_on', 'status', 'status_changed_on', 'sold_customer_id', 'sold_preform_id', 'notes'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    /**
     * @return BelongsTo<FurnitureModel, $this>
     */
    public function furnitureModel(): BelongsTo
    {
        return $this->belongsTo(FurnitureModel::class)->withTrashed();
    }

    /**
     * The supplier's item it was made from, when it has no model of ours.
     *
     * @return BelongsTo<SupplierItem, $this>
     */
    public function supplierItem(): BelongsTo
    {
        return $this->belongsTo(SupplierItem::class);
    }

    /**
     * What to call it: the model's name, else the supplier item's, else its own name.
     */
    public function displayName(): string
    {
        $model = $this->furnitureModel;

        if ($model !== null) {
            return $model->name;
        }

        $supplierItem = $this->supplierItem;

        return $supplierItem === null ? (string) $this->item_name : $supplierItem->name;
    }

    /**
     * @return HasMany<ShowroomDisplayItemPiece, $this>
     */
    public function pieces(): HasMany
    {
        return $this->hasMany(ShowroomDisplayItemPiece::class)->orderBy('id');
    }

    /**
     * Who bought it, when it was sold.
     *
     * @return BelongsTo<Customer, $this>
     */
    public function soldCustomer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'sold_customer_id')->withTrashed();
    }

    /**
     * The preform it was sold on, when one was named.
     *
     * @return BelongsTo<Preform, $this>
     */
    public function soldPreform(): BelongsTo
    {
        return $this->belongsTo(Preform::class, 'sold_preform_id')->withTrashed();
    }

    /**
     * The ready-stock item made when it moved to the warehouse.
     *
     * @return BelongsTo<StockItem, $this>
     */
    public function stockItem(): BelongsTo
    {
        return $this->belongsTo(StockItem::class)->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Records that depend on this item. A preform could later point at a sold
     * display item; nothing does yet.
     */
    public function hasLinkedData(): bool
    {
        return false;
    }
}
