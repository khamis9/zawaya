<?php

namespace App\Support;

use App\Enums\CashBoxEntryType;
use App\Enums\PaymentKind;
use App\Enums\PaymentMethod;
use App\Enums\SupplierPaymentMethod;
use App\Models\CashBoxClosing;
use App\Models\CashBoxEntry;
use App\Models\Payment;
use App\Models\SupplierPayment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The cash box, derived like the customer ledger: nothing is copied. Money in
 * is what customers paid (first payments and instalments), money out is what
 * was refunded to customers and paid to suppliers, both by cash or Whish, plus
 * the manual entries. Voided rows are listed but count for nothing; transfers
 * between preforms never touch the box; a supplier paid "other" is not in it.
 *
 * @phpstan-type BoxRow array{key: string, source: string, type: string, id: int, date: string, at: string, direction: string, method: string, amount: string, party: string|null, detail: string|null, employee_id: int|null, note: string|null, voided: bool, void_reason: string|null, link: string|null, voucher_url: string|null, can_void: bool}
 */
class CashBox
{
    /** Suggested expense categories (keys; a person may also type their own). */
    public const array CATEGORIES = ['stationery', 'transport', 'salaries', 'maintenance', 'utilities', 'other'];

    /** The two places money can be. */
    private const array METHODS = ['cash', 'whish'];

    public const int PER_PAGE = 40;

    /**
     * The balances now, or at the end of a day (`$upTo`, yyyy-MM-dd).
     *
     * @return array{cash: string, whish: string, total: string, open_advances: string}
     */
    public static function balances(?string $upTo = null): array
    {
        $byMethod = ['cash' => 0, 'whish' => 0];

        $received = Payment::query()
            ->whereNull('voided_at')
            ->whereIn('kind', [PaymentKind::FirstPayment->value, PaymentKind::Installment->value])
            ->whereIn('method', self::METHODS)
            ->when($upTo, fn ($query) => $query->where('paid_on', '<=', $upTo))
            ->selectRaw('method, SUM(amount) AS total')->groupBy('method')->pluck('total', 'method');

        $refunded = Payment::query()
            ->whereNull('voided_at')
            ->where('kind', PaymentKind::Refund->value)
            ->whereIn('method', self::METHODS)
            ->when($upTo, fn ($query) => $query->where('paid_on', '<=', $upTo))
            ->selectRaw('method, SUM(amount) AS total')->groupBy('method')->pluck('total', 'method');

        $suppliers = SupplierPayment::query()->counted()
            ->whereIn('method', self::METHODS)
            ->when($upTo, fn ($query) => $query->where('paid_on', '<=', $upTo))
            ->selectRaw('method, SUM(amount) AS total')->groupBy('method')->pluck('total', 'method');

        $entries = CashBoxEntry::query()->counted()
            ->when($upTo, fn ($query) => $query->where('entry_date', '<=', $upTo))
            ->selectRaw("method, SUM(CASE WHEN direction = 'in' THEN amount ELSE -amount END) AS total")
            ->groupBy('method')->pluck('total', 'method');

        foreach (self::METHODS as $method) {
            $byMethod[$method] = Money::toCents((string) ($received[$method] ?? '0'))
                - Money::toCents((string) ($refunded[$method] ?? '0'))
                - Money::toCents((string) ($suppliers[$method] ?? '0'))
                + Money::toCents((string) ($entries[$method] ?? '0'));
        }

        return [
            'cash' => Money::fromCents($byMethod['cash']),
            'whish' => Money::fromCents($byMethod['whish']),
            'total' => Money::fromCents($byMethod['cash'] + $byMethod['whish']),
            'open_advances' => Money::fromCents(self::openAdvancesCents()),
        ];
    }

    /**
     * What employees still owe from advances, in cents.
     */
    public static function openAdvancesCents(): int
    {
        return self::advances()->sum(fn (array $advance): int => Money::toCents($advance['open']));
    }

