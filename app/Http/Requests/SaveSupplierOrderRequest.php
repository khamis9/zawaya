<?php

namespace App\Http\Requests;

use App\Actions\SupplierOrders\SaveSupplierOrder;
use App\Models\PreformLine;
use App\Models\SupplierItem;
use App\Models\SupplierOrder;
use App\Models\SupplierOrderLine;
use App\Support\PhotoRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * A supplier order's fields and lines. Only the shape is checked here; the
 * total is always worked out by SaveSupplierOrder, never read from the browser.
 */
class SaveSupplierOrderRequest extends FormRequest
{
    /** Photos a line can hold. */
    public const int MAX_LINE_PHOTOS = 8;

    private const array MONEY = ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999.99'];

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
            // Unknown until it is entered: the line then counts $0.
            'lines.*.unit_price' => self::MONEY,
            'lines.*.preform_line_id' => ['nullable', 'integer'],
            'lines.*.supplier_item_id' => ['nullable', 'integer'],
            'lines.*.details' => ['nullable', 'string', 'max:2000'],
            'lines.*.images' => ['nullable', 'array', 'max:'.self::MAX_LINE_PHOTOS],
            'lines.*.images.*' => [PhotoRule::make()],
            'lines.*.remove_images' => ['nullable', 'array'],
            'lines.*.remove_images.*' => ['integer'],
            // How many photos the browser sent: PHP silently drops files past max_file_uploads.
            'photo_count' => ['nullable', 'integer', 'min:0'],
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
            'lines.*.unit_price' => __('fields.buy_price'),
            'lines.*.details' => __('fields.details'),
            'lines.*.images' => __('fields.images'),
            'lines.*.images.*' => __('fields.photo'),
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

                $this->checkLines($validator);
                $this->checkPhotos($validator);

                if (SaveSupplierOrder::prepare($this->lines())['total'] > SaveSupplierOrder::MAX_CENTS) {
                    $validator->errors()->add('lines', __('supplier_orders.errors.total_too_large'));
                }
            },
        ];
    }

    /**
     * Line ids belong to this order, preform lines to its preform and catalog
     * items to its supplier (an archived item only where the order already has it).
     */
    private function checkLines(Validator $validator): void
    {
        $order = $this->order();
        $saved = $order === null ? collect() : $order->lines()->get()->keyBy('id');
        $preformId = filled($this->input('preform_id')) ? $this->integer('preform_id') : null;
        $preformLines = $preformId === null ? [] : PreformLine::query()->where('preform_id', $preformId)->pluck('id')->all();
        $items = SupplierItem::query()
            ->where('supplier_id', $this->integer('supplier_id'))
            ->get()
            ->keyBy('id');

        foreach ((array) $this->input('lines', []) as $index => $line) {
            if (filled($line['id'] ?? null) && ! $saved->has((int) $line['id'])) {
                $validator->errors()->add("lines.{$index}.id", __('supplier_orders.errors.invalid_line'));
            }

            if (filled($line['preform_line_id'] ?? null) && ! in_array((int) $line['preform_line_id'], $preformLines, true)) {
                $validator->errors()->add("lines.{$index}.preform_line_id", __('supplier_orders.errors.invalid_preform_line'));
            }

            if (filled($line['supplier_item_id'] ?? null)) {
                /** @var SupplierItem|null $item */
                $item = $items->get((int) $line['supplier_item_id']);
                /** @var SupplierOrderLine|null $existing */
                $existing = filled($line['id'] ?? null) ? $saved->get((int) $line['id']) : null;

                // A line saved earlier keeps its item even if the item has since moved to another supplier.
                $keepsItem = $existing !== null && $existing->supplier_item_id === (int) $line['supplier_item_id'];

                if ($keepsItem && $item === null) {
                    continue;
                }

                if ($item === null || ($item->isArchived() && $existing?->supplier_item_id !== $item->id)) {
                    $validator->errors()->add("lines.{$index}.supplier_item_id", __('supplier_orders.errors.invalid_item'));
                }
            }
        }
    }

    /**
     * Every photo the browser sent must have arrived, and a line holds at most
     * MAX_LINE_PHOTOS (saved ones kept plus new ones).
     */
    private function checkPhotos(Validator $validator): void
    {
        $lines = array_values((array) $this->input('lines', []));
        $received = array_sum(array_map(fn (int $index): int => count($this->filesOf($index)), array_keys($lines)));

        if ($this->filled('photo_count') && $this->integer('photo_count') !== $received) {
            $validator->errors()->add('lines', __('preforms.errors.photos_lost'));

            return;
        }

        $order = $this->order();
        $saved = $order === null ? collect() : $order->lines()->with('media')->get()->keyBy('id');

        foreach ($lines as $index => $line) {
            /** @var SupplierOrderLine|null $existing */
            $existing = is_array($line) && filled($line['id'] ?? null) ? $saved->get((int) $line['id']) : null;
            $kept = $existing === null ? 0 : $existing->getMedia('images')
                ->reject(fn (Media $media): bool => in_array($media->id, $this->removalsOf($index), true))
                ->count();

            if ($kept + count($this->filesOf($index)) > self::MAX_LINE_PHOTOS) {
                $validator->errors()->add("lines.{$index}.images", __('preforms.errors.too_many_line_photos', ['max' => self::MAX_LINE_PHOTOS]));
            }
        }
    }

    /**
     * @return list<UploadedFile>
     */
    private function filesOf(int $index): array
    {
        $files = $this->file("lines.{$index}.images", []);

        return array_values(is_array($files) ? $files : []);
    }

    /**
     * @return list<int>
     */
    private function removalsOf(int $index): array
    {
        $ids = $this->input("lines.{$index}.remove_images", []);

        return array_map(intval(...), array_values(is_array($ids) ? $ids : []));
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
     * The lines as SaveSupplierOrder takes them. The link and details keys are
     * left out when the request didn't send them, so they stay as they are.
     *
     * @return list<array{id: int|null, description: string, quantity: int, unit_price: string|null, preform_line_id?: int|null, supplier_item_id?: int|null, details?: string|null, images: list<UploadedFile>, remove_images: list<int>}>
     */
    public function lines(): array
    {
        $lines = [];

        /** @var array<int, array<string, mixed>> $input */
        $input = array_values((array) $this->input('lines', []));

        foreach ($input as $index => $line) {
            $prepared = [
                'id' => filled($line['id'] ?? null) ? (int) $line['id'] : null,
                'description' => trim((string) ($line['description'] ?? '')),
                'quantity' => (int) ($line['quantity'] ?? 1),
                'unit_price' => filled($line['unit_price'] ?? null) ? (string) $line['unit_price'] : null,
                'images' => $this->filesOf($index),
                'remove_images' => $this->removalsOf($index),
            ];

            foreach (['preform_line_id', 'supplier_item_id'] as $link) {
                if (array_key_exists($link, $line)) {
                    $prepared[$link] = filled($line[$link]) ? (int) $line[$link] : null;
                }
            }

            if (array_key_exists('details', $line)) {
                $prepared['details'] = filled($line['details']) ? trim((string) $line['details']) : null;
            }

            $lines[] = $prepared;
        }

        return $lines;
    }

    private function order(): ?SupplierOrder
    {
        $order = $this->route('order');

        return $order instanceof SupplierOrder ? $order : null;
    }
}
