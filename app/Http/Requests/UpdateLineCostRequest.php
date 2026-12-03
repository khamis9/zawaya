<?php

namespace App\Http\Requests;

use App\Enums\PermissionName;
use Illuminate\Foundation\Http\FormRequest;

class UpdateLineCostRequest extends FormRequest
{
    /**
     * The route asks for `profits.view`; changing a cost also needs the
     * catalog cost permission.
     */
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(PermissionName::ModelsViewCost->value);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'reset' => ['sometimes', 'boolean'],
            'cost' => ['exclude_if:reset,true', 'required', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999.99'],
        ];
    }

    /** The typed amount, or null to go back to the catalog cost. */
    public function cost(): ?string
    {
        return $this->boolean('reset') ? null : (string) $this->validated('cost');
    }
}