    /**
     * Live advances with what was returned and what is open, oldest first.
     *
     * @return Collection<int, array{id: int, employee_id: int, employee_name: string, date: string, method: string, amount: string, returned: string, open: string, note: string|null}>
     */
    public static function advances(?int $employeeId = null, bool $onlyOpen = false): Collection
    {
        $advances = CashBoxEntry::query()->counted()
            ->where('type', CashBoxEntryType::Advance->value)
            ->when($employeeId !== null, fn ($query) => $query->where('employee_id', $employeeId))
            ->with('employee')
            ->withSum(['returns as returned_sum' => fn ($query) => $query->whereNull('voided_at')], 'amount')
            ->orderBy('entry_date')->orderBy('id')
            ->get();

        $rows = $advances->map(function (CashBoxEntry $advance): array {
            $returned = Money::toCents((string) ($advance->returned_sum ?? '0'));

            return [
                'id' => $advance->id,
                'employee_id' => (int) $advance->employee_id,
                'employee_name' => (string) $advance->employee?->full_name,
                'date' => $advance->entry_date->toDateString(),
                'method' => $advance->method->value,
                'amount' => $advance->amount,
                'returned' => Money::fromCents($returned),
                'open' => Money::fromCents(Money::toCents($advance->amount) - $returned),
                'note' => $advance->note,
            ];
        });

        if ($onlyOpen) {
            $rows = $rows->filter(fn (array $row): bool => Money::toCents($row['open']) > 0);
        }

        return $rows->values();
    }

