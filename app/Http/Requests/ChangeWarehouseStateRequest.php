<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The day an order's goods arrived in the warehouse, were delivered to the
 * customer or delivered directly (any past day, never the future), and an
 * optional note.
 */
class ChangeWarehouseStateRequest extends FormRequest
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

    public function stateDate(): string
    {
        return (string) $this->validated('date');
    }

    public function note(): ?string
    {
        return filled($this->validated('note')) ? trim((string) $this->validated('note')) : null;
    }
}
