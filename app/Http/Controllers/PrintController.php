<?php

namespace App\Http\Controllers;

use App\Actions\CashBox\TakeVoucherNumber;
use App\Enums\CashBoxEntryType;
use App\Enums\DisplayStatus;
use App\Enums\Locale;
use App\Enums\PaymentKind;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Enums\WeeklyPlanSection;
use App\Models\CashBoxEntry;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\Preform;
use App\Models\ProductCategory;
use App\Models\ProductionOrder;
use App\Models\ShowroomDisplayItem;
use App\Models\Supplier;
use App\Models\SupplierOrder;
use App\Models\SupplierPayment;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\WarehouseEntry;
use App\Models\WeeklyPlan;
use App\Support\CashBox;
use App\Support\CatalogLists;
use App\Support\CustomerAccountLog;
use App\Support\CustomerBalances;
use App\Support\CustomerLedger;
use App\Support\DeliverySchedule;
use App\Support\MaintenanceLog;
use App\Support\PdfRenderer;
use App\Support\PhpIni;
use App\Support\PreformProfits;
use App\Support\PrintSheet;
use App\Support\ProductionOrderSheets;
use App\Support\ShowroomOrderLog;
use App\Support\StockLog;
use App\Support\SupplierLedger;
use App\Support\SupplierOrderLog;
use App\Support\WarehouseOrderLog;
use App\Support\WeeklyPlanView;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Throwable;

/**
 * Print-only pages. Each action builds a list of sheets and renders them with
 * print/job.blade.php, which opens the browser's print dialog by itself.
 * Whoever can view a document can print it: the routes carry the permissions,
 * and the factory only ever reaches orders that were sent.
 *
 * Every page can also come back as a PDF (`?format=pdf`, `&download=1` to save
 * it): the same action, permission and options, rendered by Chromium on the
 * server. iOS prints a PDF exactly, which its own print page does not manage.
 */
class PrintController extends Controller
{
    public function preform(Request $request, Preform $preform): View|Response
    {
        return $this->job($this->preformTitle($preform), [$this->preformSheet($preform, $this->seesPreformMoney($request))], filename: 'preform-'.$preform->number);
    }

    public function preformOrders(Request $request, Preform $preform): View|Response
    {
        $orders = $this->ordersOf($preform, $request);

        abort_if($orders->isEmpty(), 404);

        return $this->job(
            __('print.production_orders_title').' '.$preform->displayNumber(),
            ProductionOrderSheets::for($orders, $this->withPhotos($request)),
            photosOption: true,
            filename: 'production-orders-preform-'.$preform->number,
        );
    }

    public function preformWithOrders(Request $request, Preform $preform): View|Response
    {
        return $this->job(
            $this->preformTitle($preform),
            [$this->preformSheet($preform, $this->seesPreformMoney($request)), ...ProductionOrderSheets::for($this->ordersOf($preform, $request), $this->withPhotos($request))],
            photosOption: true,
            filename: 'preform-'.$preform->number.'-with-orders',
        );
    }

    public function productionOrder(Request $request, ProductionOrder $order): View|Response
    {
        $printable = $this->visibleOrders($request)->whereKey($order->id)->firstOrFail();

        return $this->job(
            __('print.production_order_title').' #'.$printable->preform?->number,
            ProductionOrderSheets::for([$printable], $this->withPhotos($request)),
            photosOption: true,
            filename: 'production-order-'.$printable->id,
        );
    }

    /**
     * Orders picked on the list, in the order they were picked. Any the viewer
     * can't reach are left out.
     */
    public function productionOrders(Request $request): View|Response
    {
        /** @var array{ids: list<int|string>} $input */
        $input = $request->validate([
            'ids' => ['required', 'array', 'max:100'],
            'ids.*' => ['integer'],
        ]);

        $ids = array_map(intval(...), $input['ids']);
        $orders = $this->visibleOrders($request)->whereKey($ids)->get()
            ->sortBy(fn (ProductionOrder $order): int => (int) array_search($order->id, $ids, true))
            ->values();

        abort_if($orders->isEmpty(), 404);

        return $this->job(
            __('print.production_orders_title'),
            ProductionOrderSheets::for($orders, $this->withPhotos($request)),
            photosOption: true,
            filename: 'production-orders',
        );
    }

