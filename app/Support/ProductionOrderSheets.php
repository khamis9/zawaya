<?php

namespace App\Support;

use App\Enums\ProductionOrderType;
use App\Models\ProductionOrder;
use App\Models\ProductionOrderItem;

/**
 * Lays production orders out on sheets of paper. Living-room orders go two per
 * A4 page, in the order given; bedroom and generic ones get their own pages. A
 * living-room order too long for half a page (details, or pieces without a
 * size) also gets a page of its own, so nothing is ever cut off.
 */
class ProductionOrderSheets
{
    /**
     * Lines of details that fit in half a page, with and without photos.
     */
    private const int HALF_PAGE_LINES = 14;

    private const int HALF_PAGE_LINES_WITH_PHOTOS = 9;

    private const int CHARACTERS_PER_LINE = 60;

    /**
     * Lines that fit in the size column: its heading, a row per size (with a
     * second line for measurements or a side) and the pieces without a size.
     */
    private const int SIZE_COLUMN_LINES = 12;

    private const int CHARACTERS_PER_SIZE_COLUMN_LINE = 24;

    /**
     * The room a "Cancelled" or "Updated after sending" row takes, in lines.
     */
    private const int LINES_PER_MARK = 3;

    /**
     * @param  iterable<ProductionOrder>  $orders
     * @return list<PrintSheet>
     */
    public static function for(iterable $orders, bool $photos = true): array
    {
        $pages = [];
        $halfFilledPage = null;

        foreach ($orders as $order) {
            if (! self::fitsHalfPage($order, $photos)) {
                $pages[] = [$order];

                continue;
            }

            if ($halfFilledPage !== null) {
                $pages[$halfFilledPage][] = $order;
                $halfFilledPage = null;

                continue;
            }

            $pages[] = [$order];
            $halfFilledPage = array_key_last($pages);
        }

        return array_map(fn (array $pageOrders): PrintSheet => self::sheet($pageOrders, $photos), $pages);
    }

    /**
     * @param  non-empty-list<ProductionOrder>  $orders
     */
    private static function sheet(array $orders, bool $photos): PrintSheet
    {
        return match ($orders[0]->type) {
            ProductionOrderType::LivingRoom => new PrintSheet('print.production-order.living-room', [
                'orders' => $orders,
                'photos' => $photos,
                'fullPage' => ! self::fitsHalfPage($orders[0], $photos),
            ]),
            ProductionOrderType::Bedroom => new PrintSheet('print.production-order.bedroom', ['order' => $orders[0], 'photos' => $photos]),
            ProductionOrderType::Generic => new PrintSheet('print.production-order.generic', ['order' => $orders[0], 'photos' => $photos]),
        };
    }

    private static function fitsHalfPage(ProductionOrder $order, bool $photos): bool
    {
        if ($order->type !== ProductionOrderType::LivingRoom) {
            return false;
        }

        $hasPhotos = $order->getMedia('images')->isNotEmpty()
            || $order->items->contains(fn (ProductionOrderItem $item): bool => $item->getMedia('images')->isNotEmpty());

        $limit = $photos && $hasPhotos
            ? self::HALF_PAGE_LINES_WITH_PHOTOS
            : self::HALF_PAGE_LINES;

        $marks = (int) ($order->cancelled_at !== null) + (int) ($order->updated_after_sending_at !== null) + (int) ($order->sent_at === null);
        $taken = self::extraHeaderLines($order) + $marks * self::LINES_PER_MARK;

        return self::lineCount(trim($order->details."\n".$order->remarks)) + $taken <= $limit
            && self::sizeColumnLineCount($order) + $taken <= self::SIZE_COLUMN_LINES;
    }

    /**
     * Lines of the size column: the heading, a line per size (and one more when
     * it has measurements or a side), a blank line per size on an empty order,
     * then the pieces without a size.
     */
    private static function sizeColumnLineCount(ProductionOrder $order): int
    {
        $sized = $order->items->whereNotNull('size_type');
        $rows = $sized->sum(fn (ProductionOrderItem $item): int => 1 + (int) ($item->length_cm !== null || $item->depth_cm !== null || $item->side !== null));

        if ($order->items->isEmpty()) {
            $rows = app(CatalogLists::class)->activeSizes()->count();
        }

        return 1 + $rows + self::unsizedLineCount($order);
    }

    /**
     * Lines taken by the pieces without a size ("4 × Chairs").
     */
    private static function unsizedLineCount(ProductionOrder $order): int
    {
        return (int) $order->items->whereNull('size_type')
            ->sum(fn (ProductionOrderItem $item): int => max(1, (int) ceil(mb_strlen("{$item->quantity} × {$item->name} {$item->notes}") / self::CHARACTERS_PER_SIZE_COLUMN_LINE)));
    }

    private static function lineCount(string $text): int
    {
        return collect(preg_split('/\R/u', $text) ?: [])
            ->sum(fn (string $line): int => max(1, (int) ceil(mb_strlen($line) / self::CHARACTERS_PER_LINE)));
    }

    /**
     * Lines the header grows by when a name, address or model wraps.
     */
    private static function extraHeaderLines(ProductionOrder $order): int
    {
        $customer = $order->preform?->customer;
        $wraps = fn (?string $text, int $perLine): int => max(0, (int) ceil(mb_strlen((string) $text) / $perLine) - 1);

        return max($wraps($customer?->name, 20), $wraps($customer?->address, 50))
            + max($wraps($order->model_name, 20), $wraps($order->color, 20));
    }
}
