<?php

namespace App\Http\Requests\Settings;

use App\Enums\NotificationType;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Which notification types reach this user's devices by push (`push.<type>`
 * true or false). Only the types relevant to the user are accepted.
 */
class NotificationPreferencesRequest extends FormRequest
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
        $rules = ['push' => ['required', 'array']];

        foreach (NotificationType::configurableFor($this->viewer()) as $type) {
            $rules['push.'.$type->value] = ['required', 'boolean'];
        }

        return $rules;
    }

    /**
     * @return array<string, bool>
     */
    public function preferences(): array
    {
        $preferences = [];

        foreach (NotificationType::configurableFor($this->viewer()) as $type) {
            $preferences[$type->value] = $this->boolean('push.'.$type->value);
        }

        return $preferences;
    }

    private function viewer(): User
    {
        /** @var User $user */
        $user = $this->user();

        return $user;
    }
}
