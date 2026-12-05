<?php

namespace App\Http\Requests;

use App\Enums\PaymentMethod;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Pay on account: the amount received and how it is split over the customer's
 * preforms. What each preform may take is checked by the action, under a lock.
 */
class StoreAccountPaymentRequest extends FormRequest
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
            'method' => ['required', Rule::enum(PaymentMethod::class)],
            'paid_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'note' => ['nullable', 'string', 'max:2000'],
            'next_payment_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            // Left out, the amount is split oldest first.
            'allocations' => ['sometimes', 'array', 'list', 'max:500'],
            'allocations.*.preform_id' => ['required', 'integer', 'distinct'],
            'allocations.*.amount' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999.99'],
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
            'paid_on' => __('fields.date'),
            'note' => __('fields.notes'),
            'next_payment_on' => __('fields.next_payment_date'),
            'allocations.*.preform_id' => __('fields.preform'),
            'allocations.*.amount' => __('fields.amount'),
        ];
    }

    public function paymentMethod(): PaymentMethod
    {
        return PaymentMethod::from((string) $this->validated('method'));
    }

    public function note(): ?string
    {
        $note = $this->validated('note');

        return is_string($note) && trim($note) !== '' ? trim($note) : null;
    }

    public function nextPaymentOn(): ?string
    {
        $date = $this->validated('next_payment_on');

        return is_string($date) && $date !== '' ? $date : null;
    }

    /**
     * @return list<array{preform_id: int, amount: string|null}>|null
     */
    public function allocations(): ?array
    {
        $allocations = $this->validated('allocations');

        if (! is_array($allocations)) {
            return null;
        }

        return array_values(array_map(fn (array $allocation): array => [
            'preform_id' => (int) $allocation['preform_id'],
            'amount' => isset($allocation['amount']) ? (string) $allocation['amount'] : null,
        ], $allocations));
    }
}
