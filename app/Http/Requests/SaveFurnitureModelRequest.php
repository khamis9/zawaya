<?php

namespace App\Http\Requests;

use App\Enums\LivingRoomSize;
use App\Enums\PermissionName;
use App\Enums\ProductCategory;
use App\Models\FurnitureModel;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\Validator;

/**
 * Create or update a catalog model. It needs a full-set retail price or at
 * least one piece with a retail price. Living-room pieces need a size type.
 * Cost prices are only taken from users with `models.view_cost`.
 */
class SaveFurnitureModelRequest extends FormRequest
{
    /**
     * Largest accepted photo, in kilobytes.
     */
    public const int MAX_PHOTO_KB = 10 * 1024;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $price = ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999.99'];

        return [
            'name' => ['required', 'string', 'max:160'],
            'category' => ['required', Rule::enum(ProductCategory::class)],
            'description' => ['nullable', 'string', 'max:2000'],
            'set_retail_price' => $price,
            'set_wholesale_price' => $price,
            'set_cost_price' => $price,
            'is_active' => ['required', 'boolean'],
            'pieces' => ['sometimes', 'array', 'max:40'],
            'pieces.*.id' => ['nullable', 'integer'],
            'pieces.*.name' => ['required', 'string', 'max:120'],
            'pieces.*.size_type' => [
                Rule::requiredIf(fn (): bool => $this->input('category') === ProductCategory::LivingRooms->value),
                'nullable',
                Rule::enum(LivingRoomSize::class),
            ],
            'pieces.*.retail_price' => $price,
            'pieces.*.wholesale_price' => $price,
            'pieces.*.cost_price' => $price,
            'photo' => ['nullable', File::image()->types(['jpg', 'jpeg', 'png', 'webp'])->max(self::MAX_PHOTO_KB)],
            'remove_photo' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'pieces.*.size_type.required' => __('models.errors.size_required'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => __('fields.model_name'),
            'category' => __('fields.category'),
            'description' => __('fields.description'),
            'set_retail_price' => __('fields.retail_price'),
            'set_wholesale_price' => __('fields.wholesale_price'),
            'set_cost_price' => __('fields.cost_price'),
            'is_active' => __('fields.is_active'),
            'pieces' => __('fields.pieces'),
            'pieces.*.name' => __('fields.piece_name'),
            'pieces.*.size_type' => __('fields.size_type'),
            'pieces.*.retail_price' => __('fields.retail_price'),
            'pieces.*.wholesale_price' => __('fields.wholesale_price'),
            'pieces.*.cost_price' => __('fields.cost_price'),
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
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $hasSetPrice = $this->filled('set_retail_price');
                $hasPiecePrice = collect($this->pieceInput())->contains(fn (array $piece): bool => ($piece['retail_price'] ?? null) !== null && $piece['retail_price'] !== '');

                if (! $hasSetPrice && ! $hasPiecePrice) {
                    $validator->errors()->add('set_retail_price', __('models.errors.price_required'));
                }

                $ownIds = $this->furnitureModel()?->pieces()->pluck('id')->all() ?? [];

                foreach ($this->pieceInput() as $index => $piece) {
                    $id = $piece['id'] ?? null;

                    if ($id !== null && $id !== '' && ! in_array((int) $id, $ownIds, true)) {
                        $validator->errors()->add("pieces.{$index}.id", __('common.something_went_wrong'));
                    }
                }
            },
        ];
    }

    /**
     * The model's own fields.
     *
     * @return array<string, mixed>
     */
    public function attributesForModel(): array
    {
        $data = $this->safe()->only(['name', 'category', 'description', 'set_retail_price', 'set_wholesale_price', 'set_cost_price']);
        $data['is_active'] = $this->boolean('is_active');

        return $data;
    }

    /**
     * The submitted pieces, in order.
     *
     * @return list<array{id: int|null, name: string, size_type: string|null, retail_price: string|null, wholesale_price: string|null, cost_price: string|null}>
     */
    public function pieces(): array
    {
        /** @var list<array<string, mixed>> $pieces */
        $pieces = array_values($this->validated('pieces', []));

        return array_map(fn (array $piece): array => [
            'id' => isset($piece['id']) ? (int) $piece['id'] : null,
            'name' => (string) $piece['name'],
            'size_type' => isset($piece['size_type']) ? (string) $piece['size_type'] : null,
            'retail_price' => self::money($piece['retail_price'] ?? null),
            'wholesale_price' => self::money($piece['wholesale_price'] ?? null),
            'cost_price' => self::money($piece['cost_price'] ?? null),
        ], $pieces);
    }

    public function photo(): ?UploadedFile
    {
        $file = $this->file('photo');

        return $file instanceof UploadedFile ? $file : null;
    }

    public function canManageCost(): bool
    {
        return (bool) $this->user()?->can(PermissionName::ModelsViewCost->value);
    }

    private function furnitureModel(): ?FurnitureModel
    {
        $model = $this->route('model');

        return $model instanceof FurnitureModel ? $model : null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function pieceInput(): array
    {
        $pieces = $this->input('pieces', []);

        return is_array($pieces) ? array_filter($pieces, 'is_array') : [];
    }

    private static function money(mixed $value): ?string
    {
        return $value === null || $value === '' ? null : (string) $value;
    }
}
