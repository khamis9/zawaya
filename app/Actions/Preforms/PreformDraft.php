<?php

namespace App\Actions\Preforms;

use App\Enums\PaymentMethod;

/**
 * A preform ready to save: checked, priced and totalled on the server.
 */
readonly class PreformDraft
{
    /**
     * @param  array<string, mixed>  $attributes  the preform's own columns
     * @param  list<array{id: int|null, attributes: array<string, mixed>, pieces: list<array<string, mixed>>}>  $lines
     */
    public function __construct(
        public array $attributes,
        public array $lines,
        public string $firstPayment,
        public ?PaymentMethod $paymentMethod,
    ) {}
}
