<?php

namespace App\Models;

use App\Enums\PaymentKind;
use App\Enums\PaymentMethod;
use Database\Factories\PaymentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Money received against a preform. Only first payments exist for now;
 * instalments and refunds arrive with customer accounts (Phase 2).
 *
 * Payments are never hard-deleted. A corrected first payment keeps its row,
 * at $0 when it is taken back, and the change stays in the activity log.
 *
 * @property int $id
 * @property int $preform_id
 * @property int $customer_id
 * @property PaymentKind $kind
 * @property string $amount
 * @property PaymentMethod $method
 * @property Carbon $paid_on
 * @property int|null $received_by
 * @property string|null $note
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Preform $preform
 * @property-read Customer $customer
 * @property-read User|null $receiver
 */
#[Fillable(['customer_id', 'kind', 'amount', 'method', 'paid_on', 'received_by', 'note'])]
class Payment extends Model
{
    /** @use HasFactory<PaymentFactory> */
    use HasFactory, LogsActivity;

    protected static function booted(): void
    {
        static::deleting(function (): never {
            throw new LogicException('Payments are never deleted.');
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
            'kind' => PaymentKind::class,
            'amount' => 'decimal:2',
            'method' => PaymentMethod::class,
            'paid_on' => 'date:Y-m-d',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('payments')
            ->logOnly(['customer_id', 'amount', 'method', 'paid_on', 'note'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    /**
     * @return BelongsTo<Preform, $this>
     */
    public function preform(): BelongsTo
    {
        return $this->belongsTo(Preform::class)->withTrashed();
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
    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by')->withTrashed();
    }
}
