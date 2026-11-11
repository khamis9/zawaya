<?php

namespace App\Http\Requests;

use App\Actions\SupplierOrders\SaveSupplierOrder;
use App\Models\SupplierOrder;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * A supplier order's fields and lines. Only the shape is checked here; the
 * total is always worked out by SaveSupplierOrder, never read from the browser.
 */
class SaveSupplierOrderRequest extends FormRequest
{
    private const array MONEY = ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999.99'];

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $order = $this->order();

        return [
            // New orders go to active suppliers; an existing order keeps its own.
            'supplier_id' => ['required', 'integer', Rule::exists('suppliers', 'id')->where(fn ($query) => $query->whereNull('deleted_at')->where(fn ($query) => $query->where('is_active', true)->when($order !== null, fn ($query) => $query->orWhere('id', $order?->supplier_id))))],
            'customer_id' => ['nullable', 'integer', Rule::exists('customers', 'id')->where(fn ($query) => $query->whereNull('deleted_at')->when($order?->customer_id !== null, fn ($query) => $query->orWhere('id', $order?->customer_id)))],
            'preform_id' => ['nullable', 'integer', Rule::exists('preforms', 'id')->where(fn ($query) => $query->whereNull('deleted_at')->when($order?->preform_id !== null, fn ($query) => $query->orWhere('id', $order?->preform_id)))],
            'ordered_on' => ['required', 'date_format:Y-m-d'],
            'expected_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:ordered_on'],
            'voucher_number' => ['nullable', 'string', 'max:60'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'lines' => ['required', 'array', 'min:1', 'max:60'],
            'lines.*.id' => ['nullable', 'integer'],
            'lines.*.description' => ['required', 'string', 'max:300'],
            'lines.*.quantity' => ['required', 'integer', 'min:1', 'max:99999'],
            'lines.*.unit_price' => self::MONEY,
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'supplier_id' => __('fields.supplier'),
            'customer_id' => __('fields.customer'),
            'preform_id' => __('fields.preform'),
            'ordered_on' => __('fields.order_date'),
            'expected_on' => __('fields.expected_receipt_date'),
            'voucher_number' => __('fields.voucher_number'),
            'notes' => __('fields.details'),
            'lines' => __('fields.items'),
            'lines.*.description' => __('fields.description'),
            'lines.*.quantity' => __('fields.quantity'),
            'lines.*.unit_price' => __('fields.unit_price'),
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $ownIds = $this->order()?->lines()->pluck('id')->all() ?? [];

                foreach ((array) $this->input('lines', []) as $index => $line) {
                    if (filled($line['id'] ?? null) && ! in_array((int) $line['id'], $ownIds, true)) {
                        $validator->errors()->add("lines.{$index}.id", __('supplier_orders.errors.invalid_line'));
                    }
                }

                if (SaveSupplierOrder::prepare($this->lines())['total'] > SaveSupplierOrder::MAX_CENTS) {
                    $validator->errors()->add('lines', __('supplier_orders.errors.total_too_large'));
                }
            },
        ];
    }

    /**
     * @return array{supplier_id: int, customer_id: int|null, preform_id: int|null, ordered_on: string, expected_on: string|null, voucher_number: string|null, notes: string|null}
     */
    public function attributesForModel(): array
    {
        $data = $this->validated();

        return [
            'supplier_id' => (int) $data['supplier_id'],
            'customer_id' => filled($data['customer_id'] ?? null) ? (int) $data['customer_id'] : null,
            'preform_id' => filled($data['preform_id'] ?? null) ? (int) $data['preform_id'] : null,
            'ordered_on' => (string) $data['ordered_on'],
            'expected_on' => filled($data['expected_on'] ?? null) ? (string) $data['expected_on'] : null,
            'voucher_number' => filled($data['voucher_number'] ?? null) ? trim((string) $data['voucher_number']) : null,
            'notes' => filled($data['notes'] ?? null) ? trim((string) $data['notes']) : null,
        ];
    }

    /**
     * @return list<array{id: int|null, description: string, quantity: int, unit_price: string}>
     */
    public function lines(): array
    {
        $lines = [];

        /** @var array<int, array<string, mixed>> $input */
        $input = $this->input('lines', []);

        foreach ($input as $line) {
            $lines[] = [
                'id' => filled($line['id'] ?? null) ? (int) $line['id'] : null,
                'description' => trim((string) ($line['description'] ?? '')),
                'quantity' => (int) ($line['quantity'] ?? 1),
                'unit_price' => (string) ($line['unit_price'] ?? '0'),
            ];
        }

        return $lines;
    }

    private function order(): ?SupplierOrder
    {
        $order = $this->route('order');

        return $order instanceof SupplierOrder ? $order : null;
    }
}
