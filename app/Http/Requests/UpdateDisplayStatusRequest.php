<?php

namespace App\Http\Requests;

use App\Enums\DisplayStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Mark a display item as sold (to a customer, optionally on one of their
 * preforms), moved to the warehouse, or put it back on display, with the date.
 */
class UpdateDisplayStatusRequest extends FormRequest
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
        $status = DisplayStatus::tryFrom((string) $this->input('status'));

        return [
            'status' => ['required', Rule::enum(DisplayStatus::class)],
            // Moved to the warehouse is the day the stock came in, so not in the future.
            'date' => ['required', 'date_format:Y-m-d', ...($status === DisplayStatus::Removed ? ['before_or_equal:today'] : [])],
            // A sale needs a buyer; the preform, if any, is one of theirs.
            'customer_id' => [$status === DisplayStatus::Sold ? 'required' : 'nullable', 'integer', Rule::exists('customers', 'id')->whereNull('deleted_at')],
            'preform_id' => ['nullable', 'integer', Rule::exists('preforms', 'id')->where(
                fn ($query) => $query->whereNull('deleted_at')->where('customer_id', (int) $this->input('customer_id')),
            )],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'status' => __('fields.status'),
            'date' => __('fields.date'),
            'customer_id' => __('fields.customer'),
            'preform_id' => __('fields.preform'),
        ];
    }

    public function customerId(): ?int
    {
        return $this->status() === DisplayStatus::Sold ? $this->integer('customer_id') : null;
    }

    public function preformId(): ?int
    {
        return $this->status() === DisplayStatus::Sold && filled($this->input('preform_id')) ? $this->integer('preform_id') : null;
    }

    public function status(): DisplayStatus
    {
        return DisplayStatus::from((string) $this->validated('status'));
    }
}
