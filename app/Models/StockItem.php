<?php

namespace App\Models;

use App\Concerns\HasImages;
use App\Enums\StockKind;
use App\Enums\StockStatus;
use Database\Factories\StockItemFactory;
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
 * Goods kept in the warehouse (مخزون جاهز), added like a production order: a
 * catalogue model or a free name, its category, pieces with sizes and
 * quantities, a colour, photos and an optional price. Either the showroom's own
 * stock, or customer goods (a customer is required, the preform is optional,
 * with the reason they are here: unpaid, a problem...).
 *
 * @property int $id
 * @property StockKind $kind
 * @property int|null $customer_id
 * @property int|null $preform_id
 * @property string|null $reason
 * @property int|null $furniture_model_id
 * @property string $name
 * @property string|null $category
 * @property int $quantity
 * @property string|null $color
 * @property string|null $sale_price
 * @property string|null $cost_price
 * @property Carbon $stocked_on
 * @property string|null $location
 * @property string|null $notes
 * @property StockStatus $status
 * @property Carbon|null $status_changed_on
 * @property int|null $sold_preform_id
 * @property string|null $status_note
 * @property int|null $showroom_display_item_id
 * @property int|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read FurnitureModel|null $furnitureModel
 * @property-read Customer|null $customer
 * @property-read Preform|null $preform
 * @property-read Preform|null $soldPreform
 * @property-read User|null $creator
 * @property-read ShowroomDisplayItem|null $showroomDisplayItem
 * @property-read Collection<int, StockItemPiece> $pieces
 */
#[Fillable(['kind', 'customer_id', 'preform_id', 'reason', 'furniture_model_id', 'name', 'category', 'quantity', 'color', 'sale_price', 'cost_price', 'stocked_on', 'location', 'notes'])]
class StockItem extends Model implements HasMedia
{
    /** @use HasFactory<StockItemFactory> */
    use HasFactory, HasImages, LogsActivity, SoftDeletes;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'in_stock',
        'kind' => 'showroom_stock',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => StockKind::class,
            'quantity' => 'integer',
            'sale_price' => 'decimal:2',
            'cost_price' => 'decimal:2',
            'status' => StockStatus::class,
            'stocked_on' => 'date:Y-m-d',
            'status_changed_on' => 'date:Y-m-d',
        ];
    }

    /**
     * Status changes (and the preform a sale is linked to) are logged by hand;
     * the pieces and photos are logged with an update (SaveStockItem).
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('stock')
            ->logOnly(['kind', 'customer_id', 'preform_id', 'reason', 'furniture_model_id', 'name', 'category', 'quantity', 'color', 'sale_price', 'cost_price', 'stocked_on', 'location', 'notes'])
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
     * The customer these goods belong to (customer goods only).
     *
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    /**
     * The customer's preform these goods are for, when there is one (goods
     * from before the system have none).
     *
     * @return BelongsTo<Preform, $this>
     */
    public function preform(): BelongsTo
    {
        return $this->belongsTo(Preform::class)->withTrashed();
    }

    /**
     * @return HasMany<StockItemPiece, $this>
     */
    public function pieces(): HasMany
    {
        return $this->hasMany(StockItemPiece::class)->orderBy('position')->orderBy('id');
    }

    /**
     * @return BelongsTo<Preform, $this>
     */
    public function soldPreform(): BelongsTo
    {
        return $this->belongsTo(Preform::class, 'sold_preform_id')->withTrashed();
    }

    /**
     * The showroom display item this stock came from, when it moved to the
     * warehouse from the floor.
     *
     * @return BelongsTo<ShowroomDisplayItem, $this>
     */
    public function showroomDisplayItem(): BelongsTo
    {
        return $this->belongsTo(ShowroomDisplayItem::class)->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isCustomerGoods(): bool
    {
        return $this->kind === StockKind::CustomerGoods;
    }

    /**
     * The pieces in a few words (the list, the printed stock list, the log).
     */
    public function piecesSummary(): string
    {
        return $this->pieces->map(fn (StockItemPiece $piece): string => $piece->summary())->implode(', ');
    }

    /**
     * Nothing depends on a stock item.
     */
    public function hasLinkedData(): bool
    {
        return false;
    }
}
