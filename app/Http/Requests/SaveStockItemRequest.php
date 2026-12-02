<?php

namespace App\Http\Requests;

use App\Enums\PermissionName;
use App\Enums\PieceSide;
use App\Enums\StockKind;
use App\Models\StockItem;
use App\Support\CatalogLists;
use App\Support\PhotoRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

/**
 * Add goods to the warehouse or edit them: the kind (showroom stock or
 * customer goods), a catalogue model or a free name, its category, pieces with
 * sizes and quantities, colour, photos, the date it came in, where it is kept,
 * and optional prices. Customer goods need a customer; the preform is optional
 * but must be that customer's. The sale price is only taken from users who may
 * see catalogue prices, the cost price only from users with `models.view_cost`
 * (the same gates as the catalogue).
 */
class SaveStockItemRequest extends FormRequest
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
        $item = $this->item();
        $lists = app(CatalogLists::class);
        $ownSizes = $item?->pieces()->pluck('size_type')->all() ?? [];
        $centimetres = ['nullable', 'integer', 'min:1', 'max:2000'];
        $price = ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999.99'];

        return [
            'kind' => ['required', Rule::enum(StockKind::class)],
            'customer_id' => ['nullable', 'required_if:kind,'.StockKind::CustomerGoods->value, 'integer', Rule::exists('customers', 'id')->where(
                fn ($query) => $query->whereNull('deleted_at')->orWhere('id', $item->customer_id ?? 0),
            )],
            'preform_id' => ['nullable', 'integer', Rule::exists('preforms', 'id')->whereNull('deleted_at')],
            'reason' => ['nullable', 'string', 'max:2000'],
            // An archived model can't be added, but an existing item keeps its model.
            'furniture_model_id' => ['nullable', 'integer', Rule::exists('furniture_models', 'id')->where(
                fn ($query) => $query->whereNull('deleted_at')->orWhere('id', $item->furniture_model_id ?? 0),
            )],
            'name' => ['nullable', 'required_without:furniture_model_id', 'string', 'max:200'],
            'category' => ['nullable', $lists->categoryRule(array_filter([$item?->category]))],
            'quantity' => ['required', 'integer', 'min:1', 'max:9999'],
            'color' => ['nullable', 'string', 'max:120'],
            'stocked_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'location' => ['nullable', 'string', 'max:200'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'sale_price' => $price,
            'cost_price' => $price,
            'pieces' => ['nullable', 'array', 'max:40'],
            'pieces.*.furniture_model_piece_id' => ['nullable', 'integer'],
            'pieces.*.name' => ['required', 'string', 'max:200'],
            'pieces.*.size_type' => ['nullable', $lists->sizeRule($ownSizes)],
            'pieces.*.side' => ['nullable', Rule::enum(PieceSide::class)],
            'pieces.*.quantity' => ['required', 'integer', 'min:1', 'max:999'],
            'pieces.*.length_cm' => $centimetres,
            'pieces.*.depth_cm' => $centimetres,
            'images' => ['nullable', 'array', 'max:20'],
            'images.*' => [PhotoRule::make()],
            'remove_images' => ['nullable', 'array'],
            'remove_images.*' => ['integer'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'kind' => __('warehouse.stock.kind'),
            'customer_id' => __('fields.customer'),
            'preform_id' => __('fields.preform'),
            'reason' => __('warehouse.stock.reason'),
            'furniture_model_id' => __('fields.model'),
            'name' => __('fields.item_name'),
            'category' => __('fields.category'),
            'quantity' => __('fields.quantity'),
            'color' => __('fields.color'),
            'stocked_on' => __('fields.date_in'),
            'location' => __('fields.location'),
            'notes' => __('fields.notes'),
            'sale_price' => __('warehouse.stock.sale_price'),
            'cost_price' => __('warehouse.stock.cost_price'),
            'pieces.*.name' => __('fields.name'),
            'pieces.*.size_type' => __('fields.size_type'),
            'pieces.*.side' => __('fields.side'),
            'pieces.*.quantity' => __('fields.quantity'),
            'pieces.*.length_cm' => __('fields.length_cm'),
            'pieces.*.depth_cm' => __('fields.depth_cm'),
            'images.*' => __('fields.photo'),
        ];
    }

    /**
     * What is stored on the item. Prices from users who may not see them are
     * left out, so an edit keeps what is there.
     *
     * @return array<string, mixed>
     */
    public function attributesForModel(): array
    {
        $data = $this->validated();
        $user = $this->user();
        $text = fn (string $key): ?string => filled($data[$key] ?? null) ? trim((string) $data[$key]) : null;

        $attributes = [
            'kind' => (string) $data['kind'],
            'customer_id' => filled($data['customer_id'] ?? null) ? (int) $data['customer_id'] : null,
            'preform_id' => filled($data['preform_id'] ?? null) ? (int) $data['preform_id'] : null,
            'reason' => $text('reason'),
            'furniture_model_id' => filled($data['furniture_model_id'] ?? null) ? (int) $data['furniture_model_id'] : null,
            'name' => $text('name'),
            'category' => $text('category'),
            'quantity' => (int) $data['quantity'],
            'color' => $text('color'),
            'stocked_on' => (string) $data['stocked_on'],
            'location' => $text('location'),
            'notes' => $text('notes'),
        ];

        if ($user?->can(PermissionName::ModelsView->value)) {
            $attributes['sale_price'] = $text('sale_price');
        }

        if ($user?->can(PermissionName::ModelsViewCost->value)) {
            $attributes['cost_price'] = $text('cost_price');
        }

        return $attributes;
    }

    /**
     * @return list<array{furniture_model_piece_id: int|null, name: string, size_type: string|null, side: string|null, quantity: int, length_cm: int|null, depth_cm: int|null}>
     */
    public function pieces(): array
    {
        /** @var array<int, array<string, mixed>> $pieces */
        $pieces = $this->validated('pieces', []);
        ksort($pieces);
        $lists = app(CatalogLists::class);

        return array_values(array_map(fn (array $piece): array => [
            'furniture_model_piece_id' => filled($piece['furniture_model_piece_id'] ?? null) ? (int) $piece['furniture_model_piece_id'] : null,
            'name' => trim((string) $piece['name']),
            'size_type' => filled($piece['size_type'] ?? null) ? (string) $piece['size_type'] : null,
            // A side only means something for a size that has one.
            'side' => $lists->sizeHasSide($piece['size_type'] ?? null) ? ($piece['side'] ?? null) : null,
            'quantity' => (int) $piece['quantity'],
            'length_cm' => filled($piece['length_cm'] ?? null) ? (int) $piece['length_cm'] : null,
            'depth_cm' => filled($piece['depth_cm'] ?? null) ? (int) $piece['depth_cm'] : null,
        ], $pieces));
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

    private function item(): ?StockItem
    {
        $item = $this->route('item');

        return $item instanceof StockItem ? $item : null;
    }
}
