<?php

namespace App\Models;

use App\Enums\PreformStatus;
use App\Enums\SupplierOrderStatus;
use App\Enums\WarehouseState;
use Carbon\CarbonInterface;
use Database\Factories\SupplierOrderFactory;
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

/**
 * Goods ordered from an outside supplier (طلبية مورد), often for a customer.
 *
 * It counts as owed to the supplier from its order date until it is cancelled
 * or deleted (SupplierBalances is the one calculation). There is no permanent
 * delete: a mistake is deleted (hidden, restorable) and a real order that falls
 * through is cancelled with a reason.
 *
 * @property int $id
 * @property int $supplier_id
 * @property int|null $customer_id
 * @property int|null $preform_id
 * @property Carbon $ordered_on
 * @property Carbon|null $expected_on
 * @property string|null $voucher_number
 * @property string|null $notes
 * @property string $total
 * @property SupplierOrderStatus $status
 * @property Carbon|null $received_on
 * @property int|null $received_by
 * @property WarehouseState $warehouse_state
 * @property Carbon|null $warehouse_delivered_on
 * @property int|null $warehouse_delivered_by
 * @property string|null $warehouse_note
 * @property CarbonInterface|null $cancelled_at
 * @property int|null $cancelled_by
 * @property string|null $cancel_reason
 * @property int|null $created_by
 * @property CarbonInterface|null $sent_at When it was sent to the supplier (null: not sent yet)
 * @property int|null $sent_by
 * @property CarbonInterface|null $updated_after_sending_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read Supplier $supplier
 * @property-read Customer|null $customer
 * @property-read Preform|null $preform
 * @property-read User|null $creator
 * @property-read User|null $sender
 * @property-read Collection<int, SupplierOrderLine> $lines
 */
#[Fillable(['supplier_id', 'customer_id', 'preform_id', 'ordered_on', 'expected_on', 'voucher_number', 'notes'])]
class SupplierOrder extends Model
{
    /** @use HasFactory<SupplierOrderFactory> */
    use HasFactory, LogsActivity, SoftDeletes;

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
            'ordered_on' => 'date:Y-m-d',
            'expected_on' => 'date:Y-m-d',
            'received_on' => 'date:Y-m-d',
            'total' => 'decimal:2',
            'status' => SupplierOrderStatus::class,
            'cancelled_at' => 'datetime',
            'sent_at' => 'datetime',
            'updated_after_sending_at' => 'datetime',
            'warehouse_state' => WarehouseState::class,
            'warehouse_delivered_on' => 'date:Y-m-d',
        ];
    }

    /**
     * `status`, `received_on`, sending and cancellation are logged by hand as events.
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('supplier_orders')
            ->logOnly(['supplier_id', 'customer_id', 'preform_id', 'ordered_on', 'expected_on', 'voucher_number', 'notes', 'total'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    /**
     * @return BelongsTo<Supplier, $this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Preform, $this>
     */
    public function preform(): BelongsTo
    {
        return $this->belongsTo(Preform::class)->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by')->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by')->withTrashed();
    }

    /**
     * @return HasMany<SupplierOrderLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(SupplierOrderLine::class)->orderBy('position')->orderBy('id');
    }

    /**
     * Orders that count towards what we owe: not cancelled (deleted ones are
     * already left out by SoftDeletes).
     *
     * @param  Builder<SupplierOrder>  $query
     */
    public function scopeCounted(Builder $query): void
    {
        $query->where('supplier_orders.status', '!=', SupplierOrderStatus::Cancelled);
    }

    /**
     * Orders that count towards a preform's readiness: linked to it and not
     * cancelled (deleted ones are already left out by SoftDeletes).
     *
     * @param  Builder<SupplierOrder>  $query
     */
    public function scopeCountedForWarehouse(Builder $query): void
    {
        $query->whereNotNull('supplier_orders.preform_id')->where('supplier_orders.status', '!=', SupplierOrderStatus::Cancelled);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by')->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function warehouseDeliveredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'warehouse_delivered_by')->withTrashed();
    }

    /**
     * Whether the warehouse buttons apply: the order is for a preform, is not
     * cancelled or deleted, and the preform is still waiting for its delivery.
     */
    public function canChangeWarehouse(): bool
    {
        return $this->preform_id !== null && ! $this->trashed() && ! $this->isCancelled()
            && $this->preform !== null && ! $this->preform->trashed()
            && in_array($this->preform->status, [PreformStatus::Active, PreformStatus::Pending], true);
    }

    public function isOrdered(): bool
    {
        return $this->status === SupplierOrderStatus::Ordered;
    }

    public function isSent(): bool
    {
        return $this->sent_at !== null;
    }

    public function isReceived(): bool
    {
        return $this->status === SupplierOrderStatus::Received;
    }

    public function isCancelled(): bool
    {
        return $this->status === SupplierOrderStatus::Cancelled;
    }

    /**
     * Editable only while it is waiting for the goods.
     */
    public function isEditable(): bool
    {
        return ! $this->trashed() && $this->isOrdered();
    }

    public function canBeReceived(): bool
    {
        return ! $this->trashed() && $this->isOrdered();
    }

    public function canBeCancelled(): bool
    {
        return ! $this->trashed() && $this->isOrdered();
    }

    public function canBeDeleted(): bool
    {
        return ! $this->trashed() && ! $this->isReceived();
    }

    /**
     * The receipt date shown in lists: when it came, else when it is expected.
     */
    public function receiptDate(): ?CarbonInterface
    {
        return $this->received_on ?? $this->expected_on;
    }

    /**
     * What was ordered, in a few words (the list and the printed log).
     */
    public function detailsSummary(): string
    {
        $lines = $this->lines->map(fn (SupplierOrderLine $line): string => $line->summary())->implode('، ');

        return trim($lines.($lines !== '' && filled($this->notes) ? ' · ' : '').(string) $this->notes);
    }

    public function displayNumber(): string
    {
        return '#'.$this->id;
    }
}
