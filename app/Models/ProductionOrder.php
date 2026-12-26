<?php

namespace App\Models;

use App\Concerns\HasImages;
use App\Enums\PreformStatus;
use App\Enums\ProductionOrderStatus;
use App\Enums\ProductionOrderType;
use App\Enums\WarehouseState;
use App\Support\SearchText;
use Carbon\CarbonInterface;
use Database\Factories\ProductionOrderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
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
 * A work order for the factory (طلب انتاج), one or more per preform. Customer
 * and dates are read from the preform, so they are always in sync with it.
 *
 * It starts as a draft only the showroom sees; sending it makes it visible to
 * the factory.
 *
 * @property int $id
 * @property int $preform_id
 * @property int|null $preform_line_id
 * @property ProductionOrderType $type
 * @property string $model_name
 * @property string|null $color
 * @property string|null $details
 * @property string|null $remarks
 * @property CarbonInterface|null $sent_at
 * @property int|null $sent_by
 * @property CarbonInterface|null $updated_after_sending_at
 * @property CarbonInterface|null $cancelled_at
 * @property string|null $cancel_reason
 * @property array<string, mixed>|null $review_baseline
 * @property CarbonInterface|null $review_flagged_at
 * @property WarehouseState $warehouse_state
 * @property Carbon|null $warehouse_arrived_on
 * @property int|null $warehouse_arrived_by
 * @property Carbon|null $warehouse_delivered_on
 * @property int|null $warehouse_delivered_by
 * @property string|null $warehouse_note
 * @property-read PreformLine|null $line
 * @property int|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read Preform|null $preform
 * @property-read User|null $sender
 * @property-read User|null $creator
 * @property-read Collection<int, ProductionOrderItem> $items
 */
#[Fillable(['preform_line_id', 'type', 'model_name', 'color', 'details', 'remarks'])]
class ProductionOrder extends Model implements HasMedia
{
    /** @use HasFactory<ProductionOrderFactory> */
    use HasFactory, HasImages, LogsActivity, SoftDeletes;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'warehouse_state' => 'waiting',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => ProductionOrderType::class,
            'sent_at' => 'datetime',
            'updated_after_sending_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'review_baseline' => 'array',
            'review_flagged_at' => 'datetime',
            'warehouse_state' => WarehouseState::class,
            'warehouse_arrived_on' => 'date:Y-m-d',
            'warehouse_delivered_on' => 'date:Y-m-d',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('production_orders')
            ->logOnly(['model_name', 'color', 'details', 'remarks'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    /**
     * @return BelongsTo<Preform, $this>
     */
    public function preform(): BelongsTo
    {
        return $this->belongsTo(Preform::class);
    }

    /**
     * @return BelongsTo<PreformLine, $this>
     */
    public function line(): BelongsTo
    {
        return $this->belongsTo(PreformLine::class, 'preform_line_id');
    }

    /**
     * Whether the preform line changed after this order was made and the
     * showroom hasn't answered yet.
     */
    public function needsReview(): bool
    {
        return $this->review_flagged_at !== null && $this->cancelled_at === null;
    }

    /**
     * @return HasMany<ProductionOrderItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(ProductionOrderItem::class)->orderBy('position')->orderBy('id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by')->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    /**
     * Orders the factory may see: those it received, cancelled ones included.
     * A draft that was never sent stays hidden even when cancelled.
     *
     * @param  Builder<ProductionOrder>  $query
     */
    public function scopeSent(Builder $query): void
    {
        $query->whereNotNull('sent_at');
    }

    /**
     * Orders that count towards a preform's readiness: sent to the factory and
     * not cancelled (deleted ones are already left out by SoftDeletes).
     *
     * @param  Builder<ProductionOrder>  $query
     */
    public function scopeCountedForWarehouse(Builder $query): void
    {
        $query->whereNotNull('production_orders.sent_at')->whereNull('production_orders.cancelled_at');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function warehouseArrivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'warehouse_arrived_by')->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function warehouseDeliveredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'warehouse_delivered_by')->withTrashed();
    }

    /**
     * Whether its warehouse state can change: the factory has it, it is not
     * cancelled, and its preform is still waiting for the delivery (active or
     * pending).
     */
    public function canChangeWarehouse(): bool
    {
        return $this->sent_at !== null && $this->cancelled_at === null && ! $this->trashed()
            && $this->preform !== null && ! $this->preform->trashed()
            && in_array($this->preform->status, [PreformStatus::Active, PreformStatus::Pending], true);
    }

    /**
     * By the preform's number ("#16") or its customer's name; the showroom can
     * also search by phone, the factory view (which never sees phones) can't.
     *
     * @param  Builder<ProductionOrder>  $query
     */
    public function scopeMatching(Builder $query, string $term, bool $factoryView = false): void
    {
        $number = ltrim(SearchText::asciiDigits($term), '# ');

        $query->whereHas('preform', function (Builder $preform) use ($term, $number, $factoryView): void {
            $preform->where(function (Builder $preform) use ($term, $number, $factoryView): void {
                $preform->whereHas('customer', function (Builder $customer) use ($term, $factoryView): void {
                    if (! $factoryView) {
                        $customer->search($term);

                        return;
                    }

                    foreach (SearchText::words($term) as $word) {
                        $customer->where('search_name', 'like', '%'.SearchText::escapeLike($word).'%');
                    }
                });

                if (ctype_digit($number) && strlen($number) <= 18) {
                    $preform->orWhere('number', (int) $number);
                }
            });
        });
    }

    public function status(): ProductionOrderStatus
    {
        return match (true) {
            $this->cancelled_at !== null => ProductionOrderStatus::Cancelled,
            $this->sent_at !== null => ProductionOrderStatus::Sent,
            default => ProductionOrderStatus::Draft,
        };
    }

    /**
     * Whether it can still be changed: not cancelled, and its preform is editable.
     */
    public function isEditable(): bool
    {
        return $this->cancelled_at === null && $this->preform?->isEditable() === true;
    }

    /**
     * Records that depend on this order and block a permanent delete. None yet.
     */
    public function hasLinkedData(): bool
    {
        return $this->sent_at !== null;
    }

    /**
     * Whether the factory has this order and it can still be cancelled.
     */
    public function canBeCancelled(): bool
    {
        return $this->sent_at !== null && $this->cancelled_at === null && ! $this->trashed()
            && $this->preform?->isEditable() === true;
    }
}
