<?php

namespace App\Http\Resources;

use App\Models\Preform;
use App\Support\CustomerLedger;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A customer's account (CustomerLedger::for()): figures, preforms, ledger and
 * payments. Only ever sent to people with customer_accounts.view.
 *
 * @phpstan-import-type LedgerEntry from CustomerLedger
 *
 * @property array{summary: array<string, string>, preforms: iterable<Preform>, payments: iterable<mixed>, entries: list<LedgerEntry>} $resource
 */
class AccountResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $account = $this->resource;

        return [
            'summary' => $account['summary'],
            'preforms' => collect($account['preforms'])->map(fn (Preform $preform): array => [
                'id' => $preform->id,
                'number' => $preform->number,
                'status' => $preform->status->value,
                'order_date' => $preform->order_date->toDateString(),
                'delivery_date' => $preform->delivery_date->toDateString(),
                'total' => $preform->total,
                'paid' => $preform->paidAmount(),
                'remaining' => $preform->remainingAmount(),
                'held' => $preform->heldAmount(),
                'next_payment_on' => $preform->next_payment_on?->toDateString(),
                'accepts_payments' => $preform->acceptsPayments(),
            ])->values()->all(),
            'entries' => $account['entries'],
            'payments' => PaymentResource::collection($account['payments'])->resolve($request),
        ];
    }
}
