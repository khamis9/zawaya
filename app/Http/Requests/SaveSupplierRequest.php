<?php

namespace App\Http\Requests;

use App\Models\Supplier;
use App\Rules\PhoneNumber;
use App\Support\CatalogLists;
use App\Support\Phone;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveSupplierRequest extends FormRequest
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
        return [
            'name' => ['required', 'string', 'max:160'],
            'contact_person' => ['nullable', 'string', 'max:160'],
            'phone' => ['required', 'string', 'max:30', new PhoneNumber],
            'phone_secondary' => ['nullable', 'string', 'max:30', new PhoneNumber],
            'area_id' => ['nullable', 'integer', Rule::exists('areas', 'id')],
            'address' => ['nullable', 'string', 'max:500'],
            'categories' => ['present', 'array'],
            // A category archived since stays valid on the supplier that already has it.
            'categories.*' => ['distinct', app(CatalogLists::class)->categoryRule($this->route('supplier') instanceof Supplier ? (array) $this->route('supplier')->categories : [])],
            'categories_note' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => __('fields.name'),
            'contact_person' => __('fields.contact_person'),
            'phone' => __('fields.phone'),
            'phone_secondary' => __('fields.phone_secondary'),
            'area_id' => __('fields.area'),
            'address' => __('fields.address'),
            'categories' => __('fields.categories'),
            'categories_note' => __('fields.categories_note'),
            'notes' => __('fields.notes'),
            'is_active' => __('fields.is_active'),
        ];
    }

    /**
     * Validated attributes with phones normalized.
     *
     * @return array<string, mixed>
     */
    public function attributesForModel(): array
    {
        $data = $this->validated();
        $data['phone'] = Phone::normalize($data['phone']);
        $data['phone_secondary'] = Phone::normalize($data['phone_secondary'] ?? null);
        $data['is_active'] = $this->boolean('is_active');

        return $data;
    }
}
