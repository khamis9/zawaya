<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CloseCashDayRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'counted_cash' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999.99'],
            'note' => ['nullable', 'string', 'max:2000'],
            'record_difference' => ['nullable', 'boolean'],
        ];
    }
}
