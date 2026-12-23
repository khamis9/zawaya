<?php

namespace App\Http\Requests;

use App\Enums\StockStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Sell stock (with the preform it went to, when known), take it out of stock,
 * or put it back, on a date that is not in the future.
 */
class ChangeStockStatusRequest extends FormRequest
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
            'status' => ['required', Rule::enum(StockStatus::class)],
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'preform_id' => ['nullable', 'integer', Rule::exists('preforms', 'id')->whereNull('deleted_at')],
            'note' => ['nullable', 'string', 'max:2000'],
            // How many are sold or taken out; missing means all of them.
            'quantity' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'status' => __('fields.status'),
            'date' => __('fields.date'),
            'preform_id' => __('fields.preform'),
            'note' => __('fields.notes'),
            'quantity' => __('warehouse.stock.quantity_to_move'),
        ];
    }

    public function status(): StockStatus
    {
        return StockStatus::from((string) $this->validated('status'));
    }

    public function preformId(): ?int
    {
        return $this->status() === StockStatus::Sold && filled($this->validated('preform_id')) ? (int) $this->validated('preform_id') : null;
    }

    public function quantity(): ?int
    {
        return $this->status() !== StockStatus::InStock && filled($this->validated('quantity')) ? (int) $this->validated('quantity') : null;
    }

    public function note(): ?string
    {
        return filled($this->validated('note')) ? trim((string) $this->validated('note')) : null;
    }
}
