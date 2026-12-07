<?php

namespace App\Http\Controllers;

use App\Actions\CashBox\CloseCashDay;
use App\Actions\CashBox\RecordCashEntry;
use App\Actions\CashBox\ReopenCashDay;
use App\Actions\CashBox\VoidCashEntry;
use App\Enums\CashBoxEntryType;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Http\Requests\CloseCashDayRequest;
use App\Http\Requests\SaveCashBoxEntryRequest;
use App\Http\Requests\VoidPaymentRequest;
use App\Models\CashBoxClosing;
use App\Models\CashBoxEntry;
use App\Models\Employee;
use App\Models\User;
use App\Support\CashBox;
use App\Support\PrintFormat;
use App\Support\Toast;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The cash box (الصندوق): one box, two balances (cash and Whish). The log is
 * derived (App\Support\CashBox); only the manual entries are stored.
 */
class CashBoxController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        $filters = [
            'from' => $this->date($request->query('from')),
            'to' => $this->date($request->query('to')),
            'direction' => $this->choice($request->query('direction'), ['in', 'out']),
            'method' => $this->choice($request->query('method'), CashBox::methods()),
            'type' => $this->choice($request->query('type'), CashBox::typeFilters()),
            'employee' => ctype_digit((string) $request->query('employee')) ? (int) $request->query('employee') : null,
        ];

        $rows = CashBox::rows($filters, $user);
        $page = max(1, (int) $request->query('page', 1));
        $lastPage = max(1, (int) ceil($rows->count() / CashBox::PER_PAGE));
        $page = min($page, $lastPage);

        $canManage = $user->can(PermissionName::CashBoxManage->value);

        return Inertia::render('cash-box/index', [
            'balances' => CashBox::balances(),
            'rows' => $rows->slice(($page - 1) * CashBox::PER_PAGE, CashBox::PER_PAGE)->values(),
            'filters' => $filters,
            'pagination' => ['page' => $page, 'last_page' => $lastPage, 'total' => $rows->count()],
            'type_filters' => CashBox::typeFilters(),
            'can_manage' => $canManage,
            'categories' => CashBox::CATEGORIES,
            'opening_exists' => CashBoxEntry::query()->counted()->where('type', CashBoxEntryType::OpeningBalance->value)->exists(),
            'employees' => fn () => Employee::query()->where('is_active', true)->orderBy('search_name')->get(['id', 'full_name'])
                ->map(fn (Employee $employee): array => ['id' => $employee->id, 'name' => $employee->full_name])->all(),
            'open_advances' => fn () => CashBox::advances(onlyOpen: true)->all(),
            'closings' => CashBoxClosing::query()->with('closer')->orderByDesc('closing_date')->limit(120)->get()
                ->map(fn (CashBoxClosing $closing): array => [
                    'id' => $closing->id,
                    'date' => $closing->closing_date->toDateString(),
                    'expected_cash' => $closing->expected_cash,
                    'counted_cash' => $closing->counted_cash,
                    'difference' => $closing->difference,
                    'whish_balance' => $closing->whish_balance,
                    'note' => $closing->note,
                    'closed_by' => $closing->closer?->name,
                    'report_url' => route('print.cash-report', $closing->closing_date->toDateString(), absolute: false),
                ])->all(),
            'unclosed_day' => CashBox::unclosedDay(),
            'today' => now()->toDateString(),
            'is_admin' => $user->hasRole(RoleName::Admin->value),
        ]);
    }

    public function store(SaveCashBoxEntryRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $entry = RecordCashEntry::handle($request->entry(), $user);

        Toast::success('cash_box.toasts.recorded', ['amount' => PrintFormat::money($entry->amount)]);

        return back();
    }

    public function void(VoidPaymentRequest $request, CashBoxEntry $entry): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        VoidCashEntry::handle($entry, $request->reason(), $user);

        Toast::success('cash_box.toasts.voided', ['amount' => PrintFormat::money($entry->amount)]);

        return back();
    }

    /**
     * What the drawer should hold at the end of a day, for the closing dialog.
     */
    public function closingPreview(Request $request): JsonResponse
    {
        $date = $this->date($request->query('date'));
        abort_if($date === null, 422);

        $balances = CashBox::balances($date);

        return response()->json([
            'date' => $date,
            'expected_cash' => $balances['cash'],
            'whish' => $balances['whish'],
            'closed' => CashBoxClosing::query()->whereDate('closing_date', $date)->exists(),
        ]);
    }

    public function close(CloseCashDayRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $closing = CloseCashDay::handle(
            $request->string('date')->toString(),
            $request->string('counted_cash')->toString(),
            $request->filled('note') ? $request->string('note')->toString() : null,
            $request->boolean('record_difference'),
            $user,
        );

        Toast::success('cash_box.closing.toasts.closed', ['date' => PrintFormat::date($closing->closing_date)]);

        return back();
    }

    public function reopen(Request $request, CashBoxClosing $closing): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        ReopenCashDay::handle($closing, $user);

        Toast::success('cash_box.closing.toasts.reopened', ['date' => PrintFormat::date($closing->closing_date)]);

        return back();
    }

    private function date(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? $value : null;
    }

    /**
     * @param  list<string>  $allowed
     */
    private function choice(mixed $value, array $allowed): ?string
    {
        return is_string($value) && in_array($value, $allowed, true) ? $value : null;
    }
}
