<?php

namespace App\Http\Requests;

use App\Enums\DisplayStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Mark a display item as sold or removed (with the date), or put it back on display.
 */
class UpdateDisplayStatusRequest extends FormRequest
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
            'status' => ['required', Rule::enum(DisplayStatus::class)],
            'date' => ['required', 'date_format:Y-m-d'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'status' => __('fields.status'),
            'date' => __('fields.date'),
        ];
    }

    public function status(): DisplayStatus
    {
        return DisplayStatus::from((string) $this->validated('status'));
    }
}
