<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Why a payment is voided (required: it is the only trace of the mistake).
 */
class VoidPaymentRequest extends FormRequest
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
            'reason' => ['required', 'string', 'max:2000'],
            // For a share of a pay on account: all of it (the default) or this row only.
            'scope' => ['nullable', Rule::in(['group', 'one'])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['reason' => __('payments.fields.void_reason')];
    }

    public function reason(): string
    {
        return trim((string) $this->validated('reason'));
    }

    public function wholeGroup(): bool
    {
        return $this->validated('scope') !== 'one';
    }
}
