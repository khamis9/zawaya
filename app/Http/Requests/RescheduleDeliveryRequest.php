<?php

namespace App\Http\Requests;

use App\Models\Preform;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The new delivery day. It can't be before the day the order was taken, the
 * same rule as the preform form.
 */
class RescheduleDeliveryRequest extends FormRequest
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
        $preform = $this->route('preform');

        return [
            'delivery_date' => [
                'required',
                'date_format:Y-m-d',
                ...($preform instanceof Preform ? ['after_or_equal:'.$preform->order_date->toDateString()] : []),
            ],
            // A place in the new day (Undo); otherwise the delivery goes last.
            'position' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['delivery_date' => __('fields.delivery_date')];
    }
}
