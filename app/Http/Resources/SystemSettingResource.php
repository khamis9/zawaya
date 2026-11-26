<?php

namespace App\Http\Resources;

use App\Models\SystemSetting;
use App\Support\Phone;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The system settings, as the administrator's forms show them.
 *
 * @mixin SystemSetting
 */
class SystemSettingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'shop_name_ar' => $this->shop_name_ar,
            'shop_name_en' => $this->shop_name_en,
            'phones' => array_map(fn (string $phone): string => (string) Phone::format($phone), $this->phones),
            'address_ar' => $this->address_ar,
            'address_en' => $this->address_en,
            'footer_note' => $this->footer_note,
            'default_print_language' => $this->default_print_language->value,
            'default_delivery_lead_days' => $this->default_delivery_lead_days,
        ];
    }
}
