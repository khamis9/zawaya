<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Take stock that came from the showroom floor back to it: the day it goes
 * back on display (not in the future) and an optional note for the stock item.
 */
class ReturnToShowroomRequest extends FormRequest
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
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'note' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'date' => __('fields.date'),
            'note' => __('fields.notes'),
        ];
    }

    public function note(): ?string
    {
        return filled($this->validated('note')) ? trim((string) $this->validated('note')) : null;
    }
}