    /**
     * The chronological log, newest first: customer payments and refunds,
     * supplier payments and manual entries, filtered.
     *
     * @param  array{from?: string|null, to?: string|null, direction?: string|null, method?: string|null, type?: string|null, employee?: int|null}  $filters
     * @return Collection<int, BoxRow>
     */
    public static function rows(array $filters, User $viewer): Collection
    {
        $from = $filters['from'] ?? null;
        $to = $filters['to'] ?? null;
        $canSeeCustomers = $viewer->can('customer_accounts.view');
        $canSeeSuppliers = $viewer->can('suppliers.view');

        $rows = collect();

        Payment::query()
            ->whereIn('kind', [PaymentKind::FirstPayment->value, PaymentKind::Installment->value, PaymentKind::Refund->value])
            ->whereIn('method', self::METHODS)
            ->when($from, fn ($query) => $query->where('paid_on', '>=', $from))
            ->when($to, fn ($query) => $query->where('paid_on', '<=', $to))
            ->with(['customer', 'preform'])
            ->get()
            ->each(function (Payment $payment) use ($rows, $canSeeCustomers): void {
                $refund = $payment->kind === PaymentKind::Refund;

                $rows->push([
                    'key' => 'payment-'.$payment->id,
                    'source' => $refund ? 'refund' : 'customer_payment',
                    'type' => $refund ? 'refund' : 'customer_payment',
                    'id' => $payment->id,
                    'date' => $payment->paid_on->toDateString(),
                    'at' => (string) $payment->created_at?->toIso8601String(),
                    'direction' => $refund ? 'out' : 'in',
                    'method' => (string) $payment->method?->value,
                    'amount' => $payment->amount,
                    'party' => $payment->customer->name,
                    'detail' => '#'.$payment->preform->number,
                    'employee_id' => null,
                    'note' => $payment->note,
                    'voided' => $payment->isVoided(),
                    'void_reason' => $payment->void_reason,
                    'link' => $canSeeCustomers ? route('customer-accounts.show', $payment->customer_id, absolute: false) : null,
                    'voucher_url' => $refund ? route('print.cash-voucher', ['refund', $payment->id], absolute: false) : null,
                    'can_void' => false,
                ]);
            });

        SupplierPayment::query()
            ->whereIn('method', [SupplierPaymentMethod::Cash->value, SupplierPaymentMethod::Whish->value])
            ->when($from, fn ($query) => $query->where('paid_on', '>=', $from))
            ->when($to, fn ($query) => $query->where('paid_on', '<=', $to))
            ->with('supplier')
            ->get()
            ->each(function (SupplierPayment $payment) use ($rows, $canSeeSuppliers): void {
                $rows->push([
                    'key' => 'supplier-payment-'.$payment->id,
                    'source' => 'supplier_payment',
                    'type' => 'supplier_payment',
                    'id' => $payment->id,
                    'date' => $payment->paid_on->toDateString(),
                    'at' => (string) $payment->created_at?->toIso8601String(),
                    'direction' => 'out',
                    'method' => $payment->method->value,
                    'amount' => $payment->amount,
                    'party' => $payment->supplier->name,
                    'detail' => null,
                    'employee_id' => null,
                    'note' => $payment->note,
                    'voided' => $payment->isVoided(),
                    'void_reason' => $payment->void_reason,
                    'link' => $canSeeSuppliers ? route('suppliers.show', $payment->supplier_id, absolute: false) : null,
                    'voucher_url' => route('print.cash-voucher', ['supplier-payment', $payment->id], absolute: false),
                    'can_void' => false,
                ]);
            });

        $canSeeEmployees = $viewer->can('employees.view');
        $canManage = $viewer->can('cash_box.manage');

        CashBoxEntry::query()
            ->when($from, fn ($query) => $query->where('entry_date', '>=', $from))
            ->when($to, fn ($query) => $query->where('entry_date', '<=', $to))
            ->with('employee')
            ->get()
            ->each(function (CashBoxEntry $entry) use ($rows, $canSeeEmployees, $canManage): void {
                $rows->push([
                    'key' => 'entry-'.$entry->id,
                    'source' => 'entry',
                    'type' => $entry->type->value,
                    'id' => $entry->id,
                    'date' => $entry->entry_date->toDateString(),
                    'at' => (string) $entry->created_at?->toIso8601String(),
                    'direction' => $entry->direction,
                    'method' => $entry->method->value,
                    'amount' => $entry->amount,
                    'party' => $entry->employee_id !== null ? $entry->employee->full_name : $entry->paid_to,
                    'detail' => $entry->category,
                    'employee_id' => $entry->employee_id,
                    'note' => $entry->note,
                    'voided' => $entry->isVoided(),
                    'void_reason' => $entry->void_reason,
                    'link' => $canSeeEmployees && $entry->employee_id !== null ? route('employees.show', $entry->employee_id, absolute: false) : null,
                    'voucher_url' => $entry->type->hasVoucher() ? route('print.cash-voucher', ['entry', $entry->id], absolute: false) : null,
                    'can_void' => $canManage && ! $entry->isVoided(),
                ]);
            });

        $direction = $filters['direction'] ?? null;
        $method = $filters['method'] ?? null;
        $type = $filters['type'] ?? null;
        $employee = $filters['employee'] ?? null;

        if (in_array($direction, ['in', 'out'], true)) {
            $rows = $rows->where('direction', $direction);
        }

        if (in_array($method, self::METHODS, true)) {
            $rows = $rows->where('method', $method);
        }

        if ($type !== null) {
            $rows = $rows->where('type', $type);
        }

        if ($employee !== null) {
            $rows = $rows->where('employee_id', $employee);
        }

        return $rows
            ->sortByDesc(fn (array $row): string => $row['date'].'|'.$row['at'].'|'.str_pad((string) $row['id'], 12, '0', STR_PAD_LEFT))
            ->values();
    }

    /**
     * An expense category in words: a suggested one is translated, a typed one is shown as typed.
     */
    public static function categoryLabel(?string $category): string
    {
        if ($category === null || $category === '') {
            return '';
        }

        return in_array($category, self::CATEGORIES, true) ? __('cash_box.categories.'.$category) : $category;
    }

    /**
     * Every value the "type" filter accepts.
     *
     * @return list<string>
     */
    public static function typeFilters(): array
    {
        return ['customer_payment', 'refund', 'supplier_payment', ...CashBoxEntryType::values()];
    }

    /**
     * @return list<string>
     */
    public static function methods(): array
    {
        return array_map(fn (PaymentMethod $method): string => $method->value, PaymentMethod::cases());
    }

