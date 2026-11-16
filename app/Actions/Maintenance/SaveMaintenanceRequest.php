<?php

namespace App\Actions\Maintenance;

use App\Actions\Media\SyncImages;
use App\Enums\MaintenanceStatus;
use App\Models\MaintenanceRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Create or update a maintenance request with its photos. Giving an open
 * request a visit date schedules it; clearing the date of a scheduled one
 * opens it again (the status is part of the same activity entry). Finished
 * requests (done, cancelled) are reopened first, so this never touches them.
 */
class SaveMaintenanceRequest
{
    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<UploadedFile>  $images
     * @param  list<int>  $removeImages
     */
    public static function handle(
        ?MaintenanceRequest $request,
        array $attributes,
        array $images,
        array $removeImages,
        ?int $creatorId,
    ): MaintenanceRequest {
        return DB::transaction(function () use ($request, $attributes, $images, $removeImages, $creatorId): MaintenanceRequest {
            $isNew = $request === null;
            $request ??= new MaintenanceRequest;
            $before = $isNew ? [] : MaintenanceRequest::extractChanges($request);
            $statusBefore = $request->status;

            if (! $isNew) {
                $request->disableLogging();
            }

            $request->fill($attributes);
            $request->created_by ??= $creatorId;

            if ($request->isEditable() || $isNew) {
                $request->status = filled($request->visit_on) ? MaintenanceStatus::Scheduled : MaintenanceStatus::Open;
            }

            $request->save();
            $request->enableLogging();

            $imageChange = SyncImages::handle($request, $images, $removeImages);

            if (! $isNew) {
                self::logUpdate($request, $before, $statusBefore, $imageChange);
            }

            return $request;
        });
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array{old: string|null, new: string|null}|null  $imageChange
     */
    private static function logUpdate(MaintenanceRequest $request, array $before, MaintenanceStatus $statusBefore, ?array $imageChange): void
    {
        $after = MaintenanceRequest::extractChanges($request->refresh());
        $changes = ['attributes' => [], 'old' => []];

        foreach ($after as $field => $value) {
            if (($before[$field] ?? null) !== $value) {
                $changes['attributes'][$field] = $value;
                $changes['old'][$field] = $before[$field] ?? null;
            }
        }

        if ($request->status !== $statusBefore) {
            $changes['attributes']['status'] = $request->status->value;
            $changes['old']['status'] = $statusBefore->value;
        }

        if ($imageChange !== null) {
            $changes['attributes']['images'] = $imageChange['new'];
            $changes['old']['images'] = $imageChange['old'];
        }

        if ($changes['attributes'] === []) {
            return;
        }

        activity('maintenance')
            ->performedOn($request)
            ->event('updated')
            ->withChanges($changes)
            ->log('updated');
    }
}
