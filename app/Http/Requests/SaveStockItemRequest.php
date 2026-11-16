<?php

namespace App\Http\Requests;

use App\Models\StockItem;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;

/**
 * Add ready stock or edit it: a catalogue model or a free-text name, how many,
 * what they are made of, colour, the date it came in, where it is kept, and a
 * photo of its own.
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
        $current = $this->item()?->furniture_model_id;

        return [
            // An archived model can't be added, but an existing item keeps its model.
            'furniture_model_id' => ['nullable', 'integer', Rule::exists('furniture_models', 'id')->where(
                fn ($query) => $query->whereNull('deleted_at')->orWhere('id', $current ?? 0),
            )],
            'name' => ['nullable', 'required_without:furniture_model_id', 'string', 'max:200'],
            'quantity' => ['required', 'integer', 'min:1', 'max:9999'],
            'contents' => ['nullable', 'string', 'max:500'],
            'color' => ['nullable', 'string', 'max:120'],
            'stocked_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'location' => ['nullable', 'string', 'max:200'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'photo' => ['nullable', File::image()->types(['jpg', 'jpeg', 'png', 'webp'])->max(SaveFurnitureModelRequest::MAX_PHOTO_KB)],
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
            'name' => __('fields.item_name'),
            'quantity' => __('fields.quantity'),
            'contents' => __('fields.pieces'),
            'color' => __('fields.color'),
            'stocked_on' => __('fields.date_in'),
            'location' => __('fields.location'),
            'notes' => __('fields.notes'),
            'photo' => __('fields.photo'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function attributesForModel(): array
    {
        $data = $this->validated();

        return [
            'furniture_model_id' => filled($data['furniture_model_id'] ?? null) ? (int) $data['furniture_model_id'] : null,
            'name' => filled($data['name'] ?? null) ? trim((string) $data['name']) : null,
            'quantity' => (int) $data['quantity'],
            'contents' => filled($data['contents'] ?? null) ? trim((string) $data['contents']) : null,
            'color' => filled($data['color'] ?? null) ? trim((string) $data['color']) : null,
            'stocked_on' => (string) $data['stocked_on'],
            'location' => filled($data['location'] ?? null) ? trim((string) $data['location']) : null,
            'notes' => filled($data['notes'] ?? null) ? trim((string) $data['notes']) : null,
        ];
    }

    public function photo(): ?UploadedFile
    {
        $photo = $this->file('photo');

        return $photo instanceof UploadedFile ? $photo : null;
    }

    private function item(): ?StockItem
    {
        $item = $this->route('item');

        return $item instanceof StockItem ? $item : null;
    }
}
