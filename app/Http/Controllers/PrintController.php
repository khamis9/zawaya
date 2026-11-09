<?php

namespace App\Http\Controllers;

use App\Enums\DisplayStatus;
use App\Enums\PermissionName;
use App\Enums\ProductCategory;
use App\Models\Preform;
use App\Models\ProductionOrder;
use App\Models\ShowroomDisplayItem;
use App\Models\User;
use App\Support\DeliverySchedule;
use App\Support\PrintSheet;
use App\Support\ProductionOrderSheets;
use App\Support\ShowroomOrderLog;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;

/**
 * Print-only pages. Each action builds a list of sheets and renders them with
 * print/job.blade.php, which opens the browser's print dialog by itself.
 * Whoever can view a document can print it: the routes carry the permissions,
 * and the factory only ever reaches orders that were sent.
 */
class PrintController extends Controller
{
    public function preform(Preform $preform): View
    {
        return $this->job($this->preformTitle($preform), [$this->preformSheet($preform)]);
    }

    public function preformOrders(Request $request, Preform $preform): View
    {
        $orders = $this->ordersOf($preform, $request);

        abort_if($orders->isEmpty(), 404);

        return $this->job(
            __('print.production_orders_title').' '.$preform->displayNumber(),
            ProductionOrderSheets::for($orders, $this->withPhotos($request)),
            photosOption: true,
        );
    }

    public function preformWithOrders(Request $request, Preform $preform): View
    {
        return $this->job(
            $this->preformTitle($preform),
            [$this->preformSheet($preform), ...ProductionOrderSheets::for($this->ordersOf($preform, $request), $this->withPhotos($request))],
            photosOption: true,
        );
    }

    public function productionOrder(Request $request, ProductionOrder $order): View
    {
        $printable = $this->visibleOrders($request)->whereKey($order->id)->firstOrFail();

        return $this->job(
            __('print.production_order_title').' #'.$printable->preform?->number,
            ProductionOrderSheets::for([$printable], $this->withPhotos($request)),
            photosOption: true,
        );
    }

    /**
     * Orders picked on the list, in the order they were picked. Any the viewer
     * can't reach are left out.
     */
    public function productionOrders(Request $request): View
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
        );
    }

    /**
     * The showroom orders log as filtered on screen, on landscape paper and
     * grouped by delivery date.
     */
    public function showroomOrdersLog(Request $request): View
    {
        $orders = ShowroomOrderLog::table($request)->rows(1000);

        return $this->job(__('print.orders_log_title'), [
            new PrintSheet('print.showroom-orders-log', [
                'groups' => $orders->groupBy(fn (Preform $preform): string => $preform->delivery_date->toDateString()),
                'total' => $orders->count(),
                'date' => now(),
            ]),
        ], orientation: 'landscape');
    }

    /**
     * One day's route for the delivery team, in the order set on the schedule.
     * Amounts to collect are left out when asked, and never go to someone who
     * may not see preforms.
     */
    public function deliverySheet(Request $request): View
    {
        $requested = $request->query('date');
        $date = is_string($requested) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $requested) === 1 && strtotime($requested) !== false
            ? $requested
            : today()->toDateString();
        /** @var User $user */
        $user = $request->user();
        $mayShowAmounts = $user->can(PermissionName::PreformsView->value);
        $amounts = $mayShowAmounts && $request->query('amounts') !== '0';

        return $this->job(__('print.delivery_sheet_title').' '.Carbon::parse($date)->format('d/m/Y'), [
            new PrintSheet('print.delivery-sheet', [
                'date' => Carbon::parse($date),
                'deliveries' => DeliverySchedule::withDetails(DeliverySchedule::onDay($date))->get(),
                'amounts' => $amounts,
            ]),
        ], amountsOption: $mayShowAmounts);
    }

    /**
     * Everything on the showroom floor today, grouped by category.
     */
    public function showroomPriceList(): View
    {
        $items = ShowroomDisplayItem::query()
            ->where('status', DisplayStatus::OnDisplay)
            ->with(['media', 'pieces', 'furnitureModel.media'])
            ->get();

        $groups = collect(ProductCategory::cases())
            ->mapWithKeys(fn (ProductCategory $category): array => [
                $category->value => $items
                    ->filter(fn (ShowroomDisplayItem $item): bool => $item->furnitureModel->category === $category)
                    ->sortBy(fn (ShowroomDisplayItem $item): string => $item->furnitureModel->name)
                    ->values(),
            ])
            ->filter(fn (Collection $group): bool => $group->isNotEmpty());

        return $this->job(__('print.price_list_title'), [
            new PrintSheet('print.showroom-price-list', ['groups' => $groups, 'date' => now()]),
        ]);
    }

    /**
     * @param  list<PrintSheet>  $sheets
     */
    private function job(string $title, array $sheets, bool $photosOption = false, string $orientation = 'portrait', bool $amountsOption = false): View
    {
        return view('print.job', [
            'title' => $title,
            'sheets' => $sheets,
            'photosOption' => $photosOption,
            'withPhotos' => $this->withPhotos(request()),
            'amountsOption' => $amountsOption,
            'withAmounts' => request()->query('amounts') !== '0',
            'orientation' => $orientation,
        ]);
    }

    private function preformTitle(Preform $preform): string
    {
        return __('print.preform_title').' '.$preform->displayNumber();
    }

    private function preformSheet(Preform $preform): PrintSheet
    {
        $preform->load(['customer.area', 'seller', 'lines.pieces', 'payments']);

        return new PrintSheet('print.preform', ['preform' => $preform]);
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