    /**
     * The showroom orders log as filtered on screen, on landscape paper and
     * grouped by delivery date.
     */
    public function showroomOrdersLog(Request $request): View|Response
    {
        $orders = ShowroomOrderLog::table($request)->rows(1000);

        return $this->job(__('print.orders_log_title'), [
            new PrintSheet('print.showroom-orders-log', [
                'groups' => $orders->groupBy(fn (Preform $preform): string => $preform->delivery_date->toDateString()),
                'total' => $orders->count(),
                'date' => now(),
            ]),
        ], orientation: 'landscape', filename: 'showroom-orders-log-'.today()->toDateString());
    }

    /**
     * One day's route for the delivery team, in the order set on the schedule.
     * Amounts to collect are left out when asked, and never go to someone who
     * may not see preforms.
     */
    public function deliverySheet(Request $request): View|Response
    {
        $requested = $request->query('date');
        $date = is_string($requested) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $requested) === 1 && strtotime($requested) !== false
            ? $requested
            : today()->toDateString();
        $mayShowAmounts = $this->seesPreformMoney($request);
        $amounts = $mayShowAmounts && $request->query('amounts') !== '0';

        return $this->job(__('print.delivery_sheet_title').' '.Carbon::parse($date)->format('d/m/Y'), [
            new PrintSheet('print.delivery-sheet', [
                'date' => Carbon::parse($date),
                'deliveries' => DeliverySchedule::withDetails(DeliverySchedule::onDay($date))->get(),
                'amounts' => $amounts,
            ]),
        ], amountsOption: $mayShowAmounts, filename: 'delivery-sheet-'.$date);
    }

    /**
     * Everything on the showroom floor today, grouped by category.
     */
    public function showroomPriceList(Request $request): View|Response
    {
        // Prices are money: never for the factory role, print or PDF.
        abort_if($request->user()?->hasRole(RoleName::Factory->value) === true, 403);

        $items = ShowroomDisplayItem::query()
            ->where('status', DisplayStatus::OnDisplay)
            ->with(['media', 'pieces', 'furnitureModel.media'])
            ->get();

        // In the order the categories are listed, each under its name.
        $groups = app(CatalogLists::class)->categories()
            ->mapWithKeys(fn (ProductCategory $category): array => [
                $category->key => $items
                    ->filter(fn (ShowroomDisplayItem $item): bool => $item->furnitureModel?->category === $category->key)
                    ->sortBy(fn (ShowroomDisplayItem $item): string => $item->furnitureModel->name)
                    ->values(),
            ])
            ->filter(fn (Collection $group): bool => $group->isNotEmpty());

        return $this->job(__('print.price_list_title'), [
            new PrintSheet('print.showroom-price-list', ['groups' => $groups, 'date' => now(), 'withPrices' => (bool) $request->user()?->can(PermissionName::ModelsView->value)]),
        ], filename: 'showroom-price-list-'.today()->toDateString());
    }

    /**
     * A customer's statement (كشف حساب): the account's figures and its ledger
     * with the running balance, like the paper ledger.
     */
    public function customerStatement(Customer $customer): View|Response
    {
        $customer->load('area');

        return $this->job(__('print.statement_title').' · '.$customer->name, [
            new PrintSheet('print.customer-statement', [
                'customer' => $customer,
                'account' => CustomerLedger::for($customer),
                'date' => now(),
                'business' => $this->businessDetails(),
            ]),
        ], filename: 'statement-customer-'.$customer->id.'-'.today()->toDateString());
    }

    /**
     * The customer accounts list (landscape), every row the filters on screen
     * select, with the summary figures on top.
     */
    public function customerAccountsList(Request $request): View|Response
    {
        $accounts = CustomerAccountLog::table($request)->rows(5000);

        return $this->job(__('print.customer_accounts_title'), [
            new PrintSheet('print.customer-accounts', [
                'accounts' => $accounts,
                'summary' => CustomerBalances::summary(),
                'date' => now(),
            ]),
        ], orientation: 'landscape', filename: 'customer-accounts-'.today()->toDateString());
    }

    /**
     * The profits list (landscape): exactly what the filters select, with their
     * totals. Only for people with `profits.view`.
     */
    public function profitsList(Request $request): View|Response
    {
        $table = PreformProfits::table($request);

        return $this->job(__('print.profits_title'), [
            new PrintSheet('print.profits-list', [
                'preforms' => $table->rows(1000),
                'summary' => PreformProfits::summary($table),
                'date' => now(),
            ]),
        ], orientation: 'landscape', filename: 'profits-'.today()->toDateString());
    }

    /**
     * The supplier orders list in the paper form's columns (landscape): exactly
     * what the filters on screen select. Totals are left out when asked.
     */
    public function supplierOrdersLog(Request $request): View|Response
    {
        /** @var User $user */
        $user = $request->user();
        $orders = SupplierOrderLog::table($request, $user->can(PermissionName::SupplierOrdersDelete->value))->rows(1000);

        return $this->job(__('print.supplier_orders_title'), [
            new PrintSheet('print.supplier-orders-log', [
                'orders' => $orders,
                'total' => $orders->count(),
                'amounts' => $request->query('amounts') !== '0',
                'date' => now(),
            ]),
        ], orientation: 'landscape', amountsOption: true, filename: 'supplier-orders-log-'.today()->toDateString());
    }

    /**
     * The order as sent to the supplier: our letterhead, their name, the items
     * with details and photos. Nothing about the customer, and no prices unless
     * asked for (`?prices=1`).
     */
    public function supplierOrder(Request $request, SupplierOrder $order): View|Response
    {
        $order->load(['supplier', 'lines.media']);

        return $this->job(__('print.supplier_order_title').' '.$order->displayNumber(), [
            new PrintSheet('print.supplier-order', [
                'order' => $order,
                'prices' => $request->query('prices') === '1',
                'photos' => $this->withPhotos($request),
                'business' => $this->businessDetails(),
            ]),
        ], photosOption: true, pricesOption: true, filename: 'supplier-order-'.$order->id);
    }

    /**
     * What we owe a supplier, with the ledger and its running balance.
     */
    public function supplierStatement(Supplier $supplier): View|Response
    {
        return $this->job(__('print.supplier_statement_title').' · '.$supplier->name, [
            new PrintSheet('print.supplier-statement', [
                'supplier' => $supplier,
                'account' => SupplierLedger::for($supplier),
                'date' => now(),
                'business' => $this->businessDetails(),
            ]),
        ], filename: 'statement-supplier-'.$supplier->id.'-'.today()->toDateString());
    }

    /**
     * Customer orders in the warehouse in form 07's columns (landscape): exactly
     * what the filters on screen select. No prices, payments or phone numbers.
     */
    public function warehouseOrders(Request $request): View|Response
    {
        $orders = WarehouseOrderLog::table($request)->rows(1000);
        WarehouseEntry::loadOrders($orders);

        return $this->job(__('print.warehouse_orders_title'), [
            new PrintSheet('print.warehouse-orders', [
                'orders' => $orders,
                'total' => $orders->count(),
                'date' => now(),
            ]),
        ], orientation: 'landscape', filename: 'warehouse-orders-'.today()->toDateString());
    }

    /**
     * The ready stock list as filtered on screen (landscape).
     */
    public function stockList(Request $request): View|Response
    {
        /** @var User $user */
        $user = $request->user();
        $items = StockLog::table($request, $user->can(PermissionName::WarehouseDelete->value))->rows(1000);

        return $this->job(__('print.stock_title'), [
            new PrintSheet('print.stock-list', [
                'items' => $items,
                'total' => $items->count(),
                'units' => $items->sum('quantity'),
                'date' => now(),
            ]),
        ], orientation: 'landscape', filename: 'warehouse-stock-'.today()->toDateString());
    }

    /**
     * The maintenance list in form 06's columns (landscape): exactly what the
     * filters on screen select.
     */
    public function maintenanceList(Request $request): View|Response
    {
        /** @var User $user */
        $user = $request->user();
        $requests = MaintenanceLog::table($request, $user->can(PermissionName::MaintenanceDelete->value))->rows(1000);

        return $this->job(__('print.maintenance_title'), [
            new PrintSheet('print.maintenance-list', [
                'requests' => $requests,
                'total' => $requests->count(),
                'date' => now(),
            ]),
        ], orientation: 'landscape', filename: 'maintenance-schedule-'.today()->toDateString());
    }

    /**
     * The weekly plan, whole or one section (`?section=`), one sheet per
     * section the viewer may see. The factory prints only its own section,
     * with no prices; amounts follow `WeeklyPlanView`.
     */
    public function weeklyPlan(Request $request, string $week): View|Response
    {
        /** @var User $user */
        $user = $request->user();
        $monday = WeeklyPlan::mondayFromQuery($week);
        abort_if($monday === null, 404);

        $section = $request->query('section');
        $only = null;

        if ($section !== null) {
            $chosen = is_string($section) ? WeeklyPlanSection::tryFrom($section) : null;
            abort_unless($chosen !== null && in_array($chosen, WeeklyPlanSection::visibleTo($user), true), 403);
            $only = [$chosen];
        }

        $plan = WeeklyPlan::query()->whereDate('week_start', $monday)->firstOrFail();
        $view = WeeklyPlanView::for($plan, $user, $only);
        $seesAmounts = WeeklyPlanView::seesAmounts($user);

        $sheets = array_map(
            fn (string $key): PrintSheet => new PrintSheet('print.weekly-plan.'.$key, [
                'plan' => $view,
                'content' => $view['sections'][$key],
                'seesAmounts' => $seesAmounts,
                'factoryView' => $user->seesFactoryViewOnly(),
            ]),
            array_keys($view['sections']),
        );

        return $this->job(
            __('print.weekly_plan.title'),
            $sheets,
            filename: 'weekly-plan-'.$monday->toDateString().($only === null ? '' : '-'.$only[0]->value),
        );
    }

    /**
     * A receipt for money received or refunded, on A5. Transfers between
     * preforms and $0 rows have none. A share of a pay on account split over
     * several preforms prints the one receipt of the whole payment.
     */
    public function paymentReceipt(Payment $payment): View|Response
    {
        abort_unless($payment->hasPrintableReceipt(), 404);

        $payment->load(['preform.customer.area', 'receiver', 'voider']);

        $data = ['payment' => $payment, 'business' => $this->businessDetails()];
        $view = 'print.payment-receipt';

        if (count($payment->account_receipt['lines'] ?? []) > 1) {
            $view = 'print.account-receipt';
            $data['voidedIds'] = Payment::query()
                ->where('account_payment_id', $payment->account_payment_id)
                ->whereNotNull('voided_at')
                ->pluck('id')
                ->all();
        }

        return $this->job(__('print.receipt_title').' '.$payment->displayReceiptNumber(), [
            new PrintSheet($view, $data),
        ], filename: 'receipt-'.$payment->displayReceiptNumber(), paper: 'a5');
    }

    /**
     * A payment voucher (سند صرف) for money paid out of the box: an expense, an
     * advance, a refund to a customer or a payment to a supplier. A returned
     * advance prints as a cash receipt (إيصال قبض). The number is taken on the
     * first print and kept.
     */
    /**
     * The cash box on paper for one day (A4): opening, movements, closing and
     * the count when the day was closed.
     */
    public function cashReport(Request $request, string $date): View|Response
    {
        /** @var User $user */
        $user = $request->user();
        $parsed = CarbonImmutable::createFromFormat('!Y-m-d', $date);
        abort_if($parsed === null || $parsed->toDateString() !== $date || $date > now()->toDateString(), 404);

        return $this->job(__('print.cash_report_title'), [
            new PrintSheet('print.cash-report', [
                'report' => CashBox::dayReport($date, $user),
                'business' => $this->businessDetails(),
            ]),
        ], filename: 'cash-report-'.$date);
    }

    public function cashVoucher(string $kind, int $record): View|Response
    {
        $voucher = match ($kind) {
            'entry' => $this->entryVoucher(CashBoxEntry::query()->with(['employee', 'creator'])->findOrFail($record)),
            'supplier-payment' => $this->supplierVoucher(SupplierPayment::query()->with(['supplier', 'payer'])->findOrFail($record)),
            default => $this->refundVoucher(Payment::query()->where('kind', PaymentKind::Refund->value)->with(['customer', 'preform', 'receiver'])->findOrFail($record)),
        };

        return $this->job($voucher['title'].' '.$voucher['number'], [
            new PrintSheet('print.cash-voucher', ['voucher' => $voucher, 'business' => $this->businessDetails()]),
        ], filename: ($voucher['is_receipt'] ? 'cash-receipt-' : 'voucher-').$voucher['number'], paper: 'a5');
    }

    /**
     * @return array<string, mixed>
     */
    private function entryVoucher(CashBoxEntry $entry): array
    {
        abort_unless($entry->type->hasVoucher(), 404);

        $isReturn = $entry->type === CashBoxEntryType::AdvanceReturn;
        $for = match ($entry->type) {
            CashBoxEntryType::Expense => CashBox::categoryLabel($entry->category),
            default => __('cash_box.types.'.$entry->type->value),
        };

        return $this->voucherData(
            number: TakeVoucherNumber::handle($entry),
            isReceipt: $isReturn,
            date: $entry->entry_date,
            party: $entry->employee_id !== null ? $entry->employee->full_name : $entry->paid_to,
            amount: $entry->amount,
            method: __('preforms.methods.'.$entry->method->value),
            for: $for,
            note: $entry->note,
            accountant: $entry->creator?->name,
            voidedAt: $entry->voided_at,
            voidReason: $entry->void_reason,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function supplierVoucher(SupplierPayment $payment): array
    {
        $method = __('supplier_orders.methods.'.$payment->method->value);

        return $this->voucherData(
            number: TakeVoucherNumber::handle($payment),
            isReceipt: false,
            date: $payment->paid_on,
            party: $payment->supplier->name,
            amount: $payment->amount,
            method: $payment->method_note ? $method.' · '.$payment->method_note : $method,
            for: __('cash_box.types.supplier_payment'),
            note: $payment->note,
            accountant: $payment->payer?->name,
            voidedAt: $payment->voided_at,
            voidReason: $payment->void_reason,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function refundVoucher(Payment $payment): array
    {
        return $this->voucherData(
            number: TakeVoucherNumber::handle($payment),
            isReceipt: false,
            date: $payment->paid_on,
            party: $payment->customer->name,
            amount: $payment->amount,
            method: $payment->method ? __('preforms.methods.'.$payment->method->value) : '',
            for: __('cash_box.types.refund').' · '.__('preforms.singular').' #'.$payment->preform->number,
            note: $payment->note,
            accountant: $payment->receiver?->name,
            voidedAt: $payment->voided_at,
            voidReason: $payment->void_reason,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function voucherData(int $number, bool $isReceipt, CarbonInterface $date, ?string $party, string $amount, string $method, string $for, ?string $note, ?string $accountant, ?CarbonInterface $voidedAt, ?string $voidReason): array
    {
        return [
            'title' => $isReceipt ? __('print.cash_receipt_title') : __('print.voucher_title'),
            'is_receipt' => $isReceipt,
            'number' => $number,
            'date' => $date,
            'party' => $party,
            'amount' => $amount,
            'method' => $method,
            'for' => $for,
            'note' => $note,
            'accountant' => $accountant,
            'voided' => $voidedAt !== null,
            'void_reason' => $voidReason,
        ];
    }

    /**
     * The print page, or its PDF when asked for. The action has already
     * checked permissions and that there is something to print by now, so the
     * PDF can't show anything the page would not.
     *
     * @param  list<PrintSheet>  $sheets
     * @param  string  $filename  The PDF's name without the extension.
     * @param  'a4'|'a5'  $paper  A5 is always portrait (receipts).
     */
    private function job(string $title, array $sheets, string $filename, bool $photosOption = false, string $orientation = 'portrait', bool $amountsOption = false, string $paper = 'a4', bool $pricesOption = false): View|Response
    {
        if (request()->query('format') === 'pdf') {
            return $this->pdf(request(), $filename);
        }

        return view('print.job', [
            'title' => $title,
            'sheets' => $sheets,
            'photosOption' => $photosOption,
            'withPhotos' => $this->withPhotos(request()),
            'amountsOption' => $amountsOption,
            'withAmounts' => request()->query('amounts') !== '0',
            'pricesOption' => $pricesOption,
            'withPrices' => request()->query('prices') === '1',
            'orientation' => $paper === 'a5' ? 'portrait' : $orientation,
            'paper' => $paper,
        ]);
    }

    /**
     * Chromium opens this same URL (without `format` and `download`) as the
     * signed-in person, on the host the request came in on, so photos and
     * fonts load from where the visitor got them.
     */
    private function pdf(Request $request, string $filename): Response
    {
        $settings = config('zawaya.pdf');

        $this->allowEnoughMemoryAndTime($settings['memory_limit'], $settings['timeout']);

        $query = Arr::except($request->query(), ['format', 'download']);
        $base = rtrim($settings['base_url'] ?: $request->getSchemeAndHttpHost(), '/');
        $page = $request->getBaseUrl().$request->getPathInfo().($query === [] ? '' : '?'.http_build_query($query));

        // Only the session cookie, as the browser sent it (still encrypted).
        $sessionCookie = (string) config('session.cookie');
        $cookies = array_filter([$sessionCookie => $this->rawCookie($request, $sessionCookie)]);

        try {
            $pdf = app(PdfRenderer::class)->render($base.$page, $cookies);
        } catch (Throwable $exception) {
            report($exception);

            // The same document through the browser's own print page.
            return response()->view('print.pdf-failed', ['printUrl' => $page], 500);
        }

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition(
                $request->boolean('download') ? HeaderUtils::DISPOSITION_ATTACHMENT : HeaderUtils::DISPOSITION_INLINE,
                $filename.'.pdf',
            ),
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * A cookie's value exactly as the browser sent it. `$request->cookie()`
     * holds the decrypted value, which the app would not accept back.
     */
    private function rawCookie(Request $request, string $name): ?string
    {
        foreach (explode(';', (string) $request->headers->get('Cookie', '')) as $pair) {
            [$key, $value] = array_pad(explode('=', trim($pair), 2), 2, null);

            if ($key === $name && $value !== null && $value !== '') {
                return $value;
            }
        }

        return null;
    }

    /**
     * Chromium runs in its own process, but its answer (a base64 PDF, photos
     * included) passes through PHP, and a slow render must not hit the web
     * server's time limit first.
     */
    private function allowEnoughMemoryAndTime(string $memory, int $timeout): void
    {
        $current = PhpIni::bytes('memory_limit');

        if ($current !== -1 && $current < PhpIni::parse($memory)) {
            ini_set('memory_limit', $memory);
        }

        set_time_limit($timeout + 15);
    }

    private function preformTitle(Preform $preform): string
    {
        return __('print.preform_title').' '.$preform->displayNumber();
    }

    private function preformSheet(Preform $preform, bool $withMoney): PrintSheet
    {
        $preform->load(['customer.area', 'seller', 'lines.pieces', 'payments']);

        return new PrintSheet('print.preform', ['preform' => $preform, 'business' => $this->businessDetails(), 'withMoney' => $withMoney]);
    }

    /**
     * Preform money (prices, totals, payments) is left off for the factory's
     * view, as in the preform's JSON resources.
     */
    private function seesPreformMoney(Request $request): bool
    {
        return $request->user() !== null && ! $request->user()->seesFactoryViewOnly();
    }

    /**
     * The shop's name, phones, address and footer note, in the print language
     * (set by UsePrintLanguage), for the documents handed to customers and
     * suppliers.
     *
     * @return array{name: string|null, address: string|null, phones: list<string>, footer: string|null}
     */
    private function businessDetails(): array
    {
        return SystemSetting::current()->printDetails(Locale::tryFrom(app()->getLocale()) ?? Locale::default());
    }

    private function withPhotos(Request $request): bool
    {
        return $request->query('photos') !== '0';
    }

    /**
     * @return Collection<int, ProductionOrder>
     */
    private function ordersOf(Preform $preform, Request $request): Collection
    {
        return $this->visibleOrders($request)
            ->where('preform_id', $preform->id)
            // A cancelled order is only in the batch when asked for.
            ->when($request->query('cancelled') !== '1', fn (Builder $orders) => $orders->whereNull('cancelled_at'))
            ->orderBy('id')
            ->get();
    }

    /**
     * The orders this person may see, with what a printed order shows. The
     * order of a deleted preform isn't reachable, the same as on screen.
     *
     * @return Builder<ProductionOrder>
     */
    private function visibleOrders(Request $request): Builder
    {
        /** @var User $user */
        $user = $request->user();

        return ProductionOrder::query()
            ->with(['preform.customer.area', 'items.media', 'media'])
            ->whereHas('preform')
            ->when($user->seesFactoryViewOnly(), fn (Builder $orders) => $orders->sent());
    }
}
