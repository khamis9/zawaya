<?php

namespace App\Http\Requests;

use App\Enums\SupplierPaymentMethod;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Money paid to a supplier. The balance limit is checked by the action, under
 * a lock, so it can't be beaten by two payments at once.
 */
class RecordSupplierPaymentRequest extends FormRequest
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
            'amount' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:9999999.99'],
            'method' => ['required', Rule::enum(SupplierPaymentMethod::class)],
            'method_note' => ['nullable', 'required_if:method,other', 'string', 'max:200'],
            'paid_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'note' => ['nullable', 'string', 'max:2000'],
            'is_advance' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'amount' => __('fields.amount'),
            'method' => __('fields.payment_method'),
            'method_note' => __('fields.method_note'),
            'paid_on' => __('fields.date'),
            'note' => __('fields.notes'),
            'is_advance' => __('fields.advance_payment'),
        ];
    }

    public function paymentMethod(): SupplierPaymentMethod
    {
        return SupplierPaymentMethod::from((string) $this->validated('method'));
    }

    public function methodNote(): ?string
    {
        $note = $this->validated('method_note');

        return is_string($note) && trim($note) !== '' ? trim($note) : null;
    }

    public function note(): ?string
    {
        $note = $this->validated('note');

        return is_string($note) && trim($note) !== '' ? trim($note) : null;
    }

    public function isAdvance(): bool
    {
        return $this->boolean('is_advance');
    }
}
