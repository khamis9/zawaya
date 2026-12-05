<?php

namespace App\Models;

use App\Enums\DiscountType;
use App\Enums\PaymentKind;
use App\Enums\PreformStatus;
use App\Support\Money;
use App\Support\SearchText;
use App\Support\WarehouseStates;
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
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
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
 * @property Carbon|null $next_payment_on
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
#[Fillable(['customer_id', 'seller_id', 'order_date', 'delivery_date', 'next_payment_on', 'notes', 'subtotal', 'discount_type', 'discount_value', 'discount_amount', 'total'])]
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
            'next_payment_on' => 'date',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('preforms')
            ->logOnly(['customer_id', 'seller_id', 'order_date', 'delivery_date', 'delivery_note', 'next_payment_on', 'notes', 'subtotal', 'discount_type', 'discount_value', 'discount_amount', 'total'])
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
     * After-sales requests linked to this preform.
     *
     * @return HasMany<MaintenanceRequest, $this>
     */
    public function maintenanceRequests(): HasMany
    {
        return $this->hasMany(MaintenanceRequest::class);
    }

    /**
     * Goods ordered from outside suppliers for this preform.
     *
     * @return HasMany<SupplierOrder, $this>
     */
    public function supplierOrders(): HasMany
    {
        return $this->hasMany(SupplierOrder::class);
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
     * Adds `warehouse_total` and `warehouse_complete` (see WarehouseStates):
     * how many orders the preform has and how many of them are in.
     *
     * @param  Builder<Preform>  $query
     */
    public function scopeWithWarehouseProgress(Builder $query): void
    {
        if ($query->getQuery()->columns === null) {
            $query->select('preforms.*');
        }

        $query->addSelect([
            new Expression(WarehouseStates::TOTAL.' as warehouse_total'),
            new Expression(WarehouseStates::COMPLETE.' as warehouse_complete'),
        ]);
    }

    /**
     * Preforms with at least one order, all of them arrived, delivered or
     * delivered directly.
     *
     * @param  Builder<Preform>  $query
     */
    public function scopeReadyForDelivery(Builder $query): void
    {
        $query->whereRaw(new Expression(WarehouseStates::TOTAL.' > 0'))
            ->whereRaw(new Expression(WarehouseStates::TOTAL.' = '.WarehouseStates::COMPLETE));
    }

    /**
     * Preforms with at least one order sitting in the warehouse now.
     *
     * @param  Builder<Preform>  $query
     */
    public function scopeInWarehouse(Builder $query): void
    {
        $query->whereRaw(new Expression(WarehouseStates::HAS_ARRIVED));
    }

    /**
     * By preform number ("#12"), or by customer name or phone.
     *
     * @param  Builder<Preform>  $query
     */
    public function scopeMatching(Builder $query, string $term): void
    {
        $number = ltrim(SearchText::asciiDigits($term), '# ');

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

    /**
     * Re-read this preform under a row lock, inside the caller's transaction,
     * so a rule checked on it (status, payments, editable) still holds when
     * the change commits. Two taps on "Mark delivered", or a cancel and a
     * delivery at the same moment, then run one after the other and the
     * second sees what the first did. Loaded relations are dropped.
     */
    public function refreshLocked(): static
    {
        $fresh = static::withTrashed()->lockForUpdate()->whereKey($this->getKey())->firstOrFail();

        $this->setRawAttributes($fresh->getAttributes(), true);
        $this->setRelations([]);

        return $this;
    }

    /**
     * Whether money was ever moved onto or off this preform (voided moves
     * too). Such a preform keeps its customer.
     */
    public function hasTransfers(): bool
    {
        return $this->payments()
            ->whereIn('kind', [PaymentKind::TransferOut, PaymentKind::TransferIn])
            ->exists();
    }

    /**
     * Whether a pay on account shared this preform with others (voided too).
     * Its one receipt names them all, so such a preform keeps its customer.
     */
    public function sharesAccountPayment(): bool
    {
        return Payment::query()
            ->whereIn('account_payment_id', $this->payments()->reorder()->whereNotNull('account_payment_id')->select('account_payment_id'))
            ->where('preform_id', '!=', $this->id)
            ->exists();
    }

    /**
     * Whether a payment already on record (the first payment aside, which is
     * always dated the order date) was made before the given day, so the order
     * date can't move past it.
     */
    public function hasPaymentDatedBefore(string $date): bool
    {
        return $this->payments()
            ->counted()
            ->where('kind', '!=', PaymentKind::FirstPayment)
            ->whereDate('paid_on', '<', $date)
            ->exists();
    }

    public function displayNumber(): string
    {
        return '#'.$this->number;
    }

    /**
     * Adds `paid_total`: what the preform has been paid, net of refunds and
     * transfers, voided payments left out. The same rule as paidCents().
     *
     * @param  Builder<Preform>  $query
     */
    public function scopeWithPaid(Builder $query): void
    {
        $query->addSelect(['paid_total' => DB::table('payments')
            ->selectRaw('COALESCE(SUM('.PaymentKind::SIGNED_AMOUNT_SQL.'), 0)')
            ->whereColumn('payments.preform_id', 'preforms.id')
            ->whereNull('payments.voided_at')]);
    }

    /**
     * Net paid per preform as SQL, correlated to `preforms.id` (for sorting).
     */
    public const string PAID_SQL = '(SELECT COALESCE(SUM('.PaymentKind::SIGNED_AMOUNT_SQL.'), 0) FROM payments WHERE payments.preform_id = preforms.id AND payments.voided_at IS NULL)';

    /**
     * What is still owed as SQL (nothing on a cancelled preform), like owedCents().
     */
    public const string OWED_SQL = "(CASE WHEN preforms.status = 'cancelled' THEN 0 ELSE preforms.total - ".self::PAID_SQL.' END)';

    /**
     * What the preform has been paid, net of refunds and transfers (voided
     * payments don't count): from withPaid() or the loaded payments when
     * available, else from the database.
     */
    public function paidCents(): int
    {
        if (array_key_exists('paid_total', $this->attributes)) {
            return Money::toCents((string) $this->attributes['paid_total']);
        }

        $payments = $this->relationLoaded('payments') ? $this->payments : $this->payments()->get();

        return $payments->sum(fn (Payment $payment): int => $payment->signedCents());
    }

    public function paidAmount(): string
    {
        return Money::fromCents($this->paidCents());
    }

    /**
     * What the customer still owes on this preform. Nothing is owed on a
     * cancelled sale: what was paid on it is held (heldCents) until it is
     * refunded or moved to another preform.
     */
    public function owedCents(): int
    {
        return $this->isCancelled() ? 0 : Money::toCents($this->total) - $this->paidCents();
    }

    /**
     * Money paid on a cancelled preform that hasn't been refunded or moved yet.
     */
    public function heldCents(): int
    {
        return $this->isCancelled() ? max(0, $this->paidCents()) : 0;
    }

    public function remainingAmount(): string
    {
        return Money::fromCents($this->owedCents());
    }

    public function heldAmount(): string
    {
        return Money::fromCents($this->heldCents());
    }

    public function isCancelled(): bool
    {
        return $this->status === PreformStatus::Cancelled;
    }

    /**
     * Payments can be recorded on a live preform: not cancelled, not deleted.
     */
    public function acceptsPayments(): bool
    {
        return ! $this->trashed() && ! $this->isCancelled();
    }
}
