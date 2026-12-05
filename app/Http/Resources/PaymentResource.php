<?php

namespace App\Http\Resources;

use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One payment row. Receipt numbers are only included for users with
 * `customer_accounts.view`; which rows such a screen gets is the caller's job.
 *
 * @mixin Payment
 */
class PaymentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $seesAccounts = (bool) $request->user()?->seesCustomerAccounts();

        return [
            'id' => $this->id,
            'kind' => $this->kind->value,
            'amount' => $this->amount,
            'method' => $this->method?->value,
            'paid_on' => $this->paid_on->toDateString(),
            'received_by' => $this->whenLoaded('receiver', fn () => $this->receiver === null ? null : ['id' => $this->receiver->id, 'name' => $this->receiver->name]),
            'note' => $this->note,
            'receipt_number' => $this->when($seesAccounts, fn () => $this->displayReceiptNumber()),
            // Set on the shares of a pay on account split over several rows; one
            // with a single row reads and voids like any payment.
            'account_payment_id' => $this->when($seesAccounts, fn () => count($this->account_receipt['lines'] ?? []) > 1 ? $this->account_payment_id : null),
            'has_receipt' => $seesAccounts && $this->hasPrintableReceipt(),
            'voided_at' => $this->voided_at?->toIso8601String(),
            'voided_by' => $this->whenLoaded('voider', fn () => $this->voider === null ? null : ['id' => $this->voider->id, 'name' => $this->voider->name]),
            'void_reason' => $this->void_reason,
            'preform_id' => $this->preform_id,
            'preform_number' => $this->whenLoaded('preform', fn () => $this->preform->number),
            // The other preform of a transfer.
            'related_preform_number' => $this->whenLoaded('related', fn () => $this->related?->preform?->number),
        ];
    }
}
