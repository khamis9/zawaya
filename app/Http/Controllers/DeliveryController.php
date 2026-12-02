<?php

namespace App\Http\Controllers;

use App\Actions\Deliveries\ReorderDeliveries;
use App\Actions\Deliveries\RescheduleDelivery;
use App\Actions\Deliveries\SaveDeliveryNote;
use App\Actions\Payments\DeliverPreform;
use App\Actions\Preforms\ChangePreformStatus;
use App\Enums\PermissionName;
use App\Enums\PreformStatus;
use App\Http\Requests\DeliveryNoteRequest;
use App\Http\Requests\ReorderDeliveriesRequest;
use App\Http\Requests\RescheduleDeliveryRequest;
use App\Http\Resources\DeliveryResource;
use App\Models\Preform;
use App\Support\DeliverySchedule;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The delivery schedule: one delivery team, every active preform is a delivery
 * on its delivery date. The team can reschedule, reorder, add a note, mark a
 * delivery delivered (archives the preform) or postpone it (pending).
 */
class DeliveryController extends Controller
{
    public function index(Request $request): Response
    {
        $view = $request->query('view') === 'week' ? 'week' : 'day';
        $requested = $request->query('date');
        $highlight = $request->query('highlight');
        $date = is_string($requested) && $this->isDate($requested) ? $requested : today()->toDateString();

        // The week view is a strip of days that starts on the chosen day (not on
        // a Monday) and slides; it gets a window of days around that start.
        $days = $view === 'week' ? DeliverySchedule::window($date) : DeliverySchedule::days($date, 1);

        return Inertia::render('deliveries/index', [
            'date' => $date,
            'view' => $view,
            'today' => today()->toDateString(),
            'days' => array_map(fn (array $day): array => [
                'date' => $day['date'],
                'deliveries' => DeliveryResource::collection($day['deliveries'])->resolve($request),
            ], $days),
            'overdue' => DeliverySchedule::overdue(),
            // A delivery to scroll to and flash (the weekly plan and the dashboard link here).
            'highlight' => is_string($highlight) && ctype_digit($highlight) ? (int) $highlight : null,
            'shows_amounts' => $request->user()?->can(PermissionName::PreformsView->value) === true,
        ]);
    }

    public function reschedule(RescheduleDeliveryRequest $request, Preform $preform): RedirectResponse
    {
        if (! $this->isDeliverable($preform)) {
            return $this->refuse();
        }

        $previousDate = $preform->delivery_date->toDateString();
        $previousPlace = RescheduleDelivery::placeOf($preform);
        $position = $request->validated('position');

        RescheduleDelivery::handle($preform, (string) $request->validated('delivery_date'), $position === null ? null : (int) $position);

        // Undo puts the delivery back on its day, in its place.
        Toast::success('deliveries.toasts.rescheduled', ['number' => $preform->displayNumber()], action: [
            'label' => __('common.undo'),
            'url' => route('deliveries.reschedule', $preform, absolute: false),
            'method' => 'put',
            'data' => ['delivery_date' => $previousDate, 'position' => $previousPlace],
        ]);

        return back();
    }

    public function reorder(ReorderDeliveriesRequest $request): RedirectResponse
    {
        if (! ReorderDeliveries::handle((string) $request->validated('date'), $request->ids())) {
            Toast::error('deliveries.errors.out_of_date');

            return back();
        }

        return back();
    }

    public function note(DeliveryNoteRequest $request, Preform $preform): RedirectResponse
    {
        if (! $this->isDeliverable($preform)) {
            return $this->refuse();
        }

        SaveDeliveryNote::handle($preform, $request->note());

        Toast::success('deliveries.toasts.note_saved', ['number' => $preform->displayNumber()]);

        return back();
    }

    /**
     * The same action as "Mark delivered" on the preform: it is archived.
     */
    public function delivered(DeliveryNoteRequest $request, Preform $preform): RedirectResponse
    {
        // Under the row lock: a second tap (or another device) finds the
        // preform already delivered instead of collecting the money twice.
        $delivered = DB::transaction(function () use ($request, $preform): bool {
            if (! $this->isDeliverable($preform->refreshLocked())) {
                return false;
            }

            DeliverPreform::handle($preform, $request->note(), $request->collectedAmount(), $request->collectedMethod(), $request->user());

            return true;
        });

        if (! $delivered) {
            return $this->refuse();
        }

        Toast::success('deliveries.toasts.delivered', ['number' => $preform->displayNumber()]);

        return back();
    }

    /**
     * The customer asked to wait: the preform becomes pending and leaves the schedule.
     */
    public function postpone(DeliveryNoteRequest $request, Preform $preform): RedirectResponse
    {
        $postponed = DB::transaction(function () use ($request, $preform): bool {
            if (! $this->isDeliverable($preform->refreshLocked())) {
                return false;
            }

            ChangePreformStatus::handle($preform, PreformStatus::Pending, $request->note());

            return true;
        });

        if (! $postponed) {
            return $this->refuse();
        }

        Toast::success('deliveries.toasts.postponed', ['number' => $preform->displayNumber()]);

        return back();
    }

    private function isDeliverable(Preform $preform): bool
    {
        return $preform->status === PreformStatus::Active && ! $preform->trashed();
    }

    private function refuse(): RedirectResponse
    {
        Toast::error('deliveries.errors.not_deliverable');

        return back();
    }

    private function isDate(string $value): bool
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts) === 1
            && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
    }
}
