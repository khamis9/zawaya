<?php

namespace App\Http\Resources;

use App\Models\SupplierOrder;
use App\Support\SupplierLedger;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A supplier's account (SupplierLedger::for()): figures, orders, ledger and
 * payments. Only ever sent to people with supplier_orders.view.
 *
 * @phpstan-import-type LedgerEntry from SupplierLedger
 *
 * @property array{summary: array<string, string>, orders: iterable<SupplierOrder>, payments: iterable<mixed>, entries: list<LedgerEntry>} $resource
 */
class SupplierAccountResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $account = $this->resource;

        return [
            'summary' => $account['summary'],
            'orders' => SupplierOrderResource::collection($account['orders'])->resolve($request),
            'entries' => $account['entries'],
            'payments' => SupplierPaymentResource::collection($account['payments'])->resolve($request),
        ];
    }
}
