<?php

namespace App\Models;

use App\Enums\DiscountType;
use App\Enums\PreformStatus;
use App\Support\Money;
use Carbon\CarbonInterface;
use Database\Factories\PreformFactory;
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
 * The sales contract (بروفورما). Money columns are calculated on the server by
 * PreparePreform. What was paid always comes from the payments table.
 *
 * Status changes are logged by hand (who, when, note), so `status` is not
 * among the automatically logged fields.
 *
 * @property int $id
 * @property int $number
 * @property int $customer_id
 * @property int $seller_id
 * @property PreformStatus $status
 * @property Carbon $order_date
 * @property Carbon $delivery_date
 * @property string|null $notes
 * @property int|null $delivery_position
 * @property string|null $delivery_note
 * @property string $subtotal
 * @property DiscountType|null $discount_type
 * @property string|null $discount_value
 * @property string $discount_amount
 * @property string $total
 * @property int|null $created_by
 * @property string|null $cancel_reason
 * @property CarbonInterface|null $cancelled_at
 * @property int|null $cancelled_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read Customer $customer
 * @property-read User $seller
 * @property-read User|null $creator
 * @property-read User|null $canceller
 * @property-read Collection<int, PreformLine> $lines
 * @property-read Collection<int, Payment> $payments
 * @property-read Collection<int, ProductionOrder> $productionOrders
 */
#[Fillable(['customer_id', 'seller_id', 'order_date', 'delivery_date', 'notes', 'subtotal', 'discount_type', 'discount_value', 'discount_amount', 'total'])]
class Preform extends Model
{
    /** @use HasFactory<PreformFactory> */
    use HasFactory, LogsActivity, SoftDeletes;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'active',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'status' => PreformStatus::class,
            'order_date' => 'date:Y-m-d',
            'delivery_date' => 'date:Y-m-d',
            'subtotal' => 'decimal:2',
            'discount_type' => DiscountType::class,
            'discount_value' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'total' => 'decimal:2',
            'cancelled_at' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('preforms')
            ->logOnly(['customer_id', 'seller_id', 'order_date', 'delivery_date', 'delivery_note', 'notes', 'subtotal', 'discount_type', 'discount_value', 'discount_amount', 'total'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id')->withTrashed();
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
     * @return HasMany<PreformLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(PreformLine::class)->orderBy('position')->orderBy('id');
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderBy('paid_on')->orderBy('id');
    }

    /**
     * @return HasMany<ProductionOrder, $this>
     */
    public function productionOrders(): HasMany
    {
        return $this->hasMany(ProductionOrder::class);
    }

    /**
     * Preforms the delivery team has to bring: active and not deleted.
     *
     * @param  Builder<Preform>  $query
     */
    public function scopeDeliverable(Builder $query): void
    {
        $query->where('status', PreformStatus::Active);
    }

    /**
     * By preform number ("#12"), or by customer name or phone.
     *
     * @param  Builder<Preform>  $query
     */
    public function scopeMatching(Builder $query, string $term): void
    {
        $number = ltrim($term, '# ');

        $query->where(function (Builder $query) use ($term, $number): void {
            $query->whereHas('customer', fn (Builder $customer) => $customer->search($term));

            if (ctype_digit($number) && strlen($number) <= 18) {
                $query->orWhere('number', (int) $number);
            }
        });
    }

    public function isEditable(): bool
    {
        return ! $this->trashed() && $this->status->isEditable();
    }

    public function displayNumber(): string
    {
        return '#'.$this->number;
    }

    /**
     * Everything paid so far, from withSum('payments', 'amount') when loaded.
     */
    public function paidCents(): int
    {
        if (array_key_exists('payments_sum_amount', $this->attributes)) {
            return Money::toCents($this->attributes['payments_sum_amount']);
        }

        return $this->payments()->get()->sum(fn (Payment $payment): int => Money::toCents($payment->amount));
    }

    public function paidAmount(): string
    {
        return Money::fromCents($this->paidCents());
    }

    public function remainingAmount(): string
    {
        return Money::fromCents(Money::toCents($this->total) - $this->paidCents());
    }
}
