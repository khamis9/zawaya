<?php

namespace App\Http\Requests\Admin;

use App\Actions\RaiseDocumentNumber;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The new next number of a document series. That it is higher than the current
 * one, and unused, is checked by RaiseDocumentNumber under the counter's lock.
 */
class RaiseDocumentNumberRequest extends FormRequest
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
            'next' => ['required', 'integer', 'min:1', 'max:'.RaiseDocumentNumber::MAX],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['next' => __('fields.next_number')];
    }
}
