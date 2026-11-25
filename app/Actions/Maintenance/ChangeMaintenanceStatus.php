<?php

namespace App\Actions\Maintenance;

use App\Enums\MaintenanceStatus;
use App\Models\MaintenanceRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The status flow of a maintenance request: open → scheduled (a visit date) →
 * done (a completion date and what was done), cancelled from either with a
 * reason, and back to open to correct a mistake. Each change is logged by
 * hand with its date and note.
 */
class ChangeMaintenanceStatus
{
    /**
     * @param  string|null  $date  The visit date (scheduled) or the completion date (done).
     * @param  string|null  $note  What was done (done) or why it was cancelled (cancelled).
     */
    public static function handle(MaintenanceRequest $request, MaintenanceStatus $target, ?string $date, ?string $note): MaintenanceRequest
    {
        return DB::transaction(function () use ($request, $target, $date, $note): MaintenanceRequest {
            /** @var MaintenanceRequest $fresh */
            $fresh = MaintenanceRequest::withTrashed()->lockForUpdate()->findOrFail($request->id);

            if (! self::allowed($fresh, $target)) {
                throw ValidationException::withMessages(['status' => __('maintenance.errors.invalid_status_change')]);
            }

            $note = filled($note) ? trim((string) $note) : null;
            $old = [
                'status' => $fresh->status->value,
                'visit_on' => $fresh->visit_on?->toDateString(),
                'completed_on' => $fresh->completed_on?->toDateString(),
            ];

            $fresh->disableLogging();

            match ($target) {
                MaintenanceStatus::Scheduled => self::schedule($fresh, (string) $date),
                MaintenanceStatus::Done => self::complete($fresh, (string) $date, $note),
                MaintenanceStatus::Cancelled => $fresh->cancel_reason = $note,
                MaintenanceStatus::Open => self::reopen($fresh),
            };

            $fresh->status = $target;
            $fresh->save();

            $attributes = ['status' => $target->value];

            foreach (['visit_on', 'completed_on'] as $field) {
                $value = $fresh->{$field}?->toDateString();

                if ($value !== $old[$field]) {
                    $attributes[$field] = $value;
                }
            }

            activity('maintenance')
                ->performedOn($fresh)
                ->event('status_changed')
                ->withChanges(['attributes' => $attributes, 'old' => array_intersect_key($old, $attributes)])
                ->withProperties(['note' => $note])
                ->log('status_changed');

            return $fresh;
        });
    }

    private static function allowed(MaintenanceRequest $request, MaintenanceStatus $target): bool
    {
        if ($request->trashed()) {
            return false;
        }

        return match ($target) {
            MaintenanceStatus::Open => in_array($request->status, [MaintenanceStatus::Scheduled, MaintenanceStatus::Done, MaintenanceStatus::Cancelled], true),
            MaintenanceStatus::Scheduled, MaintenanceStatus::Done, MaintenanceStatus::Cancelled => $request->isEditable(),
        };
    }

    /**
     * The same rule as the form: a visit can't come before the request.
     */
    private static function schedule(MaintenanceRequest $request, string $date): void
    {
        if ($date < $request->requested_on->toDateString()) {
            throw ValidationException::withMessages(['date' => __('maintenance.errors.visit_before_requested')]);
        }

        $request->visit_on = Carbon::parse($date);
    }

    private static function complete(MaintenanceRequest $request, string $date, ?string $note): void
    {
        if ($date < $request->requested_on->toDateString()) {
            throw ValidationException::withMessages(['date' => __('maintenance.errors.completed_before_requested')]);
        }

        $request->completed_on = Carbon::parse($date);
        $request->resolution_note = $note;
        $request->visit_on ??= Carbon::parse($date);
    }

    /**
     * A reopened request needs a new visit: what was recorded about the
     * finished one is cleared (the activity log keeps it).
     */
    private static function reopen(MaintenanceRequest $request): void
    {
        $request->visit_on = null;
        $request->completed_on = null;
        $request->resolution_note = null;
        $request->cancel_reason = null;
    }
}
