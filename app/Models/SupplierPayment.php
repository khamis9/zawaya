<?php

namespace App\Models;

use App\Enums\SupplierPaymentMethod;
use App\Support\Money;
use Carbon\CarbonInterface;
use Database\Factories\SupplierPaymentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Money paid to a supplier. Never deleted: a mistake is voided, stays on record
 * struck through, and stops counting. A payment above what we owe is an advance
 * (`is_advance`, ticked on purpose).
 *
 * @property int $id
 * @property int $supplier_id
 * @property string $amount
 * @property SupplierPaymentMethod $method
 * @property string|null $method_note
 * @property Carbon $paid_on
 * @property string|null $note
 * @property bool $is_advance
 * @property int|null $paid_by
 * @property CarbonInterface|null $voided_at
 * @property int|null $voided_by
 * @property string|null $void_reason
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Supplier $supplier
 * @property-read User|null $payer
 * @property-read User|null $voider
 */
#[Fillable(['supplier_id', 'amount', 'method', 'method_note', 'paid_on', 'note', 'is_advance', 'paid_by'])]
class SupplierPayment extends Model
{
    /** @use HasFactory<SupplierPaymentFactory> */
    use HasFactory, LogsActivity;

    protected static function booted(): void
    {
        static::deleting(function (): never {
            throw new LogicException('Supplier payments are never deleted.');
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'method' => SupplierPaymentMethod::class,
            'paid_on' => 'date:Y-m-d',
            'is_advance' => 'boolean',
            'voided_at' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('supplier_payments')
            ->logOnly(['supplier_id', 'amount', 'method', 'method_note', 'paid_on', 'note', 'is_advance'])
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
     * @return BelongsTo<User, $this>
     */
    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by')->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by')->withTrashed();
    }

    /**
     * Payments that count (not voided).
     *
     * @param  Builder<SupplierPayment>  $query
     */
    public function scopeCounted(Builder $query): void
    {
        $query->whereNull('supplier_payments.voided_at');
    }

    public function isVoided(): bool
    {
        return $this->voided_at !== null;
    }

    /**
     * What this row takes off the balance; 0 once voided.
     */
    public function countedCents(): int
    {
        return $this->isVoided() ? 0 : Money::toCents($this->amount);
    }
}
