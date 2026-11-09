<?php

namespace App\Http\Requests;

use App\Enums\PreformStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Move a preform to active, pending or archived. Cancelling has its own request.
 */
class ChangePreformStatusRequest extends FormRequest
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
            'status' => ['required', Rule::in([PreformStatus::Active->value, PreformStatus::Pending->value, PreformStatus::Archived->value])],
            'note' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'status' => __('fields.status'),
            'note' => __('fields.notes'),
        ];
    }

    public function status(): PreformStatus
    {
        return PreformStatus::from((string) $this->validated('status'));
    }
}
