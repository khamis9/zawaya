<?php

namespace App\Support;

use App\Enums\StockStatus;
use App\Models\StockItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * The ready stock list: finished goods kept in the warehouse for nobody in
 * particular. Items in stock are shown by default; "all" is an explicit choice
 * because a table filter's default can't be cleared. The screen and the printed
 * stock list share this definition.
 */
class StockLog
{
    public const string ALL = 'all';

    public const string ARCHIVED = 'archived';

    /**
     * @return TableQuery<StockItem>
     */
    public static function table(Request $request, bool $canSeeArchived = false): TableQuery
    {
        $statuses = [...StockStatus::values(), self::ALL];

        if ($canSeeArchived) {
            $statuses[] = self::ARCHIVED;
        }

        return TableQuery::for(StockItem::query()->with(['media', 'furnitureModel.media', 'soldPreform.customer', 'showroomDisplayItem.furnitureModel']), $request)
            ->search(function (Builder $query, string $term): void {
                $like = '%'.SearchText::escapeLike(trim($term)).'%';

                $query->where(fn (Builder $query) => $query
                    ->where('name', 'ilike', $like)
                    ->orWhere('color', 'ilike', $like)
                    ->orWhere('location', 'ilike', $like)
                    ->orWhere('contents', 'ilike', $like));
            })
            ->sortable([
                'stocked_on' => 'stocked_on',
                'name' => 'name',
                'quantity' => 'quantity',
                'status' => 'status',
            ], default: 'stocked_on', direction: 'desc')
            ->filter('status', fn (Builder $query, string $status) => match ($status) {
                self::ALL => $query,
                self::ARCHIVED => $query->onlyTrashed(),
                default => $query->where('status', $status),
            }, $statuses, default: StockStatus::InStock->value, searchDefault: self::ALL)
            ->perPage([12, 24, 48, 96], 24)
            ->views(['grid', 'table'], 'grid');
    }

    /**
     * How many units are in stock (not items: an item can be several sets).
     */
    public static function unitsInStock(): int
    {
        return (int) StockItem::query()->where('status', StockStatus::InStock)->sum('quantity');
    }
}
