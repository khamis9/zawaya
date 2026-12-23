<?php

namespace App\Http\Requests;

use App\Enums\SaleUnit;
use App\Models\FurnitureModelPiece;
use App\Models\ShowroomDisplayItem;
use App\Support\PhotoRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Put a model on the showroom floor (or edit what is displayed): the full set
 * or chosen pieces of that model with quantities, a colour and a price.
 */
class SaveShowroomDisplayItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Without `models.view` the price is not theirs to set: the item keeps its
     * price, or a new item gets 0 (the price field is never shown to them).
     */
    protected function prepareForValidation(): void
    {
        if ($this->user()?->seesPrices() === true) {
            return;
        }

        $this->merge(['price' => $this->item()->price ?? '0']);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $item = $this->item();
        $current = $item?->furniture_model_id;

        return [
            // An item made from a supplier's item keeps that link unless a model is chosen.
            // An archived model can't be put on display, but an existing item keeps its model.
            'furniture_model_id' => [$item?->supplier_item_id !== null || $item?->item_name !== null ? 'sometimes' : 'required', 'integer', Rule::exists('furniture_models', 'id')->where(
                fn ($query) => $query->whereNull('deleted_at')->orWhere('id', $current ?? 0),
            )],
            'sale_unit' => ['required', Rule::enum(SaleUnit::class)],
            // An item with no model (a supplier's item, or stock with a free name) keeps its pieces when it is edited.
            'pieces' => $this->keepsPieces() ? ['exclude'] : ['exclude_unless:sale_unit,pieces', 'required', 'array', 'min:1', 'max:40'],
            'pieces.*.piece_id' => ['exclude_unless:sale_unit,pieces', 'required', 'integer', 'distinct'],
            'pieces.*.quantity' => ['exclude_unless:sale_unit,pieces', 'required', 'integer', 'min:1', 'max:99'],
            // Optional: empty means one.
            'quantity' => ['nullable', 'integer', 'min:1', 'max:999'],
            'item_name' => [Rule::requiredIf($item?->item_name !== null && ! $this->filled('furniture_model_id')), 'nullable', 'string', 'max:160'],
            'color' => ['nullable', 'string', 'max:120'],
            'price' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999.99'],
            'displayed_on' => ['required', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'photo' => ['nullable', PhotoRule::make()],
            'remove_photo' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'furniture_model_id' => __('fields.model'),
            'sale_unit' => __('fields.displayed'),
            'pieces' => __('fields.pieces'),
            'quantity' => __('fields.quantity'),
            'item_name' => __('fields.item_name'),
            'pieces.*.quantity' => __('fields.quantity'),
            'color' => __('fields.color'),
            'price' => __('fields.display_price'),
            'displayed_on' => __('fields.displayed_on'),
            'notes' => __('fields.notes'),
            'photo' => __('fields.photo'),
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty() || $this->keepsPieces() || $this->input('sale_unit') !== SaleUnit::Pieces->value) {
                    return;
                }

                // A piece may come from any model; it only has to exist.
                $existingIds = FurnitureModelPiece::query()
                    ->whereIn('id', array_map(fn (mixed $piece): int => (int) (is_array($piece) ? ($piece['piece_id'] ?? 0) : 0), (array) $this->input('pieces', [])))
                    ->pluck('id')
                    ->all();

                foreach ((array) $this->input('pieces', []) as $index => $piece) {
                    if (! in_array((int) ($piece['piece_id'] ?? 0), $existingIds, true)) {
                        $validator->errors()->add("pieces.{$index}.piece_id", __('showroom_display.errors.piece_not_in_model'));
                    }
                }
            },
        ];
    }

    /**
     * The item's own fields.
     *
     * @return array<string, mixed>
     */
    public function attributesForModel(): array
    {
        $attributes = $this->safe()->only(['furniture_model_id', 'sale_unit', 'color', 'price', 'displayed_on', 'notes', 'item_name']);

        // Choosing a model replaces the supplier's item and a free name; leaving the model out keeps them.
        if (array_key_exists('furniture_model_id', $attributes)) {
            $attributes['supplier_item_id'] = null;
            $attributes['item_name'] = null;
        }

        // How many: empty means one.
        if ($this->has('quantity')) {
            $attributes['quantity'] = (int) ($this->validated('quantity') ?? 1);
        }

        // Its pieces stay as they are, so does how it is sold.
        if ($this->keepsPieces()) {
            unset($attributes['sale_unit']);
        }

        return $attributes;
    }

    /**
     * Displayed pieces with a snapshot of their names (empty for a full set).
     *
     * @return list<array{furniture_model_piece_id: int, furniture_model_id: int, piece_name: string, quantity: int}>|null null keeps the item's pieces as they are
     */
    public function pieces(): ?array
    {
        if ($this->keepsPieces()) {
            return null;
        }

        if ($this->validated('sale_unit') !== SaleUnit::Pieces->value) {
            return [];
        }

        /** @var list<array{piece_id: int|string, quantity: int|string}> $input */
        $input = array_values($this->validated('pieces', []));
        $catalogPieces = FurnitureModelPiece::query()
            ->whereIn('id', array_map(fn (array $piece): int => (int) $piece['piece_id'], $input))
            ->get(['id', 'name', 'furniture_model_id'])
            ->keyBy('id');

        return array_map(fn (array $piece): array => [
            'furniture_model_piece_id' => (int) $piece['piece_id'],
            'furniture_model_id' => $catalogPieces[(int) $piece['piece_id']]->furniture_model_id,
            'piece_name' => (string) $catalogPieces[(int) $piece['piece_id']]->name,
            'quantity' => (int) $piece['quantity'],
        ], $input);
    }

    public function photo(): ?UploadedFile
    {
        $file = $this->file('photo');

        return $file instanceof UploadedFile ? $file : null;
    }

    /**
     * Editing an item with no model, without choosing one: its pieces are not
     * sent and stay as they are.
     */
    private function keepsPieces(): bool
    {
        $item = $this->item();

        return $item !== null && $item->furniture_model_id === null && ! $this->filled('furniture_model_id');
    }

    private function item(): ?ShowroomDisplayItem
    {
        $item = $this->route('item');

        return $item instanceof ShowroomDisplayItem ? $item : null;
    }
}
