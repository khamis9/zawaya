<?php

namespace App\Http\Requests;

use App\Concerns\CollectsPaymentOnDelivery;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A delivery note, or an empty value to clear it. Postponing a delivery needs
 * a note (why it moved); marking it delivered doesn't, and can record what
 * was collected at the door.
 */
class DeliveryNoteRequest extends FormRequest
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
            'note' => [$this->routeIs('deliveries.postpone') ? 'required' : 'nullable', 'string', 'max:2000'],
            ...($this->routeIs('deliveries.delivered') ? $this->collectedRules() : []),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['note' => __('fields.notes'), ...$this->collectedAttributes()];
    }

    public function note(): ?string
    {
        $note = $this->validated('note');

        return is_string($note) && trim($note) !== '' ? trim($note) : null;
    }
}
