<?php

namespace App\Models;

use App\Actions\TakeDocumentNumber;
use App\Enums\PaymentKind;
use App\Enums\PaymentMethod;
use App\Support\Money;
use Carbon\CarbonInterface;
use Database\Factories\PaymentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use LogicException;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Money against a preform: received (first payment, instalment), given back
 * (refund) or moved to another preform of the same customer (a transfer: two
 * linked rows, out and in). `PaymentKind::sign()` says how each row counts.
 *
 * Payments are never deleted. A mistake is voided: the row stays, shown struck
 * through, and no longer counts. A first payment edited from the preform form
 * keeps its row (at $0 when taken back); the change stays in the activity log.
 *
 * @property int $id
 * @property int $preform_id
 * @property int $customer_id
 * @property PaymentKind $kind
 * @property string $amount
 * @property PaymentMethod|null $method
 * @property Carbon $paid_on
 * @property int|null $received_by
 * @property string|null $note
 * @property CarbonInterface|null $voided_at
 * @property int|null $voided_by
 * @property string|null $void_reason
 * @property int|null $related_payment_id
 * @property int|null $receipt_number
 * @property string|null $account_payment_id
 * @property array{number: int, amount: string, remaining_total: string, next_payment_on: string|null, lines: list<array{payment_id: int, number: int, applied: string, remaining_after: string}>}|null $account_receipt
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Preform $preform
 * @property-read Customer $customer
 * @property-read User|null $receiver
 * @property-read User|null $voider
 * @property-read Payment|null $related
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

        // Money that changed hands gets the next receipt number, inside the
        // transaction that saves it (a rollback gives the number back). A pay
        // on account is one receipt: only its first row takes a number.
        static::saving(function (Payment $payment): void {
            if ($payment->receipt_number === null && $payment->kind->hasReceipt() && Money::toCents($payment->amount) > 0 && ! $payment->groupIsNumbered()) {
                $payment->receipt_number = TakeDocumentNumber::handle('receipts');
            }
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
            'voided_at' => 'datetime',
            'receipt_number' => 'integer',
            'account_receipt' => 'array',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('payments')
            ->logOnly(['customer_id', 'kind', 'amount', 'method', 'paid_on', 'note'])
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

    /**
     * @return BelongsTo<User, $this>
     */
    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by')->withTrashed();
    }

    /**
     * The other half of a transfer.
     *
     * @return BelongsTo<Payment, $this>
     */
    public function related(): BelongsTo
    {
        return $this->belongsTo(Payment::class, 'related_payment_id');
    }

    /**
     * The payments someone without customer accounts sees on a preform: the
     * first payment, while it counts. Instalments, refunds, transfers and
     * voided payments are for customer accounts (isShownWithoutAccounts() is
     * the same rule for one row).
     *
     * @param  Builder<Payment>  $query
     */
    public function scopeShownWithoutAccounts(Builder $query): void
    {
        $query->whereNull('payments.voided_at')->where('payments.kind', PaymentKind::FirstPayment);
    }

    public function isShownWithoutAccounts(): bool
    {
        return ! $this->isVoided() && $this->kind === PaymentKind::FirstPayment;
    }

    /**
     * Payments that count (not voided).
     *
     * @param  Builder<Payment>  $query
     */
    public function scopeCounted(Builder $query): void
    {
        $query->whereNull('payments.voided_at');
    }

    public function isVoided(): bool
    {
        return $this->voided_at !== null;
    }

    /**
     * What this row adds to (or takes from) the preform's paid amount; 0 once voided.
     */
    public function signedCents(): int
    {
        return $this->isVoided() ? 0 : $this->kind->sign() * Money::toCents($this->amount);
    }

    /**
     * What the preform still owed right after this payment, in cents: its
     * total less every counted payment recorded up to this one, so an old
     * receipt keeps showing the balance of its day. Nothing is owed on a
     * preform that was cancelled before this payment.
     */
    public function remainingAfterCents(): int
    {
        $preform = $this->preform;

        if ($preform->isCancelled() && $preform->cancelled_at !== null && $preform->cancelled_at->lte($this->created_at)) {
            return 0;
        }

        $paid = (string) DB::table('payments')
            ->where('preform_id', $this->preform_id)
            ->where('id', '<=', $this->id)
            ->whereNull('voided_at')
            ->sum(DB::raw(PaymentKind::SIGNED_AMOUNT_SQL));

        return Money::toCents($preform->total) - Money::toCents($paid);
    }

    public function hasPrintableReceipt(): bool
    {
        return $this->kind->hasReceipt() && $this->displayReceiptNumber() !== null && Money::toCents($this->amount) > 0;
    }

    /**
     * The number on this payment's receipt: its own, or the one it shares with
     * the rest of its pay on account.
     */
    public function displayReceiptNumber(): ?int
    {
        return $this->receipt_number ?? $this->account_receipt['number'] ?? null;
    }

    /**
     * Whether another row of the same pay on account already has the number.
     */
    private function groupIsNumbered(): bool
    {
        return $this->account_payment_id !== null && self::query()
            ->where('account_payment_id', $this->account_payment_id)
            ->whereNotNull('receipt_number')
            ->exists();
    }
}
