<?php

namespace App\Http\Requests;

use App\Enums\PieceSide;
use App\Enums\ProductionOrderType;
use App\Models\ProductionOrder;
use App\Support\CatalogLists;
use App\Support\PhotoRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * A production order's fields, rows and photos. The type is chosen when the
 * order is created and stays the same afterwards.
 */
class SaveProductionOrderRequest extends FormRequest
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
        $isLivingRoom = $this->orderType() === ProductionOrderType::LivingRoom;
        $image = PhotoRule::make();
        $lists = app(CatalogLists::class);
        // A size archived since stays valid on an order that already has it.
        $ownSizes = $this->order()?->items()->pluck('size_type')->all() ?? [];
        $centimetres = ['nullable', 'integer', 'min:1', 'max:2000'];

        return [
            'type' => [$this->order() === null ? 'required' : 'nullable', Rule::enum(ProductionOrderType::class)],
            'model_name' => ['required', 'string', 'max:200'],
            'color' => ['nullable', 'string', 'max:120'],
            'details' => ['nullable', 'string', 'max:5000'],
            'remarks' => ['nullable', 'string', 'max:5000'],
            'images' => ['nullable', 'array', 'max:20'],
            'images.*' => [$image],
            'remove_images' => ['nullable', 'array'],
            'remove_images.*' => ['integer'],
            'items' => ['nullable', 'array', 'max:60'],
            'items.*.id' => ['nullable', 'integer'],
            // A living-room row is a size, or a named piece without one.
            'items.*.name' => [...($isLivingRoom ? ['nullable', 'required_without:items.*.size_type'] : ['required']), 'string', 'max:120'],
            'items.*.size_type' => ['nullable', $lists->sizeRule($ownSizes), ...($isLivingRoom ? ['distinct'] : [])],
            'items.*.length_cm' => $centimetres,
            'items.*.depth_cm' => $centimetres,
            'items.*.side' => ['nullable', Rule::enum(PieceSide::class)],
            'items.*.quantity' => ['required', 'integer', 'min:'.($isLivingRoom ? 0 : 1), 'max:999'],
            'items.*.notes' => ['nullable', 'string', 'max:2000'],
            'items.*.images' => ['nullable', 'array', 'max:8'],
            'items.*.images.*' => [$image],
            'items.*.remove_images' => ['nullable', 'array'],
            'items.*.remove_images.*' => ['integer'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'type' => __('fields.type'),
            'model_name' => __('fields.model_name'),
            'color' => __('fields.color'),
            'details' => __('fields.details'),
            'remarks' => __('fields.notes'),
            'images' => __('fields.images'),
            'images.*' => __('fields.photo'),
            'items' => __('fields.pieces'),
            'items.*.name' => __('fields.piece_name'),
            'items.*.size_type' => __('fields.size_type'),
            'items.*.length_cm' => __('fields.length_cm'),
            'items.*.depth_cm' => __('fields.depth_cm'),
            'items.*.side' => __('fields.side'),
            'items.*.quantity' => __('fields.quantity'),
            'items.*.notes' => __('fields.notes'),
            'items.*.images.*' => __('fields.photo'),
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

                $ownIds = $this->order()?->items()->pluck('id')->all() ?? [];

                foreach ((array) $this->input('items', []) as $index => $item) {
                    if (filled($item['id'] ?? null) && ! in_array((int) $item['id'], $ownIds, true)) {
                        $validator->errors()->add("items.{$index}.id", __('production_orders.errors.invalid_item'));
                    }
                }
            },
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function attributesForModel(): array
    {
        $attributes = $this->safe()->only(['model_name', 'color', 'details', 'remarks']);

        return $this->order() === null ? [...$attributes, 'type' => $this->orderType()] : $attributes;
    }

    /**
     * Rows to keep. Living-room rows with a quantity of 0 are not stored.
     *
     * @return list<array{id: int|null, attributes: array<string, mixed>, images: list<UploadedFile>, remove_images: list<int>}>
     */
    public function items(): array
    {
        $isLivingRoom = $this->orderType() === ProductionOrderType::LivingRoom;
        $items = [];

        /** @var array<int, array<string, mixed>> $validated */
        $validated = $this->validated('items', []);
        // validated() lists rows in the order their keys were first seen, not
        // as sent (a size row without a name key would move to the end).
        ksort($validated);

        foreach ($validated as $index => $item) {
            if ($isLivingRoom && (int) $item['quantity'] === 0) {
                continue;
            }

            $files = $this->file("items.{$index}.images", []);
            $size = $isLivingRoom ? ($item['size_type'] ?? null) : null;

            $items[] = [
                'id' => filled($item['id'] ?? null) ? (int) $item['id'] : null,
                'attributes' => [
                    // A size row is named by its size.
                    'name' => $size === null ? $item['name'] : null,
                    'size_type' => $size,
                    'length_cm' => filled($item['length_cm'] ?? null) ? (int) $item['length_cm'] : null,
                    'depth_cm' => filled($item['depth_cm'] ?? null) ? (int) $item['depth_cm'] : null,
                    // A side only means something for a size that has one.
                    'side' => app(CatalogLists::class)->sizeHasSide($size) ? ($item['side'] ?? null) : null,
                    'quantity' => (int) $item['quantity'],
                    'notes' => $item['notes'] ?? null,
                ],
                'images' => array_values(is_array($files) ? $files : []),
                'remove_images' => array_map(intval(...), array_values($item['remove_images'] ?? [])),
            ];
        }

        return $items;
    }

    /**
     * @return list<UploadedFile>
     */
    public function images(): array
    {
        $files = $this->file('images', []);

        return array_values(is_array($files) ? $files : []);
    }

    /**
     * @return list<int>
     */
    public function removeImages(): array
    {
        return array_map(intval(...), array_values($this->validated('remove_images', [])));
    }

    private function orderType(): ?ProductionOrderType
    {
        return $this->order()->type ?? ProductionOrderType::tryFrom((string) $this->input('type'));
    }

    private function order(): ?ProductionOrder
    {
        $order = $this->route('order');

        return $order instanceof ProductionOrder ? $order : null;
    }
}
