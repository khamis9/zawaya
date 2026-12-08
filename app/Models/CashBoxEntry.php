<?php

namespace App\Models;

use App\Enums\CashBoxEntryType;
use App\Enums\PaymentMethod;
use App\Support\Money;
use Carbon\CarbonInterface;
use Database\Factories\CashBoxEntryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use LogicException;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A manual line in the cash box. Never deleted: a mistake is voided and stays
 * on record, struck through. An advance stays open on its employee until
 * returned (in parts if need be) by entries pointing at it with `advance_id`.
 *
 * @property int $id
 * @property CashBoxEntryType $type
 * @property string $direction
 * @property PaymentMethod $method
 * @property string $amount
 * @property Carbon $entry_date
 * @property string|null $category
 * @property int|null $employee_id
 * @property int|null $advance_id
 * @property string|null $paid_to
 * @property string|null $note
 * @property int|null $voucher_number
 * @property int|null $created_by
 * @property CarbonInterface|null $voided_at
 * @property int|null $voided_by
 * @property string|null $void_reason
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Employee|null $employee
 * @property-read CashBoxEntry|null $advance
 * @property-read User|null $creator
 * @property-read string|null $returned_sum
 */
#[Fillable(['type', 'direction', 'method', 'amount', 'entry_date', 'category', 'employee_id', 'advance_id', 'paid_to', 'note', 'created_by'])]
class CashBoxEntry extends Model
{
    /** @use HasFactory<CashBoxEntryFactory> */
    use HasFactory, LogsActivity;

    protected static function booted(): void
    {
        static::deleting(function (): never {
            throw new LogicException('Cash box entries are never deleted.');
        });
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'type' => CashBoxEntryType::class,
            'method' => PaymentMethod::class,
            'amount' => 'decimal:2',
            'entry_date' => 'date:Y-m-d',
            'voided_at' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('cash_box')
            ->logOnly(['type', 'direction', 'method', 'amount', 'entry_date', 'category', 'employee_id', 'advance_id', 'paid_to', 'note'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    /**
     * @return BelongsTo<CashBoxEntry, $this>
     */
    public function advance(): BelongsTo
    {
        return $this->belongsTo(self::class, 'advance_id');
    }

    /**
     * @return HasMany<CashBoxEntry, $this>
     */
    public function returns(): HasMany
    {
        return $this->hasMany(self::class, 'advance_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    /**
     * @param  Builder<CashBoxEntry>  $query
     */
    public function scopeCounted(Builder $query): void
    {
        $query->whereNull('cash_box_entries.voided_at');
    }

    public function isVoided(): bool
    {
        return $this->voided_at !== null;
    }

    /**
     * What is still open on an advance, in cents (returns that are voided don't count).
     */
    public function openCents(): int
    {
        $returned = (int) $this->returns()->whereNull('voided_at')->get(['amount'])->sum(fn (self $row): int => Money::toCents($row->amount));

        return Money::toCents($this->amount) - $returned;
    }
}
