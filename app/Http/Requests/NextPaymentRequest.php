<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The date a customer promised the next payment on one preform: today or
 * later, or empty to clear it.
 */
class NextPaymentRequest extends FormRequest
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
            'next_payment_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['next_payment_on' => __('fields.next_payment_date')];
    }

    public function nextPaymentOn(): ?string
    {
        $date = $this->validated('next_payment_on');

        return is_string($date) && $date !== '' ? $date : null;
    }
}
