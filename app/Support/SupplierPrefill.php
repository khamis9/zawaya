<?php

namespace App\Support;

use App\Enums\SaleUnit;
use App\Models\Preform;
use App\Models\PreformLine;
use App\Models\PreformLinePiece;
use App\Models\SupplierOrderLine;
use App\Models\SystemSetting;

/**
 * What a preform's lines offer to a new supplier order: name, quantity and the
 * details (pieces, colour and the line's Details). The line's internal Notes
 * (`remarks`) are never part of it, because the supplier is sent these details.
 */
class SupplierPrefill
{
    /**
     * Load `lines.pieces`, `lines.media` and `lines.supplierOrderLines.order` first.
     *
     * @return list<array{preform_line_id: int, name: string, quantity: int, details: string, source: string, ordered: bool, photos: int}>
     */
    public static function for(Preform $preform): array
    {
        return array_values($preform->lines->map(fn (PreformLine $line): array => [
            'preform_line_id' => $line->id,
            'name' => $line->item_name,
            'quantity' => $line->sale_unit === SaleUnit::Pieces ? 1 : $line->quantity,
            'details' => self::details($line),
            'source' => $line->source->value,
            'ordered' => $line->supplierOrderLines->contains(
                fn (SupplierOrderLine $orderLine): bool => $orderLine->order !== null && ! $orderLine->order->isCancelled(),
            ),
            'photos' => $line->getMedia('images')->count(),
        ])->all());
    }

    /**
     * Labels are in the default print language: the supplier reads them.
     */
    private static function details(PreformLine $line): string
    {
        $locale = SystemSetting::current()->default_print_language->value;

        $parts = [];

        if ($line->sale_unit === SaleUnit::Pieces) {
            $parts[] = $line->pieces
                ->map(fn (PreformLinePiece $piece): string => $piece->quantity.' × '.$piece->piece_name)
                ->implode($locale === 'ar' ? '، ' : ', ');
        }

        if (filled($line->color)) {
            $parts[] = __('supplier_orders.prefill.color', ['color' => $line->color], $locale);
        }

        $parts[] = (string) $line->notes;

        return implode("\n", array_filter($parts, fn (string $part): bool => trim($part) !== ''));
    }
}
