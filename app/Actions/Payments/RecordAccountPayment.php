<?php

namespace App\Actions\Payments;

use App\Enums\PaymentMethod;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\Preform;
use App\Models\User;
use App\Support\Money;
use App\Support\PrintFormat;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Pay on account: one amount spread over the customer's preforms that still
 * owe. Each share is an ordinary instalment (RecordPayment) and the rows are
 * linked by a group id with one receipt number. All of it is saved, or none.
 *
 * The receipt's figures are stored on the rows as they are now, so a reprint
 * never changes.
 *
 * @phpstan-type Allocation array{preform_id: int, amount: string|null}
 */
class RecordAccountPayment
{
    /**
     * @param  list<Allocation>|null  $allocations  what goes to each preform; null splits oldest first
     * @return Collection<int, Payment>
     */
    public static function handle(
        Customer $customer,
        string $amount,
        PaymentMethod $method,
        string $paidOn,
        ?string $note,
        User $actor,
        ?array $allocations = null,
        ?string $nextPaymentOn = null,
    ): Collection {
        return DB::transaction(function () use ($customer, $amount, $method, $paidOn, $note, $actor, $allocations, $nextPaymentOn): Collection {
            // Every preform of the customer, in id order like every money write.
            $preforms = Preform::query()->where('customer_id', $customer->id)->orderBy('id')->lockForUpdate()->get();

            $payable = $preforms
                ->filter(fn (Preform $preform): bool => self::isPayable($preform))
                ->sortBy([['order_date', 'asc'], ['number', 'asc']])
                ->keyBy('id');

            $cents = Money::toCents($amount);
            $owed = (int) $payable->sum(fn (Preform $preform): int => $preform->owedCents());

            if ($cents <= 0) {
                throw ValidationException::withMessages(['amount' => __('payments.errors.amount_required')]);
            }

            if ($cents > $owed) {
                throw ValidationException::withMessages(['amount' => __('payments.errors.more_than_owed', [
                    'amount' => PrintFormat::money(Money::fromCents($owed)),
                ])]);
            }

            $shares = self::shares($payable, $cents, $allocations);
            $groupId = (string) Str::uuid();
            $payments = collect();

            foreach ($payable as $preform) {
                if (! isset($shares[$preform->id])) {
                    continue;
                }

                $payments->push(RecordPayment::handle(
                    $preform,
                    Money::fromCents($shares[$preform->id]['cents']),
                    $method,
                    $paidOn,
                    $note,
                    $actor,
                    field: $shares[$preform->id]['field'],
                    accountPaymentId: $groupId,
                ));
            }

            if ($nextPaymentOn !== null) {
                $preforms
                    ->filter(fn (Preform $preform): bool => self::isPayable($preform))
                    ->each(fn (Preform $preform) => $preform->update(['next_payment_on' => $nextPaymentOn]));
            }

            self::keepReceipt($payments, $preforms, $cents, $nextPaymentOn);

            return $payments;
        });
    }

    private static function isPayable(Preform $preform): bool
    {
        return $preform->acceptsPayments() && $preform->owedCents() > 0;
    }

    /**
     * What each preform takes, by preform id, with the input field its errors
     * belong to. Each share's own limits are checked by RecordPayment.
     *
     * @param  Collection<int, Preform>  $payable  oldest first, keyed by id
     * @param  list<Allocation>|null  $allocations
     * @return array<int, array{cents: int, field: string}>
     */
    private static function shares(Collection $payable, int $cents, ?array $allocations): array
    {
        $shares = [];

        if ($allocations === null) {
            $left = $cents;

            foreach ($payable as $preform) {
                $share = min($left, $preform->owedCents());

                if ($share > 0) {
                    $shares[$preform->id] = ['cents' => $share, 'field' => 'amount'];
                    $left -= $share;
                }
            }

            return $shares;
        }

        foreach ($allocations as $index => $allocation) {
            $share = Money::toCents($allocation['amount'] ?? '0');

            if ($share === 0) {
                continue;
            }

            if (! $payable->has($allocation['preform_id'])) {
                throw ValidationException::withMessages(["allocations.$index.amount" => __('payments.errors.not_payable')]);
            }

            $shares[$allocation['preform_id']] = ['cents' => $share, 'field' => "allocations.$index.amount"];
        }

        if (array_sum(array_column($shares, 'cents')) !== $cents) {
            throw ValidationException::withMessages(['allocations' => __('payments.errors.split_mismatch', [
                'amount' => PrintFormat::money(Money::fromCents($cents)),
            ])]);
        }

        return $shares;
    }

    /**
     * Store the receipt's figures on every row of the group.
     *
     * @param  Collection<int, Payment>  $payments
     * @param  Collection<int, Preform>  $preforms  all of the customer's
     */
    private static function keepReceipt(Collection $payments, Collection $preforms, int $cents, ?string $nextPaymentOn): void
    {
        $receipt = [
            'number' => $payments->firstOrFail()->receipt_number,
            'amount' => Money::fromCents($cents),
            'remaining_total' => Money::fromCents((int) $preforms
                ->filter(fn (Preform $preform): bool => self::isPayable($preform))
                ->sum(fn (Preform $preform): int => $preform->owedCents())),
            'next_payment_on' => $nextPaymentOn,
            'lines' => $payments->map(function (Payment $payment) use ($preforms): array {
                $preform = $preforms->firstOrFail('id', $payment->preform_id);

                return [
                    'payment_id' => $payment->id,
                    'number' => $preform->number,
                    'applied' => $payment->amount,
                    'remaining_after' => Money::fromCents($preform->owedCents()),
                ];
            })->values()->all(),
        ];

        $payments->each(fn (Payment $payment) => $payment->forceFill(['account_receipt' => $receipt])->saveQuietly());
    }
}
