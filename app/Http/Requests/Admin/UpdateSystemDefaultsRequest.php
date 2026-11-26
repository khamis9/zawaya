<?php

namespace App\Http\Requests\Admin;

use App\Enums\Locale;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The print language used when none is chosen, and the delivery lead time a new
 * preform starts with.
 */
class UpdateSystemDefaultsRequest extends FormRequest
{
    public const int MAX_LEAD_DAYS = 365;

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
            'default_print_language' => ['required', Rule::enum(Locale::class)],
            'default_delivery_lead_days' => ['required', 'integer', 'min:0', 'max:'.self::MAX_LEAD_DAYS],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'default_print_language' => __('fields.default_print_language'),
            'default_delivery_lead_days' => __('fields.default_delivery_lead_days'),
        ];
    }
}
