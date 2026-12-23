<?php

namespace App\Actions\Catalog;

use App\Actions\Media\SyncPhoto;
use App\Models\ShowroomDisplayItem;
use App\Models\ShowroomDisplayItemPiece;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Create or update a showroom display item with its displayed pieces and photo.
 * An update produces one activity entry: changed fields, the displayed pieces
 * (as "2 × Large sofa, 1 × Pouf") and the photo change.
 */
class SaveShowroomDisplayItem
{
    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<array<string, mixed>>|null  $pieces  null keeps the item's pieces
     */
    public static function handle(
        ?ShowroomDisplayItem $item,
        array $attributes,
        ?array $pieces,
        ?UploadedFile $photo,
        bool $removePhoto,
        ?int $creatorId,
    ): ShowroomDisplayItem {
        return DB::transaction(function () use ($item, $attributes, $pieces, $photo, $removePhoto, $creatorId): ShowroomDisplayItem {
            $isNew = $item === null;
            $item ??= new ShowroomDisplayItem;
            $before = $isNew ? [] : ShowroomDisplayItem::extractChanges($item);
            $piecesBefore = $isNew ? '' : self::summary($item);

            if (! $isNew) {
                $item->disableLogging();
            }

            $item->fill($isNew ? [...['quantity' => 1], ...$attributes] : $attributes);
            $item->created_by ??= $creatorId;
            $item->save();
            $item->enableLogging();

            if ($pieces !== null) {
                $item->pieces()->delete();
                $item->pieces()->createMany($pieces);
            }

            $photoChange = SyncPhoto::handle($item, $photo, $removePhoto);

            if (! $isNew) {
                self::logUpdate($item, $before, $piecesBefore, $photoChange);
            }

            return $item;
        });
    }

    /**
     * What is displayed, e.g. "2 × Large sofa, 1 × Pouf" (empty for a full set).
     */
    public static function summary(ShowroomDisplayItem $item): string
    {
        return $item->pieces()->get()
            ->map(fn (ShowroomDisplayItemPiece $piece): string => $piece->quantity.' × '.$piece->piece_name)
            ->implode(', ');
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array{old: string|null, new: string|null}|null  $photoChange
     */
    private static function logUpdate(ShowroomDisplayItem $item, array $before, string $piecesBefore, ?array $photoChange): void
    {
        $after = ShowroomDisplayItem::extractChanges($item->refresh());
        $changes = ['attributes' => [], 'old' => []];

        foreach ($after as $field => $value) {
            if (($before[$field] ?? null) !== $value) {
                $changes['attributes'][$field] = $value;
                $changes['old'][$field] = $before[$field] ?? null;
            }
        }

        $piecesAfter = self::summary($item);

        if ($piecesAfter !== $piecesBefore) {
            $changes['attributes']['displayed_pieces'] = $piecesAfter === '' ? null : $piecesAfter;
            $changes['old']['displayed_pieces'] = $piecesBefore === '' ? null : $piecesBefore;
        }

        if ($photoChange !== null) {
            $changes['attributes']['photo'] = $photoChange['new'];
            $changes['old']['photo'] = $photoChange['old'];
        }

        if ($changes['attributes'] === []) {
            return;
        }

        activity('showroom_display')
            ->performedOn($item)
            ->event('updated')
            ->withChanges($changes)
            ->log('updated');
    }
}
