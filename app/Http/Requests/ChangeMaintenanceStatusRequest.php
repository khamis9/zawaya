<?php

namespace App\Http\Requests;

use App\Enums\MaintenanceStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Schedule a visit (a date), finish a request (the date it was done and what
 * was done), cancel it (a reason), or reopen it.
 */
class ChangeMaintenanceStatusRequest extends FormRequest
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
        $status = MaintenanceStatus::tryFrom((string) $this->input('status'));

        return [
            'status' => ['required', Rule::enum(MaintenanceStatus::class)],
            'date' => [
                in_array($status, [MaintenanceStatus::Scheduled, MaintenanceStatus::Done], true) ? 'required' : 'nullable',
                'date_format:Y-m-d',
                ...($status === MaintenanceStatus::Done ? ['before_or_equal:today'] : []),
            ],
            'note' => [
                in_array($status, [MaintenanceStatus::Done, MaintenanceStatus::Cancelled], true) ? 'required' : 'nullable',
                'string',
                'max:2000',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        $status = MaintenanceStatus::tryFrom((string) $this->input('status'));

        return [
            'status' => __('fields.status'),
            'date' => $status === MaintenanceStatus::Done ? __('fields.completed_on') : __('fields.visit_date'),
            'note' => $status === MaintenanceStatus::Cancelled ? __('fields.cancel_reason') : __('fields.resolution_note'),
        ];
    }

    public function status(): MaintenanceStatus
    {
        return MaintenanceStatus::from((string) $this->validated('status'));
    }

    public function statusDate(): ?string
    {
        return filled($this->validated('date')) ? (string) $this->validated('date') : null;
    }

    public function note(): ?string
    {
        return filled($this->validated('note')) ? trim((string) $this->validated('note')) : null;
    }
}
