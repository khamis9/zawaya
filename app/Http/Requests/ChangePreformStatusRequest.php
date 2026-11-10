<?php

namespace App\Http\Requests;

use App\Concerns\CollectsPaymentOnDelivery;
use App\Enums\PreformStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Move a preform to active, pending or archived. Cancelling has its own request.
 * Marking it delivered (archived) can record what was collected at the door.
 */
class ChangePreformStatusRequest extends FormRequest
{
    use CollectsPaymentOnDelivery;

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
            ...$this->collectedRules(),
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
            ...$this->collectedAttributes(),
        ];
    }

    public function status(): PreformStatus
    {
        return PreformStatus::from((string) $this->validated('status'));
    }
}
