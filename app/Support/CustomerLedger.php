<?php

namespace App\Support;

use App\Enums\PaymentKind;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\Preform;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;

/**
 * A customer's account like the paper ledger: every charge and payment in
 * date order with a running balance, plus the figures per preform.
 *
 * - A preform is charged its total on its order date; if it was cancelled,
 *   the charge is reversed on the cancellation date.
 * - Money received is a payment; a refund is a negative payment (the balance
 *   goes back up); a transfer between two of the customer's preforms is one
 *   line that changes nothing.
 * - A voided payment stays in the list, struck through, and counts for nothing.
 *
 * The final balance equals CustomerBalances' remaining for the customer.
 * Entries carry types and numbers rather than sentences, so the screen and the
 * printed statement translate them in their own language.
 *
 * @phpstan-type LedgerEntry array{date: string, type: string, preform_id: int, preform_number: int, other_number: int|null, kind: string|null, method: string|null, note: string|null, amount: string|null, charge: string|null, payment: string|null, balance: string, voided: bool, void_reason: string|null, payment_id: int|null, receipt_number: int|null}
 */
class CustomerLedger
{
    private const array RANK = ['preform_created' => 0, 'payment' => 1, 'transfer' => 1, 'preform_cancelled' => 2, 'refund' => 3];

    /**
     * @return array{
     *     summary: array{ordered: string, paid: string, remaining: string, held: string},
     *     preforms: Collection<int, Preform>,
     *     payments: SupportCollection<int, Payment>,
     *     entries: list<LedgerEntry>
     * }
     */
    public static function for(Customer $customer): array
    {
        $preforms = Preform::query()
            ->where('customer_id', $customer->id)
            ->with(['payments' => fn ($payments) => $payments->with(['receiver', 'voider', 'related.preform'])])
            ->orderBy('order_date')
            ->orderBy('number')
            ->get();

        $payments = $preforms->flatMap(fn (Preform $preform) => $preform->payments->each(fn (Payment $payment) => $payment->setRelation('preform', $preform)))
            ->sortByDesc(fn (Payment $payment): string => $payment->paid_on->toDateString().'-'.str_pad((string) $payment->id, 12, '0', STR_PAD_LEFT))
            ->values();

        $ordered = $preforms->reject->isCancelled()->sum(fn (Preform $preform): int => Money::toCents($preform->total));
        $paid = $preforms->sum(fn (Preform $preform): int => $preform->paidCents());

        return [
            'summary' => [
                'ordered' => Money::fromCents($ordered),
                'paid' => Money::fromCents($paid),
                'remaining' => Money::fromCents($ordered - $paid),
                'held' => Money::fromCents($preforms->sum(fn (Preform $preform): int => $preform->heldCents())),
            ],
            'preforms' => $preforms,
            'payments' => $payments,
            'entries' => self::entries($preforms),
        ];
    }

    /**
     * One entry in words, in the current language (the printed statement; the
     * screen uses the same keys).
     *
     * @param  LedgerEntry  $entry
     */
    public static function describe(array $entry): string
    {
        $number = '#'.$entry['preform_number'];

        return match ($entry['type']) {
            'preform_created' => __('customer_accounts.ledger.preform_created', ['number' => $number]),
            'preform_cancelled' => __('customer_accounts.ledger.preform_cancelled', ['number' => $number]),
            'refund' => __('customer_accounts.ledger.refund', ['number' => $number]),
            'transfer' => __('customer_accounts.ledger.transfer', [
                'amount' => PrintFormat::money($entry['amount']),
                'from' => $number,
                'to' => '#'.$entry['other_number'],
            ]),
            default => __('customer_accounts.ledger.'.($entry['kind'] === PaymentKind::FirstPayment->value ? 'first_payment' : 'installment'), ['number' => $number])
                .($entry['method'] !== null ? ' · '.__('preforms.methods.'.$entry['method']) : ''),
        };
    }

    /**
     * @param  Collection<int, Preform>  $preforms
     * @return list<LedgerEntry>
     */
    private static function entries(Collection $preforms): array
    {
        $rows = [];

        foreach ($preforms as $preform) {
            $rows[] = self::row($preform, 'preform_created', $preform->order_date->toDateString(), charge: Money::toCents($preform->total), sequence: 0);

            if ($preform->isCancelled() && $preform->cancelled_at !== null) {
                $rows[] = self::row($preform, 'preform_cancelled', $preform->cancelled_at->toDateString(), charge: -Money::toCents($preform->total), sequence: 0);
            }

            foreach ($preform->payments as $payment) {
                // A transfer is shown once, from the preform the money left.
                if ($payment->kind === PaymentKind::TransferIn) {
                    continue;
                }

                $type = match ($payment->kind) {
                    PaymentKind::Refund => 'refund',
                    PaymentKind::TransferOut => 'transfer',
                    default => 'payment',
                };
                $cents = Money::toCents($payment->amount);

                $rows[] = self::row(
                    $preform,
                    $type,
                    $payment->paid_on->toDateString(),
                    payment: match ($type) {
                        'refund' => -$cents,
                        'transfer' => null,
                        default => $cents,
                    },
                    sequence: $payment->id,
                    record: $payment,
                );
            }
        }

        usort($rows, fn (array $a, array $b): int => [$a['date'], self::RANK[$a['type']], $a['sequence']] <=> [$b['date'], self::RANK[$b['type']], $b['sequence']]);

        $balance = 0;
        $entries = [];

        foreach ($rows as $row) {
            if (! $row['voided']) {
                $balance += ($row['charge_cents'] ?? 0) - ($row['payment_cents'] ?? 0);
            }

            unset($row['sequence'], $row['charge_cents'], $row['payment_cents']);
            $row['balance'] = Money::fromCents($balance);
            $entries[] = $row;
        }

        /** @var list<LedgerEntry> $entries */
        return $entries;
    }

    /**
     * @return array<string, mixed>
     */
    private static function row(Preform $preform, string $type, string $date, ?int $charge = null, ?int $payment = null, int $sequence = 0, ?Payment $record = null): array
    {
        return [
            'date' => $date,
            'type' => $type,
            'preform_id' => $preform->id,
            'preform_number' => $preform->number,
            'other_number' => $record?->related?->preform?->number,
            'kind' => $record?->kind->value,
            'method' => $record?->method?->value,
            'note' => $record?->note,
            // The payment's own amount (a transfer shows it in its description).
            'amount' => $record?->amount,
            'charge' => $charge === null ? null : Money::fromCents($charge),
            'payment' => $payment === null ? null : Money::fromCents($payment),
            'voided' => $record?->isVoided() ?? false,
            'void_reason' => $record?->void_reason,
            'payment_id' => $record?->id,
            'receipt_number' => $record?->displayReceiptNumber(),
            'sequence' => $sequence,
            'charge_cents' => $charge,
            'payment_cents' => $payment,
        ];
    }
}
