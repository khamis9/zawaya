<?php

namespace App\Http\Requests;

use App\Models\SupplierItem;
use App\Support\CatalogLists;
use App\Support\PhotoRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class SaveSupplierItemRequest extends FormRequest
{
    /** Photos an item can hold. */
    public const int MAX_PHOTOS = 8;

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
        $item = $this->item();

        return [
            // An existing item stays with its supplier.
            'supplier_id' => $item === null
                ? ['required', 'integer', Rule::exists('suppliers', 'id')->whereNull('deleted_at')]
                : ['prohibited'],
            'name' => ['required', 'string', 'max:200'],
            'category' => ['nullable', app(CatalogLists::class)->categoryRule([$item?->category])],
            'description' => ['nullable', 'string', 'max:2000'],
            'buy_price' => self::MONEY,
            'wholesale_price' => self::MONEY,
            'retail_price' => self::MONEY,
            'images' => ['nullable', 'array', 'max:'.self::MAX_PHOTOS],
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
            'supplier_id' => __('fields.supplier'),
            'name' => __('fields.item_name'),
            'category' => __('fields.category'),
            'description' => __('fields.description'),
            'buy_price' => __('fields.buy_price'),
            'wholesale_price' => __('fields.wholesale_price'),
            'retail_price' => __('fields.retail_price'),
            'images' => __('fields.images'),
            'images.*' => __('fields.photo'),
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $kept = $this->item()?->getMedia('images')
                    ->reject(fn (Media $media): bool => in_array($media->id, $this->removals(), true))
                    ->count() ?? 0;

                if ($kept + count($this->photos()) > self::MAX_PHOTOS) {
                    $validator->errors()->add('images', __('preforms.errors.too_many_line_photos', ['max' => self::MAX_PHOTOS]));
                }
            },
        ];
    }

    /**
     * Only what was sent: a price the form left out stays as it is.
     *
     * @return array<string, mixed>
     */
    public function attributesForModel(): array
    {
        $data = $this->validated();
        $attributes = [];

        // The supplier is only taken for a new item (an empty value passes `prohibited`).
        if ($this->item() !== null) {
            unset($data['supplier_id']);
        }

        foreach (['supplier_id', 'name', 'category', 'description', 'buy_price', 'wholesale_price', 'retail_price'] as $field) {
            if (array_key_exists($field, $data)) {
                $attributes[$field] = filled($data[$field]) ? (is_string($data[$field]) ? trim($data[$field]) : $data[$field]) : null;
            }
        }

        return $attributes;
    }

    /**
     * @return list<UploadedFile>
     */
    public function photos(): array
    {
        $files = $this->file('images', []);

        return array_values(is_array($files) ? $files : []);
    }

    /**
     * @return list<int>
     */
    public function removals(): array
    {
        return array_map(intval(...), array_values((array) $this->input('remove_images', [])));
    }

    private function item(): ?SupplierItem
    {
        $item = $this->route('supplier_item');

        return $item instanceof SupplierItem ? $item : null;
    }
}
