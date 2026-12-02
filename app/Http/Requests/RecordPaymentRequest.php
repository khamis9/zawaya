<?php

namespace App\Http\Requests;

use App\Enums\PaymentMethod;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Money in (a payment on a preform) or out (a refund from a cancelled one).
 * Limits that depend on the preform are checked by the actions, under a lock.
 */
class RecordPaymentRequest extends FormRequest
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
            ...($this->routeIs('payments.store') ? ['preform_id' => ['required', 'integer', Rule::exists('preforms', 'id')->withoutTrashed()]] : []),
            'amount' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:9999999.99'],
            'method' => ['required', Rule::enum(PaymentMethod::class)],
            'paid_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'note' => ['nullable', 'string', 'max:2000'],
            ...($this->routeIs('payments.store') ? ['next_payment_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today']] : []),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'preform_id' => __('fields.preform'),
            'amount' => __('fields.amount'),
            'method' => __('fields.payment_method'),
            'paid_on' => __('fields.date'),
            'note' => __('fields.notes'),
            'next_payment_on' => __('fields.next_payment_date'),
        ];
    }

    public function paymentMethod(): PaymentMethod
    {
        return PaymentMethod::from((string) $this->validated('method'));
    }

    public function nextPaymentOn(): ?string
    {
        $date = $this->validated('next_payment_on');

        return is_string($date) && $date !== '' ? $date : null;
    }

    public function note(): ?string
    {
        $note = $this->validated('note');

        return is_string($note) && trim($note) !== '' ? trim($note) : null;
    }
}