    /**
     * The latest day before today that had money movements and was never
     * closed, or null when the last such day is closed (or there is none).
     */
    public static function unclosedDay(): ?string
    {
        $today = now()->toDateString();

        $dates = array_filter([
            Payment::query()->whereNull('voided_at')->whereIn('method', self::METHODS)
                ->whereIn('kind', [PaymentKind::FirstPayment->value, PaymentKind::Installment->value, PaymentKind::Refund->value])
                ->where('paid_on', '<', $today)->max('paid_on'),
            SupplierPayment::query()->counted()->whereIn('method', self::METHODS)->where('paid_on', '<', $today)->max('paid_on'),
            CashBoxEntry::query()->counted()->where('entry_date', '<', $today)->max('entry_date'),
        ]);

        if ($dates === []) {
            return null;
        }

        $last = substr((string) max($dates), 0, 10);

        return CashBoxClosing::query()->whereDate('closing_date', $last)->exists() ? null : $last;
    }

    /**
     * One day on paper: balances at the start and end, and what moved in
     * between, grouped (customer payments, refunds, supplier payments,
     * expenses by category, advances, returns, deposits, adjustments).
     * Voided rows are left out.
     *
     * @return array{date: string, opening: array{cash: string, whish: string}, closing: array{cash: string, whish: string}, groups: list<array{type: string, category: string|null, direction: string, count: int, cash: string, whish: string}>, in: array{cash: string, whish: string}, out: array{cash: string, whish: string}, closing_record: CashBoxClosing|null}
     */
    public static function dayReport(string $date, User $viewer): array
    {
        $before = CarbonImmutable::parse($date)->subDay()->toDateString();
        $opening = self::balances($before);
        $closing = self::balances($date);

        /** @var array<string, array{type: string, category: string|null, direction: string, count: int, cash: int, whish: int}> $groups */
        $groups = [];
        $totals = ['in' => ['cash' => 0, 'whish' => 0], 'out' => ['cash' => 0, 'whish' => 0]];

        foreach (self::rows(['from' => $date, 'to' => $date], $viewer)->where('voided', false) as $row) {
            $type = (string) $row['type'];
            $direction = $row['direction'] === 'in' ? 'in' : 'out';
            $category = $type === 'expense' ? (string) $row['detail'] : null;
            $key = $type.'|'.$category.'|'.$direction;
            $group = $groups[$key] ?? ['type' => $type, 'category' => $category, 'direction' => $direction, 'count' => 0, 'cash' => 0, 'whish' => 0];
            $cents = Money::toCents($row['amount']);
            $group['count']++;

            if ($row['method'] === 'whish') {
                $group['whish'] += $cents;
                $totals[$direction]['whish'] += $cents;
            } else {
                $group['cash'] += $cents;
                $totals[$direction]['cash'] += $cents;
            }

            $groups[$key] = $group;
        }

        $order = ['customer_payment', 'refund', 'supplier_payment', 'expense', 'advance', 'advance_return', 'deposit', 'opening_balance', 'adjustment'];
        $sortKey = fn (array $group): string => str_pad((string) array_search($group['type'], $order, true), 2, '0', STR_PAD_LEFT).$group['direction'].$group['category'];
        uasort($groups, fn (array $a, array $b): int => $sortKey($a) <=> $sortKey($b));

        $lines = [];

        foreach ($groups as $group) {
            $lines[] = [
                'type' => $group['type'],
                'category' => $group['category'],
                'direction' => $group['direction'],
                'count' => $group['count'],
                'cash' => Money::fromCents($group['cash']),
                'whish' => Money::fromCents($group['whish']),
            ];
        }

        return [
            'date' => $date,
            'opening' => ['cash' => $opening['cash'], 'whish' => $opening['whish']],
            'closing' => ['cash' => $closing['cash'], 'whish' => $closing['whish']],
            'groups' => $lines,
            'in' => ['cash' => Money::fromCents($totals['in']['cash']), 'whish' => Money::fromCents($totals['in']['whish'])],
            'out' => ['cash' => Money::fromCents($totals['out']['cash']), 'whish' => Money::fromCents($totals['out']['whish'])],
            'closing_record' => CashBoxClosing::query()->with('closer')->whereDate('closing_date', $date)->first(),
        ];
    }
}
