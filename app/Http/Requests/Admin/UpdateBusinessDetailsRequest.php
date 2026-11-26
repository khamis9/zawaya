<?php

namespace App\Http\Requests\Admin;

use App\Models\SystemSetting;
use App\Rules\PhoneNumber;
use App\Support\Phone;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The business details printed on preforms, receipts and statements. Every
 * field is optional: an empty one is left off the paper. The lengths keep the
 * letterhead to a couple of lines.
 */
class UpdateBusinessDetailsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'shop_name_ar' => ['nullable', 'string', 'max:100'],
            'shop_name_en' => ['nullable', 'string', 'max:100'],
            'phones' => ['nullable', 'array', 'max:'.SystemSetting::MAX_PHONES],
            'phones.*' => ['nullable', 'string', 'max:30', new PhoneNumber],
            'address_ar' => ['nullable', 'string', 'max:160'],
            'address_en' => ['nullable', 'string', 'max:160'],
            'footer_note' => ['nullable', 'string', 'max:200'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'shop_name_ar' => __('fields.shop_name_ar'),
            'shop_name_en' => __('fields.shop_name_en'),
            'phones' => __('fields.phone'),
            'phones.*' => __('fields.phone'),
            'address_ar' => __('fields.address_ar'),
            'address_en' => __('fields.address_en'),
            'footer_note' => __('fields.footer_note'),
        ];
    }

    /**
     * @return array{shop_name_ar: string|null, shop_name_en: string|null, phones: list<string>, address_ar: string|null, address_en: string|null, footer_note: string|null}
     */
    public function details(): array
    {
        $text = fn (string $field): ?string => filled($this->validated($field)) ? trim((string) $this->validated($field)) : null;
        $phones = [];

        foreach ((array) $this->validated('phones', []) as $phone) {
            $normalized = filled($phone) ? Phone::normalize((string) $phone) : null;

            if ($normalized !== null) {
                $phones[] = $normalized;
            }
        }

        return [
            'shop_name_ar' => $text('shop_name_ar'),
            'shop_name_en' => $text('shop_name_en'),
            'phones' => array_values(array_unique($phones)),
            'address_ar' => $text('address_ar'),
            'address_en' => $text('address_en'),
            'footer_note' => $text('footer_note'),
        ];
    }
}
