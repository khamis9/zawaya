<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Put stock on the showroom floor: the day it goes on display (not in the
 * future), the display price per unit and how many (empty means one).
 */
class PutInShowroomRequest extends FormRequest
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
            'price' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999.99'],
            'quantity' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'date' => __('fields.displayed_on'),
            'price' => __('fields.display_price'),
            'quantity' => __('fields.quantity'),
        ];
    }

    public function quantity(): ?int
    {
        return filled($this->validated('quantity')) ? (int) $this->validated('quantity') : null;
    }
}
