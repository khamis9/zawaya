<?php

namespace App\Http\Requests;

use App\Models\MaintenanceRequest;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;

/**
 * An after-sales request: the customer, optionally one of their own preforms,
 * the request date, when the team visits, what is wrong and who handles it.
 * There is no cost, on purpose: repairs are on the business.
 */
class SaveMaintenanceRequestRequest extends FormRequest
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
        $existing = $this->maintenance();
        $image = File::image()->types(['jpg', 'jpeg', 'png', 'webp'])->max(SaveFurnitureModelRequest::MAX_PHOTO_KB);

        return [
            // An archived customer can't get a new request, but an existing one keeps theirs.
            'customer_id' => ['required', 'integer', Rule::exists('customers', 'id')->where(
                fn ($query) => $query->whereNull('deleted_at')->orWhere('id', $existing->customer_id ?? 0),
            )],
            // The original sale is always one of this customer's own.
            'preform_id' => ['nullable', 'integer', Rule::exists('preforms', 'id')->where(
                fn ($query) => $query->where('customer_id', (int) $this->input('customer_id'))
                    ->where(fn ($query) => $query->whereNull('deleted_at')->orWhere('id', $existing->preform_id ?? 0)),
            )],
            'requested_on' => ['required', 'date_format:Y-m-d'],
            'visit_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:requested_on'],
            'details' => ['required', 'string', 'max:5000'],
            'handled_by' => ['nullable', 'string', 'max:120'],
            'images' => ['nullable', 'array', 'max:20'],
            'images.*' => [$image],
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
            'customer_id' => __('fields.customer'),
            'preform_id' => __('fields.preform'),
            'requested_on' => __('fields.request_date'),
            'visit_on' => __('fields.visit_date'),
            'details' => __('fields.details'),
            'handled_by' => __('fields.handled_by'),
            'images' => __('fields.images'),
            'images.*' => __('fields.photo'),
        ];
    }

    /**
     * @return array{customer_id: int, preform_id: int|null, requested_on: string, visit_on: string|null, details: string, handled_by: string|null}
     */
    public function attributesForModel(): array
    {
        $data = $this->validated();

        return [
            'customer_id' => (int) $data['customer_id'],
            'preform_id' => filled($data['preform_id'] ?? null) ? (int) $data['preform_id'] : null,
            'requested_on' => (string) $data['requested_on'],
            'visit_on' => filled($data['visit_on'] ?? null) ? (string) $data['visit_on'] : null,
            'details' => trim((string) $data['details']),
            'handled_by' => filled($data['handled_by'] ?? null) ? trim((string) $data['handled_by']) : null,
        ];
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
        return array_map(intval(...), array_values((array) $this->validated('remove_images', [])));
    }

    private function maintenance(): ?MaintenanceRequest
    {
        $maintenance = $this->route('maintenance');

        return $maintenance instanceof MaintenanceRequest ? $maintenance : null;
    }
}
