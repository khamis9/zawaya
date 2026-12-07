<?php

namespace App\Http\Requests;

use App\Enums\CashBoxEntryType;
use App\Enums\PaymentMethod;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A manual cash box entry. What depends on other rows (one opening balance,
 * the open part of an advance) is checked by the action under a lock.
 */
class SaveCashBoxEntryRequest extends FormRequest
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
            'type' => ['required', Rule::enum(CashBoxEntryType::class)],
            'method' => ['required', Rule::enum(PaymentMethod::class)],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:9999999.99'],
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'direction' => ['nullable', 'required_if:type,adjustment', Rule::in(['in', 'out'])],
            'category' => ['nullable', 'required_if:type,expense', 'string', 'max:120'],
            'paid_to' => ['nullable', 'string', 'max:160'],
            'employee_id' => ['nullable', 'required_if:type,advance,advance_return', 'integer', Rule::exists('employees', 'id')->whereNull('deleted_at')],
            'advance_id' => ['nullable', 'required_if:type,advance_return', 'integer'],
            'note' => ['nullable', 'required_if:type,adjustment', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'type' => __('cash_box.fields.type'),
            'method' => __('fields.payment_method'),
            'amount' => __('fields.amount'),
            'date' => __('fields.date'),
            'direction' => __('cash_box.fields.direction'),
            'category' => __('cash_box.fields.category'),
            'paid_to' => __('cash_box.fields.paid_to'),
            'employee_id' => __('cash_box.fields.employee'),
            'advance_id' => __('cash_box.fields.advance'),
            'note' => __('fields.notes'),
        ];
    }

    /**
     * @return array{type: CashBoxEntryType, method: PaymentMethod, amount: string, date: string, direction: string|null, category: string|null, employee_id: int|null, advance_id: int|null, paid_to: string|null, note: string|null}
     */
    public function entry(): array
    {
        $clean = fn (string $key): ?string => is_string($this->validated($key)) && trim((string) $this->validated($key)) !== '' ? trim((string) $this->validated($key)) : null;

        return [
            'type' => CashBoxEntryType::from((string) $this->validated('type')),
            'method' => PaymentMethod::from((string) $this->validated('method')),
            'amount' => (string) $this->validated('amount'),
            'date' => (string) $this->validated('date'),
            'direction' => $clean('direction'),
            'category' => $clean('category'),
            'employee_id' => $this->validated('employee_id') === null ? null : (int) $this->validated('employee_id'),
            'advance_id' => $this->validated('advance_id') === null ? null : (int) $this->validated('advance_id'),
            'paid_to' => $clean('paid_to'),
            'note' => $clean('note'),
        ];
    }
}
