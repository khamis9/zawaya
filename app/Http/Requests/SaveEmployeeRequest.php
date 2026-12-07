<?php

namespace App\Http\Requests;

use App\Enums\MaritalStatus;
use App\Models\Employee;
use App\Rules\PhoneNumber;
use App\Support\Phone;
use App\Support\PhotoRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class SaveEmployeeRequest extends FormRequest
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
            'full_name' => ['required', 'string', 'max:160'],
            'father_name' => ['nullable', 'string', 'max:160'],
            'mother_name' => ['nullable', 'string', 'max:160'],
            'phone' => ['required', 'string', 'max:30', new PhoneNumber],
            'phone_secondary' => ['nullable', 'string', 'max:30', new PhoneNumber],
            'address' => ['nullable', 'string', 'max:500'],
            'marital_status' => ['nullable', Rule::in(MaritalStatus::values())],
            'salary' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999.99'],
            'previous_workplace' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['required', 'boolean'],
            'images' => ['nullable', 'array', 'max:'.Employee::MAX_PHOTOS],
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
            'full_name' => __('fields.full_name'),
            'father_name' => __('fields.father_name'),
            'mother_name' => __('fields.mother_name'),
            'phone' => __('fields.phone'),
            'phone_secondary' => __('fields.phone_secondary'),
            'address' => __('fields.address'),
            'marital_status' => __('fields.marital_status'),
            'salary' => __('fields.salary'),
            'previous_workplace' => __('fields.previous_workplace'),
            'notes' => __('fields.notes'),
            'is_active' => __('fields.is_active'),
            'images' => __('fields.id_photo'),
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
                $employee = $this->route('employee');
                $kept = $employee instanceof Employee
                    ? $employee->getMedia('images')->reject(fn (Media $media): bool => in_array($media->id, $this->removals(), true))->count()
                    : 0;

                if ($kept + count($this->photos()) > Employee::MAX_PHOTOS) {
                    $validator->errors()->add('images', __('employees.errors.too_many_photos', ['max' => Employee::MAX_PHOTOS]));
                }
            },
        ];
    }

    /**
     * Validated attributes with phones normalized and blanks as null.
     *
     * @return array<string, mixed>
     */
    public function attributesForModel(): array
    {
        $data = collect($this->validated())->except(['images', 'remove_images'])->all();

        foreach (['father_name', 'mother_name', 'address', 'marital_status', 'salary', 'previous_workplace', 'notes'] as $field) {
            $data[$field] = filled($data[$field] ?? null) ? trim((string) $data[$field]) : null;
        }

        $data['phone'] = Phone::normalize($data['phone']);
        $data['phone_secondary'] = Phone::normalize($data['phone_secondary'] ?? null);
        $data['is_active'] = $this->boolean('is_active');

        return $data;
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
}
