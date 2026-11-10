<?php

namespace App\Concerns;

use App\Enums\PaymentMethod;
use App\Support\Money;
use Illuminate\Validation\Rule;

/**
 * The optional "Amount collected" of marking a preform delivered (from the
 * preform page or the delivery schedule). For form requests.
 */
trait CollectsPaymentOnDelivery
{
    /**
     * @return array<string, array<mixed>>
     */
    protected function collectedRules(): array
    {
        return [
            'collected_amount' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999.99'],
            // Required with an amount above 0 (checked by DeliverPreform).
            'collected_method' => ['nullable', Rule::enum(PaymentMethod::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function collectedAttributes(): array
    {
        return [
            'collected_amount' => __('payments.fields.collected_amount'),
            'collected_method' => __('fields.payment_method'),
        ];
    }

    /**
     * The amount collected, or null when nothing was.
     */
    public function collectedAmount(): ?string
    {
        $amount = $this->validated('collected_amount');

        return filled($amount) && Money::toCents((string) $amount) > 0 ? Money::fromCents(Money::toCents((string) $amount)) : null;
    }

    public function collectedMethod(): ?PaymentMethod
    {
        $method = $this->validated('collected_method');

        return filled($method) ? PaymentMethod::from((string) $method) : null;
    }
}
