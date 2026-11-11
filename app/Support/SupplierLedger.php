<?php

namespace App\Support;

use App\Models\Supplier;
use App\Models\SupplierOrder;
use App\Models\SupplierPayment;
use Illuminate\Database\Eloquent\Collection;

/**
 * What we owe a supplier, like the paper ledger: every order and payment in
 * date order with a running balance.
 *
 * - An order is charged its total on its order date; if it was cancelled the
 *   charge is reversed on the cancellation date. Receiving it changes nothing.
 * - A payment takes its amount off. A voided payment stays in the list, struck
 *   through, and counts for nothing. Deleted orders don't appear at all.
 *
 * The final balance equals SupplierBalances' balance for the supplier. Entries
 * carry types and numbers rather than sentences, so the screen and the printed
 * statement translate them in their own language.
 *
 * @phpstan-type LedgerEntry array{date: string, type: string, order_id: int|null, order_number: string|null, voucher_number: string|null, method: string|null, method_note: string|null, note: string|null, is_advance: bool, amount: string, charge: string|null, payment: string|null, balance: string, voided: bool, void_reason: string|null, payment_id: int|null}
 */
class SupplierLedger
{
    private const array RANK = ['order_placed' => 0, 'payment' => 1, 'order_cancelled' => 2];

    /**
     * @return array{
     *     summary: array{ordered: string, paid: string, balance: string},
     *     orders: Collection<int, SupplierOrder>,
     *     payments: Collection<int, SupplierPayment>,
     *     entries: list<LedgerEntry>
     * }
     */
    public static function for(Supplier $supplier): array
    {
        $orders = SupplierOrder::query()
            ->where('supplier_id', $supplier->id)
            ->with(['customer', 'lines'])
            ->orderBy('ordered_on')
            ->orderBy('id')
            ->get();

        $payments = SupplierPayment::query()
            ->where('supplier_id', $supplier->id)
            ->with(['payer', 'voider'])
            ->orderByDesc('paid_on')
            ->orderByDesc('id')
            ->get();

        $ordered = $orders->reject->isCancelled()->sum(fn (SupplierOrder $order): int => Money::toCents($order->total));
        $paid = $payments->sum(fn (SupplierPayment $payment): int => $payment->countedCents());

        return [
            'summary' => [
                'ordered' => Money::fromCents($ordered),
                'paid' => Money::fromCents($paid),
                'balance' => Money::fromCents($ordered - $paid),
            ],
            'orders' => $orders->sortByDesc(fn (SupplierOrder $order): string => $order->ordered_on->toDateString().'-'.str_pad((string) $order->id, 12, '0', STR_PAD_LEFT))->values(),
            'payments' => $payments,
            'entries' => self::entries($orders, $payments),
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
        return match ($entry['type']) {
            'order_placed' => __('supplier_orders.ledger.order_placed', ['number' => $entry['order_number']]).self::voucher($entry),
            'order_cancelled' => __('supplier_orders.ledger.order_cancelled', ['number' => $entry['order_number']]),
            default => __('supplier_orders.ledger.'.($entry['is_advance'] ? 'advance' : 'payment'))
                .($entry['method'] !== null ? ' · '.__('supplier_orders.methods.'.$entry['method']) : '')
                .(filled($entry['method_note']) ? ' ('.$entry['method_note'].')' : ''),
        };
    }

    /**
     * @param  LedgerEntry  $entry
     */
    private static function voucher(array $entry): string
    {
        return filled($entry['voucher_number']) ? ' · '.__('fields.voucher_number').' '.$entry['voucher_number'] : '';
    }

    /**
     * @param  Collection<int, SupplierOrder>  $orders
     * @param  Collection<int, SupplierPayment>  $payments
     * @return list<LedgerEntry>
     */
    private static function entries(Collection $orders, Collection $payments): array
    {
        $rows = [];

        foreach ($orders as $order) {
            $rows[] = self::row('order_placed', $order->ordered_on->toDateString(), $order, charge: Money::toCents($order->total), sequence: $order->id);

            if ($order->isCancelled() && $order->cancelled_at !== null) {
                $rows[] = self::row('order_cancelled', $order->cancelled_at->toDateString(), $order, charge: -Money::toCents($order->total), sequence: $order->id);
            }
        }

        foreach ($payments as $payment) {
            $rows[] = self::row('payment', $payment->paid_on->toDateString(), null, payment: Money::toCents($payment->amount), sequence: $payment->id, record: $payment);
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
    private static function row(string $type, string $date, ?SupplierOrder $order = null, ?int $charge = null, ?int $payment = null, int $sequence = 0, ?SupplierPayment $record = null): array
    {
        return [
            'date' => $date,
            'type' => $type,
            'order_id' => $order?->id,
            'order_number' => $order?->displayNumber(),
            'voucher_number' => $order?->voucher_number,
            'method' => $record?->method->value,
            'method_note' => $record?->method_note,
            'note' => $record?->note,
            'is_advance' => $record->is_advance ?? false,
            // The row's own amount (before the sign), for display.
            'amount' => $record->amount ?? Money::fromCents(abs($charge ?? 0)),
            'charge' => $charge === null ? null : Money::fromCents($charge),
            'payment' => $payment === null ? null : Money::fromCents($payment),
            'voided' => $record?->isVoided() ?? false,
            'void_reason' => $record?->void_reason,
            'payment_id' => $record?->id,
            'sequence' => $sequence,
            'charge_cents' => $charge,
            'payment_cents' => $payment,
        ];
    }
}
