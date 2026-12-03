<?php

namespace App\Support;

use App\Models\SupplierOrder;
use App\Models\SupplierOrderLine;
use App\Models\SystemSetting;
use Illuminate\Support\Str;

/**
 * The free way to send a supplier their order: a wa.me link with the message
 * already written, in the default print language. The PDF is attached by hand
 * (WhatsApp links can't carry files). No prices and nothing about the customer.
 */
class SupplierOrderWhatsApp
{
    /**
     * Null when the supplier has no phone.
     */
    public static function url(SupplierOrder $order): ?string
    {
        $number = Phone::whatsapp($order->supplier->phone);

        return $number === null ? null : 'https://wa.me/'.$number.'?text='.rawurlencode(self::message($order));
    }

    public static function message(SupplierOrder $order): string
    {
        $locale = SystemSetting::current()->default_print_language->value;

        $message = [
            __('supplier_orders.whatsapp.greeting', ['supplier' => $order->supplier->name], $locale),
            __('supplier_orders.whatsapp.order', ['number' => $order->displayNumber()], $locale),
        ];

        foreach ($order->lines as $line) {
            $message[] = '- '.self::item($line);
        }

        if ($order->expected_on !== null) {
            $message[] = __('supplier_orders.whatsapp.expected', ['date' => PrintFormat::date($order->expected_on)], $locale);
        }

        $message[] = __('supplier_orders.whatsapp.attached', [], $locale);

        return implode("\n", $message);
    }

    private static function item(SupplierOrderLine $line): string
    {
        $details = collect(preg_split('/\R/u', (string) $line->details) ?: [])
            ->map(fn (string $part): string => trim($part))
            ->filter()
            ->implode(' · ');

        return $line->summary().($details === '' ? '' : ' ('.Str::limit($details, 200).')');
    }
}
